<?php

require_once __DIR__ . '/../../config/database.php';

class AutenticacaoBackofficeService
{
    private PDO $pdo;

    private const VALIDADE_HORAS = 8;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::conectar();
    }

    /**
     * Autenticar administrador e emitir token.
     */
    public function login(string $email, string $senha): array
    {
        $email = trim($email);

        if ($email === '' || $senha === '') {
            throw new InvalidArgumentException(
                'Email e senha são obrigatórios.'
            );
        }

        $stmt = $this->pdo->prepare("
            SELECT id, nome, email, senha, nivel
            FROM usuarios
            WHERE email = :email
            LIMIT 1
        ");

        $stmt->execute([':email' => $email]);

        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$usuario ||
            $usuario['nivel'] !== 'admin' ||
            !password_verify($senha, $usuario['senha'])
        ) {
            throw new RuntimeException(
                'Credenciais inválidas ou acesso não autorizado.'
            );
        }

        // Token aleatório de 256 bits.
        $token = bin2hex(random_bytes(32));

        // Apenas o hash é guardado na base de dados.
        $tokenHash = hash('sha256', $token);

        $stmt = $this->pdo->prepare("
            INSERT INTO tokens_backoffice (
                usuario_id,
                token_hash,
                expira_em
            ) VALUES (
                :usuario_id,
                :token_hash,
                DATE_ADD(NOW(), INTERVAL " . self::VALIDADE_HORAS . " HOUR)
            )
        ");

        $stmt->execute([
            ':usuario_id' => $usuario['id'],
            ':token_hash' => $tokenHash
        ]);

        return [
            'token' => $token,
            'tipo' => 'Bearer',
            'validade_horas' => self::VALIDADE_HORAS,
            'usuario' => [
                'id' => (int) $usuario['id'],
                'nome' => $usuario['nome'],
                'email' => $usuario['email'],
                'nivel' => $usuario['nivel']
            ]
        ];
    }

    /**
     * Validar token e actualizar última utilização.
     */
    public function validarToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return null;
        }

        $tokenHash = hash('sha256', $token);

        $stmt = $this->pdo->prepare("
            SELECT
                t.id AS token_id,
                u.id AS usuario_id,
                u.nome,
                u.email,
                u.nivel
            FROM tokens_backoffice t
            INNER JOIN usuarios u
                ON u.id = t.usuario_id
            WHERE t.token_hash = :token_hash
              AND t.revogado_em IS NULL
              AND t.expira_em > NOW()
              AND u.nivel = 'admin'
            LIMIT 1
        ");

        $stmt->execute([':token_hash' => $tokenHash]);

        $dados = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dados) {
            return null;
        }

        $actualizar = $this->pdo->prepare("
            UPDATE tokens_backoffice
            SET ultimo_uso_em = NOW()
            WHERE id = :id
        ");

        $actualizar->execute([
            ':id' => $dados['token_id']
        ]);

        return [
            'id' => (int) $dados['usuario_id'],
            'nome' => $dados['nome'],
            'email' => $dados['email'],
            'nivel' => $dados['nivel']
        ];
    }

    /**
     * Revogar um token.
     */
    public function revogarToken(string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return false;
        }

        $tokenHash = hash('sha256', $token);

        $stmt = $this->pdo->prepare("
            UPDATE tokens_backoffice
            SET revogado_em = NOW()
            WHERE token_hash = :token_hash
              AND revogado_em IS NULL
        ");

        $stmt->execute([
            ':token_hash' => $tokenHash
        ]);

        return $stmt->rowCount() > 0;
    }
}