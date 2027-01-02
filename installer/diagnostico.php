<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$erro = null;
$estado = 'indisponivel';
$tabelas = [];
$resultados = [];
$totalLicencas = null;
$totalDispositivos = null;

$essenciais = [
    'usuarios',
    'produtos',
    'clientes',
    'vendas',
    'produtos_vendidos',
    'configuracoes_empresa'
];

$licenciamento = [
    'licencas_backoffice',
    'dispositivos_pos'
];

try {
    $pdo = Database::conectar();

    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    foreach ($essenciais as $tabela) {
        $resultados[$tabela] = in_array($tabela, $tabelas, true);
    }

    foreach ($licenciamento as $tabela) {
        $resultados[$tabela] = in_array($tabela, $tabelas, true);
    }

    $presentes = count(array_filter(
        array_intersect_key($resultados, array_flip($essenciais))
    ));

    if ($presentes === count($essenciais)) {
        $estado = 'existente';
    } elseif ($presentes > 0) {
        $estado = 'parcial';
    } else {
        $estado = 'vazia';
    }

    if ($resultados['licencas_backoffice']) {
        $totalLicencas = (int) $pdo
            ->query('SELECT COUNT(*) FROM licencas_backoffice')
            ->fetchColumn();
    }

    if ($resultados['dispositivos_pos']) {
        $totalDispositivos = (int) $pdo
            ->query('SELECT COUNT(*) FROM dispositivos_pos')
            ->fetchColumn();
    }

} catch (Throwable $e) {
    $erro = 'Não foi possível concluir o diagnóstico da base de dados.';
}

$rotulos = [
    'usuarios' => 'Utilizadores',
    'produtos' => 'Produtos',
    'clientes' => 'Clientes',
    'vendas' => 'Vendas',
    'produtos_vendidos' => 'Linhas de vendas',
    'configuracoes_empresa' => 'Configuração da empresa',
    'licencas_backoffice' => 'Licenciamento Back Office',
    'dispositivos_pos' => 'Dispositivos POS'
];

function h(string $valor): string {
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diagnóstico | Mambo System 95</title>
<style>
*{box-sizing:border-box}
body{margin:0;padding:35px 18px;background:#f5f5f7;color:#1d1d1f;
font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif}
main{max-width:850px;margin:auto}
header,.panel{background:#fff;border:1px solid #e2e2e5;
border-radius:16px;padding:25px;margin-bottom:18px}
h1{font-size:27px;margin:0 0 8px}
.muted{color:#6e6e73;font-size:14px}
.item{display:flex;justify-content:space-between;gap:15px;
padding:13px 0;border-bottom:1px solid #eee}
.item:last-child{border:0}
.ok{color:#16803c;font-weight:700}
.fail{color:#b42318;font-weight:700}
.status{padding:14px;border-radius:10px;background:#f0f0f2;margin-top:15px}
.warning{background:#fff4e5;color:#805000}
.error{background:#fff0f0;color:#a21b1b}
button{border:0;background:#1d1d1f;color:white;padding:12px 18px;
border-radius:9px;font-weight:700;cursor:pointer}
a{color:inherit;text-decoration:none}
</style>
</head>
<body>
<main>
<header>
<p class="muted">MAMBO SYSTEM 95 · INSTALADOR 3.0.1</p>
<h1>Diagnóstico do ambiente</h1>
<p class="muted">Verificação de leitura. Nenhum dado será alterado.</p>
</header>

<section class="panel">
<h2>Ligação à base de dados</h2>

<?php if ($erro): ?>
<div class="status error"><?= h($erro) ?></div>
<?php else: ?>
<div class="item"><span>MariaDB / MySQL</span><span class="ok">Ligação OK</span></div>
<div class="item"><span>Base de dados</span><span class="ok">Acessível</span></div>
<div class="item"><span>Total de tabelas</span><strong><?= count($tabelas) ?></strong></div>
<?php endif; ?>
</section>

<?php if (!$erro): ?>
<section class="panel">
<h2>Estrutura principal</h2>
<?php foreach ($essenciais as $tabela): ?>
<div class="item">
<span><?= h($rotulos[$tabela]) ?></span>
<span class="<?= $resultados[$tabela] ? 'ok' : 'fail' ?>">
<?= $resultados[$tabela] ? 'Encontrada' : 'Ausente' ?>
</span>
</div>
<?php endforeach; ?>
</section>

<section class="panel">
<h2>Licenciamento e dispositivos</h2>
<?php foreach ($licenciamento as $tabela): ?>
<div class="item">
<span><?= h($rotulos[$tabela]) ?></span>
<span class="<?= $resultados[$tabela] ? 'ok' : 'fail' ?>">
<?= $resultados[$tabela] ? 'Encontrada' : 'Ausente' ?>
</span>
</div>
<?php endforeach; ?>

<div class="item"><span>Registos de licença</span>
<strong><?= $totalLicencas === null ? 'Não disponível' : $totalLicencas ?></strong></div>
<div class="item"><span>Dispositivos registados</span>
<strong><?= $totalDispositivos === null ? 'Não disponível' : $totalDispositivos ?></strong></div>
</section>

<section class="panel">
<h2>Resultado</h2>
<?php if ($estado === 'existente'): ?>
<div class="status warning">
<strong>Instalação existente detectada.</strong><br>
A instalação inicial deve ser bloqueada para proteger os dados e a identidade existentes.
</div>
<?php elseif ($estado === 'parcial'): ?>
<div class="status warning">
<strong>Estrutura parcial detectada.</strong><br>
É necessária uma análise antes de qualquer instalação ou actualização.
</div>
<?php else: ?>
<div class="status">
<strong>Estrutura principal não encontrada.</strong><br>
Esta base ainda precisa de ser avaliada antes de uma instalação nova.
</div>
<?php endif; ?>
</section>
<?php endif; ?>

<p class="muted">Este diagnóstico não cria, elimina ou modifica tabelas ou registos.</p>
<p><a href="index.php"><button type="button">Voltar ao assistente</button></a></p>
</main>
</body>
</html>