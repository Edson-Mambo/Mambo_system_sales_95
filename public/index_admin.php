<?php

session_start();

/* =========================
   SEGURANÇA CLIENTE
========================= */

if (empty($_SESSION['usuario_id'])) {

    header("Location: /Mambo_system_sales_95/client/auth/login.php");
    exit;

}


/* =========================
   VALIDAR PERFIL
========================= */

$nivel = strtolower(trim($_SESSION['nivel'] ?? ''));


if (!in_array($nivel, ['admin', 'administrador'])) {

    header("Location: /Mambo_system_sales_95/client/auth/login.php?erro=acesso");
    exit;

}


/* =========================
   TIMEOUT SESSÃO
========================= */

$timeout = 1800;


if (
    isset($_SESSION['ultimo_acesso']) &&
    (time() - $_SESSION['ultimo_acesso']) > $timeout
) {

    session_destroy();

    header(
        "Location: /Mambo_system_sales_95/client/auth/login.php?expirado=1"
    );

    exit;

}


$_SESSION['ultimo_acesso'] = time();



/* =========================
   UTILIZADOR LOGADO
========================= */

$usuario = $_SESSION['nome'] ?? 'Administrador';


/* =========================
   KPI INICIAL
   (VEM DA API)
========================= */

$kpi = [

    'vendasHoje'     => 0,
    'faturacaoTotal' => 0,
    'totalProdutos'  => 0,
    'stockBaixo'     => 0,
    'totalUsuarios'  => 0

];

?>

<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<title>Mambo System 95 - Admin</title>

<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">

<style>

/* ================= BASE ERP ================= */
body{
    margin:0;
    font-family:Arial;
    background:#f5f6fa;
}

/* ================= NAVBAR ORIGINAL ================= */
.navbar{
    background:#0d6efd;
    color:white;
    display:flex;
    justify-content:space-between;
    align-items:center;
    padding:0 20px;
    height:60px;
}

.brand{
    font-weight:bold;
}

.menu{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
}

.menu-item{
    position:relative;
}

.menu-item a{
    color:white;
    text-decoration:none;
    padding:10px 12px;
    display:block;
    border-radius:6px;
}

.menu-item a:hover{
    background:rgba(255,255,255,0.15);
}

.dropdown{
    position:absolute;
    top:45px;
    left:0;
    background:white;
    min-width:220px;
    border-radius:8px;
    box-shadow:0 10px 25px rgba(0,0,0,0.15);
    display:none;
    z-index:999;
}

.dropdown a{
    color:#333;
    padding:10px;
    display:block;
    border-bottom:1px solid #eee;
}

.menu-item:hover .dropdown{
    display:block;
}

.right-menu{
    display:flex;
    gap:10px;
    align-items:center;
}

.badge{
    background:orange;
    padding:5px 10px;
    border-radius:20px;
    font-size:12px;
}

.logout{
    background:red;
    padding:8px 12px;
    border-radius:6px;
    color:white;
    text-decoration:none;
}

/* ================= HERO ERP PRO ================= */
.hero{
    text-align:center;
    padding:45px 20px;
}

.hero h1{
    font-size:36px;
    color:#0d6efd;
    margin-bottom:10px;
}

.hero p{
    max-width:950px;
    margin:auto;
    color:#555;
    font-size:15px;
    line-height:1.7;
}

.hero-tags{
    margin-top:18px;
    display:flex;
    justify-content:center;
    flex-wrap:wrap;
    gap:10px;
}

.hero-tags span{
    background:#e7f1ff;
    color:#0d6efd;
    padding:6px 12px;
    border-radius:20px;
    font-size:12px;
}

/* ================= KPI GRID ================= */
.kpi-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
    gap:15px;
    padding:20px;
    max-width:1200px;
    margin:auto;
}

.kpi-card{
    background:white;
    padding:22px;
    border-radius:16px;
    box-shadow:0 8px 25px rgba(0,0,0,0.08);
    text-align:center;
    transition:.3s;
}

.kpi-card:hover{
    transform:translateY(-5px);
}

.kpi-value{
    font-size:22px;
    font-weight:bold;
    color:#0d6efd;
}

.kpi-label{
    font-size:13px;
    color:#666;
}


/* ===== MELHORIAS DE NAVEGACAO E RESPONSIVIDADE ===== */

