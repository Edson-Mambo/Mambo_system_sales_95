<?php
declare(strict_types=1);

require_once __DIR__ . '/estado_instalacao.php';

$requisitos = [];

$requisitos[] = [
    'nome' => 'PHP 8.2 ou superior',
    'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
    'detalhe' => PHP_VERSION
];

foreach (['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'json'] as $extensao) {
    $requisitos[] = [
        'nome' => 'Extensão ' . $extensao,
        'ok' => extension_loaded($extensao),
        'detalhe' => extension_loaded($extensao) ? 'Disponível' : 'Não encontrada'
    ];
}

$dbVazia = $estadoInstalacao['estado'] === 'vazia'
    && $estadoInstalacao['total_tabelas'] === 0;

$requisitos[] = [
    'nome' => 'Ligação à base de dados',
    'ok' => $estadoInstalacao['estado'] !== 'indisponivel',
    'detalhe' => $estadoInstalacao['estado'] === 'indisponivel'
        ? 'Não foi possível ligar'
        : 'Ligação estabelecida'
];

$requisitos[] = [
    'nome' => 'Base de dados sem tabelas',
    'ok' => $dbVazia,
    'detalhe' => $estadoInstalacao['total_tabelas'] . ' tabela(s) encontrada(s)'
];

$todosOk = !in_array(false, array_column($requisitos, 'ok'), true);
$permitirPreparacao = $todosOk && $dbVazia;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Requisitos Back Office | Mambo System 95</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f4f6;color:#171717;font-family:Arial,sans-serif}
main{max-width:850px;margin:45px auto;padding:0 20px}
header{background:#111;color:#fff;padding:25px 30px;border-radius:12px 12px 0 0}
header h1{margin:0 0 8px;font-size:24px}
header p{margin:0;color:#ccc}
section{background:#fff;padding:28px 30px;border-radius:0 0 12px 12px}
.item{display:flex;justify-content:space-between;gap:20px;padding:16px 0;border-bottom:1px solid #eee}
.item:last-child{border-bottom:0}
.nome{font-weight:600}
.detalhe{color:#666;font-size:14px;margin-top:5px}
.estado{font-weight:700;white-space:nowrap}
.ok{color:#18794e}
.erro{color:#b42318}
.aviso{margin-top:24px;padding:16px;background:#f3f4f6;border-radius:8px;line-height:1.5}
a.botao{display:inline-block;margin-top:22px;background:#111;color:#fff;padding:13px 20px;text-decoration:none;border-radius:7px}
a.voltar{display:inline-block;margin:22px 0;color:#333}
@media(max-width:550px){.item{flex-direction:column;gap:7px}}
</style>
</head>
<body>
<main>
<header>
<h1>Verificação dos requisitos</h1>
<p>Mambo System Sales 95 — Instalação Back Office</p>
</header>
<section>
<h2>Ambiente do servidor</h2>
<?php foreach ($requisitos as $requisito): ?>
<div class="item">
    <div>
        <div class="nome"><?= htmlspecialchars($requisito['nome'], ENT_QUOTES, 'UTF-8') ?></div>
        <div class="detalhe"><?= htmlspecialchars($requisito['detalhe'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="estado <?= $requisito['ok'] ? 'ok' : 'erro' ?>">
        <?= $requisito['ok'] ? 'OK' : 'Não aprovado' ?>
    </div>
</div>
<?php endforeach; ?>

<div class="aviso">
<?php if ($permitirPreparacao): ?>
<strong>Verificação concluída.</strong><br>
O ambiente cumpre os requisitos iniciais e a base de dados não contém tabelas.
A instalação ainda não foi iniciada.
<?php elseif ($estadoInstalacao['estado'] === 'existente'): ?>
<strong>Instalação existente detectada.</strong><br>
A instalação inicial está bloqueada para proteger os dados existentes.
Consulte o diagnóstico antes de qualquer operação.
<?php elseif ($estadoInstalacao['estado'] === 'parcial'): ?>
<strong>Base de dados não vazia ou estrutura parcial.</strong><br>
A instalação inicial está bloqueada. Não serão criadas nem alteradas tabelas.
<?php else: ?>
<strong>Não foi possível validar o ambiente.</strong><br>
Verifique a ligação à base de dados e os requisitos assinalados.
<?php endif; ?>
</div>

<?php if ($permitirPreparacao): ?>
<a class="botao" href="configurar_base_dados.php">Configurar e testar ligação MariaDB</a>
<?php endif; ?>
<?php if ($estadoInstalacao['estado'] === 'existente' || $estadoInstalacao['estado'] === 'parcial' || $estadoInstalacao['estado'] === 'indisponivel'): ?>
<a class="botao" href="diagnostico.php">Abrir diagnóstico</a>
<?php endif; ?>

<a class="voltar" href="index.php">← Voltar ao início</a>
</section>
</main>
</body>
</html>