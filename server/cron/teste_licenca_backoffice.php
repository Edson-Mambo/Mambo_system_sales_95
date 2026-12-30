<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/GestaoLicencaBackofficeService.php';

try {
    $servico = new GestaoLicencaBackofficeService();
    $resultado = $servico->sincronizar();

    echo json_encode(
        $resultado,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . PHP_EOL;

} catch (Throwable $e) {
    fwrite(STDERR, "ERRO: " . $e->getMessage() . PHP_EOL);
    exit(1);
}