<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../services/FilaSincronizacaoService.php';

try {
    $pdo = Database::conectar();

    // Evitar criar outra operação enquanto existir uma pendente.
    $pendentes = $pdo->query("
        SELECT COUNT(*)
        FROM sync_queue
        WHERE tipo = 'dispositivos_snapshot'
          AND status IN ('pending', 'processing')
    ")->fetchColumn();

    if ((int) $pendentes > 0) {
        throw new RuntimeException(
            'Já existe uma sincronização de dispositivos pendente ou em execução.'
        );
    }

    // Obter os dispositivos reais do Back Office.
    $stmt = $pdo->query("
        SELECT
            uuid,
            nome_dispositivo,
            codigo_dispositivo,
            estado,
            ultima_conexao
        FROM dispositivos_pos
        ORDER BY id ASC
    ");

    $dispositivos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$dispositivos) {
        throw new RuntimeException(
            'Não existem dispositivos para sincronizar.'
        );
    }

    $fila = new FilaSincronizacaoService($pdo);

    $resultado = $fila->adicionar(
        'dispositivos_snapshot',
        ['dispositivos' => $dispositivos],
        null,
        10
    );

    echo json_encode([
        'sucesso' => $resultado['sucesso'] ?? false,
        'uuid' => $resultado['uuid'] ?? null,
        'dispositivos' => count($dispositivos),
        'estado' => 'pending',
        'mensagem' => $resultado['mensagem'] ?? null
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}