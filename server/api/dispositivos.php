<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../services/AutorizacaoBackoffice.php';
require_once __DIR__ . '/../services/DispositivoService.php';

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'message' => 'Método não permitido.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $admin = AutorizacaoBackoffice::exigirAdmin();

    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        throw new InvalidArgumentException('JSON inválido.');
    }

    $operacao = $input['operacao'] ?? '';

    if (!is_string($operacao)) {
        throw new InvalidArgumentException('Operação inválida.');
    }

    $service = new DispositivoService();

    switch ($operacao) {

        case 'listar':

            $dispositivos = $service->listar();

            echo json_encode([
                'success' => true,
                'message' => 'Dispositivos consultados.',
                'data' => $dispositivos
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'alterar_estado':

            $id = filter_var(
                $input['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            $estado = $input['estado'] ?? '';

            if (!$id || $id < 1 || !is_string($estado)) {
                throw new InvalidArgumentException(
                    'Identificador ou estado inválido.'
                );
            }

            if (!in_array(
                $estado,
                ['activo', 'bloqueado', 'revogado'],
                true
            )) {
                throw new InvalidArgumentException(
                    'Estado não permitido.'
                );
            }

            $alterado = $service->alterarEstado($id, $estado);

            if (!$alterado) {
                http_response_code(404);
                echo json_encode([
                    'success' => false,
                    'message' => 'Dispositivo não encontrado ou sem alteração.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            echo json_encode([
                'success' => true,
                'message' => 'Estado do dispositivo actualizado.',
                'data' => [
                    'id' => $id,
                    'estado' => $estado
                ]
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Operação desconhecida.'
            ], JSON_UNESCAPED_UNICODE);
            break;
    }

} catch (InvalidArgumentException $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log('Erro API dispositivos: ' . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Erro interno na gestão dos dispositivos.'
    ], JSON_UNESCAPED_UNICODE);
}