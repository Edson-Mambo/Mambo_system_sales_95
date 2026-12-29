<?php
declare(strict_types=1);

/*
 * Ponto de entrada CLI para o processamento automático
 * da fila de sincronização do Mambo Back Office.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Acesso permitido apenas por linha de comandos.\n");
}

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../services/ProcessadorFilaSincronizacaoService.php';

$limite = 10;

if (isset($argv[1])) {
    $argumento = filter_var($argv[1], FILTER_VALIDATE_INT);

    if ($argumento === false || $argumento < 1 || $argumento > 50) {
        fwrite(STDERR, "Limite inválido. Utiliza um valor entre 1 e 50.\n");
        exit(2);
    }

    $limite = $argumento;
}

try {
    $processador = new ProcessadorFilaSincronizacaoService();
    $resultado = $processador->processar($limite);

    echo json_encode(
        [
            'data_execucao' => date('Y-m-d H:i:s'),
            'processador' => 'Mambo Back Office',
            'resultado' => $resultado
        ],
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

    exit(!empty($resultado['sucesso']) ? 0 : 1);

} catch (Throwable $e) {
    fwrite(
        STDERR,
        "ERRO NO PROCESSADOR: " . $e->getMessage() . PHP_EOL
    );

    exit(1);
}