.navbar {
    min-height: 60px;
    height: auto;
    flex-wrap: wrap;
    gap: 8px;
    padding-top: 10px;
    padding-bottom: 10px;
}

.menu {
    align-items: center;
}

.menu-item:focus-within .dropdown,
.menu-item:hover .dropdown {
    display: block;
}

.dropdown {
    top: 100%;
    padding: 5px 0;
}

.dropdown a {
    white-space: nowrap;
}

.menu-item a:focus-visible,
.logout:focus-visible {
    outline: 3px solid #ffc107;
    outline-offset: 2px;
}

.kpi-card {
    min-width: 0;
}

@media (max-width: 1100px) {
    .navbar {
        justify-content: center;
    }

    .menu {
        justify-content: center;
    }
}

@media (max-width: 768px) {
    .navbar {
        flex-direction: column;
        align-items: stretch;
        padding: 12px;
    }

    .brand,
    .right-menu {
        justify-content: center;
        text-align: center;
    }

    .menu {
        width: 100%;
        gap: 4px;
    }

    .menu-item {
        flex: 1 1 140px;
    }

    .menu-item > a {
        text-align: center;
        padding: 10px 6px;
    }

    .dropdown {
        position: relative;
        top: auto;
        left: auto;
        width: 100%;
        min-width: 0;
        box-shadow: 0 4px 12px rgba(0,0,0,.10);
    }

    .hero {
        padding: 28px 15px;
    }

    .hero h1 {
        font-size: 28px;
    }

    .kpi-grid {
        grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
        padding: 12px;
    }
}

/* ==========================================
   TEMA CLASSICO PROFISSIONAL - MAMBO SYSTEM
   Preto, branco e cinzento
========================================== */

body {
    background: #f3f4f6 !important;
    color: #202124 !important;
    font-family: Arial, Helvetica, sans-serif;
}

.navbar {
    background: #171717 !important;
    color: #ffffff !important;
    border-bottom: 1px solid #333333 !important;
    box-shadow: 0 3px 12px rgba(0,0,0,.12) !important;
    padding: 14px 24px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    flex-wrap: wrap !important;
    gap: 14px !important;
    position: relative;
    z-index: 1000;
}

.navbar .brand {
    color: #ffffff !important;
    font-size: 19px !important;
    font-weight: 800 !important;
    letter-spacing: .8px;
    white-space: nowrap;
}

.navbar .menu {
    display: flex !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 4px !important;
}

.navbar .menu-item {
    position: relative;
}

.navbar .menu-item > a {
    color: #eeeeee !important;
    background: transparent !important;
    display: block;
    padding: 11px 12px !important;
    border-radius: 5px;
    font-size: 13px !important;
    font-weight: 600 !important;
    text-decoration: none !important;
    transition: background .2s ease, color .2s ease;
}

.navbar .menu-item > a:hover,
.navbar .menu-item:focus-within > a {
    background: #3a3a3a !important;
    color: #ffffff !important;
}

.navbar .menu-item > a[href="#"]::after {
    content: "  ▾";
    color: #aaaaaa;
    font-size: 11px;
}

.navbar .dropdown {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    min-width: 210px;
    background: #ffffff !important;
    border: 1px solid #dddddd !important;
    border-radius: 7px !important;
    box-shadow: 0 8px 22px rgba(0,0,0,.16) !important;
    padding: 6px !important;
    z-index: 1100;
}

.navbar .menu-item:hover .dropdown,
.navbar .menu-item:focus-within .dropdown {
    display: block;
}

.navbar .dropdown a {
    display: block;
    color: #292929 !important;
    background: #ffffff !important;
    padding: 10px 12px !important;
    border-radius: 4px;
    font-size: 13px !important;
    text-decoration: none !important;
}

.navbar .dropdown a:hover {
    background: #eeeeee !important;
    color: #000000 !important;
}

.navbar .right-menu {
    display: flex !important;
    align-items: center !important;
    gap: 12px;
}

.navbar .badge {
    background: #ffffff !important;
    color: #171717 !important;
    border: 1px solid #cccccc !important;
    font-weight: 700 !important;
    padding: 7px 11px !important;
}

.navbar .right-menu a {
    color: #ffffff !important;
}

.hero {
    background: #ffffff !important;
    color: #202124 !important;
    border: 1px solid #e1e1e1 !important;
    border-radius: 10px !important;
    box-shadow: 0 3px 12px rgba(0,0,0,.045) !important;
}

