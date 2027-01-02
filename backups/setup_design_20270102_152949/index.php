<?php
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
body{margin:0;min-height:100vh;font-family:Segoe UI,Arial,sans-serif;background:#101827;color:#fff;display:flex;align-items:center;justify-content:center;padding:30px}
.container{width:100%;max-width:1000px}
.header{text-align:center;margin-bottom:42px}
.logo{font-size:13px;letter-spacing:4px;color:#e5b94f;font-weight:700}
h1{font-size:36px;margin:15px 0 10px}
.subtitle{color:#aab5c5;font-size:16px}
.cards{display:grid;grid-template-columns:repeat(2,1fr);gap:22px}
.card{background:#1b2739;border:1px solid #344258;border-radius:16px;padding:30px;text-decoration:none;color:#fff;transition:.2s}
.card:hover{transform:translateY(-5px);border-color:#d6a83e;background:#202f45}
.icon{width:58px;height:58px;border-radius:14px;background:#293950;display:grid;place-items:center;font-size:28px;margin-bottom:24px}
.card h2{font-size:22px;margin:0 0 12px}
.card p{color:#b3bfd0;line-height:1.7;min-height:78px;margin-bottom:24px}
.action{display:inline-block;background:#d6a83e;color:#172033;padding:12px 19px;border-radius:8px;font-weight:700;font-size:14px}
.notice{margin-top:25px;padding:14px 18px;border:1px solid #66552d;background:#302a1c;color:#f1d58e;border-radius:9px;text-align:center}
.footer{text-align:center;color:#718096;font-size:12px;margin-top:38px}
@media(max-width:650px){.cards{grid-template-columns:1fr}h1{font-size:29px}.card p{min-height:0}}
</style>
</head>
<body>
<main class="container">
<header class="header">
<div class="logo">MAMBO SYSTEM 95</div>
<h1>Assistente de Instalação</h1>
<div class="subtitle">Configure o seu sistema de gestão e ponto de venda.</div>
</header>

<section class="cards">
<a class="card" href="?modo=backoffice">
<div class="icon">🖥️</div>
<h2>Back Office</h2>
<p>Instalação central do sistema. Configuração da base de dados, administrador e ligação ao serviço de licenciamento.</p>
<span class="action">Instalar Back Office →</span>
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
Mambo System 95 · Setup de Instalação · Versão inicial
</footer>
</main>
</body>
</html>