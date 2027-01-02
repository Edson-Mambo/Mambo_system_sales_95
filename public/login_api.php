<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Database::conectar();
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'msg' => 'Erro interno.']);
    exit;
}

function responder(array $dados, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function obterAdminAutorizado(PDO $pdo): ?array
{
    $adminId = (int)($_SESSION['reset_admin'] ?? 0);
    $inicio = (int)($_SESSION['reset_auth_inicio'] ?? 0);

    if (
        empty($_SESSION['reset_auth']) ||
        $adminId <= 0 ||
        $inicio <= 0 ||
        time() - $inicio > 600
    ) {
        unset(
            $_SESSION['reset_auth'],
            $_SESSION['reset_admin'],
            $_SESSION['reset_auth_inicio']
        );
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT id, nome, email, senha, nivel
        FROM usuarios
        WHERE id = ?
          AND nivel = 'admin'
          AND ativo = 1
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$adminId]);

    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        unset(
            $_SESSION['reset_auth'],
            $_SESSION['reset_admin'],
            $_SESSION['reset_auth_inicio']
        );
        return null;
    }

    return $admin;
}

$action = $_POST['action'] ?? '';

/* LOGIN */
if ($action === 'login') {
    $email = trim((string)($_POST['usuario'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');

    $stmt = $pdo->prepare("
        SELECT *
        FROM usuarios
        WHERE email = ?
          AND ativo = 1
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($senha, $user['senha'])) {
        responder([
            'ok' => false,
            'msg' => 'Credenciais inválidas.'
        ], 401);
    }

    session_regenerate_id(true);

    $_SESSION['usuario_id'] = (int)$user['id'];
    $_SESSION['nivel'] = $user['nivel'];
    $_SESSION['nivel_acesso'] = $user['nivel'];

    responder([
        'ok' => true,
        'redirect' => match ($user['nivel']) {
            'admin' => 'index_admin.php',
            'gerente' => 'index_gerente.php',
            'supervisor' => 'index_supervisor.php',
            'caixa' => 'venda.php',
            default => 'index.php'
        }
    ]);
}

/* AUTORIZAÇÃO ADMINISTRATIVA PARA RESET */
if ($action === 'auth_admin') {
    $email = trim((string)($_POST['email'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');

    $stmt = $pdo->prepare("
        SELECT id, senha
        FROM usuarios
        WHERE email = ?
          AND nivel = 'admin'
          AND ativo = 1
          AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin || !password_verify($senha, $admin['senha'])) {
        responder(['ok' => false, 'msg' => 'Acesso negado.'], 403);
    }

    session_regenerate_id(true);

    $_SESSION['reset_admin'] = (int)$admin['id'];
    $_SESSION['reset_auth'] = true;
    $_SESSION['reset_auth_inicio'] = time();

    responder([
        'ok' => true,
        'expira_em_segundos' => 600
    ]);
}

/* LISTAR UTILIZADORES ACTIVOS */
if ($action === 'list_users') {
    if (!obterAdminAutorizado($pdo)) {
        responder(['ok' => false, 'msg' => 'Autorização expirada ou inválida.'], 403);
    }

    $stmt = $pdo->query("
        SELECT id, nome, email, nivel
        FROM usuarios
        WHERE ativo = 1
          AND deleted_at IS NULL
        ORDER BY nome ASC
    ");

    responder([
        'ok' => true,
        'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);
}

/* RESET ADMINISTRATIVO */
if ($action === 'reset_password') {
    $admin = obterAdminAutorizado($pdo);

    if (!$admin) {
        responder(['ok' => false, 'msg' => 'Autorização expirada ou inválida.'], 403);
    }

    $userId = (int)($_POST['user_id'] ?? 0);
    $adminPassword = (string)($_POST['admin_password'] ?? '');

    if (
        $userId <= 0 ||
        !password_verify($adminPassword, $admin['senha'])
    ) {
        responder(['ok' => false, 'msg' => 'Dados de autorização inválidos.'], 403);
    }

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
        responder(['ok' => false, 'msg' => 'Utilizador não encontrado ou inactivo.'], 404);
    }

    $novaSenha = bin2hex(random_bytes(8));
    $hash = password_hash($novaSenha, PASSWORD_DEFAULT);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            UPDATE usuarios
            SET senha = ?
            WHERE id = ?
              AND ativo = 1
              AND deleted_at IS NULL
        ");
        $stmt->execute([$hash, $userId]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Não foi possível actualizar a password.');
        }

        $stmt = $pdo->prepare("
            INSERT INTO logs_password_reset
                (admin_id, user_id, action, ip)
            VALUES (?, ?, 'reset_administrativo', ?)
        ");
        $stmt->execute([
            (int)$admin['id'],
            $userId,
            substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 50)
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        responder(['ok' => false, 'msg' => 'Não foi possível concluir o reset.'], 500);
    }

    responder([
        'ok' => true,
        'senha' => $novaSenha,
        'msg' => 'Password redefinida. Guarde a password apresentada.'
    ]);
}

responder(['ok' => false, 'msg' => 'Operação inválida.'], 400);