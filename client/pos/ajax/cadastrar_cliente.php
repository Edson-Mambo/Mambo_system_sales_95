<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function responder(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder([
        'success' => false,
        'message' => 'Método não permitido.'
    ], 405);
}

require_once __DIR__ . '/../../services/ClienteService.php';

try {
    $nome = trim((string)($_POST['nome_cliente'] ?? ''));
    $telefone = trim((string)($_POST['telefone_cliente'] ?? ''));
    $email = trim((string)($_POST['email_cliente'] ?? ''));
    $morada = trim((string)($_POST['morada_cliente'] ?? ''));

    if ($nome === '') {
        responder([
            'success' => false,
            'message' => 'O nome do cliente é obrigatório.'
        ], 422);
    }

    if ($telefone === '') {
        responder([
            'success' => false,
            'message' => 'O telefone do cliente é obrigatório.'
        ], 422);
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        responder([
            'success' => false,
            'message' => 'O endereço de email não é válido.'
        ], 422);
    }

    $service = new \Services\ClienteService();

    $resultado = $service->cadastrar([
        'nome' => $nome,
        'contacto' => $telefone,
        'email' => $email,
        'endereco' => $morada
    ]);

    if (empty($resultado['success'])) {
        responder([
            'success' => false,
            'message' => $resultado['message'] ?? 'Não foi possível cadastrar o cliente.'
        ], 422);
    }

    $cliente = $resultado['cliente'] ?? [];

    responder([
        'success' => true,
        'message' => $resultado['message'] ?? 'Cliente cadastrado localmente.',
        'cliente' => [
            'id' => (int)($cliente['id'] ?? 0),
            'nome' => (string)($cliente['nome'] ?? ''),
            'telefone' => (string)($cliente['contacto'] ?? '')
        ],
        'sincronizacao_preparada' => (bool)($resultado['sincronizacao_preparada'] ?? false)
    ]);

} catch (\Throwable $e) {
    error_log('[POS_CADASTRAR_CLIENTE] ' . $e->getMessage());

    responder([
        'success' => false,
        'message' => 'Erro interno ao cadastrar o cliente.'
    ], 500);
}