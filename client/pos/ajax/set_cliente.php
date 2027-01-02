<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/ClienteService.php';

function responderSetCliente(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

try {
    $data = json_decode(
        file_get_contents('php://input'),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (!is_array($data)) {
        responderSetCliente([
            'success' => false,
            'message' => 'Dados inválidos.'
        ], 400);
    }

    $valor = $data['cliente_id'] ?? null;

    $service = new \Services\ClienteService();

    // Limpar selecção: Cliente Geral.
    if ($valor === null || $valor === '') {
        $service->limparCliente();

        responderSetCliente([
            'success' => true,
            'cliente_id' => null,
            'cliente_nome' => 'Cliente Geral',
            'uuid' => null
        ]);
    }

    // O ID recebido pela pesquisa pertence à base SQLite local.
    $clienteId = filter_var(
        $valor,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($clienteId === false) {
        responderSetCliente([
            'success' => false,
            'message' => 'Identificador de cliente inválido.'
        ], 422);
    }

    // Validar directamente na base local.
    $clienteLocal = $service->buscarPorId((int)$clienteId);

    if (!$clienteLocal) {
        responderSetCliente([
            'success' => false,
            'message' => 'Cliente não encontrado na base local.'
        ], 404);
    }

    // Seleccionar usando o ID local.
    $resultado = $service->selecionarCliente((int)$clienteId);

    if (empty($resultado['success'])) {
        responderSetCliente([
            'success' => false,
            'message' => $resultado['message'] ?? 'Não foi possível seleccionar o cliente.'
        ], 422);
    }

    $cliente = $resultado['cliente'];

    responderSetCliente([
        'success' => true,
        'cliente_id' => (int)$cliente['id'],
        'cliente_nome' => $cliente['nome'],
        'uuid' => $cliente['uuid'] ?? null
    ]);

} catch (\JsonException $e) {
    responderSetCliente([
        'success' => false,
        'message' => 'O conteúdo enviado não é um JSON válido.'
    ], 400);

} catch (\Throwable $e) {
    error_log('[CLIENTE_SELECCAO] ' . $e->getMessage());

    responderSetCliente([
        'success' => false,
        'message' => 'Ocorreu um erro ao seleccionar o cliente.'
    ], 500);
}