.hero h1,
.hero h2,
.hero h3,
.hero p {
    color: #202124 !important;
}

.kpi-card {
    background: #ffffff !important;
    color: #202124 !important;
    border: 1px solid #dedede !important;
    border-radius: 9px !important;
    box-shadow: 0 3px 10px rgba(0,0,0,.045) !important;
    transition: transform .2s ease, box-shadow .2s ease;
}

.kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 7px 17px rgba(0,0,0,.09) !important;
}

.kpi-card .value,
.kpi-card .kpi-value {
    color: #171717 !important;
    font-weight: 800 !important;
}

.kpi-card .label,
.kpi-card .kpi-label {
    color: #666666 !important;
}

@media (max-width: 900px) {
    .navbar {
        align-items: flex-start !important;
        padding: 12px !important;
    }

    .navbar .menu {
        width: 100%;
    }

    .navbar .menu-item > a {
        padding: 9px !important;
    }

    .navbar .dropdown {
        min-width: 190px;
    }
}

@media (max-width: 600px) {
    .navbar .menu {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }

    .navbar .menu-item > a {
        font-size: 12px !important;
    }

    .navbar .dropdown {
        position: static;
        width: 100%;
        box-shadow: none !important;
    }
}

/* FIM TEMA CLASSICO MAMBO SYSTEM */

/* MAMBO_NAV_COMPACTA_20270102 */
.navbar {
    display: flex !important;
    flex-wrap: nowrap !important;
    justify-content: flex-start !important;
    align-items: center !important;
    gap: 10px !important;
    padding: 10px 16px !important;
}
.navbar .brand {
    flex: 0 0 auto !important;
    margin: 0 !important;
}
.navbar .menu {
    display: flex !important;
    flex: 1 1 auto !important;
    flex-wrap: nowrap !important;
    justify-content: flex-start !important;
    align-items: center !important;
    width: auto !important;
    min-width: 0 !important;
    gap: 1px !important;
}
.navbar .menu-item {
    flex: 0 0 auto !important;
}
.navbar .menu-item > a {
    padding: 8px 7px !important;
    font-size: 12px !important;
    white-space: nowrap !important;
}
.navbar .right-menu {
    flex: 0 0 auto !important;
    margin-left: auto !important;
    gap: 8px !important;
}
@media (max-width: 1100px) {
    .navbar {
        flex-wrap: wrap !important;
    }
    .navbar .menu {
        order: 3 !important;
        flex: 1 1 100% !important;
        width: 100% !important;
        flex-wrap: wrap !important;
        gap: 3px !important;
    }
    .navbar .right-menu {
        margin-left: auto !important;
    }
}
@media (max-width: 600px) {
    .navbar .menu {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        width: 100% !important;
    }
    .navbar .menu-item > a {
        white-space: normal !important;
        text-align: center !important;
    }
}
/* FIM MAMBO_NAV_COMPACTA */
</style>
</head>

<body>

<!-- ================= MENU ORIGINAL ================= -->
<div class="navbar">

    <div class="brand">MAMBO SYSTEM 95</div>

    <div class="menu">

        <!-- CADASTROS -->
        <div class="menu-item">
            <a href="#">Cadastros</a>
            <div class="dropdown">
                <a href="cadastrar_produto.php">Cadastrar Produto</a>
                <a href="cadastrar_usuario.php">Cadastrar Utilizador</a>
                <a href="ajustar_estoque.php">Ajustar Estoque</a>
                <a href="../src/View/recepcao_estoque.view.php">Recepção de Stock</a>
            </div>
        </div>

        <!-- LISTAGEM -->
        <div class="menu-item">
            <a href="#">Listagem</a>
            <div class="dropdown">
                <a href="../src/View/listar_usuario.php">Listar Utilizadores</a>
                <a href="../src/View/listar_produtos.view.php">Produtos</a>
                
            </div>
        </div>

        <div class="menu-item">
            <a href="label_generator.php">Etiquetas</a>
        </div>


        <div class="menu-item">
            <a href="../src/View/inventario.view.php">Inventário</a>
        </div>        

        <!-- RELATÓRIOS -->
        <div class="menu-item">
            <a href="#">Relatórios</a>
            <div class="dropdown">
                <a href="relatorio_vendas.php">Vendas</a>
                <a href="relatorio_venda_por_venda.php">Detalhado</a>
                <a href="relatorio_logins.php">Logins</a>
                <a href="relatorio_estoque.php">Estoque</a>
                <a href="../src/View/relatorio_recepcao.php">Recepção de Stock</a>
            </div>
        </div>

                <!-- DOCUMENTOS -->
        <div class="menu-item">
            <a href="#">Documentos</a>
            <div class="dropdown">
                <a href="factura_cotacao.php?tipo=factura">Facturas</a>
                <a href="cotacao.php?modo=venda">Cotações</a>
            </div>
        </div>
