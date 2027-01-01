<?php

declare(strict_types=1);

require_once __DIR__ . '/../../services/DispositivoService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function responder(int $http, array $dados): never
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
    $dispositivo = new DispositivoService();

    if (!$dispositivo->autenticar($uuid, $chaveApi)) {
        responder(401, [
            'sucesso' => false,
            'mensagem' => 'Dispositivo nao autorizado.'
        ]);
    }

    $pdo = Database::conectar();

    // Lista explícita: nunca utilizar SELECT * nesta API.
    // Credenciais SMTP e configurações de email ficam excluídas.
    $stmt = $pdo->query("
        SELECT
            nome_empresa,
            telefone,
            endereco,
            email_empresa,
            mensagem_rodape,
            nome_impressora,
            logo,
            bairro,
            rua_avenida,
            provincia,
            cidade,
            tipo_impressora,
            ip_impressora,
            porta_impressora,
            nuit_empresa,
            impressora_backup
        FROM configuracoes_empresa
        ORDER BY id ASC
        LIMIT 1
    ");

    $configuracoes = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$configuracoes) {
        responder(404, [
            'sucesso' => false,
            'mensagem' => 'Configuracoes da empresa nao encontradas.'
        ]);
    }

    responder(200, [
        'sucesso' => true,
        'mensagem' => 'Configuracoes obtidas com sucesso.',
        'dados' => [
            'uuid' => $uuid,
            'servidor_utc' => gmdate('Y-m-d H:i:s'),
            'configuracoes' => $configuracoes
        ]
    ]);

} catch (Throwable $e) {
    // Não registar credenciais nem conteúdo do pedido.
    error_log(
        '[POS_CONFIGURACOES] Falha interna ao obter configuracoes.'
    );

    responder(500, [
        'sucesso' => false,
        'mensagem' => 'Erro interno ao obter configuracoes.'
    ]);
}