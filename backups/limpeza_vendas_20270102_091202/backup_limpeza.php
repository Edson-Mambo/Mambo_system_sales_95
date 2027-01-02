<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

$root = 'C:/xampp/htdocs/Mambo_system_sales_95';
$backup = __DIR__;
$sqliteFile = $root . '/client/localdb/mambo_local.db';

function gravar(string $ficheiro, string $conteudo): void {
    if (file_put_contents($ficheiro, $conteudo) === false) {
        throw new RuntimeException("Não foi possível gravar: $ficheiro");
    }
}

function exportarTabela(PDO $pdo, string $tabela): array {
    $stmt = $pdo->query("SHOW CREATE TABLE `$tabela`");
    $estrutura = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$estrutura) {
        throw new RuntimeException("Não foi possível obter estrutura de $tabela");
    }

    $dados = $pdo->query("SELECT * FROM `$tabela`")->fetchAll(PDO::FETCH_ASSOC);

    return [
        'create_table' => array_values($estrutura)[1],
        'rows' => $dados,
        'count' => count($dados)
    ];
}

try {
    require $root . '/config/database.php';

    $mysql = Database::conectar();

    if (!$mysql instanceof PDO) {
        throw new RuntimeException('Database::conectar() não devolveu PDO.');
    }

    $mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tabelas = [
        'vendas',
        'produtos_vendidos',
        'facturas',
        'cotacoes',
        'cotacao_itens'
    ];

    $exportacao = [
        'created_at' => date('Y-m-d H:i:s'),
        'database' => 'mambo_system_95',
        'tables' => []
    ];

    foreach ($tabelas as $tabela) {
        $verificar = $mysql->prepare(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = ?"
        );
        $verificar->execute([$tabela]);

        if ((int)$verificar->fetchColumn() !== 1) {
            throw new RuntimeException("Tabela MySQL ausente: $tabela");
        }

        $exportacao['tables'][$tabela] = exportarTabela($mysql, $tabela);
    }

    $json = json_encode(
        $exportacao,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($json === false) {
        throw new RuntimeException('Falha ao serializar backup MySQL.');
    }

    gravar($backup . '/backup_mysql_tabelas.json', $json);

    // Backup SQLite consistente, incluindo dados ainda em WAL.
    $sqlite = new PDO('sqlite:' . $sqliteFile);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->exec('PRAGMA busy_timeout = 10000');
    $sqlite->exec('PRAGMA wal_checkpoint(FULL)');

    $sqliteBackup = $backup . '/mambo_local_backup.sqlite';
    if (file_exists($sqliteBackup)) {
        throw new RuntimeException('O ficheiro de backup SQLite já existe.');
    }

    $destino = str_replace("'", "''", $sqliteBackup);
    $sqlite->exec("VACUUM INTO '$destino'");

    $check = new PDO('sqlite:' . $sqliteBackup);
    $integridade = $check->query('PRAGMA integrity_check')->fetchColumn();

    if ($integridade !== 'ok') {
        throw new RuntimeException('Integridade do backup SQLite falhou: ' . $integridade);
    }

    $linhas = [];
    $linhas[] = 'BACKUP CONCLUIDO';
    $linhas[] = 'Data: ' . date('Y-m-d H:i:s');
    $linhas[] = '';
    $linhas[] = 'MYSQL - TABELAS EXPORTADAS';

    foreach ($exportacao['tables'] as $nome => $dados) {
        $linhas[] = $nome . ': ' . $dados['count'] . ' registos';
    }

    $linhas[] = '';
    $linhas[] = 'SQLITE: backup criado e integrity_check = ' . $integridade;
    $linhas[] = 'SQLite tamanho: ' . filesize($sqliteBackup) . ' bytes';
    $linhas[] = 'MySQL JSON tamanho: ' . filesize($backup . '/backup_mysql_tabelas.json') . ' bytes';

    gravar($backup . '/backup_relatorio.txt', implode(PHP_EOL, $linhas));

    echo implode(PHP_EOL, $linhas) . PHP_EOL;

} catch (Throwable $e) {
    file_put_contents(
        $backup . '/ERRO_BACKUP.txt',
        date('Y-m-d H:i:s') . PHP_EOL . $e->getMessage()
    );
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}