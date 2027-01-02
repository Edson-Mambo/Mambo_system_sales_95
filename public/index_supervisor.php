<?php

session_start();


/* =========================
   CONTROLO DE SESSÃO
========================= */

$timeout = 1800; // 30 minutos


if (!empty($_SESSION['usuario_id'])) {


    $nivel = strtolower(trim($_SESSION['nivel'] ?? ''));


    // Perfis autorizados
    $perfis = [
        'admin',
        'administrador',
        'gerente',
        'supervisor',
        'caixa'
    ];


    if (in_array($nivel, $perfis)) {


        if (isset($_SESSION['ultimo_acesso'])) {


            $tempo_inativo = time() - $_SESSION['ultimo_acesso'];


            if ($tempo_inativo > $timeout) {


                session_unset();
                session_destroy();


                header(
                    "Location: /Mambo_system_sales_95/client/auth/login.php?mensagem=Sessão expirada por inatividade."
                );

                exit();

            }

        }


        $_SESSION['ultimo_acesso'] = time();


    } else {


        session_destroy();


        header(
            "Location: /Mambo_system_sales_95/client/auth/login.php?erro=perfil"
        );

        exit();

    }


} else {


    header(
        "Location: /Mambo_system_sales_95/client/auth/login.php"
    );

    exit();

}

?>

<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<title>Mambo System 95 - Supervisor</title>

<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
<script src="../bootstrap/bootstrap-5.3.3/js/jquery-3.7.1.min.js"></script>

<style>

/* BASE */
body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5f6fa;
}

/* NAVBAR IGUAL ADMIN */
.navbar {
    background: #0d6efd;
    color: white;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 20px;
    height: 60px;
}

.navbar .brand {
    font-weight: bold;
    font-size: 18px;
}

/* MENU */
.menu {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.menu-item {
    position: relative;
}

.menu-item a {
    color: white;
    text-decoration: none;
    padding: 10px 12px;
    display: block;
    border-radius: 6px;
}

.menu-item a:hover {
    background: rgba(255,255,255,0.15);
}

/* DROPDOWN */
.dropdown {
    position: absolute;
    top: 45px;
    left: 0;
    background: white;
    min-width: 200px;
    border-radius: 8px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.15);
    display: none;
    z-index: 999;
}

.dropdown a {
    color: #333;
    padding: 10px;
    display: block;
    border-bottom: 1px solid #eee;
}

.dropdown a:hover {
    background: #f2f2f2;
}

.menu-item:hover .dropdown {
    display: block;
}

/* RIGHT MENU */
.right-menu {
    display: flex;
    gap: 10px;
    align-items: center;
}

.badge {
    background: orange;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.logout {
    background: red;
    padding: 8px 12px;
    border-radius: 6px;
    color: white;
    text-decoration: none;
}

/* HERO */
.hero {
    padding: 30px 20px;
    text-align: center;
}

/* KPI GRID */
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    max-width: 1200px;
    margin: auto;
    padding: 20px;
}

.kpi-card {
    background: white;
    padding: 20px;
    border-radius: 16px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
    text-align: center;
    transition: 0.3s;
}

.kpi-card:hover {
    transform: translateY(-5px);
}

.kpi-value {
    font-size: 22px;
    font-weight: bold;
    color: #0d6efd;
}

.kpi-label {
    font-size: 13px;
    color: #666;
}

/* ACTIONS */
.action-section {
    padding: 0 20px 40px;
}

.action-title {
    text-align: center;
    margin-bottom: 20px;
}

.action-grid {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    justify-content: center;
}

.action-card {
    background: #0d6efd;
    color: white;
    padding: 12px 18px;
    border-radius: 10px;
    text-decoration: none;
    font-weight: 600;
    transition: 0.3s;
}

.action-card:hover {
    background: #084298;
    transform: scale(1.05);
}

</style>

</head>

<body>

