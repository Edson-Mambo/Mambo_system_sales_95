<?php
declare(strict_types=1);

/**
 * Recolhe os metadados da instalacao Back Office
 * e regista a operacao na fila offline.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Acesso permitido apenas por linha de comandos.\n");
}

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../services/SincronizacaoMetadadosBackofficeService.php';

try {
    $servico = new SincronizacaoMetadadosBackofficeService();
    $resultado = $servico->enfileirar();

    echo json_encode(
        $resultado,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES |
        JSON_PRETTY_PRINT
    ) . PHP_EOL;

    if (empty($resultado['sucesso'])) {
        exit(1);
    }

    exit(0);

} catch (Throwable $e) {
    error_log(
        '[METADADOS CENTRAL] ' . $e->getMessage()
    );

    echo "ERRO: " . $e->getMessage() . PHP_EOL;
    exit(1);
}