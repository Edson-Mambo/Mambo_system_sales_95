<?php
declare(strict_types=1);


if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

date_default_timezone_set('Africa/Maputo');

if (empty($_SESSION['logado']) || empty($_SESSION['usuario_id'])) {
    header('Location: /Mambo_system_sales_95/client/auth/login.php');
    exit;
}

$usuarioSessaoId = (int) $_SESSION['usuario_id'];
$perfilSessao = strtolower(trim((string)($_SESSION['nivel_acesso'] ?? '')));

if ($perfilSessao === '') {
    $perfilSessao = strtolower(trim((string)($_SESSION['nivel'] ?? '')));
}

$destinosVoltar = [
    'admin'         => '/Mambo_system_sales_95/public/index_admin.php',
    'administrador' => '/Mambo_system_sales_95/public/index_admin.php',
    'gerente'       => '/Mambo_system_sales_95/public/index_gerente.php',
    'supervisor'    => '/Mambo_system_sales_95/public/index_supervisor.php',
    'caixa'         => '/Mambo_system_sales_95/client/pos/index.php'
];

$urlVoltar = $destinosVoltar[$perfilSessao] ?? '/Mambo_system_sales_95/client/pos/index.php';

$textoVoltar = $perfilSessao === 'caixa'
    ? 'Voltar ao POS'
    : 'Voltar ao menu';

require_once __DIR__ . '/../../client/config/database.php';
require_once __DIR__ . '/../../vendor/autoload.php';

$pdo = Database::conectarLocal();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function cotH($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function cotDinheiro($valor): string
{
    return number_format((float)$valor, 2, ',', '.');
}

/*
 * Tabelas locais de cotações.
 */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS cotacoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero_cotacao TEXT UNIQUE,
        venda_id INTEGER NULL,
        codigo_venda TEXT NULL,
        tipo TEXT NOT NULL DEFAULT 'manual',
        empresa_nome TEXT NOT NULL,
        nuit TEXT,
        morada TEXT,
        contacto TEXT,
        email TEXT,
        subtotal REAL NOT NULL DEFAULT 0,
        desconto REAL NOT NULL DEFAULT 0,
        imposto REAL NOT NULL DEFAULT 0,
        total REAL NOT NULL DEFAULT 0,
        pdf_path TEXT,
        created_at TEXT NOT NULL
    )
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS cotacao_itens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cotacao_id INTEGER NOT NULL,
        produto_id INTEGER NULL,
        produto TEXT NOT NULL,
        quantidade REAL NOT NULL,
        preco_unitario REAL NOT NULL,
        desconto REAL NOT NULL DEFAULT 0,
        subtotal REAL NOT NULL,
        created_at TEXT NOT NULL
    )
");

