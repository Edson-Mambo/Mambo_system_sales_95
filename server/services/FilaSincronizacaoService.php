<?php
declare(strict_types=1);

/**
 * Gestão da fila de sincronização offline do Back Office.
 *
 * Não executa chamadas à Central. Gere apenas a persistência,
 * reserva, conclusão e reagendamento das operações.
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
     * O UUID pode ser fornecido pelo chamador para garantir idempotência.
     */
    public function adicionar(
        string $tipo,
        array $payload,
        ?string $uuid = null,
        int $maxTentativas = 10
    ): array {
        $tipo = trim($tipo);

        if ($tipo === '' || strlen($tipo) > 50) {
            throw new InvalidArgumentException('Tipo de sincronização inválido.');
        }

        if ($maxTentativas < 1 || $maxTentativas > 100) {
            throw new InvalidArgumentException('Limite de tentativas inválido.');
        }

        $uuid = $uuid ?? $this->gerarUuid();

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            throw new InvalidArgumentException('UUID da operação inválido.');
        }

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $stmt = $this->pdo->prepare("
            INSERT INTO sync_queue
                (uuid, tipo, payload, status, tentativas, max_tentativas,
                 proxima_tentativa, created_at)
            VALUES
                (:uuid, :tipo, :payload, 'pending', 0, :max_tentativas,
                 NOW(), NOW())
            ON DUPLICATE KEY UPDATE uuid = VALUES(uuid)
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
     * Reserva um lote para processamento.
     * Operações com reserva expirada podem ser recuperadas.
     */
    public function reservarLote(int $limite = 10, int $leaseMinutos = 5): array
    {
        $limite = max(1, min(50, $limite));
        $leaseMinutos = max(1, min(30, $leaseMinutos));

        $lock = $this->pdo->prepare("SELECT GET_LOCK(:nome, 0)");
        $lock->execute([':nome' => $this->lockName]);

        if ((int)$lock->fetchColumn() !== 1) {
            return [
                'sucesso' => false,
                'ocupado' => true,
                'operacoes' => []
            ];
        }

        try {
            $this->pdo->beginTransaction();

            $this->pdo->exec("
                UPDATE sync_queue
                SET status = 'failed',
                    ultimo_erro = COALESCE(
                        ultimo_erro,
                        'Limite de tentativas atingido.'
                    ),
                    lease_ate = NULL
                WHERE tentativas >= max_tentativas
                  AND (
                    status = 'pending'
                    OR (status = 'processing' AND lease_ate < NOW())
                  )
            ");

            $stmt = $this->pdo->query("
                SELECT id, uuid, tipo, payload, tentativas, max_tentativas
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
                LIMIT $limite
                FOR UPDATE
            ");

            $operacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $actualizar = $this->pdo->prepare("
                UPDATE sync_queue
                SET status = 'processing',
                    tentativas = tentativas + 1,
                    lease_ate = DATE_ADD(NOW(), INTERVAL :lease MINUTE),
                    ultimo_erro = NULL
                WHERE id = :id
            ");

            foreach ($operacoes as &$operacao) {
                $actualizar->execute([
                    ':lease' => $leaseMinutos,
                    ':id' => $operacao['id']
                ]);

                $operacao['tentativas'] = (int)$operacao['tentativas'] + 1;

                if (isset($operacao['payload'])) {
                    $operacao['payload'] = json_decode(
                        $operacao['payload'],
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );
                }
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
            $release = $this->pdo->prepare("SELECT RELEASE_LOCK(:nome)");
            $release->execute([':nome' => $this->lockName]);
        }
    }

    /**
     * Marca uma operação como concluída.
     */
    public function concluir(string $uuid): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE sync_queue
            SET status = 'completed',
                processado_em = NOW(),
                lease_ate = NULL,
                ultimo_erro = NULL
            WHERE uuid = :uuid
              AND status = 'processing'
        ");

        $stmt->execute([':uuid' => $uuid]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Regista uma falha e agenda nova tentativa com espera progressiva.
     */
    public function reagendarFalha(string $uuid, string $erro): array
    {
        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare("
                SELECT tentativas, max_tentativas, status
                FROM sync_queue
                WHERE uuid = :uuid
                FOR UPDATE
            ");
            $stmt->execute([':uuid' => $uuid]);
            $operacao = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$operacao) {
                throw new RuntimeException('Operação não encontrada na fila.');
            }

            if ($operacao['status'] === 'completed' ||
                $operacao['status'] === 'failed') {
                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'estado' => $operacao['status'],
                    'mensagem' => 'A operação já se encontra num estado final.'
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
                        lease_ate = NULL
                    WHERE uuid = :uuid
                ");

                $update->execute([
                    ':erro' => $erro,
                    ':uuid' => $uuid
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
                        proxima_tentativa = DATE_ADD(NOW(), INTERVAL :espera SECOND),
                        lease_ate = NULL
                    WHERE uuid = :uuid
                ");

                $update->execute([
                    ':erro' => $erro,
                    ':espera' => $espera,
                    ':uuid' => $uuid
                ]);

                $estado = 'pending';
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

    private function gerarUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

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