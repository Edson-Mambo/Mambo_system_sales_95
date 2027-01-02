<?php
declare(strict_types=1);

$db = new PDO(
    'sqlite:C:/xampp/htdocs/Mambo_system_sales_95/client/localdb/mambo_local.db'
);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function mostrarTabela(PDO $db, string $tabela): array {
    echo PHP_EOL . "===== $tabela =====" . PHP_EOL;
    $cols = $db->query("PRAGMA table_info('$tabela')")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cols as $c) {
        echo $c['name'] . ' | ' . $c['type']
            . ' | NOT NULL=' . $c['notnull'] . PHP_EOL;
    }

    echo 'Foreign keys:' . PHP_EOL;
    foreach ($db->query("PRAGMA foreign_key_list('$tabela')")->fetchAll(PDO::FETCH_ASSOC) as $fk) {
        echo json_encode($fk, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }

    return array_column($cols, 'name');
}

try {
    $vendasCols = mostrarTabela($db, 'vendas');
    $devolucoesCols = mostrarTabela($db, 'devolucoes');
    $authCols = mostrarTabela($db, 'autorizacoes_stock_negativo');

    echo PHP_EOL . "===== VENDAS ANTIGAS =====" . PHP_EOL;

    $dataCol = null;
    foreach (['created_at', 'data_venda', 'data_hora', 'updated_at'] as $c) {
        if (in_array($c, $vendasCols, true)) {
            $dataCol = $c;
            break;
        }
    }

    if ($dataCol === null) {
        throw new RuntimeException('Não foi identificada a coluna de data de vendas.');
    }

    echo "Coluna de data utilizada: $dataCol" . PHP_EOL;

    $sql = "SELECT id, uuid, codigo_venda, `$dataCol` AS data_registo
            FROM vendas
            WHERE `$dataCol` < '2027-01-01 13:55:26'
              AND (uuid IS NULL OR uuid NOT IN (
                '13168881-3cfa-48b0-805d-2b148bc45e34',
                '0ed7af87-ef8d-453f-96ef-210380d23033'
              ))
            ORDER BY id";

    $antigas = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    echo 'Total de vendas antigas candidatas: ' . count($antigas) . PHP_EOL;

    echo PHP_EOL . "===== DEVOLUCOES DAS VENDAS ANTIGAS =====" . PHP_EOL;

    if (!in_array('venda_id', $devolucoesCols, true)) {
        echo "A tabela devolucoes não possui coluna venda_id." . PHP_EOL;
    } else {
        $sql = "SELECT v.id, v.codigo_venda, v.uuid,
                       COUNT(d.id) AS total_devolucoes
                FROM vendas v
                INNER JOIN devolucoes d ON d.venda_id = v.id
                WHERE v.`$dataCol` < '2027-01-01 13:55:26'
                  AND (v.uuid IS NULL OR v.uuid NOT IN (
                    '13168881-3cfa-48b0-805d-2b148bc45e34',
                    '0ed7af87-ef8d-453f-96ef-210380d23033'
                  ))
                GROUP BY v.id, v.codigo_venda, v.uuid
                ORDER BY v.id";

        $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo "Nenhuma devolução ligada às vendas antigas." . PHP_EOL;
        } else {
            foreach ($rows as $r) {
                echo json_encode($r, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            }
        }
    }

    echo PHP_EOL . "===== AUTORIZACOES DE STOCK =====" . PHP_EOL;

    if (in_array('venda_id', $authCols, true)) {
        $sql = "SELECT COUNT(*)
                FROM autorizacoes_stock_negativo a
                INNER JOIN vendas v ON a.venda_id = v.id
                WHERE v.`$dataCol` < '2027-01-01 13:55:26'
                  AND (v.uuid IS NULL OR v.uuid NOT IN (
                    '13168881-3cfa-48b0-805d-2b148bc45e34',
                    '0ed7af87-ef8d-453f-96ef-210380d23033'
                  ))";

        echo 'Autorizações associadas a vendas antigas: '
            . $db->query($sql)->fetchColumn() . PHP_EOL;
    } else {
        echo "Não existe coluna venda_id." . PHP_EOL;
    }

    echo PHP_EOL . "===== INTEGRIDADE SQLITE =====" . PHP_EOL;
    $fk = $db->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC);
    echo 'Erros existentes: ' . count($fk) . PHP_EOL;

    echo PHP_EOL . "Diagnóstico concluído sem alterações." . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}