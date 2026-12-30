<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/FilaSincronizacaoService.php';

class SincronizacaoMetadadosBackofficeService
{
    private PDO $pdo;
    private FilaSincronizacaoService $fila;

    private const TIPO_FILA = 'instalacao_metadados';
    private const LOCK_NAME = 'mambo_bo_sync_metadados';
    private const VERSAO_SISTEMA = '1.0.0';

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::conectar();
        $this->fila = new FilaSincronizacaoService($this->pdo);
    }

    public function enfileirar(): array
    {
        $nomeComputador = gethostname();

        if (!is_string($nomeComputador) || trim($nomeComputador) === '') {
            $nomeComputador = php_uname('n');
        }

        $nomeComputador = trim((string) $nomeComputador);

        if ($nomeComputador === '') {
            throw new RuntimeException(
                'Nao foi possivel identificar o nome do computador.'
            );
        }

        $sistemaOperativo = trim(
            PHP_OS_FAMILY . ' ' . php_uname('r')
        );

        if ($sistemaOperativo === '') {
            throw new RuntimeException(
                'Nao foi possivel identificar o sistema operativo.'
            );
        }

        $metadados = [
            'nome_computador' => substr($nomeComputador, 0, 150),
            'sistema_operativo' => substr($sistemaOperativo, 0, 100),
            'versao_sistema' => self::VERSAO_SISTEMA
        ];

        $payload = [
            'metadados' => $metadados
        ];

        $lock = $this->pdo->prepare(
            'SELECT GET_LOCK(:nome, 5)'
        );

        $lock->execute([':nome' => self::LOCK_NAME]);

        if ((int) $lock->fetchColumn() !== 1) {
            return [
                'sucesso' => false,
                'ocupado' => true,
                'mensagem' => 'Outra sincronizacao de metadados esta em curso.'
            ];
        }

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                SELECT uuid
                FROM sync_queue
                WHERE tipo = :tipo
                  AND status = 'pending'
                ORDER BY created_at DESC, id DESC
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([':tipo' => self::TIPO_FILA]);

            $uuidPendente = $stmt->fetchColumn();

            if ($uuidPendente !== false) {
                $json = json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES |
                    JSON_THROW_ON_ERROR
                );

                $actualizar = $this->pdo->prepare("
                    UPDATE sync_queue
                    SET payload = :payload,
                        proxima_tentativa = NOW(),
                        ultimo_erro = NULL
                    WHERE uuid = :uuid
                      AND status = 'pending'
                ");

                $actualizar->execute([
                    ':payload' => $json,
                    ':uuid' => $uuidPendente
                ]);

                $this->pdo->commit();

                return [
                    'sucesso' => true,
                    'uuid' => $uuidPendente,
                    'actualizada' => true,
                    'mensagem' => 'Operacao pendente de metadados actualizada.'
                ];
            }

            $resultado = $this->fila->adicionar(
                self::TIPO_FILA,
                $payload,
                null,
                10
            );

            $this->pdo->commit();

            return [
                'sucesso' => true,
                'uuid' => $resultado['uuid'],
                'actualizada' => false,
                'mensagem' => 'Metadados registados na fila offline.'
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;

        } finally {
            $release = $this->pdo->prepare(
                'SELECT RELEASE_LOCK(:nome)'
            );

            $release->execute([':nome' => self::LOCK_NAME]);
        }
    }
}