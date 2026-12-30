<?php

declare(strict_types=1);

require_once __DIR__ . '/../services/ProcessamentoComandosCentralService.php';

try {
    $processador = new ProcessamentoComandosCentralService();
    $resultado = $processador->processar();

    echo json_encode(
        $resultado,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    ) . PHP_EOL;

    // Outro processamento ja detem o bloqueio.
    if (($resultado['ocupado'] ?? false) === true) {
        exit(0);
    }

    if (($resultado['sucesso'] ?? false) !== true) {
        exit(1);
    }

    exit(0);

} catch (Throwable $e) {
    error_log(
        'Cron comandos Central: ' . $e->getMessage()
    );

    echo json_encode([
        'sucesso' => false,
        'erro' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

    exit(1);
}