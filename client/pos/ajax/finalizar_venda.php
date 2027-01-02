<?php

ob_start();
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../services/VendaService.php';
require_once __DIR__ . '/../../services/CarrinhoService.php';
require_once __DIR__ . '/../../services/ReciboImpressaoService.php';

function responder(array $data, int $httpCode = 200): void
{
    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function logVenda($msg, $data = null): void
{
    error_log('[VENDA] ' . $msg . (
        $data !== null ? ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE) : ''
    ));
}

try {
    verificarCaixa();

    $usuario_id = (int)($_SESSION['usuario_id'] ?? 0);

    if ($usuario_id <= 0) {
        responder([
            'success' => false,
            'message' => 'Sessão inválida ou expirada'
        ], 401);
    }

    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);

    if (!is_array($input)) {
        // Não registar o conteúdo bruto: pode conter dados sensíveis.
        logVenda('JSON inválido recebido');

        responder([
            'success' => false,
            'message' => 'Dados inválidos enviados ao servidor'
        ], 400);
    }

    $metodoRaw = strtolower(trim((string)($input['metodo_pagamento'] ?? '')));
    $metodoRaw = str_replace([' ', '-', '_'], '', $metodoRaw);

    $mapaMetodos = [
        'dinheiro' => 'dinheiro',
        'mpesa' => 'mpesa',
        'emola' => 'emola',
        'cartao' => 'cartao',
        'credito' => 'credito'
    ];

    if (!isset($mapaMetodos[$metodoRaw])) {
        responder([
            'success' => false,
            'message' => 'Método de pagamento inválido'
        ], 422);
    }

    $metodoPagamento = $mapaMetodos[$metodoRaw];

    $carrinhoService = new CarrinhoService();
    $carrinho = $carrinhoService->listar();

    if (!is_array($carrinho) || count($carrinho) === 0) {
        responder([
            'success' => false,
            'message' => 'Carrinho vazio — adicione produtos antes de finalizar'
        ], 422);
    }

    $cliente_id = $_SESSION['cliente_id'] ?? null;
    $sessao_id = $_SESSION['sessao_id'] ?? ($_SESSION['abertura_id'] ?? null);

    // Validar o cliente seleccionado na base SQLite local.
    // Sem cliente ou com cliente inválido, a venda segue como Cliente Geral.
    $pdoValidacao = Database::conectarLocal();

    if ($cliente_id !== null && (int)$cliente_id > 0) {
        $stmtCliente = $pdoValidacao->prepare("
            SELECT id
            FROM clientes
            WHERE id = ?
              AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmtCliente->execute([(int)$cliente_id]);
        $clienteValido = $stmtCliente->fetchColumn();

        if ($clienteValido === false) {
            logVenda('Cliente da sessão inexistente ou removido; venda seguirá como Cliente Geral', [
                'cliente_id_invalido' => $cliente_id
            ]);

            unset($_SESSION['cliente_id'], $_SESSION['cliente_nome']);
            $cliente_id = null;
        } else {
            $cliente_id = (int)$clienteValido;
        }
    } else {
        $cliente_id = null;
        unset($_SESSION['cliente_id'], $_SESSION['cliente_nome']);
    }
    $dados = [
        'metodo_pagamento' => $metodoPagamento,
        'desconto' => $input['desconto'] ?? false,
        'valor_pago' => (float)($input['valor_pago'] ?? 0),
        'numero_referencia' => $input['numero_referencia']
            ?? $input['numero_autorizacao']
            ?? null,
        'observacao' => $input['observacao'] ?? null,
        'cliente_id' => $cliente_id,
        'sessao_id' => $sessao_id,
        'itens' => $carrinho,

        // Dados da autorização de stock negativo.
        // O PIN nunca é escrito em logs nem na fila de sincronização.
        'autorizador_id' => (int)($input['autorizador_id'] ?? 0),
        'pin' => (string)($input['pin'] ?? '')
    ];

    logVenda('Finalizando venda', [
        'usuario' => $usuario_id,
        'metodo' => $metodoPagamento,
        'itens' => count($carrinho)
    ]);

    $pdoLocal = Database::conectarLocal();

    $stmtDiag = $pdoLocal->prepare(
        "SELECT id, nome, nivel FROM usuarios WHERE id = ? LIMIT 1"
    );
    $stmtDiag->execute([$usuario_id]);
    $operadorDiag = $stmtDiag->fetch(PDO::FETCH_ASSOC);

    logVenda('DIAGNOSTICO OPERADOR', [
        'session_usuario_id' => $usuario_id,
        'pdo_driver' => $pdoLocal->getAttribute(PDO::ATTR_DRIVER_NAME),
        'operador_encontrado' => $operadorDiag ?: false
    ]);

    $vendaService = new VendaService($pdoLocal);

    $result = $vendaService->finalizar($dados, $usuario_id);

    if (!is_array($result) || empty($result['success'])) {
        logVenda('Venda não concluída', [
            'codigo' => $result['codigo'] ?? null,
            'message' => $result['message'] ?? 'Erro não identificado'
        ]);

        responder($result ?: [
            'success' => false,
            'message' => 'Erro ao processar venda'
        ], 422);
    }

    // O carrinho só é limpo depois do commit da venda.
    $carrinhoService->limpar();

    /*
     * Impressão não pode reverter uma venda já confirmada.
     */
    try {
        $config = [];

        $stmt = $pdoLocal->query('SELECT chave, valor FROM configuracoes');

        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $config[$row['chave']] = $row['valor'];
            }
        }

        try {
            $pdoRemoto = Database::conectarRemoto();

            $cfg = $pdoRemoto->query(
                'SELECT * FROM configuracoes_empresa LIMIT 1'
            )->fetch(PDO::FETCH_ASSOC);

            if (is_array($cfg)) {
                $config = array_merge($config, $cfg);
            }
        } catch (Throwable $e) {
            // Impressão continua com configuração local.
        }

        ReciboImpressaoService::imprimir(
            $result['venda_id'],
            $pdoLocal,
            $config
        );

    } catch (Throwable $e) {
        logVenda('Erro de impressão', $e->getMessage());
    }

    responder([
        'success' => true,
        'venda_id' => $result['venda_id'] ?? null,
        'codigo_venda' => $result['codigo_venda'] ?? null,
        'data_hora_venda' => $result['data_hora_venda'] ?? null,
        'uuid' => $result['uuid'] ?? null,
        'subtotal' => $result['subtotal'] ?? 0,
        'desconto' => $result['desconto'] ?? 0,
        'imposto' => $result['imposto'] ?? 0,
        'total' => $result['total'] ?? 0,
        'troco' => $result['troco'] ?? 0,
        'metodo_pagamento' => $metodoPagamento,
        'stock_autorizado' => $result['stock_autorizado'] ?? false
    ]);

} catch (Throwable $e) {
    logVenda('Erro fatal', $e->getMessage());

    responder([
        'success' => false,
        'message' => 'Erro interno ao processar a venda'
    ], 500);
}