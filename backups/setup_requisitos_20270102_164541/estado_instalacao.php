<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

$estadoInstalacao = [
    'estado' => 'indisponivel',
    'total_tabelas' => 0,
    'tabelas_encontradas' => 0
];

$essenciais = [
    'usuarios',
    'produtos',
    'clientes',
    'vendas',
    'produtos_vendidos',
    'configuracoes_empresa'
];

try {
    $pdo = Database::conectar();
    $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

    $encontradas = array_intersect($essenciais, $tabelas);
    $total = count($encontradas);

    $estadoInstalacao['total_tabelas'] = count($tabelas);
    $estadoInstalacao['tabelas_encontradas'] = $total;

    if ($total === count($essenciais)) {
        $estadoInstalacao['estado'] = 'existente';
    } elseif ($total > 0) {
        $estadoInstalacao['estado'] = 'parcial';
    } else {
        $estadoInstalacao['estado'] = 'vazia';
    }
} catch (Throwable $e) {
    $estadoInstalacao['estado'] = 'indisponivel';
}