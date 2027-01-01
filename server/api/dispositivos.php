<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/DispositivoService.php';
require_once __DIR__ . '/../services/SincronizacaoDispositivosBackofficeService.php';
require_once __DIR__ . '/../services/ProcessamentoComandosCentralService.php';
require_once __DIR__ . '/../services/AutorizacaoBackoffice.php';

header('Content-Type: application/json; charset=utf-8');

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

try {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['usuario_id'])) {
        responder(401, [
            'sucesso' => false,
            'mensagem' => 'Sessao nao autenticada.'
        ]);
    }

    $nivel = strtolower(trim($_SESSION['nivel'] ?? ''));

    if (!in_array($nivel, ['admin', 'administrador'], true)) {
        responder(403, [
            'sucesso' => false,
            'mensagem' => 'Acesso reservado ao administrador.'
        ]);
    }

    $timeout = 1800;

    if (
        isset($_SESSION['ultimo_acesso']) &&
        (time() - $_SESSION['ultimo_acesso']) > $timeout
    ) {
        session_destroy();

        responder(401, [
            'sucesso' => false,
            'mensagem' => 'Sessao expirada. Volte a autenticar-se.'
        ]);
    }

    $_SESSION['ultimo_acesso'] = time();

    $entrada = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($entrada)) {
        responder(400, [
            'sucesso' => false,
            'mensagem' => 'Pedido JSON invalido.'
        ]);
    }

    $service = new DispositivoService();

    $operacao = trim((string)($entrada['operacao'] ?? ''));

    switch ($operacao) {

        case 'consultar_limites':

            responder(200, [
                'sucesso' => true,
                'dados' => $service->consultarLimites()
            ]);

        case 'listar':

            responder(200, [
                'sucesso' => true,
                'dados' => $service->listar()
            ]);

        case 'registar':

            $nome = trim((string)($entrada['nome_dispositivo'] ?? ''));

            if ($nome === '') {
                responder(422, [
                    'sucesso' => false,
                    'mensagem' => 'O nome do dispositivo e obrigatorio.'
                ]);
            }

            $uuid = sprintf(
                '%04x%04x-%04x-4%03x-%04x-%04x%04x%04x',
                random_int(0, 65535),
                random_int(0, 65535),
                random_int(0, 65535),
                random_int(0, 4095),
                random_int(0, 16383) | 0x8000,
                random_int(0, 65535),
                random_int(0, 65535),
                random_int(0, 65535)
            );

            $codigoDispositivo = 'POS-' . strtoupper(bin2hex(random_bytes(6)));
            $chaveApi = bin2hex(random_bytes(32));

            $resultado = $service->registar(
                $uuid,
                $nome,
                $codigoDispositivo,
                $chaveApi
            );

            responder(201, [
                'sucesso' => true,
                'mensagem' => 'Dispositivo registado com sucesso.',
                'dados' => $resultado,
                'credenciais' => [
                    'codigo_dispositivo' => $codigoDispositivo,
                    'chave_api' => $chaveApi
                ],
                'aviso' => 'Guarde a chave API. Ela nao sera apresentada novamente.'
            ]);

        case 'renovar_chave':

            $id = filter_var(
                $entrada['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id <= 0) {
                responder(422, [
                    'sucesso' => false,
                    'mensagem' => 'ID de dispositivo inválido.'
                ]);
            }

            // Gerar uma chave API nova.
            $novaChaveApi = bin2hex(random_bytes(32));

            $renovada = $service->renovarChaveApi(
                (int) $id,
                $novaChaveApi
            );

            if (!$renovada) {
                responder(404, [
                    'sucesso' => false,
                    'mensagem' => 'Dispositivo inexistente ou não activo.'
                ]);
            }

            responder(200, [
                'sucesso' => true,
                'mensagem' => 'Chave API renovada com sucesso.',
                'credenciais' => [
                    'chave_api' => $novaChaveApi
                ],
                'aviso' => 'Guarde esta chave. Não será apresentada novamente.'
            ]);
        case 'alterar_estado':

            $id = filter_var(
                $entrada['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $estado = trim((string)($entrada['estado'] ?? ''));

            if (!$id || !in_array(
                $estado,
                ['activo', 'bloqueado', 'revogado'],
                true
            )) {
                responder(422, [
                    'sucesso' => false,
                    'mensagem' => 'ID ou estado invalido.'
                ]);
            }

            $alterado = $service->alterarEstado($id, $estado);

            if (!$alterado) {
                responder(404, [
                    'sucesso' => false,
                    'mensagem' => 'Dispositivo nao encontrado ou sem alteracao.'
                ]);
            }

            responder(200, [
                'sucesso' => true,
                'mensagem' => 'Estado do dispositivo actualizado.'
            ]);

        case 'sincronizar_central':

            try {
                // Primeiro sincroniza o estado dos dispositivos.
                $sync = new SincronizacaoDispositivosBackofficeService();
                $resultadoSync = $sync->sincronizar();

                // Depois consulta e executa os comandos da Central.
                $processador = new ProcessamentoComandosCentralService();
                $resultadoComandos = $processador->processar();

                responder(200, [
                    'sucesso' => true,
                    'mensagem' => 'Sincronizacao concluida.',
                    'dados' => [
                        'sincronizacao' => $resultadoSync,
                        'comandos_central' => $resultadoComandos
                    ]
                ]);

            } catch (Throwable $e) {
                error_log(
                    'Erro na sincronizacao/processamento Central: ' .
                    $e->getMessage()
                );

                responder(503, [
                    'sucesso' => false,
                    'mensagem' => 'Nao foi possivel concluir a comunicacao com a Central.',
                    'erro' => $e->getMessage()
                ]);
            }

        default:

            responder(400, [
                'sucesso' => false,
                'mensagem' => 'Operacao desconhecida.'
            ]);
    }

} catch (RuntimeException $e) {

    responder(409, [
        'sucesso' => false,
        'mensagem' => $e->getMessage()
    ]);

} catch (Throwable $e) {

    error_log(
        'API dispositivos: ' . $e->getMessage()
    );

    responder(500, [
        'sucesso' => false,
        'mensagem' => 'Erro interno ao processar dispositivos.'
    ]);
}