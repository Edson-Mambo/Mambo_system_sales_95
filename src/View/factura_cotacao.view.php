<?php
declare(strict_types=1);

session_start();

date_default_timezone_set('Africa/Maputo');

if (empty($_SESSION['logado']) || empty($_SESSION['usuario_id'])) {
    header('Location: ../client/auth/login.php');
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

use Dompdf\Dompdf;

$pdo = Database::conectarLocal();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/*
 * Histórico local de facturas.
 * Não altera a tabela de vendas.
 */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS facturas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        numero_factura TEXT,
        venda_id INTEGER NOT NULL,
        codigo_venda TEXT NOT NULL,
        tipo TEXT NOT NULL DEFAULT 'factura',
        empresa_nome TEXT NOT NULL,
        nuit TEXT,
        morada TEXT,
        contacto TEXT,
        email TEXT,
        subtotal REAL NOT NULL DEFAULT 0,
        desconto REAL NOT NULL DEFAULT 0,
        imposto REAL NOT NULL DEFAULT 0,
        total REAL NOT NULL DEFAULT 0,
        taxa_iva REAL NOT NULL DEFAULT 16,
        pdf_path TEXT,
        created_at TEXT NOT NULL
    )
");

/* Configurações locais */
$config = [];

$stmt = $pdo->query("SELECT chave, valor FROM configuracoes");

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $config[$row['chave']] = $row['valor'];
}

$empresa = [
    'nome_empresa'  => $config['nome_empresa'] ?? 'Mambo System Sales 95',
    'rua_avenida'   => $config['rua_avenida'] ?? '',
    'bairro'        => $config['bairro'] ?? '',
    'cidade'        => $config['cidade'] ?? '',
    'provincia'     => $config['provincia'] ?? '',
    'telefone'      => $config['telefone'] ?? '',
    'email_empresa' => $config['email_empresa'] ?? '',
    'nuit_empresa'  => $config['nuit_empresa'] ?? ''
];

$taxaIVA = (float)($config['iva_percentagem'] ?? 16);
$ivaActivo = (int)($config['iva_activo'] ?? 0) === 1;

$tipo = $_GET['tipo'] ?? $_POST['tipo'] ?? 'factura';
$vendaId = filter_var(
    $_GET['venda_id'] ?? $_POST['venda_id'] ?? null,
    FILTER_VALIDATE_INT
);

$erro = '';
$venda = null;
$produtos = [];
$facturaGerada = false;
$pdfUrl = '';

function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function dinheiro($valor): string
{
    return number_format((float)$valor, 2, ',', '.');
}

/* Pesquisa de vendas para facturação */
$pesquisa = trim((string)($_GET['q'] ?? ''));
$dataInicio = trim((string)($_GET['data_inicio'] ?? ''));
$dataFim = trim((string)($_GET['data_fim'] ?? ''));

$temPesquisa = (
    $pesquisa !== '' ||
    $dataInicio !== '' ||
    $dataFim !== ''
);

$resultadosPesquisa = [];

/*
 * Sem venda seleccionada e sem filtros:
 * carregar a última venda concluída do operador autenticado.
 */
if ((!$vendaId || $vendaId <= 0) && !$temPesquisa) {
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
    $ultimaVendaId = $stmtUltima->fetchColumn();

    if ($ultimaVendaId !== false) {
        $vendaId = (int)$ultimaVendaId;
    }
}

/* Pesquisar vendas históricas de todos os operadores */
if ($temPesquisa) {

    $sqlPesquisa = "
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

    $parametros = [];

    if ($pesquisa !== '') {
        if (ctype_digit($pesquisa)) {
            $sqlPesquisa .= "
                AND (
                    v.id = ?
                    OR v.codigo_venda LIKE ?
                )
            ";

            $parametros[] = (int)$pesquisa;
            $parametros[] = '%' . $pesquisa . '%';
        } else {
            $sqlPesquisa .= "
                AND v.codigo_venda LIKE ?
            ";

            $parametros[] = '%' . $pesquisa . '%';
        }
    }

    if (
        $dataInicio !== '' &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataInicio)
    ) {
        $dataValida = DateTime::createFromFormat('!Y-m-d', $dataInicio);

        if ($dataValida && $dataValida->format('Y-m-d') === $dataInicio) {
            $sqlPesquisa .= " AND v.created_at >= ?";
            $parametros[] = $dataInicio . ' 00:00:00';
        }
    }

    if (
        $dataFim !== '' &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFim)
    ) {
        $dataValida = DateTime::createFromFormat('!Y-m-d', $dataFim);

        if ($dataValida && $dataValida->format('Y-m-d') === $dataFim) {
            $sqlPesquisa .= " AND v.created_at <= ?";
            $parametros[] = $dataFim . ' 23:59:59';
        }
    }

    $sqlPesquisa .= "
        ORDER BY v.created_at DESC, v.id DESC
        LIMIT 100
    ";

    $stmtPesquisa = $pdo->prepare($sqlPesquisa);
    $stmtPesquisa->execute($parametros);

    $resultadosPesquisa = $stmtPesquisa->fetchAll(PDO::FETCH_ASSOC);
}

