<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once "../middleware/auth.php";

requireRole(['admin', 'gerente', 'supervisor']);

/* =========================
   VOLTAR ERP
========================= */
$nivel = $_SESSION['nivel_acesso'] ?? '';

$rotas = [
    'admin' => 'index_admin.php',
    'gerente' => 'index_gerente.php',
    'supervisor' => 'index_supervisor.php'
];

$voltar = $rotas[$nivel] ?? 'index.php';
?>

<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Gerador de Etiquetas | Mambo System 95</title>

<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">

<style>
/* MAMBO_LABEL_CLASSICO_20270102 */

:root {
    --mambo-dark: #171717;
    --mambo-text: #252525;
    --mambo-muted: #6b7280;
    --mambo-border: #dedede;
    --mambo-bg: #f3f4f6;
    --mambo-white: #ffffff;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--mambo-bg);
    color: var(--mambo-text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
}

.topbar {
    background: var(--mambo-dark);
    color: var(--mambo-white);
    padding: 17px 26px;
    border-bottom: 3px solid #444444;
}

.topbar-inner {
    max-width: 1180px;
    margin: auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}

.brand {
    font-size: 18px;
    font-weight: 800;
    letter-spacing: .8px;
}

.brand small {
    display: block;
    color: #bdbdbd;
    font-size: 11px;
    font-weight: 400;
    letter-spacing: .2px;
    margin-top: 3px;
}

.btn-back {
    color: #ffffff;
    border: 1px solid #777777;
    border-radius: 5px;
    padding: 8px 14px;
    text-decoration: none;
    font-size: 13px;
    white-space: nowrap;
}

.btn-back:hover {
    background: #333333;
    color: #ffffff;
}

.page-container {
    max-width: 1180px;
    margin: 30px auto;
    padding: 0 18px 30px;
}

.page-heading {
    margin-bottom: 23px;
}

.page-heading h1 {
    font-size: 25px;
    font-weight: 700;
    margin: 0 0 6px;
    color: #202020;
}

.page-heading p {
    color: var(--mambo-muted);
    margin: 0;
    font-size: 13px;
}

.card-erp {
    background: var(--mambo-white);
    border: 1px solid var(--mambo-border);
    border-radius: 7px;
    padding: 23px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,.035);
}

.card-title {
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 7px;
    color: #202020;
}

.card-description {
    color: var(--mambo-muted);
    font-size: 12px;
    margin-bottom: 19px;
}

.search-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 145px;
    gap: 12px;
    align-items: end;
}

.form-label {
    font-weight: 600;
    color: #383838;
    font-size: 13px;
    margin-bottom: 7px;
}

.form-control {
    border: 1px solid #cfd2d6;
    border-radius: 5px;
    padding: 11px 12px;
    font-size: 14px;
    box-shadow: none;
}

.form-control:focus {
    border-color: #555555;
    box-shadow: 0 0 0 3px rgba(0,0,0,.07);
}

textarea.form-control {
    resize: vertical;
    min-height: 105px;
}

.btn-mambo {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    min-height: 42px;
    border-radius: 5px;
    padding: 10px 16px;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    border: 1px solid var(--mambo-dark);
    background: var(--mambo-dark);
    color: #ffffff;
    cursor: pointer;
    transition: background .15s ease;
}

.btn-mambo:hover {
    background: #3a3a3a;
    border-color: #3a3a3a;
    color: #ffffff;
}

.btn-mambo-outline {
    background: #ffffff;
    color: #222222;
    border: 1px solid #777777;
}

.btn-mambo-outline:hover {
    background: #eeeeee;
    color: #111111;
    border-color: #555555;
}

.result-box {
    display: none;
    margin-top: 18px;
    padding: 17px;
    border: 1px solid #d8d8d8;
    border-left: 4px solid #333333;
    border-radius: 5px;
    background: #f8f8f8;
    line-height: 1.9;
}

.result-box strong {
    font-size: 15px;
}

.actions-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.action-card {
    display: flex;
    flex-direction: column;
    min-height: 100%;
}

