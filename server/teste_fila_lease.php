<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/services/FilaSincronizacaoService.php';

function gerarUuidTeste(): string
{
    $bytes = random_bytes(16);

    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

    $hex = bin2hex($bytes);

    return sprintf(
        '%s-%s-%s-%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 12, 4),
        substr($hex, 16, 4),
        substr($hex, 20, 12)
    );
}

$pdo = Database::conectar();
$fila = new FilaSincronizacaoService($pdo);

echo "===== TESTE DE LEASE =====\n";

try {
    $uuid = gerarUuidTeste();

    $adicionado = $fila->adicionar(
        'teste_lease',
        ['teste' => true],
        $uuid,
        3
    );

    echo "Operação adicionada: " . $uuid . "\n";

    $reserva = $fila->reservarLote(1, 5);

    if (empty($reserva['sucesso']) || empty($reserva['operacoes'][0])) {
        throw new RuntimeException('Não foi possível reservar a operação.');
    }

    $operacao = $reserva['operacoes'][0];

    echo "Token atribuído: " .
        (!empty($operacao['lease_token']) ? 'SIM' : 'NÃO') . "\n";

    $conclusaoFalsa = $fila->concluir(
        $uuid,
        gerarUuidTeste()
    );

    echo "Conclusão com token falso: " .
        ($conclusaoFalsa ? 'ACEITE' : 'REJEITADA') . "\n";

    $conclusaoReal = $fila->concluir(
        $uuid,
        $operacao['lease_token']
    );

    echo "Conclusão com token correcto: " .
        ($conclusaoReal ? 'ACEITE' : 'REJEITADA') . "\n";

    echo "\n===== RESULTADO =====\n";

    echo (!$conclusaoFalsa && $conclusaoReal)
        ? "SUCESSO: protecção de lease funcional.\n"
        : "FALHA: comportamento inesperado.\n";

} catch (Throwable $e) {
    echo "ERRO: " . $e->getMessage() . "\n";
}