$pdo->exec("
    CREATE INDEX IF NOT EXISTS idx_cotacoes_venda
    ON cotacoes(venda_id)
");

$pdo->exec("
    CREATE INDEX IF NOT EXISTS idx_cotacao_itens_cotacao
    ON cotacao_itens(cotacao_id)
");

/*
 * Configurações da empresa.
 */
$config = [];

$stmtConfig = $pdo->query("
    SELECT chave, valor
    FROM configuracoes
");

foreach ($stmtConfig->fetchAll(PDO::FETCH_ASSOC) as $linha) {
    $config[$linha['chave']] = $linha['valor'];
}

$empresa = [
    'nome' => $config['nome_empresa'] ?? 'Mambo System Sales 95',
    'nuit' => $config['nuit_empresa'] ?? '',
    'morada' => trim(
        ($config['rua_avenida'] ?? '') . ', ' .
        ($config['bairro'] ?? '') . ', ' .
        ($config['cidade'] ?? '') . ', ' .
        ($config['provincia'] ?? '')
    ),
    'telefone' => $config['telefone'] ?? '',
    'email' => $config['email_empresa'] ?? '',
    'rodape' => $config['mensagem_rodape'] ?? 'Obrigado pela preferência!'
];

$erro = '';
$sucesso = '';
$pdfUrl = '';
$numeroCotacao = '';

if (!isset($_SESSION['cotacao_manual_itens'])) {
    $_SESSION['cotacao_manual_itens'] = [];
}

$modo = $_POST['modo'] ?? $_GET['modo'] ?? 'venda';

if (!in_array($modo, ['venda', 'manual'], true)) {
    $modo = 'venda';
}

$venda = null;
$produtos = [];
$resultadosPesquisa = [];
$manualItens = $_SESSION['cotacao_manual_itens'];

$pesquisa = trim($_GET['q'] ?? '');
$dataInicio = trim($_GET['data_inicio'] ?? '');
$dataFim = trim($_GET['data_fim'] ?? '');

$temPesquisa = (
    $pesquisa !== '' ||
    $dataInicio !== '' ||
    $dataFim !== ''
);

$vendaId = filter_var(
    $_POST['venda_id'] ?? $_GET['venda_id'] ?? null,
    FILTER_VALIDATE_INT
);

$vendaId = $vendaId !== false ? (int)$vendaId : 0;

/*
 * Pesquisa histórica de vendas.
 * Todos os operadores podem ser consultados.
 */
if ($modo === 'venda' && $temPesquisa) {

    $sql = "
        SELECT
            v.id,
            v.codigo_venda,
            v.created_at,
            v.total,
            v.usuario_id,
            COALESCE(u.nome, 'Utilizador não identificado') AS operador
        FROM vendas v
        LEFT JOIN usuarios u ON u.id = v.usuario_id
        WHERE v.status = 'concluida'
          AND v.deleted_at IS NULL
    ";

    $params = [];

    if ($pesquisa !== '') {
        $sql .= "
            AND (
                v.codigo_venda LIKE ?
                OR CAST(v.id AS TEXT) = ?
                OR v.numero_referencia LIKE ?
            )
        ";

        $params[] = '%' . $pesquisa . '%';
        $params[] = $pesquisa;
        $params[] = '%' . $pesquisa . '%';
    }

    if (
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio) &&
        DateTime::createFromFormat('!Y-m-d', $dataInicio)
    ) {
        $sql .= " AND v.created_at >= ?";
        $params[] = $dataInicio . ' 00:00:00';
    }

    if (
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim) &&
        DateTime::createFromFormat('!Y-m-d', $dataFim)
    ) {
        $sql .= " AND v.created_at <= ?";
        $params[] = $dataFim . ' 23:59:59';
    }

    $sql .= "
        ORDER BY v.created_at DESC, v.id DESC
        LIMIT 100
    ";

    $stmtPesquisa = $pdo->prepare($sql);
    $stmtPesquisa->execute($params);
    $resultadosPesquisa = $stmtPesquisa->fetchAll(PDO::FETCH_ASSOC);
}

/*
 * Sem venda seleccionada e sem pesquisa:
 * última venda concluída do operador autenticado.
 */
if ($modo === 'venda' && $vendaId <= 0 && !$temPesquisa) {

    $stmtUltima = $pdo->prepare("
        SELECT id
        FROM vendas
        WHERE usuario_id = ?
          AND status = 'concluida'
          AND deleted_at IS NULL
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");

    $stmtUltima->execute([$usuarioSessaoId]);
    $ultima = $stmtUltima->fetchColumn();

    if ($ultima !== false) {
        $vendaId = (int)$ultima;
    }
}

/*
 * Carregar venda e artigos originais.
 */
if ($modo === 'venda' && $vendaId > 0) {

    $stmtVenda = $pdo->prepare("
        SELECT *
        FROM vendas
        WHERE id = ?
          AND status = 'concluida'
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmtVenda->execute([$vendaId]);
    $venda = $stmtVenda->fetch(PDO::FETCH_ASSOC);

    if ($venda) {

        $stmtItens = $pdo->prepare("
            SELECT
                id,
                produto_id,
                nome_produto,
                quantidade,
                preco,
                desconto,
                subtotal
            FROM venda_itens
            WHERE venda_id = ?
              AND deleted_at IS NULL
            ORDER BY id ASC
        ");

        $stmtItens->execute([$vendaId]);
        $produtos = $stmtItens->fetchAll(PDO::FETCH_ASSOC);
    }
}

/*
 * Dados do cliente associado à venda, se existir.
 */
$cliente = [
    'nome' => '',
    'nuit' => '',
    'morada' => '',
    'contacto' => '',
    'email' => ''
];

if ($venda && !empty($venda['cliente_id'])) {

    $stmtCliente = $pdo->prepare("
        SELECT nome, nif, endereco, contacto, email
        FROM clientes
        WHERE id = ?
        LIMIT 1
    ");

    $stmtCliente->execute([(int)$venda['cliente_id']]);
    $dadosCliente = $stmtCliente->fetch(PDO::FETCH_ASSOC);

    if ($dadosCliente) {
        $cliente = [
            'nome' => $dadosCliente['nome'] ?? '',
            'nuit' => $dadosCliente['nif'] ?? '',
            'morada' => $dadosCliente['endereco'] ?? '',
            'contacto' => $dadosCliente['contacto'] ?? '',
            'email' => $dadosCliente['email'] ?? ''
        ];
    }
}

/*
 * Adicionar produto à cotação manual pelo código de barras.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['adicionar_produto']) &&
    $modo === 'manual'
) {
    $codigo = trim($_POST['codigo'] ?? '');
    $quantidade = (float)($_POST['quantidade'] ?? 0);

    if ($codigo === '' || $quantidade <= 0) {
        $erro = 'Indique um código de barras e uma quantidade válida.';
    } else {
        $stmtProduto = $pdo->prepare("
            SELECT id, nome, codigo_barra, preco
            FROM produtos
            WHERE codigo_barra = ?
              AND COALESCE(ativo, 1) = 1
              AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmtProduto->execute([$codigo]);
        $produto = $stmtProduto->fetch(PDO::FETCH_ASSOC);

        if (!$produto) {
            $erro = 'Produto não encontrado ou inactivo.';
        } else {
            $_SESSION['cotacao_manual_itens'][] = [
                'produto_id' => (int)$produto['id'],
                'codigo' => $produto['codigo_barra'],
                'nome' => $produto['nome'],
                'preco' => (float)$produto['preco'],
                'quantidade' => $quantidade,
                'desconto' => 0,
                'subtotal' => (float)$produto['preco'] * $quantidade
            ];

            $manualItens = $_SESSION['cotacao_manual_itens'];
        }
    }
}

/*
 * Remover artigo da cotação manual.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['remover_item']) &&
    $modo === 'manual'
) {
    $indice = filter_var($_POST['remover_item'], FILTER_VALIDATE_INT);

    if ($indice !== false && isset($_SESSION['cotacao_manual_itens'][$indice])) {
        array_splice($_SESSION['cotacao_manual_itens'], $indice, 1);
    }

    $manualItens = $_SESSION['cotacao_manual_itens'];
}

/*
 * Gerar cotação e PDF.
 */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['gerar_cotacao'])
) {
    $empresaNome = trim($_POST['empresa_nome'] ?? '');
    $nuit = trim($_POST['nuit'] ?? '');
    $morada = trim($_POST['morada'] ?? '');
    $contacto = trim($_POST['contacto'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $tipoDocumento = $modo;
    $itensDocumento = [];
    $subtotal = 0.0;
    $desconto = 0.0;
    $imposto = 0.0;
    $total = 0.0;
    $codigoVenda = null;
    $vendaDocumentoId = null;

    if ($empresaNome === '') {
        $erro = 'O nome do cliente é obrigatório.';
    } elseif ($modo === 'venda') {

        if (!$venda || empty($produtos)) {
            $erro = 'Venda não encontrada ou sem artigos registados.';
        } else {
            $subtotal = (float)$venda['subtotal'];
            $desconto = (float)$venda['desconto'];
            $imposto = (float)$venda['imposto'];
            $total = (float)$venda['total'];
            $codigoVenda = (string)($venda['codigo_venda'] ?? '');
            $vendaDocumentoId = (int)$venda['id'];

            foreach ($produtos as $item) {
                $itensDocumento[] = [
                    'produto_id' => (int)$item['produto_id'],
                    'produto' => $item['nome_produto'],
                    'quantidade' => (float)$item['quantidade'],
                    'preco_unitario' => (float)$item['preco'],
                    'desconto' => (float)$item['desconto'],
                    'subtotal' => (float)$item['subtotal']
                ];
            }
        }

    } else {

        $manualItens = $_SESSION['cotacao_manual_itens'];

        if (empty($manualItens)) {
            $erro = 'Adicione pelo menos um produto à cotação.';
        } else {
            foreach ($manualItens as $item) {
                $linhaSubtotal = (float)$item['subtotal'];

                $subtotal += $linhaSubtotal;
                $itensDocumento[] = [
                    'produto_id' => (int)$item['produto_id'],
                    'produto' => $item['nome'],
                    'quantidade' => (float)$item['quantidade'],
                    'preco_unitario' => (float)$item['preco'],
                    'desconto' => (float)$item['desconto'],
                    'subtotal' => $linhaSubtotal
                ];
            }

            $total = $subtotal;
        }
    }

    if ($erro === '') {
        try {
            $dataDocumento = date('Y-m-d H:i:s');

            $pdo->beginTransaction();

            $stmtInsert = $pdo->prepare("
                INSERT INTO cotacoes (
                    venda_id,
                    codigo_venda,
                    tipo,
                    empresa_nome,
                    nuit,
                    morada,
                    contacto,
                    email,
                    subtotal,
                    desconto,
                    imposto,
                    total,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmtInsert->execute([
                $vendaDocumentoId,
                $codigoVenda,
                $tipoDocumento,
                $empresaNome,
                $nuit,
                $morada,
                $contacto,
                $email,
                $subtotal,
                $desconto,
                $imposto,
                $total,
                $dataDocumento
            ]);

            $cotacaoId = (int)$pdo->lastInsertId();

            $numeroCotacao = 'COT-' . str_pad(
                (string)$cotacaoId,
                6,
                '0',
                STR_PAD_LEFT
            );

            $stmtNumero = $pdo->prepare("
                UPDATE cotacoes
                SET numero_cotacao = ?
                WHERE id = ?
            ");

            $stmtNumero->execute([$numeroCotacao, $cotacaoId]);

            $stmtItem = $pdo->prepare("
                INSERT INTO cotacao_itens (
                    cotacao_id,
                    produto_id,
                    produto,
                    quantidade,
                    preco_unitario,
                    desconto,
                    subtotal,
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($itensDocumento as $item) {
                $stmtItem->execute([
                    $cotacaoId,
                    $item['produto_id'],
                    $item['produto'],
                    $item['quantidade'],
                    $item['preco_unitario'],
                    $item['desconto'],
                    $item['subtotal'],
                    $dataDocumento
                ]);
            }

            $pdo->commit();

            /*
             * Criar PDF.
             */
            $html = '<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
.header { text-align: center; border-bottom: 2px solid #198754; padding-bottom: 12px; }
h1 { color: #198754; margin-bottom: 8px; }
h3 { margin-top: 20px; }
table { width: 100%; border-collapse: collapse; margin-top: 15px; }
th { background: #198754; color: white; padding: 8px; }
td { border: 1px solid #ddd; padding: 7px; }
.valor { text-align: right; }
.footer { text-align: center; margin-top: 30px; font-style: italic; }
</style>
</head>
<body>';

            $html .= '<div class="header">';
            $html .= '<h1>' . cotH($empresa['nome']) . '</h1>';
            $html .= cotH($empresa['morada']) . '<br>';
            $html .= 'Tel: ' . cotH($empresa['telefone']) . ' | ';
            $html .= 'Email: ' . cotH($empresa['email']) . '<br>';
            $html .= 'NUIT: ' . cotH($empresa['nuit']);
            $html .= '</div>';

            $html .= '<h3>COTAÇÃO ' . cotH($numeroCotacao) . '</h3>';
            $html .= '<p><strong>Data:</strong> ' .
                cotH(date('d/m/Y H:i', strtotime($dataDocumento))) . '<br>';

            if ($codigoVenda !== null) {
                $html .= '<strong>Venda de origem:</strong> ' . cotH($codigoVenda) . '<br>';
            }

            $html .= '</p>';

            $html .= '<h3>Cliente</h3>';
            $html .= '<p><strong>' . cotH($empresaNome) . '</strong><br>';
            $html .= 'NUIT: ' . cotH($nuit) . '<br>';
            $html .= 'Morada: ' . cotH($morada) . '<br>';
            $html .= 'Contacto: ' . cotH($contacto) . '<br>';
            $html .= 'Email: ' . cotH($email) . '</p>';

            $html .= '<table><thead><tr>';
            $html .= '<th>Produto</th><th>Quantidade</th>';
            $html .= '<th>Preço unitário</th><th>Desconto</th><th>Total</th>';
            $html .= '</tr></thead><tbody>';

            foreach ($itensDocumento as $item) {
                $html .= '<tr>';
                $html .= '<td>' . cotH($item['produto']) . '</td>';
                $html .= '<td class="valor">' . cotH($item['quantidade']) . '</td>';
                $html .= '<td class="valor">' . cotDinheiro($item['preco_unitario']) . '</td>';
                $html .= '<td class="valor">' . cotDinheiro($item['desconto']) . '</td>';
                $html .= '<td class="valor">' . cotDinheiro($item['subtotal']) . '</td>';
                $html .= '</tr>';
            }

            $html .= '</tbody></table>';

            $html .= '<table>';
            $html .= '<tr><td>Subtotal</td><td class="valor">' . cotDinheiro($subtotal) . ' MZN</td></tr>';
            $html .= '<tr><td>Desconto</td><td class="valor">' . cotDinheiro($desconto) . ' MZN</td></tr>';
            $html .= '<tr><td>IVA registado</td><td class="valor">' . cotDinheiro($imposto) . ' MZN</td></tr>';
            $html .= '<tr><td><strong>TOTAL</strong></td><td class="valor"><strong>' . cotDinheiro($total) . ' MZN</strong></td></tr>';
            $html .= '</table>';

            $html .= '<p>Esta cotação não constitui factura nem regista uma venda.</p>';
            $html .= '<div class="footer">' . cotH($empresa['rodape']) . '</div>';
            $html .= '<script src="../bootstrap/bootstrap-5.3.3/js/bootstrap.bundle.min.js"></script>
</body></html>';

            $dompdf = new \Dompdf\Dompdf();
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $pdfDir = __DIR__ . '/../../public/pdf/cotacoes/';

            if (!is_dir($pdfDir)) {
                if (!mkdir($pdfDir, 0775, true) && !is_dir($pdfDir)) {
                    throw new RuntimeException('Não foi possível criar a pasta de cotações.');
                }
            }

            $pdfNome = 'cotacao_' . $cotacaoId . '.pdf';
            $pdfCaminho = $pdfDir . $pdfNome;

            if (file_put_contents($pdfCaminho, $dompdf->output()) === false) {
                throw new RuntimeException('Não foi possível guardar o PDF.');
            }

            $stmtPdf = $pdo->prepare("
                UPDATE cotacoes
                SET pdf_path = ?
                WHERE id = ?
            ");

            $stmtPdf->execute([$pdfNome, $cotacaoId]);

            $baseUrl = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
            $pdfUrl = $baseUrl . '/pdf/cotacoes/' . rawurlencode($pdfNome);

            $sucesso = 'Cotação ' . $numeroCotacao . ' gerada com sucesso.';

            if ($modo === 'manual') {
                $_SESSION['cotacao_manual_itens'] = [];
                $manualItens = [];
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('[COTACAO LOCAL] ' . $e->getMessage());
            $erro = 'Não foi possível gerar a cotação. Consulte o registo de erros.';
        }
    }
}

$manualItens = $_SESSION['cotacao_manual_itens'];
$totalManual = 0.0;

foreach ($manualItens as $item) {
    $totalManual += (float)$item['subtotal'];
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Cotações | Mambo System Sales 95</title>
<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container mt-4 mb-5">

<h4><?= cotH($empresa['nome']) ?> | Cotações</h4>

<a href="<?= htmlspecialchars($urlVoltar, ENT_QUOTES, 'UTF-8') ?>"
   class="btn btn-outline-secondary mb-3">
    <?= htmlspecialchars($textoVoltar, ENT_QUOTES, 'UTF-8') ?>
</a>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= cotH($erro) ?></div>
<?php endif; ?>

<?php if ($sucesso !== ''): ?>
    <div class="alert alert-success">
        <?= cotH($sucesso) ?>
        <div class="mt-2">
            <a href="<?= cotH($pdfUrl) ?>" target="_blank" class="btn btn-primary">
                Abrir / Imprimir PDF
            </a>
        </div>
    </div>
<?php endif; ?>

<div class="mb-3">
    <a href="cotacao.php?modo=venda"
       class="btn <?= $modo === 'venda' ? 'btn-success' : 'btn-outline-success' ?>">
        Cotação de venda
    </a>

    <a href="cotacao.php?modo=manual"
       class="btn <?= $modo === 'manual' ? 'btn-success' : 'btn-outline-success' ?>">
        Cotação manual
    </a>
</div>

<?php if ($modo === 'venda'): ?>

<div class="card p-3 mb-3">
    <h5>Pesquisar vendas concluídas</h5>

    <form method="GET" action="cotacao.php">
        <input type="hidden" name="modo" value="venda">

        <div class="row g-2">
            <div class="col-md-4">
                <label class="form-label">Código, referência ou ID da venda</label>
                <input type="text" name="q" class="form-control"
                       value="<?= cotH($pesquisa) ?>"
                       placeholder="Ex.: NEI-VD-001 ou 10">
            </div>

            <div class="col-md-3">
                <label class="form-label">Data inicial</label>
                <input type="date" name="data_inicio" class="form-control"
                       value="<?= cotH($dataInicio) ?>">
            </div>

            <div class="col-md-3">
                <label class="form-label">Data final</label>
                <input type="date" name="data_fim" class="form-control"
                       value="<?= cotH($dataFim) ?>">
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    Pesquisar
                </button>
            </div>
        </div>
    </form>

    <a href="cotacao.php?modo=venda" class="btn btn-sm btn-outline-secondary mt-2">
        Limpar pesquisa
    </a>

    <?php if ($temPesquisa): ?>
        <hr>
        <h6>Resultados</h6>

        <?php if (!$resultadosPesquisa): ?>
            <div class="alert alert-warning mb-0">
                Não foram encontradas vendas com os critérios indicados.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm table-striped table-bordered align-middle">
                    <thead>
                    <tr>
                        <th>Código / ID</th>
                        <th>Data</th>
                        <th>Operador</th>
                        <th>Total</th>
                        <th>Acção</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($resultadosPesquisa as $resultado): ?>
                        <tr>
                            <td>
                                <?= cotH($resultado['codigo_venda'] ?: $resultado['id']) ?>
                                <small class="text-muted">
                                    (#<?= (int)$resultado['id'] ?>)
                                </small>
                            </td>
                            <td><?= cotH($resultado['created_at']) ?></td>
                            <td><?= cotH($resultado['operador']) ?></td>
                            <td><?= cotDinheiro($resultado['total']) ?> MZN</td>
                            <td>
                                <a class="btn btn-sm btn-success"
                                   href="cotacao.php?modo=venda&venda_id=<?= (int)$resultado['id'] ?>">
                                    Seleccionar
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <small class="text-muted">Máximo de 100 resultados.</small>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($venda): ?>

<div class="card p-3 mb-3">
    <h5>Venda <?= cotH($venda['codigo_venda'] ?? $venda['id']) ?></h5>
    <p class="mb-1">ID: <?= (int)$venda['id'] ?></p>
    <p class="mb-1">Subtotal: <?= cotDinheiro($venda['subtotal']) ?> MZN</p>
    <p class="mb-1">Desconto: <?= cotDinheiro($venda['desconto']) ?> MZN</p>
    <p class="mb-1">IVA registado: <?= cotDinheiro($venda['imposto']) ?> MZN</p>
    <p class="mb-0"><strong>Total: <?= cotDinheiro($venda['total']) ?> MZN</strong></p>
</div>

<div class="card p-3">
    <h5>Dados do cliente</h5>

    <form method="POST" action="cotacao.php?modo=venda&venda_id=<?= (int)$venda['id'] ?>">
        <input type="hidden" name="modo" value="venda">
        <input type="hidden" name="venda_id" value="<?= (int)$venda['id'] ?>">

        <div class="mb-3">
            <label class="form-label">Nome / Empresa *</label>
            <input class="form-control" name="empresa_nome" required
                   value="<?= cotH($cliente['nome']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">NUIT</label>
            <input class="form-control" name="nuit" value="<?= cotH($cliente['nuit']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Morada</label>
            <input class="form-control" name="morada" value="<?= cotH($cliente['morada']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Contacto</label>
            <input class="form-control" name="contacto" value="<?= cotH($cliente['contacto']) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Email</label>
            <input class="form-control" type="email" name="email"
                   value="<?= cotH($cliente['email']) ?>">
        </div>

        <button type="submit" name="gerar_cotacao" value="1"
                class="btn btn-success w-100">
            Gerar Cotação PDF
        </button>
    </form>
</div>

<?php elseif ($vendaId > 0): ?>

<div class="alert alert-warning">
    Venda não encontrada ou não está concluída.
</div>

<?php elseif (!$temPesquisa): ?>

<div class="alert alert-info">
    Não existem vendas concluídas recentes para o operador.
    Utilize a pesquisa para localizar vendas de qualquer operador.
</div>

<?php endif; ?>

<?php else: ?>

<div class="card p-3 mb-3">
    <h5>Adicionar produtos</h5>

    <form method="POST" action="cotacao.php?modo=manual">
        <input type="hidden" name="modo" value="manual">

        <div class="row g-2">
            <div class="col-md-7">
                <label class="form-label">Código de barras</label>
                <input type="text" name="codigo" class="form-control"
                       autofocus required>
            </div>

            <div class="col-md-3">
                <label class="form-label">Quantidade</label>
                <input type="number" name="quantidade" class="form-control"
                       min="0.01" step="0.01" value="1" required>
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" name="adicionar_produto" value="1"
                        class="btn btn-primary w-100">
                    Adicionar
                </button>
            </div>
        </div>
    </form>
</div>

<div class="card p-3 mb-3">
    <h5>Artigos da cotação</h5>

    <?php if (!$manualItens): ?>
        <div class="alert alert-info mb-0">
            Ainda não foram adicionados produtos.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead>
                <tr>
                    <th>Produto</th>
                    <th>Quantidade</th>
                    <th>Preço unitário</th>
                    <th>Total</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($manualItens as $i => $item): ?>
                    <tr>
                        <td><?= cotH($item['nome']) ?></td>
                        <td><?= cotH($item['quantidade']) ?></td>
                        <td><?= cotDinheiro($item['preco']) ?> MZN</td>
                        <td><?= cotDinheiro($item['subtotal']) ?> MZN</td>
                        <td>
                            <form method="POST" action="cotacao.php?modo=manual">
                                <input type="hidden" name="modo" value="manual">
                                <button type="submit" name="remover_item"
                                        value="<?= (int)$i ?>"
                                        class="btn btn-sm btn-danger">
                                    Remover
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <h5 class="text-end">
            Total: <?= cotDinheiro($totalManual) ?> MZN
        </h5>
    <?php endif; ?>
</div>

<div class="card p-3">
    <h5>Dados do cliente</h5>

    <form method="POST" action="cotacao.php?modo=manual">
        <input type="hidden" name="modo" value="manual">

        <div class="mb-3">
            <label class="form-label">Nome / Empresa *</label>
            <input class="form-control" name="empresa_nome" required>
        </div>

        <div class="mb-3">
            <label class="form-label">NUIT</label>
            <input class="form-control" name="nuit">
        </div>

        <div class="mb-3">
            <label class="form-label">Morada</label>
            <input class="form-control" name="morada">
        </div>

        <div class="mb-3">
            <label class="form-label">Contacto</label>
            <input class="form-control" name="contacto">
        </div>

        <div class="mb-3">
            <label class="form-label">Email</label>
            <input class="form-control" type="email" name="email">
        </div>

        <button type="submit" name="gerar_cotacao" value="1"
                class="btn btn-success w-100"
                <?= !$manualItens ? 'disabled' : '' ?>>
            Gerar Cotação PDF
        </button>
    </form>
</div>

<?php endif; ?>

<script src="../bootstrap/bootstrap-5.3.3/js/bootstrap.bundle.min.js"></script>
</body>
</html>
