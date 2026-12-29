<?php

require_once __DIR__ . '/../../config/database.php';

class DispositivoService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::conectar();
    }

    public function registar(
        string $uuid,
        string $nomeDispositivo,
        string $codigoDispositivo,
        string $chaveApi
    ): array {

        $uuid = trim($uuid);
        $nomeDispositivo = trim($nomeDispositivo);
        $codigoDispositivo = trim($codigoDispositivo);

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            throw new InvalidArgumentException('UUID inválido.');
        }

        if ($nomeDispositivo === '' || $codigoDispositivo === '') {
            throw new InvalidArgumentException('Nome e código são obrigatórios.');
        }

        if (strlen($chaveApi) < 32) {
            throw new InvalidArgumentException('Chave API demasiado curta.');
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO dispositivos_pos
            (uuid, nome_dispositivo, codigo_dispositivo, chave_api_hash, estado)
            VALUES (:uuid, :nome, :codigo, :hash, 'pendente')
        ");

        $stmt->execute([
            ':uuid' => $uuid,
            ':nome' => $nomeDispositivo,
            ':codigo' => $codigoDispositivo,
            ':hash' => hash('sha256', $chaveApi)
        ]);

        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'uuid' => $uuid,
            'estado' => 'pendente'
        ];
    }

    public function autenticar(string $uuid, string $chaveApi): bool
    {
        if ($uuid === '' || $chaveApi === '') {
            return false;
        }

        $stmt = $this->pdo->prepare("
            SELECT id, chave_api_hash, estado
            FROM dispositivos_pos
            WHERE uuid = :uuid
            LIMIT 1
        ");

        $stmt->execute([':uuid' => $uuid]);
        $dispositivo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dispositivo || $dispositivo['estado'] !== 'activo') {
            return false;
        }

        if (!hash_equals(
            $dispositivo['chave_api_hash'],
            hash('sha256', $chaveApi)
        )) {
            return false;
        }

        $actualizar = $this->pdo->prepare("
            UPDATE dispositivos_pos
            SET ultima_conexao = NOW()
            WHERE id = :id
        ");

        $actualizar->execute([':id' => $dispositivo['id']]);

        return true;
    }

    public function alterarEstado(int $id, string $estado): bool
    {
        $permitidos = ['pendente', 'activo', 'bloqueado', 'revogado'];

        if (!in_array($estado, $permitidos, true)) {
            throw new InvalidArgumentException('Estado inválido.');
        }

        $stmt = $this->pdo->prepare("
            UPDATE dispositivos_pos
            SET estado = :estado
            WHERE id = :id
        ");

        $stmt->execute([
            ':estado' => $estado,
            ':id' => $id
        ]);

        return $stmt->rowCount() > 0;
    }

    public function listar(): array
    {
        $stmt = $this->pdo->query("
            SELECT id, uuid, nome_dispositivo, codigo_dispositivo,
                   estado, ultima_conexao, criado_em, actualizado_em
            FROM dispositivos_pos
            ORDER BY criado_em DESC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
