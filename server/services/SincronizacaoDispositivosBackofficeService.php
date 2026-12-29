<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/CentralLicencaService.php';
require_once __DIR__ . '/FilaSincronizacaoService.php';

class SincronizacaoDispositivosBackofficeService
{
    private PDO $pdo;
    private CentralLicencaService $central;
    private FilaSincronizacaoService $fila;

    private const CAMINHO_CREDENCIAIS =
        'C:/Mambo_Seguranca/central_credentials.php';

    private const TIPO_FILA = 'dispositivos_snapshot';
    private const LOCK_NAME = 'mambo_bo_sync_dispositivos';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->central = $central ?? new CentralLicencaService();
        $this->fila = new FilaSincronizacaoService($this->pdo);
    }

    private function carregarCredenciais(): array
    {
        if (!is_file(self::CAMINHO_CREDENCIAIS)) {
            throw new RuntimeException(
                'Ficheiro de credenciais da Central não encontrado.'
            );
        }

        $credenciais = require self::CAMINHO_CREDENCIAIS;

        if (
            !is_array($credenciais) ||
            empty($credenciais['codigo_instalacao']) ||
            empty($credenciais['chave_api'])
        ) {
            throw new RuntimeException(
                'Credenciais da Central incompletas.'
            );
        }

        $codigo = trim((string) $credenciais['codigo_instalacao']);
        $chave = trim((string) $credenciais['chave_api']);

        if ($codigo === '' || strlen($chave) < 32 || strlen($chave) > 128) {
            throw new RuntimeException('Credenciais da Central inválidas.');
        }

        return [
            'codigo_instalacao' => $codigo,
            'chave_api' => $chave
        ];
    }

    private function obterDispositivos(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                uuid,
                nome_dispositivo,
                codigo_dispositivo,
                estado,
                ultima_conexao
            FROM dispositivos_pos
            ORDER BY id ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Regista uma fotografia do estado dos dispositivos.
     * Se já existir uma fotografia pendente, reutiliza-a.
     */
    public function sincronizar(): array
    {
        try {
            $dispositivos = $this->obterDispositivos();

            $stmt = $this->pdo->prepare("
                SELECT uuid
                FROM sync_queue
                WHERE tipo = :tipo
                  AND status IN ('pending', 'processing')
                ORDER BY id DESC
                LIMIT 1
            ");

            $stmt->execute([':tipo' => self::TIPO_FILA]);
            $uuidExistente = $stmt->fetchColumn();

            if ($uuidExistente) {
                $uuid = (string) $uuidExistente;
                $enfileirada = false;
            } else {
                $resultadoFila = $this->fila->adicionar(
                    self::TIPO_FILA,
                    ['dispositivos' => $dispositivos],
                    null,
                    10
                );

                $uuid = $resultadoFila['uuid'];
                $enfileirada = true;
            }

            $resultado = $this->processarOperacao($uuid);

            return [
                'sucesso' => $resultado['sucesso'],
                'mensagem' => $resultado['mensagem'],
                'total_dispositivos' => count($dispositivos),
                'instalacao_id' => (int) ($resultado['instalacao_id'] ?? 0),
                'fila_uuid' => $uuid,
                'enfileirada' => $enfileirada,
                'fila_pendente' => !$resultado['sucesso'],
                'erro' => $resultado['erro'] ?? null
            ];

        } catch (Throwable $e) {
            return [
                'sucesso' => false,
                'mensagem' => 'Não foi possível preparar a sincronização.',
                'total_dispositivos' => 0,
                'instalacao_id' => 0,
                'fila_pendente' => false,
                'erro' => $e->getMessage()
            ];
        }
    }

    /**
     * Processa uma operação específica da fila.
     */
    private function processarOperacao(string $uuid): array
    {
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:nome, 0)');
        $lock->execute([':nome' => self::LOCK_NAME]);

        if ((int) $lock->fetchColumn() !== 1) {
            return [
                'sucesso' => false,
                'mensagem' => 'A sincronização de dispositivos já está em execução.'
            ];
        }

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                SELECT id, uuid, payload, tentativas, max_tentativas, status
                FROM sync_queue
                WHERE uuid = :uuid
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([':uuid' => $uuid]);
            $operacao = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$operacao) {
                throw new RuntimeException('Operação não encontrada na fila.');
            }

            if ($operacao['status'] === 'completed') {
                $this->pdo->commit();

                return [
                    'sucesso' => true,
                    'mensagem' => 'Esta sincronização já foi concluída.'
                ];
            }

            if ($operacao['status'] === 'failed') {
                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'mensagem' => 'A operação atingiu o limite de tentativas.'
                ];
            }

            if (
                $operacao['status'] === 'processing' &&
                !empty($operacao['lease_ate']) &&
                strtotime($operacao['lease_ate']) > time()
            ) {
                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'mensagem' => 'A operação está reservada por outro processamento.'
                ];
            }

            if ((int) $operacao['tentativas'] >= (int) $operacao['max_tentativas']) {
                $this->pdo->prepare("
                    UPDATE sync_queue
                    SET status = 'failed',
                        ultimo_erro = 'Limite de tentativas atingido.',
                        lease_ate = NULL
                    WHERE id = :id
                ")->execute([':id' => $operacao['id']]);

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'mensagem' => 'A operação atingiu o limite de tentativas.'
                ];
            }

            $this->pdo->prepare("
                UPDATE sync_queue
                SET status = 'processing',
                    tentativas = tentativas + 1,
                    lease_ate = DATE_ADD(NOW(), INTERVAL 5 MINUTE)
                WHERE id = :id
            ")->execute([':id' => $operacao['id']]);

            $payload = json_decode(
                $operacao['payload'],
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->pdo->commit();

            try {
                $credenciais = $this->carregarCredenciais();

                $dispositivos = $payload['dispositivos'] ?? null;

                if (!is_array($dispositivos)) {
                    throw new RuntimeException('Dados de dispositivos inválidos na fila.');
                }

                $resposta = $this->central->sincronizarDispositivos(
                    $credenciais['codigo_instalacao'],
                    $credenciais['chave_api'],
                    $dispositivos
                );

                $concluir = $this->pdo->prepare("
                    UPDATE sync_queue
                    SET status = 'completed',
                        processado_em = NOW(),
                        lease_ate = NULL,
                        ultimo_erro = NULL
                    WHERE uuid = :uuid
                      AND status = 'processing'
                ");

                $concluir->execute([':uuid' => $uuid]);

                return [
                    'sucesso' => true,
                    'mensagem' => 'Sincronização dos dispositivos concluída.',
                    'instalacao_id' => (int) ($resposta['instalacao_id'] ?? 0)
                ];

            } catch (Throwable $e) {
                $falha = $this->fila->reagendarFalha(
                    $uuid,
                    $e->getMessage()
                );

                return [
                    'sucesso' => false,
                    'mensagem' => 'Sincronização indisponível. Operação guardada para nova tentativa.',
                    'erro' => $e->getMessage(),
                    'estado_fila' => $falha['estado'] ?? 'pending'
                ];
            }

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;

        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:nome)');
            $release->execute([':nome' => self::LOCK_NAME]);
        }
    }
}