/* Buscar venda local */
if ($vendaId && $vendaId > 0) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM vendas
        WHERE id = ?
          AND deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([$vendaId]);
    $venda = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($venda) {
        $stmt = $pdo->prepare("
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

        $stmt->execute([$vendaId]);
        $produtos = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

/* Gerar factura */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['gerar_factura'])
) {
    if (!$venda) {
        $erro = 'Venda não encontrada. Não foi possível gerar a factura.';
    } elseif (!$produtos) {
        $erro = 'Esta venda não possui artigos registados.';
    } else {
        $empresaNome = trim($_POST['empresa_nome'] ?? '');
        $nuit = trim($_POST['nuit'] ?? '');
        $morada = trim($_POST['morada'] ?? '');
        $contacto = trim($_POST['contacto'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($empresaNome === '') {
            $erro = 'O nome do cliente é obrigatório.';
        } else {
            try {
                /*
                 * Valores fiscais são os da venda original.
                 * Nunca recalcular IVA retroactivamente.
                 */
                $subtotal = (float)$venda['subtotal'];
                $desconto = (float)$venda['desconto'];
                $imposto = (float)$venda['imposto'];
                $total = (float)$venda['total'];

                $codigoVenda = (string)(
                    $venda['codigo_venda'] ?? ('VENDA-' . $vendaId)
                );

                $dataDocumento = date('Y-m-d H:i:s');

                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO facturas (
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
                        taxa_iva,
                        created_at
                    ) VALUES (?, ?, 'factura', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $vendaId,
                    $codigoVenda,
                    $empresaNome,
                    $nuit,
                    $morada,
                    $contacto,
                    $email,
                    $subtotal,
                    $desconto,
                    $imposto,
                    $total,
                    $taxaIVA,
                    $dataDocumento
                ]);

                $facturaId = (int)$pdo->lastInsertId();

                $numeroFactura = 'FT-' . str_pad(
                    (string)$facturaId,
                    6,
                    '0',
                    STR_PAD_LEFT
                );

                $stmt = $pdo->prepare("
                    UPDATE facturas
                    SET numero_factura = ?
                    WHERE id = ?
                ");

                $stmt->execute([$numeroFactura, $facturaId]);

                $pdo->commit();

                /*
                 * Preparar PDF.
                 */
                $html = '<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<style>
body {
    font-family: DejaVu Sans, sans-serif;
    font-size: 11px;
    color: #222;
}
.header {
    text-align: center;
    border-bottom: 2px solid #0d6efd;
    padding-bottom: 12px;
}
h1 {
    color: #0d6efd;
    margin: 0 0 8px;
}
h3 {
    margin-top: 20px;
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}
th {
    background: #0d6efd;
    color: white;
    padding: 8px;
}
td {
    border: 1px solid #ddd;
    padding: 7px;
}
.valor {
    text-align: right;
}
.footer {
    text-align: center;
    margin-top: 30px;
    font-style: italic;
}
</style>
</head>
<body>';

                $html .= '<div class="header">';
                $html .= '<h1>' . h($empresa['nome_empresa']) . '</h1>';
                $html .= h($empresa['rua_avenida']) . ', ';
                $html .= h($empresa['bairro']) . ', ';
                $html .= h($empresa['cidade']) . ' - ';
                $html .= h($empresa['provincia']) . '<br>';
                $html .= 'Tel: ' . h($empresa['telefone']) . ' | ';
                $html .= 'Email: ' . h($empresa['email_empresa']) . '<br>';
                $html .= 'NUIT: ' . h($empresa['nuit_empresa']);
                $html .= '</div>';

                $html .= '<h3>FACTURA ' . h($numeroFactura) . '</h3>';
                $html .= '<p>';
                $html .= '<strong>Venda:</strong> ' . h($codigoVenda) . '<br>';
                $html .= '<strong>Data:</strong> ' . h(date('d/m/Y H:i', strtotime($dataDocumento)));
                $html .= '</p>';

                $html .= '<h3>Cliente</h3>';
                $html .= '<p><strong>' . h($empresaNome) . '</strong><br>';
                $html .= 'NUIT: ' . h($nuit) . '<br>';
                $html .= 'Morada: ' . h($morada) . '<br>';
                $html .= 'Contacto: ' . h($contacto) . '<br>';
                $html .= 'Email: ' . h($email) . '</p>';

                $html .= '<table><thead><tr>';
                $html .= '<th>Produto</th>';
                $html .= '<th>Quantidade</th>';
                $html .= '<th>Preço unitário</th>';
                $html .= '<th>Desconto</th>';
                $html .= '<th>Total</th>';
                $html .= '</tr></thead><tbody>';

                foreach ($produtos as $produto) {
                    $html .= '<tr>';
                    $html .= '<td>' . h($produto['nome_produto']) . '</td>';
                    $html .= '<td class="valor">' . h($produto['quantidade']) . '</td>';
                    $html .= '<td class="valor">' . dinheiro($produto['preco']) . '</td>';
                    $html .= '<td class="valor">' . dinheiro($produto['desconto']) . '</td>';
                    $html .= '<td class="valor">' . dinheiro($produto['subtotal']) . '</td>';
                    $html .= '</tr>';
                }

                $html .= '</tbody></table>';

                $html .= '<table>';
                $html .= '<tr><td>Subtotal</td><td class="valor">' . dinheiro($subtotal) . ' MZN</td></tr>';
                $html .= '<tr><td>Desconto</td><td class="valor">' . dinheiro($desconto) . ' MZN</td></tr>';

                $rotuloIVA = $taxaIVA > 0
                    ? 'IVA (' . dinheiro($taxaIVA) . '%)'
                    : 'IVA';

                $html .= '<tr><td>' . h($rotuloIVA) . '</td>';
                $html .= '<td class="valor">' . dinheiro($imposto) . ' MZN</td></tr>';

                $html .= '<tr><td><strong>TOTAL</strong></td>';
                $html .= '<td class="valor"><strong>' . dinheiro($total) . ' MZN</strong></td></tr>';
                $html .= '</table>';

                if (!$ivaActivo && $imposto == 0.0) {
                    $html .= '<p><small>IVA não aplicado nesta venda.</small></p>';
                }

                $html .= '<div class="footer">';
                $html .= h($config['mensagem_rodape'] ?? 'Obrigado pela preferência!');
                $html .= '</div></body></html>';

                $dompdf = new Dompdf();
                $dompdf->loadHtml($html, 'UTF-8');
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();

                $pdfDir = __DIR__ . '/../../public/pdf/facturas/';

                if (!is_dir($pdfDir)) {
                    if (!mkdir($pdfDir, 0775, true) && !is_dir($pdfDir)) {
                        throw new RuntimeException('Não foi possível criar a pasta de facturas.');
                    }
                }

                $pdfNome = 'factura_' . $facturaId . '.pdf';
                $pdfCaminho = $pdfDir . $pdfNome;

                if (file_put_contents($pdfCaminho, $dompdf->output()) === false) {
                    throw new RuntimeException('Não foi possível guardar o PDF.');
                }

                $stmt = $pdo->prepare("
                    UPDATE facturas
                    SET pdf_path = ?
                    WHERE id = ?
                ");

                $stmt->execute([$pdfNome, $facturaId]);

                $pdfUrl = 'pdf/facturas/' . rawurlencode($pdfNome);
                $facturaGerada = true;

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('[FACTURA LOCAL] ' . $e->getMessage());
                $erro = 'Não foi possível gerar a factura. Consulte o registo de erros.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Facturação | Mambo System Sales 95</title>
<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="container mt-4 mb-5">

<h4><?= h($empresa['nome_empresa']) ?> | Facturação</h4>

<a href="<?= htmlspecialchars($urlVoltar, ENT_QUOTES, 'UTF-8') ?>"
   class="btn btn-outline-secondary mb-3">
    ← <?= htmlspecialchars($textoVoltar, ENT_QUOTES, 'UTF-8') ?>
</a>

<?php if ($erro !== ''): ?>
    <div class="alert alert-danger"><?= h($erro) ?></div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <h5>Pesquisar vendas para facturação</h5>

    <form method="GET" action="factura_cotacao.php">
        <input type="hidden" name="tipo" value="factura">

        <div class="row g-2">
            <div class="col-md-4">
                <label class="form-label">Código da venda ou ID</label>
                <input
                    type="text"
                    name="q"
                    class="form-control"
                    value="<?= h($pesquisa) ?>"
                    placeholder="Ex.: NEI-VD-001 ou 9"
                >
            </div>

            <div class="col-md-3">
                <label class="form-label">Data inicial</label>
                <input
                    type="date"
                    name="data_inicio"
                    class="form-control"
                    value="<?= h($dataInicio) ?>"
                >
            </div>

            <div class="col-md-3">
                <label class="form-label">Data final</label>
                <input
                    type="date"
                    name="data_fim"
                    class="form-control"
                    value="<?= h($dataFim) ?>"
                >
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    Pesquisar
                </button>
            </div>
        </div>
    </form>

    <div class="mt-2">
        <a href="factura_cotacao.php?tipo=factura"
           class="btn btn-sm btn-outline-secondary">
            Limpar pesquisa
        </a>
    </div>

    <?php if ($temPesquisa): ?>

        <hr>

        <h6>Resultados da pesquisa</h6>

        <?php if (empty($resultadosPesquisa)): ?>

            <div class="alert alert-warning mb-0">
                Não foram encontradas vendas concluídas com os critérios indicados.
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
                                    <?= h($resultado['codigo_venda'] ?: $resultado['id']) ?>
                                    <small class="text-muted">
                                        (#<?= (int)$resultado['id'] ?>)
                                    </small>
                                </td>

                                <td><?= h($resultado['created_at']) ?></td>

                                <td><?= h($resultado['operador']) ?></td>

                                <td>
                                    <?= dinheiro($resultado['total']) ?> MZN
                                </td>

                                <td>
                                    <a
                                        href="factura_cotacao.php?tipo=factura&venda_id=<?= (int)$resultado['id'] ?>"
                                        class="btn btn-sm btn-success"
                                    >
                                        Seleccionar
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <small class="text-muted">
                São apresentados no máximo 100 resultados.
            </small>

        <?php endif; ?>

    <?php endif; ?>
</div>

<?php if ($facturaGerada): ?>

    <div class="alert alert-success">
        Factura <?= h($numeroFactura) ?> gerada com sucesso.
    </div>

    <div class="card p-3">
        <p><strong>Documento:</strong> <?= h($numeroFactura) ?></p>
        <p><strong>Venda:</strong> <?= h($venda['codigo_venda']) ?></p>
        <p><strong>Total:</strong> <?= dinheiro($venda['total']) ?> MZN</p>

        <a href="<?= h($pdfUrl) ?>"
           target="_blank"
           class="btn btn-primary">
            Abrir / Imprimir PDF
        </a>
    </div>

<?php elseif ($venda): ?>

    <div class="card p-3 mb-3">
        <h5>Venda <?= h($venda['codigo_venda'] ?? $venda['id']) ?></h5>
        <p class="mb-1">ID: <?= (int)$venda['id'] ?></p>
        <p class="mb-1">Subtotal: <?= dinheiro($venda['subtotal']) ?> MZN</p>
        <p class="mb-1">Desconto: <?= dinheiro($venda['desconto']) ?> MZN</p>
        <p class="mb-1">IVA registado: <?= dinheiro($venda['imposto']) ?> MZN</p>
        <p class="mb-0"><strong>Total: <?= dinheiro($venda['total']) ?> MZN</strong></p>
    </div>

    <div class="card p-3">
        <h5>Dados do cliente</h5>

        <form method="POST">
            <input type="hidden" name="venda_id" value="<?= (int)$venda['id'] ?>">
            <input type="hidden" name="tipo" value="factura">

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

            <button type="submit"
                    name="gerar_factura"
                    value="1"
                    class="btn btn-success w-100">
                Gerar Factura PDF
            </button>
        </form>
    </div>

<?php elseif ($vendaId): ?>

    <div class="alert alert-warning">
        Venda não encontrada na base de dados local.
    </div>

<?php else: ?>

    <div class="alert alert-info">
        Não existem vendas concluídas recentes para o operador autenticado.
        Utilize a pesquisa acima para localizar vendas de qualquer operador
        e de datas anteriores.
    </div>

<?php endif; ?>

</body>
</html>