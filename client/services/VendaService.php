<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/StockService.php';

class VendaService
{
    private PDO $pdo;

    public function __construct($pdo = null)
    {
        $this->pdo = $pdo ?: new PDO(
            "sqlite:" . __DIR__ . "/../localdb/mambo_local.db",
            null,
            null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec("PRAGMA foreign_keys = ON");

        $this->prepararEstruturaCodigoVenda();
    }

    public function finalizar(array $dados, int $usuario_id): array
    {
        if (empty($dados['itens']) || !is_array($dados['itens'])) {
            return ['success' => false, 'message' => 'Carrinho vazio'];
        }

        if ($usuario_id <= 0) {
            return ['success' => false, 'message' => 'Utilizador inválido'];
        }

        $metodosValidos = ['dinheiro', 'mpesa', 'emola', 'cartao', 'credito'];
        $metodo = strtolower(trim((string)($dados['metodo_pagamento'] ?? 'dinheiro')));

        if (!in_array($metodo, $metodosValidos, true)) {
            return ['success' => false, 'message' => 'Método de pagamento inválido'];
        }

        $itens = $dados['itens'];
        $clienteId = !empty($dados['cliente_id']) ? (int)$dados['cliente_id'] : null;
        $sessaoId = !empty($dados['sessao_id']) ? (int)$dados['sessao_id'] : null;
        $numeroRef = !empty($dados['numero_referencia'])
            ? trim((string)$dados['numero_referencia'])
            : null;
        $observacao = !empty($dados['observacao'])
            ? trim((string)$dados['observacao'])
            : null;

        $stockService = new StockService($this->pdo);
        $autorizacaoValidada = null;
        $autorizadorId = (int)($dados['autorizador_id'] ?? 0);
        $pin = (string)($dados['pin'] ?? '');

        try {
            /*
             * 1. Validar produtos e preparar os itens.
             * Ainda não iniciamos a transacção principal porque
             * a validação do PIN tem de persistir independentemente.
             */
            $produtoIds = array_unique(array_filter(array_map(
                fn($item) => (int)($item['produto_id'] ?? $item['id'] ?? 0),
                $itens
            )));

            if (!$produtoIds) {
                return ['success' => false, 'message' => 'Produtos inválidos no carrinho'];
            }

            $placeholders = implode(',', array_fill(0, count($produtoIds), '?'));

            $stmtProd = $this->pdo->prepare("
                SELECT id, nome, preco, custo, estoque
                FROM produtos
                WHERE id IN ($placeholders)
                  AND (ativo = 1 OR ativo IS NULL)
                  AND deleted_at IS NULL
            ");

            $stmtProd->execute(array_values($produtoIds));

            $produtos = [];

            foreach ($stmtProd->fetchAll(PDO::FETCH_ASSOC) as $produto) {
                $produtos[(int)$produto['id']] = $produto;
            }

            $subtotal = 0.0;
            $itensProcessados = [];
            $quantidadesPorProduto = [];

            foreach ($itens as $item) {
                $produtoId = (int)($item['produto_id'] ?? $item['id'] ?? 0);
                $quantidade = (float)($item['quantidade'] ?? 0);
                $preco = (float)($item['preco'] ?? 0);
                $descontoItem = (float)($item['desconto'] ?? 0);

                if (
                    $produtoId <= 0 ||
                    !is_finite($quantidade) ||
                    $quantidade <= 0 ||
                    abs($quantidade * 1000 - round($quantidade * 1000)) > 0.000001
                ) {
                    return ['success' => false, 'message' => 'Quantidade ou produto inválido'];
                }

                if (!isset($produtos[$produtoId])) {
                    return [
                        'success' => false,
                        'message' => "Produto ID $produtoId não encontrado ou inactivo"
                    ];
                }

                if (!is_finite($preco) || !is_finite($descontoItem) || $descontoItem < 0) {
                    return ['success' => false, 'message' => 'Preço ou desconto inválido'];
                }

                $produto = $produtos[$produtoId];

                $precoReal = $preco > 0 ? $preco : (float)$produto['preco'];

                if ($precoReal <= 0) {
                    return ['success' => false, 'message' => 'Preço inválido no produto'];
                }

                $itemSubtotal = round(($precoReal * $quantidade) - $descontoItem, 2);
                $itemSubtotal = max(0, $itemSubtotal);

                $subtotal += $itemSubtotal;

                $itensProcessados[] = [
                    'produto_id' => $produtoId,
                    'nome_produto' => $produto['nome'],
                    'preco_custo' => (float)$produto['custo'],
                    'quantidade' => $quantidade,
                    'preco' => $precoReal,
                    'desconto' => $descontoItem,
                    'subtotal' => $itemSubtotal
                ];

                $quantidadesPorProduto[$produtoId] =
                    ($quantidadesPorProduto[$produtoId] ?? 0) + $quantidade;
            }

            if ($subtotal <= 0) {
                return ['success' => false, 'message' => 'Subtotal inválido'];
            }

            /*
             * 2. Desconto global.
             * Mantém a regra existente do sistema.
             */
            $descontoGlobal = 0.0;

            if (!empty($dados['desconto'])) {
                $desc = $dados['desconto'];

                if (is_numeric($desc) && (float)$desc > 0) {
                    $descontoGlobal = ((float)$desc <= 100)
                        ? round($subtotal * ((float)$desc / 100), 2)
                        : round((float)$desc, 2);
                } else {
                    $descontoGlobal = round($subtotal * 0.10, 2);
                }
            }

            if ($descontoGlobal > $subtotal) {
                return ['success' => false, 'message' => 'Desconto superior ao subtotal'];
            }

            /*
             * 3. IVA.
             */
            $imposto = 0.0;

            try {
                $cfgIva = $this->pdo->query("
                    SELECT valor FROM configuracoes
                    WHERE chave = 'iva_activo' LIMIT 1
                ")->fetchColumn();

                if ($cfgIva == '1') {
                    $pctIva = (float)$this->pdo->query("
                        SELECT valor FROM configuracoes
                        WHERE chave = 'iva_percentagem' LIMIT 1
                    ")->fetchColumn();

                    $imposto = round(
                        ($subtotal - $descontoGlobal) * ($pctIva / 100),
                        2
                    );
                }
            } catch (Throwable $e) {
                // Mantém o comportamento anterior quando a configuração não existe.
            }

            $total = round($subtotal - $descontoGlobal + $imposto, 2);

            /*
             * 4. Pagamento.
             */
            $valorPago = (float)($dados['valor_pago'] ?? 0);

            if ($metodo === 'credito') {
                $valorPago = 0.0;
                $troco = 0.0;
            } else {
                if ($valorPago < $total) {
                    return ['success' => false, 'message' => 'Valor pago insuficiente'];
                }

                $troco = round($valorPago - $total, 2);
            }

            /*
             * 5. Verificar stock no Armazém Principal.
             * Somamos quantidades de linhas repetidas do mesmo produto.
             */
            $armazemId = $stockService->obterArmazemPrincipal();
            $necessitaAutorizacao = false;

            foreach ($quantidadesPorProduto as $produtoId => $quantidadeTotal) {
                $saldo = $stockService->obterSaldo((int)$produtoId, $armazemId);

                if (round($saldo - $quantidadeTotal, 3) < 0) {
                    $necessitaAutorizacao = true;
                    break;
                }
            }

            /*
             * 6. Validar PIN antes da transacção da venda.
             * As tentativas incorrectas ficam persistidas.
             */
            if ($necessitaAutorizacao) {
                if ($autorizadorId <= 0 || $pin === '') {
                    return [
                        'success' => false,
                        'codigo' => 'AUTORIZACAO_STOCK_NECESSARIA',
                        'message' => 'Stock insuficiente. É necessária autorização de um gerente ou administrador.',
                        'necessita_autorizacao' => true
                    ];
                }

                $autorizacaoValidada = $stockService->validarPin(
                    $autorizadorId,
                    $usuario_id,
                    $pin
                );

                if (empty($autorizacaoValidada['valido'])) {
                    return [
                        'success' => false,
                        'codigo' => 'PIN_INVALIDO',
                        'message' => $autorizacaoValidada['erro'] ?? 'Autorização não aceite.',
                        'necessita_autorizacao' => true
                    ];
                }
            }

            /*
             * 7. Transacção única:
             * venda + itens + movimentos + autorizações + fila.
             */
            $this->pdo->beginTransaction();

            $uuidVenda = $this->gerarUuid();

            // Código sequencial por operador e dia, no fuso de Maputo.
            $fusoMaputo = new DateTimeZone('Africa/Maputo');
            $agoraVenda = new DateTimeImmutable('now', $fusoMaputo);
            $dataVenda = $agoraVenda->format('Y-m-d');
            $dataHoraVenda = $agoraVenda->format('Y-m-d H:i:s');

            $stmtOperador = $this->pdo->prepare("
                SELECT nome FROM usuarios WHERE id = ? LIMIT 1
            ");
            $stmtOperador->execute([$usuario_id]);
            $nomeOperador = trim((string)$stmtOperador->fetchColumn());

            if ($nomeOperador === '') {
                throw new RuntimeException('Não foi possível identificar o operador da venda.');
            }

            $prefixo = function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($nomeOperador, 0, 3, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($nomeOperador, 0, 3));

            $this->pdo->prepare("
                INSERT OR IGNORE INTO sequencias_venda
                    (usuario_id, data_venda, ultimo_numero)
                VALUES (?, ?, 0)
            ")->execute([$usuario_id, $dataVenda]);

            $this->pdo->prepare("
                UPDATE sequencias_venda
                SET ultimo_numero = ultimo_numero + 1
                WHERE usuario_id = ? AND data_venda = ?
            ")->execute([$usuario_id, $dataVenda]);

            $stmtSequencia = $this->pdo->prepare("
                SELECT ultimo_numero
                FROM sequencias_venda
                WHERE usuario_id = ? AND data_venda = ?
                LIMIT 1
            ");
            $stmtSequencia->execute([$usuario_id, $dataVenda]);
            $numeroSequencia = (int)$stmtSequencia->fetchColumn();

            if ($numeroSequencia <= 0) {
                throw new RuntimeException('Não foi possível gerar a sequência da venda.');
            }

            $codigoVenda = sprintf(
                '%s-VD-%03d/%s',
                $prefixo,
                $numeroSequencia,
                $agoraVenda->format('d/m/Y')
            );

            $stmtVenda = $this->pdo->prepare("
                INSERT INTO vendas (
                    codigo_venda, uuid, usuario_id, cliente_id, sessao_id,
                    subtotal, desconto, imposto, total,
                    metodo_pagamento, valor_recebido, troco,
                    numero_referencia, observacao, status,
                    sync_status, created_at, updated_at
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    'concluida', 0, ?, ?
                )
            ");

            $stmtVenda->execute([
                $codigoVenda,
                $uuidVenda,
                $usuario_id,
                $clienteId,
                $sessaoId,
                $subtotal,
                $descontoGlobal,
                $imposto,
                $total,
                $metodo,
                $valorPago,
                $troco,
                $numeroRef,
                $observacao,
                $dataHoraVenda,
                $dataHoraVenda
            ]);

            $vendaId = (int)$this->pdo->lastInsertId();

            $stmtItem = $this->pdo->prepare("
                INSERT INTO venda_itens (
                    uuid, venda_id, produto_id, nome_produto,
                    preco_custo, quantidade, preco, desconto,
                    subtotal, sync_status, created_at, updated_at
                )
                VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?
                )
            ");

            $itensParaFila = [];

            foreach ($itensProcessados as $item) {
                $uuidItem = $this->gerarUuid();

                $stmtItem->execute([
                    $uuidItem,
                    $vendaId,
                    $item['produto_id'],
                    $item['nome_produto'],
                    $item['preco_custo'],
                    $item['quantidade'],
                    $item['preco'],
                    $item['desconto'],
                    $item['subtotal'],
                    $dataHoraVenda,
                    $dataHoraVenda
                ]);

                $itemId = (int)$this->pdo->lastInsertId();

                $itensParaFila[] = [
                    'id' => $itemId,
                    'uuid' => $uuidItem,
                    'venda_id' => $vendaId,
                    'venda_uuid' => $uuidVenda,
                    'produto_id' => $item['produto_id'],
                    'nome_produto' => $item['nome_produto'],
                    'preco_custo' => $item['preco_custo'],
                    'quantidade' => $item['quantidade'],
                    'preco' => $item['preco'],
                    'desconto' => $item['desconto'],
                    'subtotal' => $item['subtotal']
                ];
            }

            /*
             * 8. Registar uma saída por produto.
             * A baixa de produtos.estoque é feita exclusivamente
             * pelo StockService, através do saldo agregado.
             */
            foreach ($quantidadesPorProduto as $produtoId => $quantidadeTotal) {
                $movimento = $stockService->registarMovimento([
                    'produto_id' => (int)$produtoId,
                    'quantidade' => -$quantidadeTotal,
                    'usuario_id' => $usuario_id,
                    'tipo' => 'venda',
                    'armazem_id' => $armazemId,
                    'referencia_tipo' => 'venda',
                    'referencia_id' => $vendaId,
                    'referencia_uuid' => $uuidVenda,
                    'venda_id' => $vendaId,
                    'venda_uuid' => $uuidVenda,
                    'autorizador_id' => $autorizadorId,
                    'autorizacao_validada' => $autorizacaoValidada,
                    'motivo_autorizacao' => 'Venda com stock negativo',
                    'observacao' => 'Saída por venda ' . $uuidVenda
                ]);

                if (empty($movimento['success'])) {
                    throw new RuntimeException('Não foi possível registar a saída de stock.');
                }
            }

            /*
             * 9. Fila de sincronização da venda.
             */
            $stockService->enfileirarRegisto(
                'vendas',
                $vendaId,
                $uuidVenda,
                'INSERT',
                [
                    'id' => $vendaId,
                    'codigo_venda' => $codigoVenda,
                    'uuid' => $uuidVenda,
                    'usuario_id' => $usuario_id,
                    'cliente_id' => $clienteId,
                    'sessao_id' => $sessaoId,
                    'subtotal' => $subtotal,
                    'desconto' => $descontoGlobal,
                    'imposto' => $imposto,
                    'total' => $total,
                    'metodo_pagamento' => $metodo,
                    'valor_recebido' => $valorPago,
                    'troco' => $troco,
                    'numero_referencia' => $numeroRef,
                    'observacao' => $observacao,
                    'created_at' => $dataHoraVenda,
                    'status' => 'concluida'
                ]
            );

            /*
             * 10. Fila de sincronização dos itens.
             */
            foreach ($itensParaFila as $itemFila) {
                $itemId = (int)$itemFila['id'];
                $itemUuid = (string)$itemFila['uuid'];

                $stockService->enfileirarRegisto(
                    'venda_itens',
                    $itemId,
                    $itemUuid,
                    'INSERT',
                    $itemFila
                );
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'venda_id' => $vendaId,
                'codigo_venda' => $codigoVenda,
                'data_hora_venda' => $dataHoraVenda,
                'uuid' => $uuidVenda,
                'valor_recebido' => $valorPago,
                'subtotal' => $subtotal,
                'desconto' => $descontoGlobal,
                'imposto' => $imposto,
                'total' => $total,
                'troco' => $troco,
                'metodo_pagamento' => $metodo,
                'itens' => $itensProcessados,
                'stock_autorizado' => $necessitaAutorizacao
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('[VENDA SERVICE] ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Não foi possível concluir a venda. Nenhuma alteração foi confirmada.',
                'error' => $e->getMessage()
            ];
        }
    }

    private function prepararEstruturaCodigoVenda(): void
    {
        $colunas = $this->pdo->query("PRAGMA table_info(vendas)")
            ->fetchAll(PDO::FETCH_ASSOC);

        $existeCodigo = false;

        foreach ($colunas as $coluna) {
            if (($coluna['name'] ?? '') === 'codigo_venda') {
                $existeCodigo = true;
                break;
            }
        }

        if (!$existeCodigo) {
            $this->pdo->exec("
                ALTER TABLE vendas ADD COLUMN codigo_venda TEXT
            ");
        }

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS sequencias_venda (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                usuario_id INTEGER NOT NULL,
                data_venda TEXT NOT NULL,
                ultimo_numero INTEGER NOT NULL DEFAULT 0,
                UNIQUE (usuario_id, data_venda)
            )
        ");

        $this->pdo->exec("
            CREATE UNIQUE INDEX IF NOT EXISTS idx_vendas_codigo_venda
            ON vendas(codigo_venda)
            WHERE codigo_venda IS NOT NULL
              AND codigo_venda <> ''
        ");
    }

    private function gerarUuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}