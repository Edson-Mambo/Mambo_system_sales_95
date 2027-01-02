<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$root = 'C:/xampp/htdocs/Mambo_system_sales_95';
$cutoff = '2027-01-01 13:55:26';

$keep = [
    '13168881-3cfa-48b0-805d-2b148bc45e34',
    '0ed7af87-ef8d-453f-96ef-210380d23033'
];

function secao(string $s): void {
    echo PHP_EOL . '========== ' . $s . ' ==========' . PHP_EOL;
}

function contar(PDO $pdo, string $sql, array $params = []): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

try {
    require $root . '/config/database.php';

    $my = Database::conectar();
    $my->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sq = new PDO('sqlite:' . $root . '/client/localdb/mambo_local.db');
    $sq->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sq->exec('PRAGMA busy_timeout = 10000');

    $resultados = [];
    $falhas = [];

    secao('MYSQL - VENDAS');

    $oldMy = contar($my,
        "SELECT COUNT(*) FROM vendas
         WHERE COALESCE(data_hora,data_venda) < ?
         AND (uuid IS NULL OR uuid NOT IN (?,?))",
        [$cutoff, ...$keep]
    );

    $keepMy = contar($my,
        "SELECT COUNT(*) FROM vendas WHERE uuid IN (?,?)", $keep
    );

    $itemsMy = contar($my,
        "SELECT COUNT(*) FROM produtos_vendidos p
         INNER JOIN vendas v ON v.id=p.venda_id
         WHERE COALESCE(v.data_hora,v.data_venda) < ?
         AND (v.uuid IS NULL OR v.uuid NOT IN (?,?))",
        [$cutoff, ...$keep]
    );

    echo "Vendas antigas: $oldMy (esperado: 229)" . PHP_EOL;
    echo "Vendas a preservar: $keepMy (esperado: 2)" . PHP_EOL;
    echo "Itens associados: $itemsMy (esperado: 248)" . PHP_EOL;

    if ($oldMy !== 229) $falhas[] = 'Contagem de vendas antigas MySQL diferente de 229.';
    if ($keepMy !== 2) $falhas[] = 'As duas vendas a preservar não foram encontradas.';
    if ($itemsMy !== 248) $falhas[] = 'Contagem de itens MySQL diferente de 248.';

    secao('MYSQL - DOCUMENTOS ANTIGOS');

    $facturasMy = contar($my, 'SELECT COUNT(*) FROM facturas');
    $cotacoesMy = contar($my, 'SELECT COUNT(*) FROM cotacoes');
    $itensCotMy = contar($my, 'SELECT COUNT(*) FROM cotacao_itens');

    echo "Facturas antigas: $facturasMy (esperado: 12)" . PHP_EOL;
    echo "Cotações antigas: $cotacoesMy (esperado: 11)" . PHP_EOL;
    echo "Itens de cotações: $itensCotMy (esperado: 11)" . PHP_EOL;

    if ($facturasMy !== 12) $falhas[] = 'Quantidade de facturas MySQL mudou.';
    if ($cotacoesMy !== 11) $falhas[] = 'Quantidade de cotações MySQL mudou.';
    if ($itensCotMy !== 11) $falhas[] = 'Quantidade de itens de cotação MySQL mudou.';

    secao('MYSQL - CHAVES ESTRANGEIRAS');

    $fks = $my->query(
        "SELECT TABLE_NAME,COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA=DATABASE()
         AND REFERENCED_TABLE_NAME='vendas'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($fks as $fk) {
        echo $fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME'] . PHP_EOL;
        if ($fk['TABLE_NAME'] !== 'produtos_vendidos'
            || $fk['COLUMN_NAME'] !== 'venda_id') {
            $falhas[] = 'Foi encontrada uma dependência MySQL inesperada.';
        }
    }

    if (count($fks) !== 1) {
        $falhas[] = 'Número inesperado de chaves estrangeiras para vendas no MySQL.';
    }

    $motores = $my->query(
        "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($motores as $m) {
        if (strtoupper((string)$m['ENGINE']) !== 'INNODB') {
            $falhas[] = 'Tabela MySQL sem InnoDB: ' . $m['TABLE_NAME'];
        }
    }

    secao('SQLITE - VENDAS');

    $oldSq = contar($sq,
        "SELECT COUNT(*) FROM vendas
         WHERE created_at < ?
         AND uuid NOT IN (?,?)",
        [$cutoff, ...$keep]
    );

    $keepSq = contar($sq,
        "SELECT COUNT(*) FROM vendas WHERE uuid IN (?,?)", $keep
    );

    $returns = contar($sq,
        "SELECT COUNT(*) FROM devolucoes d
         INNER JOIN vendas v ON v.id=d.venda_id
         WHERE v.created_at < ? AND v.uuid NOT IN (?,?)",
        [$cutoff, ...$keep]
    );

    $auth = contar($sq,
        "SELECT COUNT(*) FROM autorizacoes_stock_negativo a
         INNER JOIN vendas v ON v.id=a.venda_id
         WHERE v.created_at < ? AND v.uuid NOT IN (?,?)",
        [$cutoff, ...$keep]
    );

    $facturasSq = contar($sq, 'SELECT COUNT(*) FROM facturas');
    $cotacoesSq = contar($sq, 'SELECT COUNT(*) FROM cotacoes');

    echo "Vendas antigas: $oldSq (esperado: 8)" . PHP_EOL;
    echo "Vendas a preservar: $keepSq (esperado: 2)" . PHP_EOL;
    echo "Devoluções antigas: $returns (esperado: 0)" . PHP_EOL;
    echo "Autorizações antigas: $auth (esperado: 0)" . PHP_EOL;
    echo "Facturas locais: $facturasSq (esperado: 1)" . PHP_EOL;
    echo "Cotações locais: $cotacoesSq (esperado: 1)" . PHP_EOL;

    if ($oldSq !== 8) $falhas[] = 'Contagem de vendas antigas SQLite diferente de 8.';
    if ($keepSq !== 2) $falhas[] = 'As duas vendas a preservar não foram encontradas na SQLite.';
    if ($returns !== 0) $falhas[] = 'Existem devoluções associadas às vendas antigas.';
    if ($auth !== 0) $falhas[] = 'Existem autorizações associadas às vendas antigas.';
    if ($facturasSq !== 1) $falhas[] = 'A factura local esperada não está isolada.';
    if ($cotacoesSq !== 1) $falhas[] = 'A cotação local esperada não está isolada.';

    secao('SQLITE - INTEGRIDADE');

    $integridade = $sq->query('PRAGMA integrity_check')->fetchColumn();
    $fkCheck = $sq->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);

    echo "Integrity check: $integridade" . PHP_EOL;
    echo 'Erros FK: ' . count($fkCheck) . PHP_EOL;

    if ($integridade !== 'ok') $falhas[] = 'SQLite integrity_check não está OK.';
    if (count($fkCheck) !== 0) $falhas[] = 'SQLite tem erros de integridade referencial.';

    secao('RESULTADO FINAL');

    if ($falhas) {
        echo "PRÉ-VALIDAÇÃO REPROVADA. NENHUM DADO FOI ALTERADO." . PHP_EOL;
        foreach ($falhas as $f) echo "ERRO: $f" . PHP_EOL;
        exit(2);
    }

    echo "PRÉ-VALIDAÇÃO APROVADA." . PHP_EOL;
    echo "Nenhum dado foi alterado." . PHP_EOL;
    echo "Aguardando autorização explícita para a limpeza." . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}