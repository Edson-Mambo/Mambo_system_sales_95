<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/BackofficeApiClient.php';

class SyncService
{
    private PDO $pdo;
    private BackofficeApiClient $api;

    public function __construct()
    {
        $this->pdo = Database::conectarLocal();
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->api = new BackofficeApiClient();
    }

    private function uuidLocal(string $tabela, $id): ?string
    {
        $permitidas = [
            'usuarios',
            'clientes',
            'produtos',
            'armazens',
            'vendas'
        ];

        if (!in_array($tabela, $permitidas, true) || $id === null || $id === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            "SELECT uuid FROM {$tabela} WHERE id = ? LIMIT 1"
        );
        $stmt->execute([$id]);

        $uuid = $stmt->fetchColumn();

        return $uuid === false || $uuid === null || $uuid === ''
            ? null
            : (string)$uuid;
    }

    private function enriquecer(string $tabela, array $p): array
    {
        switch ($tabela) {
            case 'vendas':
                if (!empty($p['usuario_id'])) {
                    $p['usuario_uuid'] = $this->uuidLocal(
                        'usuarios',
                        $p['usuario_id']
                    );
                }

                if (!empty($p['cliente_id'])) {
                    $p['cliente_uuid'] = $this->uuidLocal(
                        'clientes',
                        $p['cliente_id']
                    );
                }
                break;

            case 'venda_itens':
                if (empty($p['venda_uuid']) && !empty($p['venda_id'])) {
                    $p['venda_uuid'] = $this->uuidLocal(
                        'vendas',
                        $p['venda_id']
                    );
                }

                if (!empty($p['produto_id'])) {
                    $p['produto_uuid'] = $this->uuidLocal(
                        'produtos',
                        $p['produto_id']
                    );
                }
                break;

            case 'movimentos_estoque':
                if (!empty($p['armazem_id'])) {
                    $p['armazem_uuid'] = $this->uuidLocal(
                        'armazens',
                        $p['armazem_id']
                    );
                }

                if (!empty($p['produto_id'])) {
                    $p['produto_uuid'] = $this->uuidLocal(
                        'produtos',
                        $p['produto_id']
                    );
                }

                if (!empty($p['usuario_id'])) {
                    $p['usuario_uuid'] = $this->uuidLocal(
                        'usuarios',
                        $p['usuario_id']
                    );
                }

                if (!empty($p['autorizado_por'])) {
                    $p['autorizador_uuid'] = $this->uuidLocal(
                        'usuarios',
                        $p['autorizado_por']
                    );
                }

                if (
                    empty($p['referencia_uuid']) &&
                    ($p['referencia_tipo'] ?? '') === 'venda' &&
                    !empty($p['referencia_id'])
                ) {
                    $p['referencia_uuid'] = $this->uuidLocal(
                        'vendas',
                        $p['referencia_id']
                    );
                }
                break;

            case 'autorizacoes_stock_negativo':
                if (!empty($p['armazem_id'])) {
                    $p['armazem_uuid'] = $this->uuidLocal(
                        'armazens',
                        $p['armazem_id']
                    );
                }

                if (!empty($p['produto_id'])) {
                    $p['produto_uuid'] = $this->uuidLocal(
                        'produtos',
                        $p['produto_id']
                    );
                }

                if (!empty($p['operador_id'])) {
                    $p['operador_uuid'] = $this->uuidLocal(
                        'usuarios',
                        $p['operador_id']
                    );
                }

                if (!empty($p['autorizador_id'])) {
                    $p['autorizador_uuid'] = $this->uuidLocal(
                        'usuarios',
                        $p['autorizador_id']
                    );
                }

                if (
                    empty($p['venda_uuid']) &&
                    !empty($p['venda_id'])
                ) {
                    $p['venda_uuid'] = $this->uuidLocal(
                        'vendas',
                        $p['venda_id']
                    );
                }
                break;
        }

        return $p;
    }

    private function atualizarFilaSucesso(array $linha, ?int $resultadoId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE sync_queue
            SET status = 'sincronizado',
                sincronizado_em = datetime('now'),
                erro = NULL,
                updated_at = datetime('now')
            WHERE id = :id
        ");

        $stmt->execute([':id' => $linha['id']]);

        $tabela = (string)$linha['table_name'];
        $permitidas = [
            'vendas',
            'venda_itens',
            'movimentos_estoque',
            'autorizacoes_stock_negativo'
        ];

        if (in_array($tabela, $permitidas, true)) {
            $stmt = $this->pdo->prepare("
                UPDATE {$tabela}
                SET sync_status = 'sincronizado'
                WHERE id = ?
            ");
            $stmt->execute([$linha['record_id']]);
        }
    }

    private function atualizarFilaErro(array $linha, string $erro): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE sync_queue
            SET tentativas = tentativas + 1,
                erro = :erro,
                updated_at = datetime('now')
            WHERE id = :id
        ");

        $stmt->execute([
            ':erro' => mb_substr($erro, 0, 1000),
            ':id' => $linha['id']
        ]);
    }

