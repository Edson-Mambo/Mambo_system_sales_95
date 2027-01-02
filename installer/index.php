<?php
require_once __DIR__ . '/estado_instalacao.php';
$modo = $_GET['modo'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mambo System 95 | Setup</title>
<style>
*{box-sizing:border-box}
body{
 margin:0;min-height:100vh;padding:35px 22px;
 display:flex;align-items:center;justify-content:center;
 font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;
 color:#1d1d1f;background:#f5f5f7
}
.container{width:100%;max-width:1050px}
.header{
 text-align:center;padding:42px 25px;margin-bottom:32px;
 color:#fff;background:linear-gradient(135deg,#080808,#292929);
 border-radius:20px;box-shadow:0 12px 35px rgba(0,0,0,.13)
}
.logo{font-size:13px;letter-spacing:5px;font-weight:800;color:#fff}
.brand-banner{
 display:block;width:100%;max-height:230px;
 object-fit:cover;object-position:center;
 border-radius:12px;margin:0 auto 24px;
}h1{font-size:clamp(30px,5vw,42px);letter-spacing:-1.3px;margin:22px 0 10px}
.subtitle{color:#d2d2d7;font-size:16px;line-height:1.7}
.cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}
.card{
 display:block;padding:32px;min-height:300px;
 border:1px solid #d2d2d7;border-radius:20px;
 background:linear-gradient(145deg,#fff,#f0f0f2);
 color:#1d1d1f;text-decoration:none;
 box-shadow:0 5px 18px rgba(0,0,0,.055);
 transition:transform .22s,box-shadow .22s,border-color .22s
}
.card:hover{
 transform:translateY(-5px);border-color:#86868b;
 box-shadow:0 15px 35px rgba(0,0,0,.12)
}
.icon{
 width:62px;height:62px;display:grid;place-items:center;
 border-radius:17px;font-size:28px;margin-bottom:25px;
 background:#e8e8ed;border:1px solid #d2d2d7
}
.card h2{font-size:23px;letter-spacing:-.5px;margin:0 0 13px}
.card p{color:#515154;font-size:14px;line-height:1.85;min-height:78px;margin:0 0 25px}
.action{
 display:inline-flex;align-items:center;gap:10px;
 padding:13px 19px;border-radius:10px;
 background:#1d1d1f;color:#fff;font-size:13px;font-weight:700;
 transition:background .2s
}
.card:hover .action{background:#424245}
.notice{
 margin-top:25px;padding:15px 19px;text-align:center;
 color:#424245;background:#e8e8ed;
 border:1px solid #d2d2d7;border-radius:11px;font-size:13px
}
.footer{text-align:center;color:#86868b;font-size:12px;margin-top:38px}
@media(max-width:680px){
 body{padding:20px 14px}
 .header{padding:30px 18px;margin-bottom:22px}
 .cards{grid-template-columns:1fr;gap:17px}
 .card{min-height:auto;padding:25px}
 .card p{min-height:0}
}
</style>
</head>
<body>
<main class="container">
<header class="header">
<img class="brand-banner"
     src="assets/mambo_setup_banner.png"
     alt="Mambo System 95 — Gestão Inteligente">
<h1>Assistente de Instalação</h1>
<div class="subtitle">Configure o seu sistema de gestão e ponto de venda.</div>
</header>

<section class="cards">
<?php $destinoBackoffice = ($estadoInstalacao["estado"] === "vazia") ? "requisitos_backoffice.php" : "diagnostico.php"; ?><a class="card" href="<?= htmlspecialchars($destinoBackoffice, ENT_QUOTES, "UTF-8") ?>">
<div class="icon">🖥️</div>
<h2>Back Office</h2>
<p>Instalação central do sistema. Configuração da base de dados, administrador e ligação ao serviço de licenciamento.</p>
<?php if ($estadoInstalacao["estado"] === "existente"): ?>
<span class="action">Consultar instalação existente →</span>
<?php elseif ($estadoInstalacao["estado"] === "parcial"): ?>
<span class="action">Analisar estrutura existente →</span>
<?php elseif ($estadoInstalacao["estado"] === "indisponivel"): ?>
<span class="action">Verificar ligação à base de dados →</span>
<?php else: ?>
<span class="action">Preparar instalação Back Office →</span>
<?php endif; ?>
</a>

<a class="card" href="?modo=cliente">
<div class="icon">🧾</div>
<h2>Cliente / POS</h2>
<p>Instalação num computador de venda. Ligação ao Back Office, registo do dispositivo e configuração da sincronização.</p>
<span class="action">Instalar Cliente / POS →</span>
</a>
</section>

<?php if ($modo === 'backoffice' || $modo === 'cliente'): ?>
<div class="notice">
Este assistente está em preparação. Nenhuma configuração foi alterada.
</div>
<?php endif; ?>

<footer class="footer">
Mambo System 95 · Setup de Instalação · Versão 3.0.1
</footer>
</main>
</body>
</html>