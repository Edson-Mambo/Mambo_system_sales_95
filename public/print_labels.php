<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../config/database.php';

$pdo = Database::conectar();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$qtd = filter_input(INPUT_GET, 'qtd', FILTER_VALIDATE_INT);

$id = $id ?: 0;
$qtd = max(1, min(40, $qtd ?: 1));

if ($id <= 0) {
    http_response_code(400);
    die('Identificador de produto inválido.');
}

$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.nome,
        p.preco,
        p.codigo_barra,
        p.ativo,
        p.deleted_at,
        c.nome AS categoria_nome
    FROM produtos p
    LEFT JOIN categorias c ON c.id = p.categoria_id
    WHERE p.id = ?
      AND p.ativo = 1
      AND p.deleted_at IS NULL
    LIMIT 1
");

$stmt->execute([$id]);
$produto = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$produto) {
    http_response_code(404);
    die('Produto não encontrado ou inactivo.');
}

$esc = static function ($valor): string {
    return htmlspecialchars(
        (string)($valor ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$dataHoje = date('d/m/Y');
$semanaAno = date('W');
$preco = number_format((float)$produto['preco'], 2, ',', '.');
$nomeEmpresa = 'MAMBO SYSTEM';
?>

<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Etiqueta - <?= $esc($produto['nome']) ?></title>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

<style>
@page {
    size: A4;
    margin: 8mm;
}

* {
    box-sizing: border-box;
}

html, body {
    margin: 0;
    padding: 0;
    font-family: "Arial", "Helvetica", sans-serif;
    color: #171717;
    background: #fff;
}

.wrap {
    display: grid;
    grid-template-columns: repeat(3, 65mm);
    grid-auto-rows: 52mm;
    gap: 6mm;
    justify-content: center;
    align-content: start;
}

.label {
    position: relative;
    width: 65mm;
    height: 52mm;
    padding: 2.7mm;
    border: 1.2px solid #222;
    outline: 0.5px solid #777;
    outline-offset: -2.1mm;
    background: #fff;

    display: flex;
    flex-direction: column;
    justify-content: space-between;

    overflow: hidden;
    page-break-inside: avoid;
    break-inside: avoid;
}

/* CABEÇALHO */
.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 2mm;
    padding: 0 0 1.5mm;
    border-bottom: 1px solid #333;
}

.company {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 8.5pt;
    font-weight: bold;
    letter-spacing: 1.1px;
    white-space: nowrap;
}

.category {
    max-width: 27mm;
    font-family: Arial, sans-serif;
    font-size: 6pt;
    text-transform: uppercase;
    letter-spacing: 0.35px;
    text-align: right;
    color: #444;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

/* NOME DO PRODUTO */
.identification {
    text-align: center;
    padding: 1mm 1mm 0;
}

.product-name {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 11pt;
    font-weight: bold;
    line-height: 1.12;
    text-transform: uppercase;
    text-align: center;

    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}

/* PREÇO */
.price-area {
    text-align: center;
    border: 1px double #222;
    padding: 1mm 1mm 0.8mm;
    margin: 0.5mm 2mm;
    background: #fff;
}

.price-label {
    font-family: Arial, sans-serif;
    font-size: 6pt;
    font-weight: bold;
    letter-spacing: 1.8px;
    color: #444;
}

.price {
    font-family: Georgia, "Times New Roman", serif;
    font-size: 22pt;
    font-weight: bold;
    line-height: 1.05;
    letter-spacing: -0.6px;
    color: #000;
}

.currency {
    font-family: Arial, sans-serif;
    font-size: 7pt;
    font-weight: bold;
    letter-spacing: 1.5px;
}

/* CÓDIGO DE BARRAS */
.barcode-area {
    text-align: center;
    padding: 0 2mm;
}

.barcode {
    display: block;
    width: 100%;
    height: 19px;
}

.barcode-number {
    font-family: "Courier New", monospace;
    font-size: 7.5pt;
    font-weight: bold;
    letter-spacing: 1.3px;
    margin-top: 0.5mm;
}

/* RODAPÉ */
.footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top: 1px solid #333;
    padding-top: 1mm;
    font-family: Arial, sans-serif;
    font-size: 5.8pt;
    font-weight: bold;
    letter-spacing: 0.3px;
    color: #444;
}

@media screen {
    body {
        padding: 8mm;
        background: #e9e9e9;
    }

    .label {
        box-shadow: 0 2px 7px rgba(0,0,0,0.16);
    }
}

@media print {
    html, body {
        width: 100%;
        background: #fff;
    }

    body {
        padding: 0;
    }

    .label {
        box-shadow: none;
        print-color-adjust: exact;
        -webkit-print-color-adjust: exact;
    }
}
</style>
</head>

<body>

<div class="wrap">

<?php for ($i = 0; $i < $qtd; $i++): ?>

    <div class="label">

        <div class="header">
            <div class="company"><?= $esc($nomeEmpresa) ?></div>
            <div class="category">
                <?= $esc($produto['categoria_nome'] ?? 'Sem categoria') ?>
            </div>
        </div>

        <div class="identification">
            <div class="product-name">
                <?= $esc($produto['nome']) ?>
            </div>
        </div>

        <div class="price-area">
            <div class="price-label">PREÇO</div>
            <div class="price"><?= $esc($preco) ?></div>
            <div class="currency">MZN</div>
        </div>

        <div class="barcode-area">
            <?php if (!empty($produto['codigo_barra'])): ?>
                <svg class="barcode"
                     jsbarcode-format="CODE128"
                     jsbarcode-value="<?= $esc($produto['codigo_barra']) ?>"
                     jsbarcode-displayValue="false"
                     jsbarcode-margin="0"
                     jsbarcode-height="32">
                </svg>

                <div class="barcode-number">
                    <?= $esc($produto['codigo_barra']) ?>
                </div>
            <?php else: ?>
                <div class="barcode-number">SEM CÓDIGO DE BARRAS</div>
            <?php endif; ?>
        </div>

        <div class="footer">
            <span>MAMBO SYSTEM 95</span>
            <span><?= $esc($dataHoje) ?></span>
        </div>

    </div>

<?php endfor; ?>

</div>

<script>
window.addEventListener('load', function () {
    if (typeof JsBarcode !== 'undefined') {
        JsBarcode('.barcode').init();
    }

    setTimeout(function () {
        window.print();
    }, 500);
});
</script>

</body>
</html>