<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = Database::conectar();

    $input = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($input)) {
        throw new RuntimeException('Pedido inválido.');
    }

    $email = trim((string)($input['email'] ?? ''));
    $senha = (string)($input['senha'] ?? '');

    if ($email === '' || $senha === '') {
        throw new RuntimeException('Preencha email e senha.');
    }

    $stmt = $pdo->prepare("
        SELECT
            id,
            uuid,
            nome,
            email,
            senha,
            nivel,
            ativo,
            deleted_at
        FROM usuarios
        WHERE email = ?
        LIMIT 1
    ");

    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new RuntimeException('Credenciais inválidas.');
    }

    if (
        !(int)$user['ativo'] ||
        !empty($user['deleted_at'])
    ) {
        throw new RuntimeException('Conta desactivada.');
    }

    if (!password_verify($senha, (string)$user['senha'])) {
        throw new RuntimeException('Credenciais inválidas.');
    }

    $uuid = strtolower(trim((string)$user['uuid']));

    if (!preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
        $uuid
    )) {
        throw new RuntimeException('Identidade do utilizador inválida.');
    }

    echo json_encode([
        'status' => 'success',
        'usuario' => [
            'id' => (int)$user['id'],
            'uuid' => $uuid,
            'nome' => (string)$user['nome'],
            'email' => (string)$user['email'],
            'nivel' => (string)$user['nivel'],
            'ativo' => (int)$user['ativo']
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
    http_response_code(401);

    echo json_encode([
        'status' => 'error',
        'mensagem' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}