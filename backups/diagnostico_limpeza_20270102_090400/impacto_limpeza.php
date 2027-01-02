<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$inicio = '2027-01-01 13:55:26';
function out(string $s = ''): void { echo $s . PHP_EOL; }

function tabelaExiste(PDO $pdo, string $tipo, string $tabela): bool {
    if ($tipo === 'MYSQL') {
        $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
        $s->execute([$tabela]);
    } else {
        $s = $pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=?");
        $s->execute([$tabela]);
    }
    return (int)$s->fetchColumn() > 0;
}

function colunas(PDO $pdo, string $tipo, string $tabela): array {
    if ($tipo === 'MYSQL') {
        $s = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
        $s->execute([$tabela]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }
    $s = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $tabela) . '")');
    return array_column($s->fetchAll(PDO::FETCH_ASSOC), 'name');
}

function listarVendas(PDO $pdo, string $tipo, string $corte): void {
    $tabela = 'vendas';
    if (!tabelaExiste($pdo, $tipo, $tabela)) {
        out("$tipo: tabela vendas não existe.");
        return;
    }

    $cols = colunas($pdo, $tipo, $tabela);
    $data = $tipo === 'MYSQL' ? 'COALESCE(data_hora, data_venda)' : 'created_at';
    $itens = $tipo === 'MYSQL' ? 'produtos_vendidos' : 'venda_itens';
    $idItem = $tipo === 'MYSQL' ? 'venda_id' : 'venda_id';

    if (!in_array('created_at', $cols, true) && $tipo === 'SQLITE') {
        out("$tipo: coluna created_at não encontrada.");
        return;
    }

    $selecionar = ['id'];
    foreach (['uuid','codigo_venda','status','total','created_at','data_hora','data_venda'] as $c) {
        if (in_array($c, $cols, true)) $selecionar[] = $c;
    }
    $selecionar[] = "$data AS data_referencia";

    $sql = 'SELECT ' . implode(', ', $selecionar) . ' FROM vendas ORDER BY data_referencia, id';
    $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    $antes = 0; $depois = 0;
    out("\n========== $tipo: VENDAS ==========");
    foreach ($rows as $r) {
        $dt = (string)($r['data_referencia'] ?? '');
        if ($dt !== '' && $dt < $corte) $antes++; else $depois++;
        $s = $pdo->prepare("SELECT COUNT(*) FROM `$itens` WHERE `$idItem`=?");
        $s->execute([$r['id']]);
        $nItens = (int)$s->fetchColumn();

        out(sprintf(
            "Venda ID=%s | Data=%s | Código=%s | UUID=%s | Estado=%s | Total=%s | Itens=%d | %s",
            $r['id'],
            $dt,
            $r['codigo_venda'] ?? '-',
            $r['uuid'] ?? '-',
            $r['status'] ?? '-',
            $r['total'] ?? '-',
            $nItens,
            ($dt !== '' && $dt < $corte) ? 'ANTERIOR AO CORTE' : 'A PRESERVAR'
        ));
    }
    out("RESUMO $tipo: anteriores=$antes | a preservar=$depois | total=" . count($rows));
}

function listarDocumentos(PDO $pdo, string $tipo, string $tabela, string $dataCol, string $idCol, string $itensTabela = '', string $fkItem = ''): void {
    if (!tabelaExiste($pdo, $tipo, $tabela)) {
        out("$tipo: tabela $tabela não existe.");
        return;
    }
    $cols = colunas($pdo, $tipo, $tabela);
    if (!in_array($dataCol, $cols, true)) {
        out("$tipo: $tabela sem coluna $dataCol.");
        return;
    }

    $mostrar = [$idCol, $dataCol];
    foreach (['numero_factura','numero_cotacao','venda_id','codigo_venda','tipo','total','pdf_path'] as $c) {
        if (in_array($c, $cols, true) && !in_array($c, $mostrar, true)) $mostrar[] = $c;
    }

    out("\n========== $tipo: $tabela ==========");
    $rows = $pdo->query('SELECT ' . implode(',', array_map(fn($c) => "`$c`", $mostrar)) . " FROM `$tabela` ORDER BY `$dataCol`, `$idCol`")->fetchAll(PDO::FETCH_ASSOC);
    $antes = 0; $depois = 0;

    foreach ($rows as $r) {
        $dt = (string)$r[$dataCol];
        $antigo = $dt < '2027-01-01 13:55:26';
        if ($antigo) $antes++; else $depois++;
        $extra = '';
        if ($itensTabela !== '' && $fkItem !== '' && tabelaExiste($pdo, $tipo, $itensTabela)) {
            $s = $pdo->prepare("SELECT COUNT(*) FROM `$itensTabela` WHERE `$fkItem`=?");
            $s->execute([$r[$idCol]]);
            $extra = ' | Itens=' . (int)$s->fetchColumn();
        }
        out(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . $extra . ($antigo ? ' | ANTERIOR AO CORTE' : ' | A PRESERVAR'));
    }
    out("RESUMO $tipo $tabela: anteriores=$antes | a preservar=$depois | total=" . count($rows));
}

function filaSync(PDO $pdo, string $tipo): void {
    if (!tabelaExiste($pdo, $tipo, 'sync_queue')) return;
    out("\n========== $tipo: FILA DE SINCRONIZAÇÃO ==========");

    if ($tipo === 'SQLITE') {
        $sql = "SELECT table_name, operation, status, COUNT(*) AS total FROM sync_queue GROUP BY table_name, operation, status ORDER BY table_name, operation, status";
    } else {
        $sql = "SELECT tipo, status, COUNT(*) AS total FROM sync_queue GROUP BY tipo, status ORDER BY tipo, status";
    }
    foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
        out(json_encode($r, JSON_UNESCAPED_UNICODE));
    }
}

try {
    require __DIR__ . '/../../config/database.php';
    $mysql = Database::conectar();
    $mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    out("MYSQL: ligação estabelecida.");
    listarVendas($mysql, 'MYSQL', $inicio);
    listarDocumentos($mysql, 'MYSQL', 'facturas', 'data_emissao', 'id');
    listarDocumentos($mysql, 'MYSQL', 'cotacoes', 'data_criacao', 'id', 'cotacao_itens', 'cotacao_id');
    filaSync($mysql, 'MYSQL');
} catch (Throwable $e) {
    out("ERRO MYSQL: " . $e->getMessage());
}

try {
    $ficheiro = __DIR__ . '/../../client/localdb/mambo_local.db';
    $sqlite = new PDO('sqlite:' . $ficheiro);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->exec('PRAGMA foreign_keys=ON');
    out("\nSQLITE: ligação estabelecida.");
    listarVendas($sqlite, 'SQLITE', $inicio);
    listarDocumentos($sqlite, 'SQLITE', 'facturas', 'created_at', 'id');
    listarDocumentos($sqlite, 'SQLITE', 'cotacoes', 'created_at', 'id', 'cotacao_itens', 'cotacao_id');
    filaSync($sqlite, 'SQLITE');
} catch (Throwable $e) {
    out("ERRO SQLITE: " . $e->getMessage());
}

out("\nDiagnóstico de impacto concluído. Nenhum registo foi alterado.");