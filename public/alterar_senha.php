<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../helpers/voltar_menu.php';

if (empty($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

requireRole(['admin']);

$pdo = Database::conectar();

$nivelUser = $_SESSION['nivel'] ?? 'admin';
$voltar = voltarMenu($nivelUser);

if (empty($_SESSION['csrf_alterar_senha'])) {
    $_SESSION['csrf_alterar_senha'] = bin2hex(random_bytes(32));
}

$mensagem = '';
$tipoMensagem = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['csrf_alterar_senha'], $csrf)
    ) {
        http_response_code(403);
        exit('Pedido inválido. Actualize a página e tente novamente.');
    }

    $userId = (int)($_POST['user_id'] ?? 0);
    $novaSenha = (string)($_POST['nova_senha'] ?? '');

    if ($userId <= 0 || strlen($novaSenha) < 12) {
        $mensagem = 'Seleccione um utilizador e introduza uma password com pelo menos 12 caracteres.';
        $tipoMensagem = 'danger';
    } else {
        $stmt = $pdo->prepare("
            SELECT id
            FROM usuarios
            WHERE id = ?
              AND ativo = 1
              AND deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$userId]);

        if (!$stmt->fetchColumn()) {
            $mensagem = 'Utilizador não encontrado ou inactivo.';
            $tipoMensagem = 'danger';
        } else {
            try {
                $pdo->beginTransaction();

                $hash = password_hash($novaSenha, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    UPDATE usuarios
                    SET senha = ?
                    WHERE id = ?
                      AND ativo = 1
                      AND deleted_at IS NULL
                ");
                $stmt->execute([$hash, $userId]);

                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Actualização não confirmada.');
                }

                $stmt = $pdo->prepare("
                    INSERT INTO logs_password_reset
                        (admin_id, user_id, action, ip)
                    VALUES (?, ?, 'alteracao_administrativa', ?)
                ");
                $stmt->execute([
                    (int)$_SESSION['usuario_id'],
                    $userId,
                    substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 50)
                ]);

                $pdo->commit();

                $mensagem = 'Password alterada com sucesso.';
                $tipoMensagem = 'success';

                // Renovar o token CSRF depois da operação.
                $_SESSION['csrf_alterar_senha'] = bin2hex(random_bytes(32));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $mensagem = 'Não foi possível alterar a password.';
                $tipoMensagem = 'danger';
            }
        }
    }
}

$usuarios = $pdo->query("
    SELECT id, nome, email, nivel
    FROM usuarios
    WHERE ativo = 1
      AND deleted_at IS NULL
    ORDER BY nome ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alterar passwords - Mambo System Sales 95</title>
    <link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; }
        .card { border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
    </style>
</head>
<body class="container py-4">

<div class="card p-4">
    <h2>Reset de passwords (Admin)</h2>

    <?php if ($mensagem !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensagem) ?> mt-3">
            <?= htmlspecialchars($mensagem) ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="row g-3 mt-3">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_alterar_senha']) ?>">

        <div class="col-md-6">
            <label for="user_id" class="form-label">Seleccionar utilizador</label>
            <select id="user_id" name="user_id" class="form-select" required>
                <option value="">-- escolher --</option>
                <?php foreach ($usuarios as $u): ?>
                    <option value="<?= (int)$u['id'] ?>">
                        <?= htmlspecialchars($u['nome']) ?>
                        (<?= htmlspecialchars($u['nivel']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-6">
            <label for="nova_senha" class="form-label">Nova password</label>
            <input type="password" id="nova_senha" name="nova_senha"
                   class="form-control" minlength="12"
                   autocomplete="new-password" required>
            <small class="text-muted">Mínimo de 12 caracteres.</small>
        </div>

        <div class="col-12">
            <button type="submit" class="btn btn-danger w-100">
                Redefinir password
            </button>
        </div>
    </form>

    <hr>

    <h5>Utilizadores activos</h5>

    <div class="table-responsive">
        <table class="table table-bordered table-striped mt-2">
            <thead class="table-dark">
                <tr>
                    <th>ID</th>
                    <th>Nome</th>
                    <th>Email</th>
                    <th>Nível</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td><?= (int)$u['id'] ?></td>
                        <td><?= htmlspecialchars($u['nome']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><?= htmlspecialchars($u['nivel']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="text-center mt-3">
        <a href="<?= htmlspecialchars($voltar) ?>" class="btn btn-outline-secondary">
            Voltar ao Menu
        </a>
    </div>
</div>

</body>
</html>