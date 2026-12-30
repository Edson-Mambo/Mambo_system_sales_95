<?php
declare(strict_types=1);

/**
 * Gestão da fila de sincronização offline do Back Office.
 *
 * Gere persistência, reserva, conclusão e reagendamento.
 * Cada reserva possui um lease_token exclusivo.
 */
class FilaSincronizacaoService
{
    private PDO $pdo;
    private string $lockName = 'mambo_bo_fila_sincronizacao';

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Adiciona uma operação à fila.
     */
    public function adicionar(
        string $tipo,
        array $payload,
        ?string $uuid = null,
        int $maxTentativas = 10
    ): array {
        $tipo = trim($tipo);

        if ($tipo === '' || strlen($tipo) > 50) {
            throw new InvalidArgumentException(
                'Tipo de sincronização inválido.'
            );
        }

        if ($maxTentativas < 1 || $maxTentativas > 100) {
            throw new InvalidArgumentException(
                'Limite de tentativas inválido.'
            );
        }

        $uuid = $uuid ?? $this->gerarUuid();

        if (!$this->uuidValido($uuid)) {
            throw new InvalidArgumentException(
                'UUID da operação inválido.'
            );
        }

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        $stmt = $this->pdo->prepare("
            INSERT INTO sync_queue (
                uuid,
                tipo,
                payload,
                status,
                tentativas,
                max_tentativas,
                proxima_tentativa,
                created_at
            ) VALUES (
                :uuid,
                :tipo,
                :payload,
                'pending',
                0,
                :max_tentativas,
                NOW(),
                NOW()
            )
            ON DUPLICATE KEY UPDATE
                uuid = VALUES(uuid)
        ");

        $stmt->execute([
            ':uuid' => $uuid,
            ':tipo' => $tipo,
            ':payload' => $json,
            ':max_tentativas' => $maxTentativas
        ]);

        return [
            'sucesso' => true,
            'uuid' => $uuid,
            'mensagem' => 'Operação registada na fila.'
        ];
    }

    /**
     * Reserva um lote de operações.
     *
     * Cada operação recebe um token exclusivo.
     */
    public function reservarLote(
        int $limite = 10,
        int $leaseMinutos = 5
    ): array {
        $limite = max(1, min(50, $limite));
        $leaseMinutos = max(1, min(30, $leaseMinutos));

        $lock = $this->pdo->prepare(
            "SELECT GET_LOCK(:nome, 0)"
        );

        $lock->execute([
            ':nome' => $this->lockName
        ]);

        if ((int)$lock->fetchColumn() !== 1) {
            return [
                'sucesso' => false,
                'ocupado' => true,
                'total' => 0,
                'operacoes' => []
            ];
        }

        try {
            $this->pdo->beginTransaction();

            // Encerrar operações cujo limite de tentativas terminou.
            $this->pdo->exec("
                UPDATE sync_queue
                SET status = 'failed',
                    ultimo_erro = COALESCE(
                        ultimo_erro,
                        'Limite de tentativas atingido.'
                    ),
                    lease_ate = NULL,
                    lease_token = NULL
                WHERE tentativas >= max_tentativas
                  AND (
                    status = 'pending'
                    OR (
                        status = 'processing'
                        AND lease_ate < NOW()
                    )
                  )
            ");

            $stmt = $this->pdo->query("
                SELECT
                    id,
                    uuid,
                    tipo,
                    payload,
                    tentativas,
                    max_tentativas
                FROM sync_queue
                WHERE tentativas < max_tentativas
                  AND (
                    (
                        status = 'pending'
                        AND (
                            proxima_tentativa IS NULL
                            OR proxima_tentativa <= NOW()
                        )
                    )
                    OR (
                        status = 'processing'
                        AND lease_ate IS NOT NULL
                        AND lease_ate < NOW()
                    )
                  )
                ORDER BY created_at ASC, id ASC
                LIMIT {$limite}
                FOR UPDATE
            ");

            $operacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $actualizar = $this->pdo->prepare("
                UPDATE sync_queue
                SET status = 'processing',
                    tentativas = tentativas + 1,
                    lease_ate = DATE_ADD(
                        NOW(),
                        INTERVAL :lease MINUTE
                    ),
                    lease_token = :lease_token,
                    ultimo_erro = NULL
                WHERE id = :id
                  AND (
                    status = 'pending'
                    OR (
                        status = 'processing'
                        AND lease_ate < NOW()
                    )
                  )
            ");

            foreach ($operacoes as &$operacao) {
                $token = $this->gerarUuid();

                $actualizar->execute([
                    ':lease' => $leaseMinutos,
                    ':lease_token' => $token,
                    ':id' => $operacao['id']
                ]);

                if ($actualizar->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Não foi possível reservar a operação.'
                    );
                }

                $operacao['tentativas'] =
                    (int)$operacao['tentativas'] + 1;

                $operacao['lease_token'] = $token;

                $operacao['payload'] = json_decode(
                    (string)$operacao['payload'],
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            }

            unset($operacao);

            $this->pdo->commit();

            return [
                'sucesso' => true,
                'ocupado' => false,
                'total' => count($operacoes),
                'operacoes' => $operacoes
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;

        } finally {
            $release = $this->pdo->prepare(
                "SELECT RELEASE_LOCK(:nome)"
            );

            $release->execute([
                ':nome' => $this->lockName
            ]);
        }
    }

    /**
     * Renova o prazo de uma reserva.
     *
     * Só o proprietário actual pode renovar.
     */
    public function renovarLease(
        string $uuid,
        string $leaseToken,
        int $leaseMinutos = 5
    ): bool {
        $leaseMinutos = max(1, min(30, $leaseMinutos));

        if (!$this->uuidValido($uuid) ||
            !$this->uuidValido($leaseToken)) {
            return false;
        }

        $stmt = $this->pdo->prepare("
            UPDATE sync_queue
            SET lease_ate = DATE_ADD(
                NOW(),
                INTERVAL :lease MINUTE
            )
            WHERE uuid = :uuid
              AND lease_token = :lease_token
              AND status = 'processing'
              AND lease_ate >= NOW()
        ");

        $stmt->execute([
            ':lease' => $leaseMinutos,
            ':uuid' => $uuid,
            ':lease_token' => $leaseToken
        ]);

        if ($stmt->rowCount() === 1) {
            return true;
        }

        /*
         * MySQL pode devolver rowCount() = 0 quando o UPDATE
         * encontra a linha, mas o lease já tem exactamente
         * o mesmo valor (execução no mesmo segundo).
         * Confirmar a propriedade da reserva antes de declarar
         * que o lease foi perdido.
         */
        $verificar = $this->pdo->prepare("
            SELECT 1
            FROM sync_queue
            WHERE uuid = :uuid
              AND lease_token = :lease_token
              AND status = 'processing'
              AND lease_ate >= NOW()
            LIMIT 1
        ");

        $verificar->execute([
            ':uuid' => $uuid,
            ':lease_token' => $leaseToken
        ]);

        return $verificar->fetchColumn() !== false;
    }

    /**
     * Conclui uma operação.
     *
     * Exige o token da reserva actual.
     */
    public function concluir(
        string $uuid,
        string $leaseToken
    ): bool {
        if (!$this->uuidValido($uuid) ||
            !$this->uuidValido($leaseToken)) {
            return false;
        }

        $stmt = $this->pdo->prepare("
            UPDATE sync_queue
            SET status = 'completed',
                processado_em = NOW(),
                lease_ate = NULL,
                lease_token = NULL,
                ultimo_erro = NULL
            WHERE uuid = :uuid
              AND lease_token = :lease_token
              AND status = 'processing'
              AND lease_ate >= NOW()
        ");

        $stmt->execute([
            ':uuid' => $uuid,
            ':lease_token' => $leaseToken
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Reagenda uma operação após falha.
     *
     * Um processo antigo não pode alterar uma reserva
     * que já pertence a outro worker.
     */
    public function reagendarFalha(
        string $uuid,
        string $leaseToken,
        string $erro
    ): array {
        if (!$this->uuidValido($uuid) ||
            !$this->uuidValido($leaseToken)) {
            return [
                'sucesso' => false,
                'estado' => 'lease_invalido',
                'mensagem' => 'Identificação da reserva inválida.'
            ];
        }

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    tentativas,
                    max_tentativas,
                    status,
                    lease_token,
                    lease_ate
                FROM sync_queue
                WHERE uuid = :uuid
                FOR UPDATE
            ");

            $stmt->execute([
                ':uuid' => $uuid
            ]);

            $operacao = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$operacao) {
                throw new RuntimeException(
                    'Operação não encontrada na fila.'
                );
            }

            if (
                $operacao['status'] !== 'processing' ||
                !hash_equals(
                    (string)$operacao['lease_token'],
                    $leaseToken
                ) ||
                $operacao['lease_ate'] === null ||
                strtotime((string)$operacao['lease_ate']) < time()
            ) {
                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'estado' => 'lease_perdido',
                    'mensagem' =>
                        'A reserva já não pertence a este processo.'
                ];
            }

            $tentativas = (int)$operacao['tentativas'];
            $maximo = (int)$operacao['max_tentativas'];

            $erro = mb_substr($erro, 0, 60000);

            if ($tentativas >= $maximo) {
                $update = $this->pdo->prepare("
                    UPDATE sync_queue
                    SET status = 'failed',
                        ultimo_erro = :erro,
                        lease_ate = NULL,
                        lease_token = NULL
                    WHERE uuid = :uuid
                      AND lease_token = :lease_token
                      AND status = 'processing'
                ");

                $update->execute([
                    ':erro' => $erro,
                    ':uuid' => $uuid,
                    ':lease_token' => $leaseToken
                ]);

                $estado = 'failed';
                $espera = null;

            } else {
                $espera = min(
                    3600,
                    30 * (2 ** max(0, $tentativas - 1))
                );

                $update = $this->pdo->prepare("
                    UPDATE sync_queue
                    SET status = 'pending',
                        ultimo_erro = :erro,
                        proxima_tentativa = DATE_ADD(
                            NOW(),
                            INTERVAL :espera SECOND
                        ),
                        lease_ate = NULL,
                        lease_token = NULL
                    WHERE uuid = :uuid
                      AND lease_token = :lease_token
                      AND status = 'processing'
                ");

                $update->execute([
                    ':erro' => $erro,
                    ':espera' => $espera,
                    ':uuid' => $uuid,
                    ':lease_token' => $leaseToken
                ]);

                $estado = 'pending';
            }

            if ($update->rowCount() !== 1) {
                throw new RuntimeException(
                    'Não foi possível actualizar a operação.'
                );
            }

            $this->pdo->commit();

            return [
                'sucesso' => true,
                'estado' => $estado,
                'espera_segundos' => $espera,
                'tentativas' => $tentativas,
                'max_tentativas' => $maximo
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    private function uuidValido(string $uuid): bool
    {
        return (bool)preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        );
    }

    private function gerarUuid(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr(
            (ord($bytes[6]) & 0x0f) | 0x40
        );

        $bytes[8] = chr(
            (ord($bytes[8]) & 0x3f) | 0x80
        );

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
