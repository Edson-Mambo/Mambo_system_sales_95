<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$root = 'C:/xampp/htdocs/Mambo_system_sales_95';
$backup = __DIR__;
$cutoff = '2027-01-01 13:55:26';

$keep = [
    '13168881-3cfa-48b0-805d-2b148bc45e34',
    '0ed7af87-ef8d-453f-96ef-210380d23033'
];

$report = [];
$mysqlCommitted = false;
$sqliteCommitted = false;
$my = null;
$sq = null;

function logLine(string $s): void {
    global $report;
    $report[] = $s;
    echo $s . PHP_EOL;
}

function countRows(PDO $pdo, string $sql, array $params = []): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

function placeholders(array $values): string {
    if (!$values) {
        throw new RuntimeException('Lista vazia de identificadores.');
    }
    return implode(',', array_fill(0, count($values), '?'));
}

function ids(PDO $pdo, string $sql, array $params = []): array {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function requireCount(string $label, int $actual, int $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException(
            "$label mudou: esperado $expected, encontrado $actual. Operação cancelada."
        );
    }
}

function saveReport(string $status): void {
    global $backup, $report;
    $report[] = 'Estado final: ' . $status;
    $report[] = 'Data: ' . date('Y-m-d H:i:s');
    file_put_contents(
        $backup . '/resultado_limpeza_final.txt',
        implode(PHP_EOL, $report) . PHP_EOL
    );
}