    public function sincronizarPendentes(): array
    {
        $resumo = [
            'sucesso' => true,
            'enviadas' => 0,
            'sincronizadas' => 0,
            'falhas' => 0,
            'mensagens' => []
        ];

        try {
            $stmt = $this->pdo->query("
                SELECT
                    id,
                    table_name,
                    record_id,
                    uuid,
                    operation,
                    payload,
                    payload_hash,
                    prioridade,
                    tentativas
                FROM sync_queue
                WHERE status = 'pendente'
                ORDER BY
                    CASE table_name
                        WHEN 'vendas' THEN 1
                        WHEN 'venda_itens' THEN 2
                        WHEN 'autorizacoes_stock_negativo' THEN 3
                        WHEN 'movimentos_estoque' THEN 4
                        ELSE 9
                    END,
                    id ASC
                LIMIT 100
            ");

            $linhas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$linhas) {
                $resumo['mensagens'][] = 'Não existem operações pendentes.';
                return $resumo;
            }

            $lotes = [];
            $linhasPorUuid = [];

            foreach ($linhas as $linha) {
                $uuid = (string)$linha['uuid'];
                $original = (string)$linha['payload'];

                $hashOriginal = hash('sha256', $original);

                if (
                    !empty($linha['payload_hash']) &&
                    !hash_equals(
                        strtolower((string)$linha['payload_hash']),
                        $hashOriginal
                    )
                ) {
                    $this->atualizarFilaErro(
                        $linha,
                        'Hash do payload local não corresponde ao conteúdo.'
                    );
                    $resumo['falhas']++;
                    continue;
                }

                $payload = json_decode($original, true);

                if (!is_array($payload)) {
                    $this->atualizarFilaErro(
                        $linha,
                        'Payload local não contém JSON válido.'
                    );
                    $resumo['falhas']++;
                    continue;
                }

                $tabela = (string)$linha['table_name'];

                try {
                    $payload['uuid'] = $uuid;
                    $payload = $this->enriquecer($tabela, $payload);

                    $payloadJson = json_encode(
                        $payload,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES |
                        JSON_PRESERVE_ZERO_FRACTION
                    );

                    if ($payloadJson === false) {
                        throw new RuntimeException('Falha ao codificar payload.');
                    }

                    $lotes[] = [
                        'uuid' => $uuid,
                        'table_name' => $tabela,
                        'operation' => (string)$linha['operation'],
                        'payload_hash' => hash('sha256', $payloadJson),
                        'payload_json' => $payloadJson
                    ];

                    $linhasPorUuid[$uuid] = $linha;

                } catch (Throwable $e) {
                    $this->atualizarFilaErro($linha, $e->getMessage());
                    $resumo['falhas']++;
                }
            }

            if (!$lotes) {
                $resumo['sucesso'] = $resumo['falhas'] === 0;
                return $resumo;
            }

            $resposta = $this->api->enviarOperacoes($lotes);

            if (!$resposta['sucesso']) {
                foreach ($linhasPorUuid as $linha) {
                    $this->atualizarFilaErro(
                        $linha,
                        (string)$resposta['mensagem']
                    );
                }

                $resumo['falhas'] += count($linhasPorUuid);
                $resumo['sucesso'] = false;
                $resumo['mensagens'][] = $resposta['mensagem'];

                return $resumo;
            }

            $resumo['enviadas'] = count($lotes);

            foreach ($resposta['resultados'] as $resultado) {
                $uuid = (string)($resultado['uuid'] ?? '');

                if (!isset($linhasPorUuid[$uuid])) {
                    continue;
                }

                $linha = $linhasPorUuid[$uuid];

                if (($resultado['sucesso'] ?? false) === true) {
                    $this->atualizarFilaSucesso(
                        $linha,
                        isset($resultado['resultado_id'])
                            ? (int)$resultado['resultado_id']
                            : null
                    );

                    $resumo['sincronizadas']++;
                } else {
                    $this->atualizarFilaErro(
                        $linha,
                        (string)($resultado['mensagem'] ?? 'Operação recusada.')
                    );

                    $resumo['falhas']++;
                }
            }

            // Qualquer UUID sem resposta permanece pendente.
            $respondidos = [];

            foreach ($resposta['resultados'] as $r) {
                if (isset($r['uuid'])) {
                    $respondidos[(string)$r['uuid']] = true;
                }
            }

            foreach ($linhasPorUuid as $uuid => $linha) {
                if (!isset($respondidos[$uuid])) {
                    $this->atualizarFilaErro(
                        $linha,
                        'O servidor não confirmou esta operação.'
                    );
                    $resumo['falhas']++;
                }
            }

            $resumo['sucesso'] = $resumo['falhas'] === 0;

        } catch (Throwable $e) {
            error_log('[SYNC_SERVICE] ' . $e->getMessage());

            $resumo['sucesso'] = false;
            $resumo['mensagens'][] = $e->getMessage();
        }

        return $resumo;
    }

    // Compatibilidade com chamadas antigas.
    public static function syncVendas(): array
    {
        return (new self())->sincronizarPendentes();
    }

    public static function syncProdutos(): array
    {
        return (new self())->sincronizarPendentes();
    }

    public static function syncClientes(): array
    {
        return (new self())->sincronizarPendentes();
    }

    public static function syncCaixa(): array
    {
        return (new self())->sincronizarPendentes();
    }
}