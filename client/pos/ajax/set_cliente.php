<?php
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/database.php';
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

    $service = new \Services\ClienteService();

    if ($valor === null || $valor === '' || (int)$valor === 0) {
        $service->limparCliente();

        responderSetCliente([
            'success' => true,
            'cliente_id' => null,
            'cliente_nome' => 'Cliente Geral'
        ]);
    }

    if (!is_numeric($valor) || (int)$valor <= 0) {
        responderSetCliente([
            'success' => false,
            'message' => 'Identificador de cliente inválido.'
        ], 422);
    }

    /*
     * O ID recebido pertence ao Back Office.
     * Nunca o utilizar directamente como ID da base SQLite.
     */
    $pdoRemoto = Database::conectarRemoto();

    $stmt = $pdoRemoto->prepare("
        SELECT
            id,
            uuid,
            nome,
            telefone,
            email,
            morada,
            nuit
        FROM clientes
        WHERE id = ?
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([(int)$valor]);
    $clienteRemoto = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$clienteRemoto) {
        responderSetCliente([
            'success' => false,
            'message' => 'Cliente não encontrado no Back Office.'
        ], 404);
    }

    if (empty($clienteRemoto['uuid'])) {
        responderSetCliente([
            'success' => false,
            'message' => 'Este cliente ainda não possui UUID no Back Office. É necessário regularizar o registo.'
        ], 422);
    }

    $importacao = $service->importarDoBackOffice($clienteRemoto);

    if (empty($importacao['success'])) {
        throw new RuntimeException('Não foi possível importar o cliente.');
    }

    // Seleccionar usando o ID gerado na base SQLite.
    $resultado = $service->selecionarCliente(
        (int)$importacao['cliente_id']
    );

    if (empty($resultado['success'])) {
        throw new RuntimeException(
            $resultado['message'] ?? 'Não foi possível seleccionar o cliente local.'
        );
    }

    responderSetCliente([
        'success' => true,
        'cliente_id' => (int)$resultado['cliente']['id'],
        'cliente_nome' => $resultado['cliente']['nome'],
        'uuid' => $clienteRemoto['uuid']
    ]);

} catch (Throwable $e) {
    unset($_SESSION['cliente_id'], $_SESSION['cliente_nome']);

    error_log('[CLIENTE_SELECCAO] ' . $e->getMessage());

    responderSetCliente([
        'success' => false,
        'message' => $e->getMessage()
    ], 500);
}