.action-card .btn-mambo {
    width: 100%;
    margin-top: auto;
}

.helper-text {
    color: var(--mambo-muted);
    font-size: 12px;
    margin-top: 9px;
}

.footer {
    text-align: center;
    color: #858585;
    font-size: 11px;
    padding: 12px;
}

@media (max-width: 700px) {
    .topbar {
        padding: 14px 16px;
    }

    .page-container {
        margin-top: 20px;
        padding: 0 12px 24px;
    }

    .page-heading h1 {
        font-size: 21px;
    }

    .actions-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .search-layout {
        grid-template-columns: 1fr;
    }

    .card-erp {
        padding: 17px;
    }
}

@media print {
    .topbar,
    .page-container,
    .footer {
        display: none !important;
    }
}

/* FIM MAMBO_LABEL_CLASSICO */
</style>
</head>

<body>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand">
            MAMBO SYSTEM 95
            <small>Gestão Comercial e Ponto de Venda</small>
        </div>

        <a href="<?= htmlspecialchars($voltar, ENT_QUOTES, 'UTF-8') ?>" class="btn-back">
            Voltar ao Painel
        </a>
    </div>
</header>

<main class="page-container">

    <div class="page-heading">
        <h1>Gerador de Etiquetas</h1>
        <p>Pesquisa, identificação e impressão de etiquetas de produtos.</p>
    </div>

    <!-- PESQUISA DE PRODUTO -->
    <section class="card-erp">
        <h2 class="card-title">Buscar Produto</h2>
        <p class="card-description">
            Pesquise um produto pelo SKU ou pelo código de barras.
        </p>

        <div class="search-layout">
            <div>
                <label for="sku" class="form-label">SKU ou código de barras</label>
                <input
                    type="text"
                    id="sku"
                    class="form-control"
                    placeholder="Digite o SKU ou código de barras"
                    autocomplete="off"
                    onkeydown="if(event.key === 'Enter') buscarProduto()">
            </div>

            <button type="button" class="btn-mambo" onclick="buscarProduto()">
                Pesquisar Produto
            </button>
        </div>

                <div id="sugestoesProduto"
             class="result-box"
             style="display:none; margin-top:8px;">
        </div>
<div id="produtoInfo" class="result-box"></div>
    </section>

    <!-- OPERACOES DE IMPRESSAO -->
    <div class="actions-grid">

        <section class="card-erp action-card">
            <h2 class="card-title">Gerar Etiqueta Individual</h2>
            <p class="card-description">
                Imprima uma etiqueta para o produto seleccionado na pesquisa.
            </p>

            <button type="button" class="btn-mambo" onclick="gerarLabel(1)">
                Gerar 1 Etiqueta
            </button>
        </section>

        <section class="card-erp action-card">
            <h2 class="card-title">Gerar Etiquetas em Lote</h2>
            <p class="card-description">
                Introduza vários códigos para gerar etiquetas numa única operação.
            </p>

            <label for="skus" class="form-label">
                Códigos dos produtos
            </label>

            <textarea
                id="skus"
                class="form-control"
                rows="4"
                placeholder="Exemplo: 12345, 67890, 11122"></textarea>

            <div class="helper-text">
                Separe os códigos por vírgula.
            </div>

            <button
                type="button"
                class="btn-mambo btn-mambo-outline mt-3"
                onclick="gerarMultiplosSKUs()">
                Gerar Etiquetas A4
            </button>
        </section>

    </div>

    <div class="footer">
        Mambo System 95 &copy; <?= date('Y') ?> — Gestão de Etiquetas
    </div>

</main>

<script>
let produtoAtual = null;
let temporizadorPesquisa = null;
let ultimaPesquisa = '';

function escaparHTML(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, function (c) {
        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[c];
    });
}

