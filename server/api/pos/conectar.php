<?php

declare(strict_types=1);

require_once __DIR__ . '/../../services/DispositivoService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function responder(int $http, array $dados): void
{
    http_response_code($http);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, [
        'sucesso' => false,
        'mensagem' => 'Metodo nao permitido.'
    ]);
}

$conteudo = file_get_contents('php://input');

if ($conteudo === false || strlen($conteudo) > 4096) {
    responder(400, [
        'sucesso' => false,
        'mensagem' => 'Pedido invalido.'
    ]);
}

$entrada = json_decode($conteudo, true);

if (!is_array($entrada)) {
    responder(400, [
        'sucesso' => false,
        'mensagem' => 'JSON invalido.'
    ]);
}

$uuid = trim((string)($entrada['uuid'] ?? ''));
$chaveApi = trim((string)($entrada['chave_api'] ?? ''));

if (!preg_match(
    '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
    $uuid
)) {
    responder(422, [
        'sucesso' => false,
        'mensagem' => 'Identificacao do dispositivo invalida.'
    ]);
}

if (!preg_match('/^[a-f0-9]{64}$/i', $chaveApi)) {
    responder(422, [
        'sucesso' => false,
        'mensagem' => 'Credenciais do dispositivo invalidas.'
    ]);
}

try {
    $service = new DispositivoService();

    if (!$service->autenticar($uuid, $chaveApi)) {
        responder(401, [
            'sucesso' => false,
            'mensagem' => 'Dispositivo nao autorizado.'
        ]);
    }

    responder(200, [
        'sucesso' => true,
        'mensagem' => 'Dispositivo autenticado.',
        'dados' => [
            'uuid' => $uuid,
            'autenticado' => true,
            'servidor_utc' => gmdate('Y-m-d H:i:s')
        ]
    ]);

} catch (Throwable $e) {
    error_log(
        '[POS_CONECTAR] Falha interna na autenticacao do dispositivo.'
    );

    responder(500, [
        'sucesso' => false,
        'mensagem' => 'Erro interno na autenticacao.'
    ]);
}