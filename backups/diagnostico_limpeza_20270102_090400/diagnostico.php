<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$inicio = '2027-01-01 13:55:26';

function linha(string $texto = ''): void {
    echo $texto . PHP_EOL;
}

function listarPDO(PDO $pdo, string $tipo): void {
    linha("\n========== $tipo: TABELAS E COLUNAS ==========");

    if ($tipo === 'MYSQL') {
        $tabelas = $pdo->query("
            SELECT TABLE_NAME
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_TYPE = 'BASE TABLE'
            ORDER BY TABLE_NAME
        ")->fetchAll(PDO::FETCH_COLUMN);
    } else {
        $tabelas = $pdo->query("
            SELECT name FROM sqlite_master
            WHERE type='table' AND name NOT LIKE 'sqlite_%'
            ORDER BY name
        ")->fetchAll(PDO::FETCH_COLUMN);
    }

    foreach ($tabelas as $tabela) {
        $seguro = str_replace('`', '``', (string)$tabela);

        linha("\n--- Tabela: $tabela ---");

        if ($tipo === 'MYSQL') {
            $stmt = $pdo->prepare("
                SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
                ORDER BY ORDINAL_POSITION
            ");
            $stmt->execute([$tabela]);
            $colunas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $colunas = $pdo->query(
                'PRAGMA table_info("' . str_replace('"', '""', (string)$tabela) . '")'
            )->fetchAll(PDO::FETCH_ASSOC);
        }

        $nomes = [];

        foreach ($colunas as $coluna) {
            $nome = $tipo === 'MYSQL'
                ? $coluna['COLUMN_NAME']
                : $coluna['name'];

            $nomes[] = $nome;

            $detalhe = $tipo === 'MYSQL'
                ? $coluna['COLUMN_TYPE'] . ', chave=' . $coluna['COLUMN_KEY']
                : $coluna['type'] . ', pk=' . $coluna['pk'];

            linha("  $nome [$detalhe]");
        }

        try {
            $total = $pdo->query(
                'SELECT COUNT(*) FROM "' . str_replace('"', '""', (string)$tabela) . '"'
            )->fetchColumn();

            linha("  TOTAL DE REGISTOS: $total");
        } catch (Throwable $e) {
            linha("  TOTAL: não disponível");
        }

        if ($tipo === 'SQLITE') {
            $fks = $pdo->query(
                'PRAGMA foreign_key_list("' . str_replace('"', '""', (string)$tabela) . '")'
            )->fetchAll(PDO::FETCH_ASSOC);

            foreach ($fks as $fk) {
                linha(
                    "  FK: {$fk['from']} -> {$fk['table']}.{$fk['to']}"
                );
            }
        }
    }

    if ($tipo === 'MYSQL') {
        linha("\n========== MYSQL: CHAVES ESTRANGEIRAS ==========");

        $fks = $pdo->query("
            SELECT TABLE_NAME, COLUMN_NAME,
                   REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY TABLE_NAME, COLUMN_NAME
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($fks as $fk) {
            linha(
                "{$fk['TABLE_NAME']}.{$fk['COLUMN_NAME']} -> " .
                "{$fk['REFERENCED_TABLE_NAME']}.{$fk['REFERENCED_COLUMN_NAME']}"
            );
        }
    }

    linha("\n========== $tipo: COLUNAS DE DATA ==========");

    foreach ($tabelas as $tabela) {
        if ($tipo === 'MYSQL') {
            $stmt = $pdo->prepare("
                SELECT COLUMN_NAME
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND (
                    COLUMN_NAME LIKE '%data%'
                    OR COLUMN_NAME LIKE '%created%'
                    OR COLUMN_NAME LIKE '%updated%'
                    OR COLUMN_NAME LIKE '%hora%'
                  )
            ");
            $stmt->execute([$tabela]);
            $datas = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $cols = $pdo->query(
                'PRAGMA table_info("' . str_replace('"', '""', (string)$tabela) . '")'
            )->fetchAll(PDO::FETCH_ASSOC);

            $datas = [];
            foreach ($cols as $col) {
                $nome = strtolower($col['name']);
                if (
                    str_contains($nome, 'data') ||
                    str_contains($nome, 'created') ||
                    str_contains($nome, 'updated') ||
                    str_contains($nome, 'hora')
                ) {
                    $datas[] = $col['name'];
                }
            }
        }

        foreach ($datas as $coluna) {
            linha("$tabela.$coluna");
        }
    }
}

try {
    require __DIR__ . '/../../config/database.php';

    $mysql = Database::conectar();
    linha("MYSQL: ligação estabelecida.");
    linha("PONTO DE CORTE: $inicio");
    listarPDO($mysql, 'MYSQL');

} catch (Throwable $e) {
    linha("ERRO MYSQL: " . $e->getMessage());
}

try {
    $caminho = __DIR__ . '/../../client/localdb/mambo_local.db';

    if (!is_file($caminho)) {
        throw new RuntimeException('SQLite local não encontrado.');
    }

    $sqlite = new PDO('sqlite:' . $caminho);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->exec('PRAGMA foreign_keys = ON');

    linha("\nSQLITE: ligação estabelecida.");
    listarPDO($sqlite, 'SQLITE');

} catch (Throwable $e) {
    linha("ERRO SQLITE: " . $e->getMessage());
}

