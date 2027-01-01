<?php

declare(strict_types=1);

/**
 * Gestão transaccional de stock local do Mambo POS.
 *
 * Quantidade positiva = entrada.
 * Quantidade negativa = saída.
 *
 * As operações são registadas localmente e preparadas para sincronização.
 */
class StockService
{
    private PDO $pdo;

    private const MAX_TENTATIVAS_PIN = 5;
    private const BLOQUEIO_PIN_MINUTOS = 15;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    private function tabelaExiste(string $tabela): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT 1 FROM sqlite_master WHERE type='table' AND name=?"
        );
        $stmt->execute([$tabela]);

        return (bool) $stmt->fetchColumn();
    }

    private function colunas(string $tabela): array
    {
        $resultado = [];

        foreach ($this->pdo->query("PRAGMA table_info(`$tabela`)") as $linha) {
            $resultado[] = $linha['name'];
        }

        return $resultado;
    }

    private function enfileirar(
        string $tabela,
        int $recordId,
        string $uuid,
        string $operacao,
        array $payload
    ): void {
        if (!$this->tabelaExiste('sync_queue')) {
            throw new RuntimeException('Tabela sync_queue não encontrada.');
        }

        $colunas = $this->colunas('sync_queue');
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $dados = [
            'table_name' => $tabela,
            'record_id' => $recordId,
            'uuid' => $uuid,
            'operation' => $operacao,
            'payload' => $json,
            'payload_hash' => hash('sha256', $json),
            'prioridade' => 5,
            'status' => 'pendente',
            'tentativas' => 0,
            'max_tentativas' => 10,
            'erro' => null,
            'sincronizado_em' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        $insert = [];

        foreach ($dados as $coluna => $valor) {
            if (in_array($coluna, $colunas, true)) {
                $insert[$coluna] = $valor;
            }
        }

        if (!isset($insert['uuid']) || !isset($insert['payload'])) {
            throw new RuntimeException(
                'Estrutura sync_queue incompatível com o serviço de stock.'
            );
        }

        $nomes = array_keys($insert);
        $placeholders = array_fill(0, count($nomes), '?');

        $sql = 'INSERT INTO sync_queue (' .
            implode(',', $nomes) .
            ') VALUES (' .
            implode(',', $placeholders) .
            ')';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_values($insert));
    }

    public function obterArmazemPrincipal(): int
    {
        $stmt = $this->pdo->query(
            "SELECT id FROM armazens
             WHERE principal=1 AND ativo=1
             ORDER BY id LIMIT 1"
        );

        $id = $stmt->fetchColumn();

        if ($id !== false) {
            return (int) $id;
        }

        $uuid = $this->uuid();

        $stmt = $this->pdo->prepare(
            "INSERT INTO armazens
             (uuid,codigo,nome,principal,ativo,created_at,updated_at)
             VALUES (?,?,?,?,?,?,?)"
        );

        $agora = date('Y-m-d H:i:s');

        $stmt->execute([
            $uuid,
            'PRINCIPAL',
            'Armazem Principal',
            1,
            1,
            $agora,
            $agora
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function obterSaldo(int $produtoId, int $armazemId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT quantidade
             FROM estoque_armazem
             WHERE produto_id=? AND armazem_id=?
             LIMIT 1"
        );

        $stmt->execute([$produtoId, $armazemId]);

        $saldo = $stmt->fetchColumn();

        return $saldo === false ? 0.0 : (float) $saldo;
    }

    public function obterSaldoAgregado(int $produtoId): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(quantidade),0)
             FROM estoque_armazem
             WHERE produto_id=?"
        );

        $stmt->execute([$produtoId]);

        return (float) $stmt->fetchColumn();
    }

    /**
     * Valida o PIN e actualiza as tentativas do autorizador.
     * Deve ser chamada dentro da transacção da operação.
     */
    private function validarPinDentroTransacao(
        int $autorizadorId,
        int $operadorId,
        string $pin
    ): array {
        if ($autorizadorId === $operadorId) {
            return [
                'valido' => false,
                'erro' => 'O operador não pode autorizar a própria operação.'
            ];
        }

        if (!preg_match('/^\d{6}$/', $pin)) {
            return [
                'valido' => false,
                'erro' => 'O PIN deve conter exactamente seis dígitos.'
            ];
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM usuarios WHERE id=? LIMIT 1"
        );
        $stmt->execute([$autorizadorId]);

        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            return ['valido' => false, 'erro' => 'Autorizador não encontrado.'];
        }

        $nivelColuna = isset($usuario['nivel'])
            ? 'nivel'
            : (isset($usuario['nivel_acesso']) ? 'nivel_acesso' : null);

        if ($nivelColuna === null) {
            return ['valido' => false, 'erro' => 'Campo de nível do utilizador não encontrado.'];
        }

        $nivel = strtolower(trim((string) $usuario[$nivelColuna]));

        if (!in_array($nivel, ['admin', 'administrador', 'gerente'], true)) {
            return ['valido' => false, 'erro' => 'Este utilizador não pode autorizar stock negativo.'];
        }

        if (array_key_exists('ativo', $usuario) && (int) $usuario['ativo'] !== 1) {
            return ['valido' => false, 'erro' => 'O autorizador está inactivo.'];
        }

        if (!empty($usuario['deleted_at'])) {
            return ['valido' => false, 'erro' => 'O autorizador foi desactivado.'];
        }

        $hash = $usuario['pin_hash'] ?? null;

        if (!$hash) {
            return ['valido' => false, 'erro' => 'O autorizador ainda não configurou o PIN.'];
        }

        $tentativas = (int) ($usuario['pin_tentativas'] ?? 0);
        $bloqueadoAte = $usuario['pin_bloqueado_ate'] ?? null;

        if ($bloqueadoAte && strtotime((string) $bloqueadoAte) > time()) {
            return ['valido' => false, 'erro' => 'PIN bloqueado temporariamente.'];
        }

        if (!password_verify($pin, (string) $hash)) {
            $tentativas++;

            $novoBloqueio = null;

            if ($tentativas >= self::MAX_TENTATIVAS_PIN) {
                $novoBloqueio = date(
                    'Y-m-d H:i:s',
                    time() + self::BLOQUEIO_PIN_MINUTOS * 60
                );
                $tentativas = 0;
            }

            $stmt = $this->pdo->prepare(
                "UPDATE usuarios
                 SET pin_tentativas=?, pin_bloqueado_ate=?
                 WHERE id=?"
            );

            $stmt->execute([$tentativas, $novoBloqueio, $autorizadorId]);

            return [
                'valido' => false,
                'erro' => $novoBloqueio
                    ? 'Limite de tentativas atingido. PIN bloqueado por 15 minutos.'
                    : 'PIN incorrecto.'
            ];
        }

        $stmt = $this->pdo->prepare(
            "UPDATE usuarios
             SET pin_tentativas=0, pin_bloqueado_ate=NULL
             WHERE id=?"
        );
        $stmt->execute([$autorizadorId]);

        return [
            'valido' => true,
            'autorizador_id' => $autorizadorId,
            'autorizador_nome' => $usuario['nome'] ?? null,
            'nivel' => $nivel
        ];
    }

    /**
     * Valida o PIN numa transacção independente.
     * As tentativas falhadas ficam registadas mesmo que a venda seja cancelada.
     */
    public function validarPin(
        int $autorizadorId,
        int $operadorId,
        string $pin
    ): array {
        if ($this->pdo->inTransaction()) {
            throw new RuntimeException(
                'A validação inicial do PIN deve ocorrer antes da transacção da venda.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            $resultado = $this->validarPinDentroTransacao(
                $autorizadorId,
                $operadorId,
                $pin
            );

            $this->pdo->commit();

            return $resultado;

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Regista um movimento de stock.
     *
     * Campos obrigatórios:
     * produto_id, quantidade, usuario_id, tipo.
     *
     * Para permitir saldo negativo:
     * autorizador_id e pin.
     *
     * A quantidade deve ser assinada:
     * positiva para entrada e negativa para saída.
     */
    /**
     * Adiciona um registo à fila de sincronização.
     * Participa na transacção activa do chamador.
     */
    public function enfileirarRegisto(
        string $tabela,
        int $recordId,
        string $uuid,
        string $operacao,
        array $payload
    ): void {
        $permitidas = [
            'vendas',
            'venda_itens',
            'movimentos_estoque',
            'autorizacoes_stock_negativo'
        ];

        if (!in_array($tabela, $permitidas, true)) {
            throw new InvalidArgumentException('Tabela não permitida para sincronização.');
        }

        if ($recordId <= 0 || trim($uuid) === '') {
            throw new InvalidArgumentException('Identificação do registo inválida.');
        }

        $this->enfileirar($tabela, $recordId, $uuid, $operacao, $payload);
    }
    public function registarMovimento(array $dados): array
    {
        $produtoId = (int) ($dados['produto_id'] ?? 0);
        $usuarioId = (int) ($dados['usuario_id'] ?? 0);
        $quantidade = (float) ($dados['quantidade'] ?? 0);
        $tipo = trim((string) ($dados['tipo'] ?? ''));

        if ($produtoId <= 0 || $usuarioId <= 0 || $tipo === '') {
            throw new InvalidArgumentException('Dados obrigatórios do movimento em falta.');
        }

        if (!is_finite($quantidade) || $quantidade == 0.0) {
            throw new InvalidArgumentException('Quantidade inválida.');
        }

        if (abs($quantidade * 1000 - round($quantidade * 1000)) > 0.000001) {
            throw new InvalidArgumentException('A quantidade não pode exceder três casas decimais.');
        }

        $armazemId = (int) ($dados['armazem_id'] ?? 0);
        $referenciaTipo = $dados['referencia_tipo'] ?? null;
        $referenciaId = $dados['referencia_id'] ?? null;
        $referenciaUuid = $dados['referencia_uuid'] ?? null;
        $autorizadorId = (int) ($dados['autorizador_id'] ?? 0);
        $pin = (string) ($dados['pin'] ?? '');

        $transacaoPropria = !$this->pdo->inTransaction();

        if ($transacaoPropria) {
            $this->pdo->beginTransaction();
        }

        try {
            if ($armazemId <= 0) {
                $armazemId = $this->obterArmazemPrincipal();
            }

            $stmt = $this->pdo->prepare(
                "SELECT id,estoque FROM produtos
                 WHERE id=? AND ativo=1 AND deleted_at IS NULL
                 LIMIT 1"
            );
            $stmt->execute([$produtoId]);

            $produto = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$produto) {
                throw new RuntimeException('Produto não encontrado ou inactivo.');
            }

            $stmt = $this->pdo->prepare(
                "SELECT id,quantidade FROM estoque_armazem
                 WHERE produto_id=? AND armazem_id=?
                 LIMIT 1"
            );
            $stmt->execute([$produtoId, $armazemId]);

            $stock = $stmt->fetch(PDO::FETCH_ASSOC);

            $saldoAnterior = $stock ? (float) $stock['quantidade'] : 0.0;
            $saldoPosterior = round($saldoAnterior + $quantidade, 3);

            $autorizacao = null;

            if ($saldoPosterior < 0) {
                $autorizacao = $dados['autorizacao_validada'] ?? null;

                if (
                    !is_array($autorizacao) ||
                    empty($autorizacao['valido']) ||
                    (int)($autorizacao['autorizador_id'] ?? 0) !== $autorizadorId ||
                    (int)($autorizacao['autorizador_id'] ?? 0) === $usuarioId
                ) {
                    throw new RuntimeException(
                        'Stock insuficiente. É obrigatória uma autorização PIN previamente validada.'
                    );
                }
            }

            $agora = date('Y-m-d H:i:s');

            if ($stock) {
                $stmt = $this->pdo->prepare(
                    "UPDATE estoque_armazem
                     SET quantidade=?,updated_at=?,sync_status=0
                     WHERE id=?"
                );

                $stmt->execute([
                    $saldoPosterior,
                    $agora,
                    (int) $stock['id']
                ]);
            } else {
                $stmt = $this->pdo->prepare(
                    "INSERT INTO estoque_armazem
                     (uuid,armazem_id,produto_id,quantidade,created_at,updated_at,sync_status)
                     VALUES (?,?,?,?,?,?,0)"
                );

                $stmt->execute([
                    $this->uuid(),
                    $armazemId,
                    $produtoId,
                    $saldoPosterior,
                    $agora,
                    $agora
                ]);
            }

            $stmt = $this->pdo->prepare(
                "SELECT COALESCE(SUM(quantidade),0)
                 FROM estoque_armazem WHERE produto_id=?"
            );
            $stmt->execute([$produtoId]);

            $saldoAgregado = round((float) $stmt->fetchColumn(), 3);

            $stmt = $this->pdo->prepare(
                "UPDATE produtos
                 SET estoque=?,updated_at=?,sync_status=0
                 WHERE id=?"
            );

            $stmt->execute([$saldoAgregado, $agora, $produtoId]);

            $movimentoUuid = $this->uuid();

            $stmt = $this->pdo->prepare(
                "INSERT INTO movimentos_estoque
                 (uuid,armazem_id,produto_id,tipo,quantidade,
                  saldo_anterior,saldo_posterior,referencia_tipo,
                  referencia_id,referencia_uuid,observacao,
                  usuario_id,autorizado_por,dispositivo_uuid,
                  created_at,sync_status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)"
            );

            $stmt->execute([
                $movimentoUuid,
                $armazemId,
                $produtoId,
                $tipo,
                $quantidade,
                $saldoAnterior,
                $saldoPosterior,
                $referenciaTipo,
                $referenciaId,
                $referenciaUuid,
                $dados['observacao'] ?? null,
                $usuarioId,
                $autorizacao ? $autorizadorId : null,
                $dados['dispositivo_uuid'] ?? null,
                $agora
            ]);

            $movimentoId = (int) $this->pdo->lastInsertId();

            $movimentoPayload = [
                'id' => $movimentoId,
                'uuid' => $movimentoUuid,
                'armazem_id' => $armazemId,
                'produto_id' => $produtoId,
                'tipo' => $tipo,
                'quantidade' => $quantidade,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => $saldoPosterior,
                'referencia_tipo' => $referenciaTipo,
                'referencia_id' => $referenciaId,
                'referencia_uuid' => $referenciaUuid,
                'usuario_id' => $usuarioId,
                'autorizado_por' => $autorizacao ? $autorizadorId : null,
                'created_at' => $agora
            ];

            $this->enfileirar(
                'movimentos_estoque',
                $movimentoId,
                $movimentoUuid,
                'INSERT',
                $movimentoPayload
            );

            $autorizacaoUuid = null;

            if ($autorizacao) {
                $autorizacaoUuid = $this->uuid();

                $stmt = $this->pdo->prepare(
                    "INSERT INTO autorizacoes_stock_negativo
                     (uuid,venda_id,venda_uuid,dispositivo_uuid,
                      armazem_id,produto_id,operador_id,autorizador_id,
                      stock_disponivel,quantidade_solicitada,
                      quantidade_em_falta,motivo,origem,estado,
                      pin_validado,created_at,sync_status)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)"
                );

                $stmt->execute([
                    $autorizacaoUuid,
                    $dados['venda_id'] ?? null,
                    $dados['venda_uuid'] ?? null,
                    $dados['dispositivo_uuid'] ?? null,
                    $armazemId,
                    $produtoId,
                    $usuarioId,
                    $autorizadorId,
                    $saldoAnterior,
                    abs($quantidade),
                    abs(min(0, $saldoPosterior)),
                    $dados['motivo_autorizacao'] ?? 'Autorização de stock negativo',
                    'offline',
                    'pendente_sync',
                    1,
                    $agora
                ]);

                $autorizacaoId = (int) $this->pdo->lastInsertId();

                $this->enfileirar(
                    'autorizacoes_stock_negativo',
                    $autorizacaoId,
                    $autorizacaoUuid,
                    'INSERT',
                    [
                        'id' => $autorizacaoId,
                        'uuid' => $autorizacaoUuid,
                        'venda_uuid' => $dados['venda_uuid'] ?? null,
                        'armazem_id' => $armazemId,
                        'produto_id' => $produtoId,
                        'operador_id' => $usuarioId,
                        'autorizador_id' => $autorizadorId,
                        'stock_disponivel' => $saldoAnterior,
                        'quantidade_solicitada' => abs($quantidade),
                        'quantidade_em_falta' => abs(min(0, $saldoPosterior)),
                        'origem' => 'offline',
                        'estado' => 'pendente_sync',
                        'pin_validado' => 1,
                        'created_at' => $agora
                    ]
                );
            }

            if ($transacaoPropria) {
                $this->pdo->commit();
            }

            return [
                'success' => true,
                'movimento_id' => $movimentoId,
                'movimento_uuid' => $movimentoUuid,
                'autorizacao_uuid' => $autorizacaoUuid,
                'produto_id' => $produtoId,
                'armazem_id' => $armazemId,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => $saldoPosterior,
                'saldo_agregado' => $saldoAgregado,
                'autorizado' => $autorizacao !== null
            ];

        } catch (Throwable $e) {
            if ($transacaoPropria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}