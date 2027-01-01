<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../services/ProdutoService.php';

try {

    $termo = trim($_GET['termo'] ?? '');

    if ($termo === '') {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $produtoService = new ProdutoService();

    $produtos = $produtoService->buscar($termo);

    echo json_encode(
        $produtos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Erro ao pesquisar produtos.'
    ], JSON_UNESCAPED_UNICODE);

    error_log('Erro na pesquisa de produtos: ' . $e->getMessage());
}