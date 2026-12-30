<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Acesso permitido apenas por linha de comandos.\n");
}

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../services/GestaoLicencaBackofficeService.php';

try {
    $servico = new GestaoLicencaBackofficeService();
    $resultado = $servico->sincronizar();

    echo json_encode(
        [
            'data_execucao' => date('Y-m-d H:i:s'),
            'processo' => 'Sincronizacao de licencas Mambo',
            'resultado' => $resultado
        ],
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    ) . PHP_EOL;

    exit(!empty($resultado['sucesso']) ? 0 : 1);

} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO NA SINCRONIZACAO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}