<!-- VENDA -->
        <div class="menu-item">
            <a href="#">Vendas</a>
            <div class="dropdown">
                <a href="venda.php">Nova Venda</a>
            </div>
        </div>

        <!-- CONFIGURAÇÕES -->
        <div class="menu-item">
            <a href="#">Configurações</a>
            <div class="dropdown">
                <a href="configuracoes/configuracoes.php">Sistema</a>
                <a href="configuracoes_empresa.php">Info Empresa</a>
            </div>
        </div>

        <!-- SEGURANÇA -->
        <div class="menu-item">
            <a href="#">Segurança</a>
            <div class="dropdown">
                <a href="system_scan.php">Logs</a>
                <a href="sincronizacao_falhas.php">Falhas de Sincronização</a>
                <a href="dispositivos_pos.php">Dispositivos POS</a>
                <a href="permissoes.php">Permissões</a>
                <a href="alterar_senha.php">Alterar Senha</a>
            </div>
        </div>

    </div>

    <div class="right-menu">
        <span class="badge"><?= htmlspecialchars(match ($nivel) {
            'admin', 'administrador' => 'ADMINISTRADOR',
            'gerente' => 'GERENTE',
            'supervisor' => 'SUPERVISOR',
            'caixa' => 'CAIXA',
            default => strtoupper($nivel)
        }, ENT_QUOTES, 'UTF-8') ?></span>
        <a class="logout"  href="/Mambo_system_sales_95/client/auth/logout.php" class="btn btn-sm btn-outline-danger">Sair</a>
    </div>

</div>

<!-- ================= HERO ERP ================= -->
<section class="hero">
    <h1>ERP Mambo System 95</h1>
    <p>
        Sistema ERP profissional desenvolvido para gestão completa de operações empresariais em tempo real.
        Integra vendas, stock, utilizadores, relatórios avançados e auditoria centralizada, permitindo controlo total e decisões estratégicas baseadas em dados.
    </p>

    <div class="hero-tags">
        <span>Stock Inteligente</span>
        <span>Vendas em Tempo Real</span>
        <span>Gestão de Utilizadores</span>
        <span>Segurança ERP</span>
        <span>Relatórios Avançados</span>
    </div>
</section>

<!-- ================= KPI ================= -->
<section class="kpi-grid">

    <div class="kpi-card">
        <div class="kpi-value" id="vendasHoje"><?= number_format($kpi['vendasHoje'],2) ?></div>
        <div class="kpi-label">Vendas Hoje</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-value" id="faturacaoTotal"><?= number_format($kpi['faturacaoTotal'],2) ?></div>
        <div class="kpi-label">Facturação Total</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-value" id="totalProdutos"><?= $kpi['totalProdutos'] ?></div>
        <div class="kpi-label">Produtos</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-value" id="stockBaixo"><?= $kpi['stockBaixo'] ?></div>
        <div class="kpi-label">Stock Baixo</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-value" id="totalUsuarios"><?= $kpi['totalUsuarios'] ?></div>
        <div class="kpi-label">Utilizadores</div>
    </div>

</section>

<!-- ================= JS ERP ================= -->
<script>
async function loadKPIs(){

    try{
        const res = await fetch('api_kpis.php');
        const d = await res.json();

        document.getElementById('vendasHoje').innerText = Number(d.vendasHoje || 0).toFixed(2);
        document.getElementById('faturacaoTotal').innerText = Number(d.faturacaoTotal || 0).toFixed(2);
        document.getElementById('totalProdutos').innerText = d.totalProdutos || 0;
        document.getElementById('stockBaixo').innerText = d.stockBaixo || 0;
        document.getElementById('totalUsuarios').innerText = d.totalUsuarios || 0;

    } catch(e){
        console.log("ERP offline mode");
    }
}

loadKPIs();
setInterval(loadKPIs, 5000);
</script>

</body>
</html>