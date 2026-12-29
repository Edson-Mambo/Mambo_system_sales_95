<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../services/AutenticacaoBackofficeService.php';

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'message' => 'Método não permitido.'
        ]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        throw new InvalidArgumentException('JSON inválido.');
    }

    $email = $input['email'] ?? '';
    $senha = $input['senha'] ?? '';

    if (!is_string($email) || !is_string($senha)) {
        throw new InvalidArgumentException('Dados inválidos.');
    }

    $service = new AutenticacaoBackofficeService();

    $resultado = $service->login($email, $senha);

    echo json_encode([
        'success' => true,
        'message' => 'Autenticação efectuada.',
        'data' => $resultado
    ], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (RuntimeException $e) {

    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log('Erro admin_login: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Erro interno de autenticação.'
    ], JSON_UNESCAPED_UNICODE);
}