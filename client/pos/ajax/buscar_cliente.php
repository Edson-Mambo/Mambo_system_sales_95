<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../services/ClienteService.php';

try {
    $termo = trim((string)($_GET['termo'] ?? ''));

    if (mb_strlen($termo, 'UTF-8') < 2) {
        echo json_encode(
            [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        exit;
    }

    $service = new \Services\ClienteService();
    $clientes = $service->buscar($termo);

    echo json_encode(
        $clientes,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_THROW_ON_ERROR
    );

} catch (\Throwable $e) {
    error_log('[POS_BUSCAR_CLIENTE] ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Não foi possível pesquisar os clientes.'
    ], JSON_UNESCAPED_UNICODE);
}