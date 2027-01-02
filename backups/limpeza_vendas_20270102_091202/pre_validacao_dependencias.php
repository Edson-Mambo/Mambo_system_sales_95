<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$root = 'C:/xampp/htdocs/Mambo_system_sales_95';
$backup = __DIR__;

function secao(string $titulo): void {
    echo PHP_EOL . str_repeat('=', 65) . PHP_EOL;
    echo $titulo . PHP_EOL;
    echo str_repeat('=', 65) . PHP_EOL;
}

try {
    require $root . '/config/database.php';

    $mysql = Database::conectar();
    $mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $sqlite = new PDO('sqlite:' . $root . '/client/localdb/mambo_local.db');
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $preservar = [
        '13168881-3cfa-48b0-805d-2b148bc45e34',
        '0ed7af87-ef8d-453f-96ef-210380d23033'
    ];

    secao('1. TABELAS MYSQL E MOTORES');

    $tables = $mysql->query(
        "SELECT TABLE_NAME, TABLE_TYPE, ENGINE
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
         ORDER BY TABLE_TYPE, TABLE_NAME"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($tables as $t) {
        echo $t['TABLE_TYPE'] . ' | ' . $t['TABLE_NAME']
            . ' | ' . ($t['ENGINE'] ?? 'N/A') . PHP_EOL;
    }

    secao('2. CHAVES ESTRANGEIRAS QUE REFERENCIAM MYSQL vendas');

    $stmt = $mysql->query(
        "SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
                REFERENCED_COLUMN_NAME
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE()
           AND REFERENCED_TABLE_NAME = 'vendas'
         ORDER BY TABLE_NAME, COLUMN_NAME"
    );

    $fks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$fks) {
        echo "Nenhuma chave estrangeira encontrada." . PHP_EOL;
    } else {
        foreach ($fks as $fk) {
            echo $fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME']
                . ' -> vendas.' . $fk['REFERENCED_COLUMN_NAME']
                . ' [' . $fk['CONSTRAINT_NAME'] . ']' . PHP_EOL;
        }
    }

    secao('3. VENDAS MYSQL A PRESERVAR');

    $stmt = $mysql->prepare(
        "SELECT id, codigo_venda, uuid, total,
                COALESCE(data_hora, data_venda) AS data_registo
         FROM vendas
         WHERE uuid IN (?, ?)
         ORDER BY id"
    );
    $stmt->execute($preservar);
    $preservadas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($preservadas as $v) {
        echo json_encode($v, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }

    if (count($preservadas) !== 2) {
        echo "ALERTA: não foram encontradas exactamente as duas vendas previstas." . PHP_EOL;
    }

    secao('4. DEPENDENCIAS MYSQL DAS VENDAS ANTIGAS');

    $stmt = $mysql->query(
        "SELECT id, uuid, codigo_venda,
                COALESCE(data_hora, data_venda) AS data_registo
         FROM vendas
         WHERE COALESCE(data_hora, data_venda) < '2027-01-01 13:55:26'
           AND (uuid IS NULL OR uuid NOT IN (
             '13168881-3cfa-48b0-805d-2b148bc45e34',
             '0ed7af87-ef8d-453f-96ef-210380d23033'
           ))
         ORDER BY id"
    );

    $antigas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo 'Vendas antigas candidatas: ' . count($antigas) . PHP_EOL;

    foreach ($fks as $fk) {
        $tabela = str_replace('`', '``', $fk['TABLE_NAME']);
        $coluna = str_replace('`', '``', $fk['COLUMN_NAME']);

        $sql = "SELECT COUNT(*) FROM `$tabela` c
                INNER JOIN vendas v ON c.`$coluna` = v.id
                WHERE COALESCE(v.data_hora, v.data_venda) < '2027-01-01 13:55:26'
                  AND (v.uuid IS NULL OR v.uuid NOT IN (
                    '13168881-3cfa-48b0-805d-2b148bc45e34',
                    '0ed7af87-ef8d-453f-96ef-210380d23033'
                  ))";

        $count = (int)$mysql->query($sql)->fetchColumn();
        echo $fk['TABLE_NAME'] . '.' . $fk['COLUMN_NAME']
            . ': ' . $count . ' referências às vendas antigas' . PHP_EOL;
    }

    secao('5. SQLITE - DEVOLUCOES LIGADAS A VENDAS ANTIGAS');

    $stmt = $sqlite->query(
        "SELECT v.id, v.codigo_venda, v.uuid, COUNT(d.id) AS devolucoes
         FROM vendas v
         LEFT JOIN devolucoes d ON d.venda_id = v.id
         WHERE v.data_hora < '2027-01-01 13:55:26'
           AND (v.uuid IS NULL OR v.uuid NOT IN (
             '13168881-3cfa-48b0-805d-2b148bc45e34',
             '0ed7af87-ef8d-453f-96ef-210380d23033'
           ))
         GROUP BY v.id, v.codigo_venda, v.uuid
         HAVING COUNT(d.id) > 0
         ORDER BY v.id"
    );

    $devolucoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$devolucoes) {
        echo "Nenhuma devolução ligada às vendas antigas." . PHP_EOL;
    } else {
        foreach ($devolucoes as $d) {
            echo json_encode($d, JSON_UNESCAPED_UNICODE) . PHP_EOL;
        }
    }

    secao('6. SQLITE - AUTORIZACOES DE STOCK NEGATIVO');

    $colunasAuth = $sqlite->query(
        "PRAGMA table_info('autorizacoes_stock_negativo')"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($colunasAuth as $c) {
        echo $c['name'] . ' | ' . $c['type']
            . ' | NOT NULL=' . $c['notnull'] . PHP_EOL;
    }

    $colunas = array_column($colunasAuth, 'name');

    if (in_array('venda_id', $colunas, true)) {
        $stmt = $sqlite->query(
            "SELECT COUNT(*) FROM autorizacoes_stock_negativo a
             INNER JOIN vendas v ON a.venda_id = v.id
             WHERE v.data_hora < '2027-01-01 13:55:26'
               AND (v.uuid IS NULL OR v.uuid NOT IN (
                 '13168881-3cfa-48b0-805d-2b148bc45e34',
                 '0ed7af87-ef8d-453f-96ef-210380d23033'
               ))"
        );
        echo 'Autorizações ligadas às vendas antigas: '
            . $stmt->fetchColumn() . PHP_EOL;
    }

    secao('7. SQLITE - INTEGRIDADE E CHAVES ESTRANGEIRAS');

    $fkCheck = $sqlite->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
    echo 'Erros actuais de integridade referencial: ' . count($fkCheck) . PHP_EOL;

    $fkVendas = $sqlite->query("PRAGMA foreign_key_list('devolucoes')")
        ->fetchAll(PDO::FETCH_ASSOC);

    echo 'FK da tabela devolucoes:' . PHP_EOL;
    foreach ($fkVendas as $fk) {
        echo json_encode($fk, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }

    secao('8. RESULTADO');
    echo 'Diagnóstico concluído sem alterações às bases de dados.' . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}