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
:root{--gold:#d9ad50;--gold-light:#f2d58d;--muted:#9caabd}
body{
 margin:0;min-height:100vh;padding:35px 22px;
 display:flex;align-items:center;justify-content:center;
 font-family:Inter,"Segoe UI",Arial,sans-serif;color:#f8fafc;
 background:
 radial-gradient(ellipse at 15% 10%,rgba(217,173,80,.12),transparent 35%),
 radial-gradient(ellipse at 90% 85%,rgba(55,91,145,.18),transparent 38%),
 #0b1220;
}
.container{width:100%;max-width:1050px}
.header{text-align:center;margin-bottom:48px}
.logo{
 display:inline-flex;align-items:center;gap:10px;
 color:var(--gold-light);font-size:13px;font-weight:800;
 letter-spacing:4px;padding:10px 17px;
 border:1px solid rgba(217,173,80,.25);
 background:rgba(217,173,80,.07);border-radius:30px
}
h1{font-size:clamp(30px,5vw,43px);letter-spacing:-1.4px;margin:22px 0 12px}
.subtitle{color:var(--muted);font-size:16px;line-height:1.7}
.cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px}
.card{
 position:relative;overflow:hidden;display:block;
 min-height:300px;padding:32px;
 border:1px solid #29374c;border-radius:19px;
 background:linear-gradient(145deg,#1b293d,#131e30);
 color:#fff;text-decoration:none;
 transition:transform .25s,border-color .25s,box-shadow .25s
}
.card:before{
 content:"";position:absolute;top:0;left:0;width:100%;height:3px;
 background:linear-gradient(90deg,transparent,var(--gold),transparent);
 opacity:.55
}
.card:hover{
 transform:translateY(-6px);border-color:rgba(217,173,80,.7);
 box-shadow:0 20px 50px rgba(0,0,0,.3)
}
.icon{
 width:64px;height:64px;display:grid;place-items:center;
 border-radius:17px;font-size:29px;margin-bottom:26px;
 background:rgba(217,173,80,.12);
 border:1px solid rgba(217,173,80,.2)
}
.card h2{font-size:23px;letter-spacing:-.4px;margin:0 0 13px}
.card p{color:#aab7c9;font-size:14px;line-height:1.85;min-height:78px;margin:0 0 25px}
.action{
 display:inline-flex;align-items:center;gap:12px;
 padding:13px 19px;border-radius:9px;
 background:linear-gradient(135deg,#f0d18a,#c99b3d);
 color:#172033;font-size:13px;font-weight:800;
 box-shadow:0 5px 18px rgba(217,173,80,.13)
}
.card:hover .action{background:linear-gradient(135deg,#ffe3a3,#d9ad50)}
.notice{
 margin-top:26px;padding:15px 19px;text-align:center;
 color:#f1d58e;background:rgba(217,173,80,.08);
 border:1px solid rgba(217,173,80,.25);border-radius:10px;font-size:13px
}
.footer{margin-top:45px;text-align:center;color:#718096;font-size:12px}
@media(max-width:680px){
 body{padding:28px 16px}
 .header{margin-bottom:30px}
 .cards{grid-template-columns:1fr;gap:17px}
 .card{min-height:auto;padding:25px}
 .card p{min-height:0}
 .footer{margin-top:30px}
}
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