function mostrarSugestoes(produtos) {
    const caixa = document.getElementById('sugestoesProduto');

    if (!produtos || produtos.length === 0) {
        caixa.style.display = 'none';
        caixa.innerHTML = '';
        return;
    }

    caixa.innerHTML = produtos.map(p => `
        <div class="sugestao-produto"
             data-id="${Number(p.id)}"
             style="padding:12px; border-bottom:1px solid #ddd;
                    cursor:pointer; background:#fff;">
            <strong>${escaparHTML(p.nome)}</strong><br>
            <small>
                Código: ${escaparHTML(p.codigo_barra)}
                | Preço: ${escaparHTML(p.preco)} MT
            </small>
        </div>
    `).join('');

    caixa.style.display = 'block';

    caixa.querySelectorAll('.sugestao-produto').forEach((item, index) => {
        item.addEventListener('click', () => {
            selecionarProduto(produtos[index]);
        });
    });
}

function selecionarProduto(produto) {
    produtoAtual = produto;

    document.getElementById('sku').value = produto.nome;

    const caixa = document.getElementById('produtoInfo');

    caixa.innerHTML = `
        <strong>${escaparHTML(produto.nome)}</strong><br>
        Preço: ${escaparHTML(produto.preco)} MT<br>
        Categoria: ${escaparHTML(produto.categoria_nome || 'Sem categoria')}<br>
        Código: ${escaparHTML(produto.codigo_barra)}
    `;

    caixa.style.display = 'block';
    document.getElementById('sugestoesProduto').style.display = 'none';
}

async function sugerirProdutos() {
    const termo = document.getElementById('sku').value.trim();

    produtoAtual = null;
    document.getElementById('produtoInfo').style.display = 'none';

    if (termo.length < 2) {
        mostrarSugestoes([]);
        return;
    }

    ultimaPesquisa = termo;

    try {
        const resposta = await fetch(
            'api_get_product_by_sku.php? suggest=1'.replace('? ', '?') +
            '&sku=' + encodeURIComponent(termo)
        );

        if (!resposta.ok) throw new Error('Erro na pesquisa');

        const produtos = await resposta.json();

        if (document.getElementById('sku').value.trim() === ultimaPesquisa) {
            mostrarSugestoes(produtos);
        }

    } catch (erro) {
        console.error(erro);
    }
}

async function buscarProduto() {
    const termo = document.getElementById('sku').value.trim();

    if (termo.length < 2) {
        alert('Introduza pelo menos duas letras ou números.');
        return;
    }

    try {
        const resposta = await fetch(
            'api_get_product_by_sku.php?sku=' + encodeURIComponent(termo)
        );

        if (!resposta.ok) throw new Error('Erro ao consultar produto.');

        const produto = await resposta.json();

        if (produto && produto.ambiguous) {
            mostrarSugestoes(produto.matches);
            alert('Foram encontrados vários produtos. Seleccione o produto correcto na lista.');
            return;
        }

        if (!produto || !produto.id) {
            produtoAtual = null;
            document.getElementById('produtoInfo').style.display = 'none';
            alert('Produto não encontrado.');
            return;
        }

        selecionarProduto(produto);

    } catch (erro) {
        console.error(erro);
        alert('Não foi possível pesquisar o produto.');
    }
}

document.getElementById('sku').addEventListener('input', function () {
    clearTimeout(temporizadorPesquisa);
    temporizadorPesquisa = setTimeout(sugerirProdutos, 250);
});

document.getElementById('sku').addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        mostrarSugestoes([]);
    }
});

/* =========================
   LABEL INDIVIDUAL
========================= */
function gerarLabel(qtd) {

    if (!produtoAtual) {
        alert("Pesquise um produto primeiro.");
        return;
    }

    window.open(
        `print_labels.php?id=${produtoAtual.id}&qtd=${qtd}`,
        '_blank'
    );
}

/* =========================
   LABEL EM LOTE
========================= */
function gerarMultiplosSKUs() {

    const skus = document.getElementById('skus').value.trim();

    if (!skus) {
        alert("Digite pelo menos um código.");
        return;
    }

    window.open(
        `print_labels_lote.php?skus=${encodeURIComponent(skus)}`,
        '_blank'
    );
}
</script>

</body>
</html>