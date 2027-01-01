<?php
require_once __DIR__ . '/client/config/database.php';

$pdo = Database::conectarLocal();

$old = 'cbe3ebce-4c67-4f9e-ad2f-41e449dd59b6';
$new = 'f693e352-9f4d-4e42-b962-0e1906a2112f';
$backup = 'C:\\xampp\\htdocs\\Mambo_system_sales_95\\backups\\sincronizacao\\mambo_local_ANTES_UUID_ARMAZEM_20261231_212338.db';

$stmt = $pdo->prepare("SELECT uuid FROM armazens WHERE id = 1");
$stmt->execute();
$actual = $stmt->fetchColumn();
$stmt->closeCursor();

if ($actual !== $old) {
    throw new RuntimeException(
        "UUID local inesperado: " . var_export($actual, true)
    );
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM armazens WHERE uuid = ?");
$stmt->execute([$new]);
$exists = (int)$stmt->fetchColumn();
$stmt->closeCursor();

if ($exists > 0) {
    throw new RuntimeException(
        "O UUID remoto já existe noutro registo local."
    );
}

// Garantir que não existem consultas activas.
$pdo->query("PRAGMA wal_checkpoint(FULL)")->closeCursor();

$backupSql = str_replace("'", "''", $backup);
$pdo->exec("VACUUM INTO '$backupSql'");

if (!is_file($backup) || filesize($backup) === 0) {
    throw new RuntimeException("Backup inválido ou vazio.");
}

$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare("
        UPDATE armazens
        SET uuid = ?, updated_at = CURRENT_TIMESTAMP
        WHERE id = 1 AND uuid = ?
    ");

    $stmt->execute([$new, $old]);
    $affected = $stmt->rowCount();
    $stmt->closeCursor();

    if ($affected !== 1) {
        throw new RuntimeException(
            "A actualização não alterou exactamente um registo."
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$stmt = $pdo->query("
    SELECT id, uuid, codigo, nome
    FROM armazens
    WHERE id = 1
");

print_r($stmt->fetch(PDO::FETCH_ASSOC));
$stmt->closeCursor();

$stmt = $pdo->query("
    SELECT COUNT(*) FROM sync_queue WHERE status = 'pendente'
");

echo "\nOperações pendentes: " . $stmt->fetchColumn() . "\n";
$stmt->closeCursor();

echo "Backup criado: $backup\n";
echo "UUID actualizado com sucesso.\n";