try {
    require $root . '/config/database.php';

    $my = Database::conectar();
    $my->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sq = new PDO('sqlite:' . $root . '/client/localdb/mambo_local.db');
    $sq->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sq->exec('PRAGMA foreign_keys = ON');
    $sq->exec('PRAGMA busy_timeout = 15000');

    $mysqlBackup = $backup . '/mambo_system_95_completo.sql';
    $sqliteBackup = $backup . '/mambo_local_backup.sqlite';

    if (!is_file($mysqlBackup) || filesize($mysqlBackup) < 1000) {
        throw new RuntimeException('Backup integral MySQL inválido.');
    }

    if (!is_file($sqliteBackup) || filesize($sqliteBackup) < 1000) {
        throw new RuntimeException('Backup SQLite inválido.');
    }

    $checkSqliteBackup = new PDO('sqlite:' . $sqliteBackup);
    if ($checkSqliteBackup->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('Integridade do backup SQLite inválida.');
    }

    logLine('========== PRÉ-VALIDAÇÃO IMEDIATA ==========');

    // MySQL: identificar exactamente as vendas antigas.
    $stmt = $my->prepare(
        "SELECT id, uuid FROM vendas
         WHERE COALESCE(data_hora,data_venda) < ?
         AND (uuid IS NULL OR uuid NOT IN (?,?))
         ORDER BY id"
    );
    $stmt->execute([$cutoff, ...$keep]);
    $oldMyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $oldMyIds = array_map('intval', array_column($oldMyRows, 'id'));

    $keepMy = countRows($my,
        "SELECT COUNT(*) FROM vendas WHERE uuid IN (?,?)", $keep
    );

    requireCount('Vendas antigas MySQL', count($oldMyIds), 229);
    requireCount('Vendas preservadas MySQL', $keepMy, 2);
    requireCount('Total vendas MySQL', countRows($my, 'SELECT COUNT(*) FROM vendas'), 231);
    requireCount('Facturas MySQL', countRows($my, 'SELECT COUNT(*) FROM facturas'), 12);
    requireCount('Cotações MySQL', countRows($my, 'SELECT COUNT(*) FROM cotacoes'), 11);
    requireCount('Itens de cotações MySQL', countRows($my, 'SELECT COUNT(*) FROM cotacao_itens'), 11);

    $oldMyItems = countRows($my,
        "SELECT COUNT(*) FROM produtos_vendidos
         WHERE venda_id IN (" . placeholders($oldMyIds) . ")",
        $oldMyIds
    );
    requireCount('Itens das vendas antigas MySQL', $oldMyItems, 248);

    $fks = $my->query(
        "SELECT TABLE_NAME,COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA=DATABASE()
         AND REFERENCED_TABLE_NAME='vendas'"
    )->fetchAll(PDO::FETCH_ASSOC);

    if (count($fks) !== 1 ||
        $fks[0]['TABLE_NAME'] !== 'produtos_vendidos' ||
        $fks[0]['COLUMN_NAME'] !== 'venda_id') {
        throw new RuntimeException('Dependências MySQL diferentes das validadas.');
    }

    $nonInno = countRows($my,
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE()
         AND TABLE_TYPE='BASE TABLE'
         AND ENGINE <> 'InnoDB'"
    );
    requireCount('Tabelas MySQL sem InnoDB', $nonInno, 0);

    // Preservar autorizações como auditoria, desligando apenas venda_id
    // se existirem referências e a coluna aceitar NULL.
    $authColumns = $my->query(
        "SELECT COLUMN_NAME, IS_NULLABLE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME='autorizacoes_stock_negativo'"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $authLinked = 0;
    if (isset($authColumns['venda_id'])) {
        $authLinked = countRows($my,
            "SELECT COUNT(*) FROM autorizacoes_stock_negativo a
             INNER JOIN vendas v ON a.venda_id=v.id
             WHERE v.id IN (" . placeholders($oldMyIds) . ")",
            $oldMyIds
        );

        if ($authLinked > 0 && $authColumns['venda_id'] !== 'YES') {
            throw new RuntimeException(
                'Autorizações de stock referenciam vendas antigas e venda_id não aceita NULL.'
            );
        }
    }

    // SQLite: confirmar vendas e dependências.
    $stmt = $sq->prepare(
        "SELECT id, uuid FROM vendas
         WHERE created_at < ?
         AND uuid NOT IN (?,?)
         ORDER BY id"
    );
    $stmt->execute([$cutoff, ...$keep]);
    $oldSqRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $oldSqIds = array_map('intval', array_column($oldSqRows, 'id'));

    requireCount('Vendas antigas SQLite', count($oldSqIds), 8);
    requireCount('Vendas preservadas SQLite',
        countRows($sq, 'SELECT COUNT(*) FROM vendas WHERE uuid IN (?,?)', $keep), 2);
    requireCount('Total vendas SQLite', countRows($sq, 'SELECT COUNT(*) FROM vendas'), 10);

    requireCount('Devoluções antigas SQLite',
        countRows($sq,
            "SELECT COUNT(*) FROM devolucoes
             WHERE venda_id IN (" . placeholders($oldSqIds) . ")",
            $oldSqIds
        ), 0);

    requireCount('Autorizações antigas SQLite',
        countRows($sq,
            "SELECT COUNT(*) FROM autorizacoes_stock_negativo
             WHERE venda_id IN (" . placeholders($oldSqIds) . ")",
            $oldSqIds
        ), 0);

    requireCount('Factura local FT-000001',
        countRows($sq, "SELECT COUNT(*) FROM facturas WHERE numero_factura='FT-000001'"), 1);

    requireCount('Cotação local COT-000001',
        countRows($sq, "SELECT COUNT(*) FROM cotacoes WHERE numero_cotacao='COT-000001'"), 1);

    requireCount('Facturas locais totais', countRows($sq, 'SELECT COUNT(*) FROM facturas'), 1);
    requireCount('Cotações locais totais', countRows($sq, 'SELECT COUNT(*) FROM cotacoes'), 1);

    $oldSqItemIds = ids($sq,
        "SELECT id FROM venda_itens
         WHERE venda_id IN (" . placeholders($oldSqIds) . ")",
        $oldSqIds
    );

    // Confirmar estrutura da fila de sincronização.
    $queueCols = array_column(
        $sq->query("PRAGMA table_info('sync_queue')")->fetchAll(PDO::FETCH_ASSOC),
        'name'
    );

    foreach (['table_name', 'record_id', 'uuid'] as $required) {
        if (!in_array($required, $queueCols, true)) {
            throw new RuntimeException("Coluna $required ausente em sync_queue.");
        }
    }

    $sqliteIntegrity = $sq->query('PRAGMA integrity_check')->fetchColumn();
    requireCount('Erros actuais de integridade SQLite',
        count($sq->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC)), 0);

    if ($sqliteIntegrity !== 'ok') {
        throw new RuntimeException('SQLite integrity_check não está OK.');
    }

    logLine('Vendas MySQL a eliminar: ' . count($oldMyIds));
    logLine('Itens MySQL a eliminar: ' . $oldMyItems);
    logLine('Facturas MySQL a eliminar: 12');
    logLine('Cotações MySQL a eliminar: 11');
    logLine('Vendas SQLite a eliminar: ' . count($oldSqIds));
    logLine('Itens SQLite a eliminar: ' . count($oldSqItemIds));
    logLine('Autorizações MySQL a preservar: ' . $authLinked);
    logLine('Vendas preservadas em cada base: 2');

    logLine('========== INÍCIO DAS TRANSACÇÕES ==========');

    $my->beginTransaction();
    $sq->beginTransaction();

    // MySQL: preservar auditoria de autorizações, se necessário.
    if ($authLinked > 0) {
        $stmt = $my->prepare(
            "UPDATE autorizacoes_stock_negativo
             SET venda_id = NULL
             WHERE venda_id IN (" . placeholders($oldMyIds) . ")"
        );
        $stmt->execute($oldMyIds);
    }

    // Apagar itens e documentos antigos antes dos registos principais.
    $stmt = $my->prepare(
        "DELETE FROM produtos_vendidos
         WHERE venda_id IN (" . placeholders($oldMyIds) . ")"
    );
    $stmt->execute($oldMyIds);

    $my->exec('DELETE FROM cotacao_itens');
    $my->exec('DELETE FROM cotacoes');
    $my->exec('DELETE FROM facturas');

    $stmt = $my->prepare(
        "DELETE FROM vendas WHERE id IN (" . placeholders($oldMyIds) . ")"
    );
    $stmt->execute($oldMyIds);

    // SQLite: remover apenas eventos de sincronização destas vendas/itens.
    $oldSaleUuids = array_column($oldSqRows, 'uuid');

    $queueSql = "DELETE FROM sync_queue
                 WHERE (table_name='vendas' AND record_id IN (" .
                 placeholders($oldSqIds) . "))
                    OR (table_name='venda_itens' AND record_id IN (" .
                 ($oldSqItemIds ? placeholders($oldSqItemIds) : 'NULL') . "))
                    OR uuid IN (" . placeholders($oldSaleUuids) . ")";

    $queueParams = array_merge(
        $oldSqIds,
        $oldSqItemIds,
        $oldSaleUuids
    );

    $stmt = $sq->prepare($queueSql);
    $stmt->execute($queueParams);
    $queueDeleted = $stmt->rowCount();

    if ($oldSqItemIds) {
        $stmt = $sq->prepare(
            "DELETE FROM venda_itens
             WHERE id IN (" . placeholders($oldSqItemIds) . ")"
        );
        $stmt->execute($oldSqItemIds);
    }

    $stmt = $sq->prepare(
        "DELETE FROM vendas WHERE id IN (" . placeholders($oldSqIds) . ")"
    );
    $stmt->execute($oldSqIds);

    // Verificações antes de confirmar as transacções.
    requireCount('Vendas restantes MySQL',
        countRows($my, 'SELECT COUNT(*) FROM vendas'), 2);
    requireCount('Itens antigos restantes MySQL',
        countRows($my,
            "SELECT COUNT(*) FROM produtos_vendidos
             WHERE venda_id IN (" . placeholders($oldMyIds) . ")",
            $oldMyIds
        ), 0);
    requireCount('Facturas MySQL restantes',
        countRows($my, 'SELECT COUNT(*) FROM facturas'), 0);
    requireCount('Cotações MySQL restantes',
        countRows($my, 'SELECT COUNT(*) FROM cotacoes'), 0);
    requireCount('Itens de cotações MySQL restantes',
        countRows($my, 'SELECT COUNT(*) FROM cotacao_itens'), 0);

    requireCount('Vendas restantes SQLite',
        countRows($sq, 'SELECT COUNT(*) FROM vendas'), 2);
    requireCount('Factura local preservada',
        countRows($sq, "SELECT COUNT(*) FROM facturas WHERE numero_factura='FT-000001'"), 1);
    requireCount('Cotação local preservada',
        countRows($sq, "SELECT COUNT(*) FROM cotacoes WHERE numero_cotacao='COT-000001'"), 1);

    $fkErrors = $sq->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
    requireCount('Erros FK SQLite depois da limpeza', count($fkErrors), 0);

    if ($sq->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
        throw new RuntimeException('Integridade SQLite falhou após a limpeza.');
    }

    logLine('========== CONFIRMAÇÃO DAS TRANSACÇÕES ==========');

    // Bases independentes: não existe uma transacção distribuída entre PDOs.
    // Cada base tem a sua própria transacção e backup integral.
    $my->commit();
    $mysqlCommitted = true;
    logLine('Transacção MySQL confirmada.');

    $sq->commit();
    $sqliteCommitted = true;
    logLine('Transacção SQLite confirmada.');

    logLine('========== VALIDAÇÃO FINAL ==========');

    requireCount('Vendas finais MySQL',
        countRows($my, 'SELECT COUNT(*) FROM vendas'), 2);
    requireCount('Vendas finais SQLite',
        countRows($sq, 'SELECT COUNT(*) FROM vendas'), 2);
    requireCount('Factura final SQLite',
        countRows($sq, 'SELECT COUNT(*) FROM facturas'), 1);
    requireCount('Cotação final SQLite',
        countRows($sq, 'SELECT COUNT(*) FROM cotacoes'), 1);

    logLine('Fila de sincronização removida: ' . $queueDeleted . ' registos.');
    logLine('Stock, movimentos, caixa, clientes, produtos e sequências não foram apagados.');
    logLine('PDFs originais não foram apagados.');
    saveReport('LIMPEZA CONCLUÍDA E VALIDADA');

} catch (Throwable $e) {
    if ($my instanceof PDO && $my->inTransaction()) {
        $my->rollBack();
    }

    if ($sq instanceof PDO && $sq->inTransaction()) {
        $sq->rollBack();
    }

    logLine('ERRO: ' . $e->getMessage());

    if ($mysqlCommitted xor $sqliteCommitted) {
        logLine('ATENÇÃO: apenas uma base confirmou a transacção.');
        logLine('Não continuar a utilizar o sistema até reconciliar com os backups.');
        saveReport('FALHA PARCIAL - RESTAURO/RECONCILIAÇÃO NECESSÁRIOS');
    } else {
        logLine('As transacções abertas foram revertidas.');
        saveReport('CANCELADA - SEM CONFIRMAÇÃO DAS TRANSACÇÕES');
    }

    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}