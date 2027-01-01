<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../services/DispositivoService.php';

function resposta(int $http, array $dados): never
{
    http_response_code($http);
    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

function obterIdPorUuid(
    PDO $pdo,
    string $tabela,
    string $uuid
): ?int {
    $permitidas = [
        'usuarios',
        'clientes',
        'produtos',
        'armazens',
        'vendas'
    ];

    if (!in_array($tabela, $permitidas, true)) {
        throw new RuntimeException('Tabela de referÃªncia invÃ¡lida.');
    }

    $stmt = $pdo->prepare(
        "SELECT id FROM {$tabela} WHERE uuid = ? LIMIT 1"
    );
    $stmt->execute([$uuid]);

    $id = $stmt->fetchColumn();

    return $id === false ? null : (int)$id;
}

function uuidValido(string $uuid): bool
{
    return (bool)preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
        $uuid
    );
}

function campoUuid(array $payload, string $campo): string
{
    $uuid = trim((string)($payload[$campo] ?? ''));

    if (!uuidValido($uuid)) {
        throw new RuntimeException("ReferÃªncia UUID invÃ¡lida: {$campo}");
    }

    return $uuid;
}

function processarCliente(PDO $pdo, array $p): int
{
    $uuid = campoUuid($p, 'uuid');

    $nome = trim((string)($p['nome'] ?? ''));
    $telefone = trim((string)($p['telefone'] ?? ''));

    if ($nome === '' || mb_strlen($nome, 'UTF-8') > 100) {
        throw new RuntimeException('Nome do cliente inválido ou demasiado longo.');
    }

    if ($telefone === '' || mb_strlen($telefone, 'UTF-8') > 20) {
        throw new RuntimeException('Telefone do cliente obrigatório ou inválido.');
    }

    $email = trim((string)($p['email'] ?? ''));
    $morada = trim((string)($p['morada'] ?? ''));
    $nuit = trim((string)($p['nuit'] ?? ''));

    if ($email === '') {
        $email = null;
    }

    if ($morada === '') {
        $morada = null;
    }

    if ($nuit === '') {
        $nuit = null;
    }

    $porUuid = $pdo->prepare("
        SELECT id, telefone
        FROM clientes
        WHERE uuid = ?
        LIMIT 1
        FOR UPDATE
    ");
    $porUuid->execute([$uuid]);
    $existenteUuid = $porUuid->fetch(PDO::FETCH_ASSOC);

    if ($existenteUuid) {
        if ((string)$existenteUuid['telefone'] !== $telefone) {
            throw new RuntimeException(
                'O UUID do cliente já existe com outro telefone.'
            );
        }

        return (int)$existenteUuid['id'];
    }

    $porTelefone = $pdo->prepare("
        SELECT id, uuid
        FROM clientes
        WHERE telefone = ?
        LIMIT 1
        FOR UPDATE
    ");
    $porTelefone->execute([$telefone]);
    $existenteTelefone = $porTelefone->fetch(PDO::FETCH_ASSOC);

    if ($existenteTelefone) {
        throw new RuntimeException(
            'O telefone já pertence a outro cliente no Back Office.'
        );
    }

    $createdAt = trim((string)($p['created_at'] ?? ''));
    $updatedAt = trim((string)($p['updated_at'] ?? ''));

    if ($createdAt === '') {
        $createdAt = date('Y-m-d H:i:s');
    }

    if ($updatedAt === '') {
        $updatedAt = $createdAt;
    }

    $deletedAt = $p['deleted_at'] ?? null;

    if ($deletedAt !== null && $deletedAt !== '') {
        throw new RuntimeException(
            'Não é permitido inserir um cliente já eliminado. A operação DELETE será tratada separadamente.'
        );
    }

    foreach (['created_at' => $createdAt, 'updated_at' => $updatedAt] as $campo => $data) {
        $dataObj = DateTime::createFromFormat('!Y-m-d H:i:s', $data);

        if (!$dataObj || $dataObj->format('Y-m-d H:i:s') !== $data) {
            throw new RuntimeException("Data inválida no campo {$campo}.");
        }
    }

    $deletedAt = null;

    $stmt = $pdo->prepare("
        INSERT INTO clientes (
            nome,
            apelido,
            telefone,
            telefone_alt,
            email,
            morada,
            nuit,
            uuid,
            created_at,
            updated_at,
            deleted_at
        ) VALUES (?, NULL, ?, NULL, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $nome,
        $telefone,
        $email,
        $morada,
        $nuit,
        $uuid,
        $createdAt,
        $updatedAt,
        $deletedAt
    ]);

    return (int)$pdo->lastInsertId();
}
function processarVenda(PDO $pdo, array $p): int
{
    $uuid = campoUuid($p, 'uuid');

    $usuarioId = null;
    if (!empty($p['usuario_uuid'])) {
        $usuarioId = obterIdPorUuid(
            $pdo,
            'usuarios',
            campoUuid($p, 'usuario_uuid')
        );

        if ($usuarioId === null) {
            throw new RuntimeException('Operador nÃ£o encontrado no Back Office.');
        }
    }

    $clienteId = null;
    if (!empty($p['cliente_uuid'])) {
        $clienteId = obterIdPorUuid(
            $pdo,
            'clientes',
            campoUuid($p, 'cliente_uuid')
        );

        if ($clienteId === null) {
            throw new RuntimeException('Cliente nÃ£o encontrado no Back Office.');
        }
    }

    $metodo = trim((string)($p['metodo_pagamento'] ?? 'dinheiro'));
    $status = (string)($p['status'] ?? 'concluida');

    if (!in_array($status, ['concluida', 'cancelada'], true)) {
        throw new RuntimeException('Estado de venda invÃ¡lido.');
    }

        // Garantir a existência da coluna do código da venda no Back Office.
    $colunaCodigo = $pdo->query(
        "SHOW COLUMNS FROM vendas LIKE 'codigo_venda'"
    )->fetch(PDO::FETCH_ASSOC);

    if (!$colunaCodigo) {
        $pdo->exec(
            "ALTER TABLE vendas ADD COLUMN codigo_venda VARCHAR(50) NULL AFTER uuid"
        );
    }

    $codigoVenda = trim((string)($p['codigo_venda'] ?? ''));

    if ($codigoVenda === '') {
        $codigoVenda = null;
    }

    $dataHoraOrigem = trim((string)($p['created_at'] ?? ''));

    if ($dataHoraOrigem === '') {
        throw new RuntimeException(
            'A venda sincronizada não contém a data/hora original.'
        );
    }

    $fusoMaputo = new DateTimeZone('Africa/Maputo');
    $dataHoraMaputo = new DateTimeImmutable($dataHoraOrigem, $fusoMaputo);
    $dataHoraLocal = $dataHoraMaputo->format('Y-m-d H:i:s');
    $dataHoraUtc = $dataHoraMaputo
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d H:i:s');

    // A coluna TIMESTAMP recebe UTC.
    // A coluna DATETIME conserva a hora local de Maputo.
    $pdo->exec("SET time_zone = '+00:00'");

    $stmt = $pdo->prepare("
        INSERT INTO vendas (
            uuid,
            codigo_venda,
            usuario_id,
            cliente_id,
            subtotal,
            desconto,
            metodo_pagamento,
            data_venda,
            data_hora,
            total,
            valor_pago,
            troco,
            status
        ) VALUES (
            :uuid,
            :codigo_venda,
            :usuario,
            :cliente,
            :subtotal,
            :desconto,
            :metodo,
            :data_venda,
            :data_hora,
            :total,
            :pago,
            :troco,
            :status
        )
    ");

    $stmt->execute([
        ':uuid' => $uuid,
        ':codigo_venda' => $codigoVenda,
        ':usuario' => $usuarioId,
        ':cliente' => $clienteId,
        ':subtotal' => (float)($p['subtotal'] ?? 0),
        ':desconto' => (float)($p['desconto'] ?? 0),
        ':metodo' => $metodo,
        ':data_venda' => $dataHoraUtc,
        ':data_hora' => $dataHoraLocal,
        ':total' => (float)($p['total'] ?? 0),
        ':pago' => (float)($p['valor_recebido'] ?? 0),
        ':troco' => (float)($p['troco'] ?? 0),
        ':status' => $status
    ]);

    return (int)$pdo->lastInsertId();
}

function processarItem(PDO $pdo, array $p): int
{
    $uuid = campoUuid($p, 'uuid');
    $vendaUuid = campoUuid($p, 'venda_uuid');
    $produtoUuid = campoUuid($p, 'produto_uuid');

    $vendaId = obterIdPorUuid($pdo, 'vendas', $vendaUuid);
    $produtoId = obterIdPorUuid($pdo, 'produtos', $produtoUuid);

    if ($vendaId === null) {
        throw new RuntimeException('Venda ainda nÃ£o recebida no Back Office.');
    }

    if ($produtoId === null) {
        throw new RuntimeException('Produto nÃ£o encontrado no Back Office.');
    }

    $quantidade = (float)($p['quantidade'] ?? 0);

    if ($quantidade <= 0 || floor($quantidade) !== $quantidade) {
        throw new RuntimeException(
            'A quantidade do artigo deve ser um nÃºmero inteiro positivo.'
        );
    }

    $produto = $pdo->prepare("
        SELECT codigo_barra, nome
        FROM produtos
        WHERE id = ?
        LIMIT 1
    ");
    $produto->execute([$produtoId]);
    $dadosProduto = $produto->fetch(PDO::FETCH_ASSOC);

    if (!$dadosProduto || trim((string)$dadosProduto['codigo_barra']) === '') {
        throw new RuntimeException('Produto sem cÃ³digo de barras vÃ¡lido.');
    }

    $stmtData = $pdo->prepare(
        "SELECT data_hora FROM vendas WHERE id = ? LIMIT 1"
    );
    $stmtData->execute([$vendaId]);
    $dataHoraVenda = (string)$stmtData->fetchColumn();

    if ($dataHoraVenda === '') {
        throw new RuntimeException(
            'Não foi possível obter a data original da venda.'
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO produtos_vendidos (
            uuid,
            venda_id,
            produto_id,
            quantidade,
            preco_unitario,
            codigo_barra,
            nome_produto,
            subtotal,
            data_venda
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $uuid,
        $vendaId,
        $produtoId,
        (int)$quantidade,
        (float)($p['preco'] ?? 0),
        $dadosProduto['codigo_barra'],
        (string)($p['nome_produto'] ?? $dadosProduto['nome']),
        (float)($p['subtotal'] ?? 0),
        $dataHoraVenda
    ]);

    return (int)$pdo->lastInsertId();
}

function processarMovimento(
    PDO $pdo,
    array $p,
    string $dispositivoUuid
): int {
    $uuid = campoUuid($p, 'uuid');

    $armazemId = obterIdPorUuid(
        $pdo,
        'armazens',
        campoUuid($p, 'armazem_uuid')
    );

    $produtoId = obterIdPorUuid(
        $pdo,
        'produtos',
        campoUuid($p, 'produto_uuid')
    );

    if ($armazemId === null || $produtoId === null) {
        throw new RuntimeException('ArmazÃ©m ou produto nÃ£o encontrado.');
    }

    $usuarioId = null;
    if (!empty($p['usuario_uuid'])) {
        $usuarioId = obterIdPorUuid(
            $pdo,
            'usuarios',
            campoUuid($p, 'usuario_uuid')
        );
    }

    $autorizadorId = null;
    if (!empty($p['autorizador_uuid'])) {
        $autorizadorId = obterIdPorUuid(
            $pdo,
            'usuarios',
            campoUuid($p, 'autorizador_uuid')
        );
    }

    $referenciaId = null;
    if (!empty($p['referencia_uuid'])) {
        $referenciaId = obterIdPorUuid(
            $pdo,
            'vendas',
            campoUuid($p, 'referencia_uuid')
        );

        if ($referenciaId === null) {
            throw new RuntimeException('Venda associada ao movimento ainda nÃ£o recebida.');
        }
    }

    $quantidade = (float)($p['quantidade'] ?? 0);
    $saldoPosterior = (float)($p['saldo_posterior'] ?? 0);

    $stmt = $pdo->prepare("
        INSERT INTO movimentos_estoque (
            uuid,
            armazem_id,
            produto_id,
            tipo,
            quantidade,
            saldo_anterior,
            saldo_posterior,
            referencia_tipo,
            referencia_id,
            referencia_uuid,
            observacao,
            usuario_id,
            autorizado_por,
            dispositivo_uuid,
            created_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");

    $stmt->execute([
        $uuid,
        $armazemId,
        $produtoId,
        (string)($p['tipo'] ?? 'ajuste'),
        $quantidade,
        (float)($p['saldo_anterior'] ?? 0),
        $saldoPosterior,
        $p['referencia_tipo'] ?? null,
        $referenciaId,
        $p['referencia_uuid'] ?? null,
        $p['observacao'] ?? null,
        $usuarioId,
        $autorizadorId,
        $dispositivoUuid,
        $p['created_at'] ?? gmdate('Y-m-d H:i:s')
    ]);
    $movimentoId = (int)$pdo->lastInsertId();

    // Actualizar o saldo do armazÃ©m com o saldo posterior
    // apenas depois de inserir o movimento.
    $stock = $pdo->prepare("
        SELECT id
        FROM estoque_armazem
        WHERE armazem_id = ? AND produto_id = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stock->execute([$armazemId, $produtoId]);
    $stockId = $stock->fetchColumn();

    if ($stockId !== false) {
        $update = $pdo->prepare("
            UPDATE estoque_armazem
            SET quantidade = ?, updated_at = UTC_TIMESTAMP()
            WHERE id = ?
        ");
        $update->execute([$saldoPosterior, $stockId]);
    } else {
        $novoUuid = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 65535), random_int(0, 65535),
            random_int(0, 65535),
            random_int(0, 4095) | 0x4000,
            random_int(0, 16383) | 0x8000,
            random_int(0, 65535), random_int(0, 65535),
            random_int(0, 65535)
        );

        $insert = $pdo->prepare("
            INSERT INTO estoque_armazem (
                uuid, armazem_id, produto_id, quantidade,
                created_at, updated_at
            ) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ");
        $insert->execute([
            $novoUuid,
            $armazemId,
            $produtoId,
            $saldoPosterior
        ]);
    }

    // O movimento Ã© a Ãºnica fonte da alteraÃ§Ã£o de stock nesta operaÃ§Ã£o.
    $updateProduto = $pdo->prepare("
        UPDATE produtos
        SET estoque = estoque + ?
        WHERE id = ?
    ");
    $updateProduto->execute([$quantidade, $produtoId]);

    return $movimentoId;
}

function processarAutorizacao(
    PDO $pdo,
    array $p,
    string $dispositivoUuid
): int {
    $uuid = campoUuid($p, 'uuid');

    $armazemId = obterIdPorUuid(
        $pdo,
        'armazens',
        campoUuid($p, 'armazem_uuid')
    );

    $produtoId = obterIdPorUuid(
        $pdo,
        'produtos',
        campoUuid($p, 'produto_uuid')
    );

    $operadorId = obterIdPorUuid(
        $pdo,
        'usuarios',
        campoUuid($p, 'operador_uuid')
    );

    $autorizadorId = obterIdPorUuid(
        $pdo,
        'usuarios',
        campoUuid($p, 'autorizador_uuid')
    );

    if (
        $armazemId === null ||
        $produtoId === null ||
        $operadorId === null ||
        $autorizadorId === null
    ) {
        throw new RuntimeException('ReferÃªncias da autorizaÃ§Ã£o nÃ£o encontradas.');
    }

    if ($operadorId === $autorizadorId) {
        throw new RuntimeException('O operador nÃ£o pode autorizar a prÃ³pria operaÃ§Ã£o.');
    }

    if (($p['pin_validado'] ?? false) !== true && (int)($p['pin_validado'] ?? 0) !== 1) {
        throw new RuntimeException('AutorizaÃ§Ã£o sem validaÃ§Ã£o de PIN.');
    }

    $vendaId = null;
    $vendaUuid = $p['venda_uuid'] ?? null;

    if ($vendaUuid !== null && $vendaUuid !== '') {
        $vendaId = obterIdPorUuid(
            $pdo,
            'vendas',
            campoUuid($p, 'venda_uuid')
        );
    }

    $stmt = $pdo->prepare("
        INSERT INTO autorizacoes_stock_negativo (
            uuid,
            venda_id,
            venda_uuid,
            dispositivo_uuid,
            armazem_id,
            produto_id,
            operador_id,
            autorizador_id,
            stock_disponivel,
            quantidade_solicitada,
            quantidade_em_falta,
            motivo,
            origem,
            estado,
            pin_validado,
            created_at,
            sincronizado_em
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'offline',
            'autorizada', 1, ?, UTC_TIMESTAMP()
        )
    ");

    $stmt->execute([
        $uuid,
        $vendaId,
        $vendaUuid,
        $dispositivoUuid,
        $armazemId,
        $produtoId,
        $operadorId,
        $autorizadorId,
        (float)($p['stock_disponivel'] ?? 0),
        (float)($p['quantidade_solicitada'] ?? 0),
        (float)($p['quantidade_em_falta'] ?? 0),
        (string)($p['motivo'] ?? 'AutorizaÃ§Ã£o offline'),
        $p['created_at'] ?? gmdate('Y-m-d H:i:s')
    ]);

    return (int)$pdo->lastInsertId();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    resposta(405, [
        'sucesso' => false,
        'mensagem' => 'MÃ©todo nÃ£o permitido.'
    ]);
}

$raw = file_get_contents('php://input');
$pedido = json_decode($raw, true);

if (!is_array($pedido)) {
    resposta(400, [
        'sucesso' => false,
        'mensagem' => 'JSON invÃ¡lido.'
    ]);
}

$uuidDispositivo = trim((string)($pedido['uuid'] ?? ''));
$chaveApi = trim((string)($pedido['chave_api'] ?? ''));

if (!uuidValido($uuidDispositivo) || $chaveApi === '') {
    resposta(400, [
        'sucesso' => false,
        'mensagem' => 'Credenciais do dispositivo invÃ¡lidas.'
    ]);
}

try {
    $dispositivo = new DispositivoService();

    if (!$dispositivo->autenticar($uuidDispositivo, $chaveApi)) {
        resposta(401, [
            'sucesso' => false,
            'mensagem' => 'Dispositivo nÃ£o autenticado ou revogado.'
        ]);
    }

    $pdo = Database::conectar();
    $operacoes = $pedido['operacoes'] ?? null;

    if (!is_array($operacoes) || count($operacoes) > 100) {
        resposta(400, [
            'sucesso' => false,
            'mensagem' => 'Lista de operaÃ§Ãµes invÃ¡lida ou demasiado grande.'
        ]);
    }

    $resultados = [];

    foreach ($operacoes as $op) {
        $uuid = trim((string)($op['uuid'] ?? ''));
        $tabela = (string)($op['table_name'] ?? '');
        $operacao = strtoupper((string)($op['operation'] ?? ''));
        $hash = strtolower((string)($op['payload_hash'] ?? ''));
        $payloadJson = (string)($op['payload_json'] ?? '');

        try {
            if (!uuidValido($uuid)) {
                throw new RuntimeException('UUID da operaÃ§Ã£o invÃ¡lido.');
            }

            if ($operacao !== 'INSERT') {
                throw new RuntimeException('OperaÃ§Ã£o ainda nÃ£o suportada.');
            }

            if (!preg_match('/^[a-f0-9]{64}$/', $hash)) {
                throw new RuntimeException('Hash da operaÃ§Ã£o invÃ¡lido.');
            }

            if (!hash_equals($hash, hash('sha256', $payloadJson))) {
                throw new RuntimeException('Hash do conteÃºdo nÃ£o corresponde.');
            }

            $payload = json_decode($payloadJson, true);

            if (!is_array($payload)) {
                throw new RuntimeException('ConteÃºdo da operaÃ§Ã£o invÃ¡lido.');
            }

            $pdo->beginTransaction();

            $check = $pdo->prepare("
                SELECT table_name, payload_hash, resultado_id
                FROM pos_sync_recebidos
                WHERE uuid = ?
                LIMIT 1
                FOR UPDATE
            ");
            $check->execute([$uuid]);
            $existente = $check->fetch(PDO::FETCH_ASSOC);

            if ($existente) {
                $pdo->commit();

                if (
                    !hash_equals(
                        (string)$existente['payload_hash'],
                        $hash
                    ) ||
                    $existente['table_name'] !== $tabela
                ) {
                    throw new RuntimeException(
                        'UUID jÃ¡ utilizado com conteÃºdo diferente.'
                    );
                }

                $resultados[] = [
                    'uuid' => $uuid,
                    'sucesso' => true,
                    'duplicado' => true,
                    'resultado_id' => $existente['resultado_id']
                ];
                continue;
            }

            $resultadoId = null;

            switch ($tabela) {
                case 'clientes':
                    $resultadoId = processarCliente($pdo, $payload);
                    break;
                case 'vendas':
                    $resultadoId = processarVenda($pdo, $payload);
                    break;

                case 'venda_itens':
                    $resultadoId = processarItem($pdo, $payload);
                    break;

                case 'movimentos_estoque':
                    $resultadoId = processarMovimento(
                        $pdo,
                        $payload,
                        $uuidDispositivo
                    );
                    break;

                case 'autorizacoes_stock_negativo':
                    $resultadoId = processarAutorizacao(
                        $pdo,
                        $payload,
                        $uuidDispositivo
                    );
                    break;

                default:
                    throw new RuntimeException(
                        'Tipo de registo nÃ£o suportado: ' . $tabela
                    );
            }

            $registo = $pdo->prepare("
                INSERT INTO pos_sync_recebidos (
                    uuid,
                    table_name,
                    operation,
                    payload_hash,
                    resultado_id,
                    dispositivo_uuid,
                    recebido_em
                ) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())
            ");

            $registo->execute([
                $uuid,
                $tabela,
                $operacao,
                $hash,
                $resultadoId,
                $uuidDispositivo
            ]);

            $pdo->commit();

            $resultados[] = [
                'uuid' => $uuid,
                'sucesso' => true,
                'duplicado' => false,
                'resultado_id' => $resultadoId
            ];

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('[POS_SYNC] ' . $e->getMessage());

            $resultados[] = [
                'uuid' => $uuid,
                'sucesso' => false,
                'mensagem' => $e->getMessage()
            ];
        }
    }

    resposta(200, [
        'sucesso' => true,
        'mensagem' => 'Processamento da sincronizaÃ§Ã£o concluÃ­do.',
        'dispositivo_uuid' => $uuidDispositivo,
        'resultados' => $resultados
    ]);

} catch (Throwable $e) {
    error_log('[POS_SYNC_FATAL] ' . $e->getMessage());

    resposta(500, [
        'sucesso' => false,
        'mensagem' => 'Erro interno no processamento da sincronizaÃ§Ã£o.'
    ]);
}
