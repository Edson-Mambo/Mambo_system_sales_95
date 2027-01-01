<?php

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../services/ClienteService.php';

function responderSetCliente(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        responderSetCliente([
            'success' => false,
            'message' => 'Dados inválidos.'
        ], 400);
    }

    $valor = $data['cliente_id'] ?? null;

    // ID vazio ou zero significa Cliente Geral.
    if ($valor === null || $valor === '' || (int)$valor === 0) {
        $service = new \Services\ClienteService();
        $service->limparCliente();

        responderSetCliente([
            'success' => true,
            'cliente_id' => null,
            'cliente_nome' => 'Cliente Geral'
        ]);
    }

    if (!is_numeric($valor) || (int)$valor <= 0) {
        unset($_SESSION['cliente_id'], $_SESSION['cliente_nome']);

        responderSetCliente([
            'success' => false,
            'message' => 'Cliente inválido.'
        ], 422);
    }

    $service = new \Services\ClienteService();
    $resultado = $service->selecionarCliente((int)$valor);

    if (empty($resultado['success'])) {
        $service->limparCliente();

        responderSetCliente([
            'success' => false,
            'message' => $resultado['message'] ?? 'Cliente não encontrado.'
        ], 422);
    }

    responderSetCliente([
        'success' => true,
        'cliente_id' => $resultado['cliente']['id'],
        'cliente_nome' => $resultado['cliente']['nome']
    ]);

} catch (Throwable $e) {
    unset($_SESSION['cliente_id'], $_SESSION['cliente_nome']);

    error_log('[CLIENTE] Erro ao definir cliente: ' . $e->getMessage());

    responderSetCliente([
        'success' => false,
        'message' => 'Não foi possível seleccionar o cliente.'
    ], 500);
}