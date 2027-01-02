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

html,
body {
    margin: 0;
    padding: 0;
    font-family: Arial, Helvetica, sans-serif;
    color: #111;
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
    width: 65mm;
    height: 52mm;
    padding: 3mm;
    border: 1px solid #333;
    border-radius: 0;
    background: #fff;

    display: flex;
    flex-direction: column;
    justify-content: space-between;

    overflow: hidden;
    page-break-inside: avoid;
    break-inside: avoid;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 2mm;
    padding-bottom: 1.5mm;
    border-bottom: 1px solid #555;
}

.company {
    font-size: 8pt;
    font-weight: bold;
    letter-spacing: 0.7px;
}

.category {
    max-width: 29mm;
    font-size: 6.5pt;
    text-align: right;
    color: #333;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
}

.identification {
    text-align: center;
    margin-top: 1mm;
}

.product-name {
    font-size: 11pt;
    line-height: 1.15;
    font-weight: bold;
    text-transform: uppercase;
    text-align: center;

    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;

    overflow-wrap: anywhere;
}

.price-area {
    text-align: center;
    margin: 1mm 0;
}

.price-label {
    font-size: 7pt;
    letter-spacing: 1px;
    font-weight: bold;
}

.price {
    font-size: 21pt;
    font-weight: 900;
    line-height: 1.1;
    letter-spacing: -0.5px;
}

.currency {
    font-size: 8pt;
    font-weight: bold;
}

.barcode-area {
    text-align: center;
    margin-top: 1mm;
}

.barcode {
    display: block;
    width: 100%;
    height: 19px;
}

.barcode-number {
    font-size: 8pt;
    font-weight: bold;
    letter-spacing: 1px;
    margin-top: 1px;
}

.footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 1.5mm;
    border-top: 1px solid #777;
    font-size: 6pt;
    color: #333;
}

@media screen {
    body {
        padding: 8mm;
    }

    .label {
        margin-bottom: 0;
    }
}

@media print {
    html,
    body {
        width: 100%;
        background: #fff;
    }

    .wrap {
        gap: 6mm;
    }

    .label {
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