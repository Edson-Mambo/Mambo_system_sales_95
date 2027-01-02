<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';

$pdo = Database::conectar();

header('Content-Type: text/html; charset=utf-8');

if (empty($_SESSION['csrf_password_reset'])) {
    $_SESSION['csrf_password_reset'] = bin2hex(random_bytes(32));
}

$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$mensagem = '';
$sucesso = false;

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    $mensagem = 'Link de recuperação inválido ou incompleto.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!is_string($csrf) ||
        !hash_equals($_SESSION['csrf_password_reset'], $csrf)) {
        http_response_code(403);
        exit('Pedido inválido. Actualize a página e tente novamente.');
    }

    $senha = (string)($_POST['nova_senha'] ?? '');
    $confirmacao = (string)($_POST['confirmar_senha'] ?? '');

    if (strlen($senha) < 12) {
        $mensagem = 'A password deve ter pelo menos 12 caracteres.';
    } elseif ($senha !== $confirmacao) {
        $mensagem = 'As passwords não coincidem.';
    } else {
        try {
            $pdo->beginTransaction();

            $tokenHash = hash('sha256', $token);

            $stmt = $pdo->prepare("
                SELECT pr.id, pr.user_id
                FROM password_resets pr
                INNER JOIN usuarios u ON u.id = pr.user_id
                WHERE pr.token = ?
                  AND pr.used = 0
                  AND pr.expires_at > NOW()
                  AND u.ativo = 1
                  AND u.deleted_at IS NULL
                LIMIT 1
                FOR UPDATE
            ");
            $stmt->execute([$tokenHash]);
            $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pedido) {
                $pdo->rollBack();
                $mensagem = 'Este link expirou, já foi utilizado ou não é válido.';
            } else {
                $hash = password_hash($senha, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    UPDATE usuarios
                    SET senha = ?
                    WHERE id = ?
                      AND ativo = 1
                      AND deleted_at IS NULL
                ");
                $stmt->execute([$hash, $pedido['user_id']]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Não foi possível actualizar a password.');
                }

                $stmt = $pdo->prepare("
                    UPDATE password_resets
                    SET used = 1
                    WHERE id = ? AND used = 0
                ");
                $stmt->execute([$pedido['id']]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Não foi possível consumir o token.');
                }

                // Invalidar outros links ainda pendentes da mesma conta.
                $stmt = $pdo->prepare("
                    UPDATE password_resets
                    SET used = 1
                    WHERE user_id = ? AND used = 0
                ");
                $stmt->execute([$pedido['user_id']]);

                $pdo->commit();

                $sucesso = true;
                $mensagem = 'Password alterada com sucesso. Já pode iniciar sessão.';
                $token = '';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            http_response_code(500);
            $mensagem = 'Não foi possível concluir a recuperação. Tente novamente.';
        }
    }
} elseif ($token !== '') {
    $stmt = $pdo->prepare("
        SELECT id
        FROM password_resets
        WHERE token = ?
          AND used = 0
          AND expires_at > NOW()
        LIMIT 1
    ");
    $stmt->execute([hash('sha256', $token)]);

    if (!$stmt->fetchColumn()) {
        http_response_code(400);
        $mensagem = 'Este link expirou, já foi utilizado ou não é válido.';
        $token = '';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Definir nova password</title>
</head>
<body>
    <h2>Definir nova password</h2>

    <p><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></p>

    <?php if (!$sucesso && $token !== ''): ?>
        <form method="POST">
            <input type="hidden" name="token"
                   value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_password_reset'], ENT_QUOTES, 'UTF-8') ?>">

            <label for="nova_senha">Nova password</label>
            <input type="password" id="nova_senha" name="nova_senha"
                   minlength="12" autocomplete="new-password" required>

            <label for="confirmar_senha">Confirmar password</label>
            <input type="password" id="confirmar_senha" name="confirmar_senha"
                   minlength="12" autocomplete="new-password" required>

            <button type="submit">Actualizar password</button>
        </form>
    <?php endif; ?>

    <p><a href="login.php">Voltar ao login</a></p>
</body>
</html>