<!-- NAVBAR  -->
<div class="navbar">

    <div class="brand">MAMBO SYSTEM 95</div>

    <div class="menu">

        <!-- CADASTROS -->
        <div class="menu-item">
            <a href="#">Cadastros</a>
            <div class="dropdown">
                <a href="cadastrar_produto.php">Cadastrar Produto</a>
                <a href="../src/View/recepcao_estoque.view.php">Recepção de Stock</a>
            </div>
        </div>

        <!-- LISTAGEM -->
        <div class="menu-item">
            <a href="#">Listagem</a>
            <div class="dropdown">
                <a href="../src/View/listar_produtos.view.php">Produtos</a>
                <a href="relatorio_vendas.php">Vendas</a>
            </div>
        </div>

        <div class="menu-item">
            <a href="label_generator.php">Etiquetas</a>
        </div>

       

        <!-- RELATÓRIOS -->
        <div class="menu-item">
            <a href="#">Relatórios</a>
            <div class="dropdown">
                <a href="relatorio_vendas.php">Vendas</a>
                <a href="relatorio_venda_por_venda.php">Detalhado</a>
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
                <a href="../client/pos/abrir_caixa.php">Ponto de Venda</a>
            </div>
        </div>

        <!-- CONFIGURAÇÕES -->
        <div class="menu-item">
            <a href="#">Configurações</a>
            <div class="dropdown">
                <a href="configuracoes/configuracoes.php">Sistema</a>
            </div>
        </div>

        <!-- IDIOMA -->
        <div class="menu-item">
            <a href="#">Idioma</a>
            <div class="dropdown">
                <a href="?lang=pt">Português</a>
                <a href="?lang=en">English</a>
                <a href="?lang=es">Español</a>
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
        <a class="logout"  href="/Mambo_system_sales_95/client/auth/logout.php" class="btn btn-sm btn-outline-danger">? Sair</a>
    </div>

</div>

<!-- HEADER -->
<div class="container text-center mt-4">
    <h2 class="text-primary fw-bold">?? Painel Supervisor</h2>
    <p class="text-muted">
        Monitorização operacional em tempo real — vendas, stock e desempenho.
    </p>
</div>

<!-- KPI DASHBOARD -->
<div class="container">
    <div class="row g-3 justify-content-center">

        <div class="col-md-2">
            <div class="kpi-card">
                <div class="value" id="vendasHoje">MZN 0.00</div>
                <div class="label">Vendas Hoje</div>
            </div>
        </div>

        <div class="col-md-2">
            <div class="kpi-card">
                <div class="value" id="faturacaoTotal">MZN 0.00</div>
                <div class="label">Facturação Total</div>
            </div>
        </div>

        <div class="col-md-2">
            <div class="kpi-card">
                <div class="value" id="totalProdutos">0</div>
                <div class="label">Produtos</div>
            </div>
        </div>

        <div class="col-md-2">
            <div class="kpi-card">
                <div class="value" id="stockBaixo">0</div>
                <div class="label">Stock Baixo</div>
            </div>
        </div>

        <div class="col-md-2">
            <div class="kpi-card">
                <div class="value" id="totalUsuarios">0</div>
                <div class="label">Utilizadores</div>
            </div>
        </div>

    </div>
</div>

<style>

/* KPI CARDS */
.kpi-card {
    width: 220px;
    background: white;
    padding: 20px;
    border-radius: 16px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
    text-align: center;
    transition: 0.3s;
}

.kpi-card:hover {
    transform: translateY(-6px);
}

.kpi-card .icon {
    font-size: 26px;
    margin-bottom: 8px;
}

.kpi-card .value {
    font-size: 22px;
    font-weight: bold;
    color: #0d6efd;
}

.kpi-card .label {
    font-size: 13px;
    color: #666;
}

/* ACTION CARDS */
.action-card {
    background: #0d6efd;
    color: white;
    padding: 12px 18px;
    border-radius: 10px;
    text-decoration: none;
    font-weight: 600;
    transition: 0.3s;
}

.action-card:hover {
    background: #084298;
    transform: scale(1.05);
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
<!-- MODAL SEGURANÇA -->
<div id="securityModal" style="display:none;">
    <form method="POST">

        <input type="hidden" name="action" value="admin_reset">

        <input type="text" name="identificador" placeholder="Email ou Nome" required>
        <input type="password" name="admin_password" placeholder="Senha Admin" required>

        <button type="submit">Reset Password</button>

        <?php if ($erro) echo "<p style='color:red'>$erro</p>"; ?>
        <?php if ($mensagem) echo "<p style='color:green'>$mensagem</p>"; ?>

    </form>
</div>


<script>
async function carregarKPIs() {

    try {
        const res = await fetch('api_kpis.php');
        const data = await res.json();

        document.getElementById('vendasHoje').innerText =
            "MZN " + Number(data.vendasHoje ?? 0).toFixed(2);

        document.getElementById('faturacaoTotal').innerText =
            "MZN " + Number(data.faturacaoTotal ?? 0).toFixed(2);

        document.getElementById('totalProdutos').innerText =
            data.totalProdutos ?? 0;

        document.getElementById('stockBaixo').innerText =
            data.stockBaixo ?? 0;

        document.getElementById('totalUsuarios').innerText =
            data.totalUsuarios ?? 0;

    } catch (e) {
        console.error("Erro ao carregar KPIs:", e);
    }
}

carregarKPIs();
setInterval(carregarKPIs, 5000);
</script>

</body>
</html>

