<?php
declare(strict_types=1);

require_once __DIR__ . '/../services/ProcessadorFilaSincronizacaoService.php';
require_once __DIR__ . '/../services/FilaSincronizacaoService.php';

class CentralIndisponivelTeste extends CentralLicencaService
{
    public function __construct()
    {
        // Não inicializa comunicação real nesta fase.
    }

    public function sincronizarDispositivos(
        string $codigoInstalacao,
        string $chaveApi,
        array $dispositivos
    ): array {
        throw new RuntimeException(
            'TESTE CONTROLADO: Central temporariamente indisponível.'
        );
    }
}

try {
    date_default_timezone_set('Africa/Maputo');

    $pdo = Database::conectar();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Não consumir operações que já pertençam ao funcionamento normal.
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM sync_queue
        WHERE status IN ('pending', 'processing')
    ");

    $ativas = (int) $stmt->fetchColumn();

    if ($ativas > 0) {
        throw new RuntimeException(
            "Teste interrompido: existem $ativas operações pendentes ou em processamento."
        );
    }

    // Obter o snapshot real dos dispositivos.
    $stmt = $pdo->query("
        SELECT uuid, nome_dispositivo, codigo_dispositivo,
               estado, ultima_conexao
        FROM dispositivos_pos
        ORDER BY id ASC
    ");

    $dispositivos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$dispositivos) {
        throw new RuntimeException('Não existem dispositivos para testar.');
    }

    $fila = new FilaSincronizacaoService($pdo);

    $adicao = $fila->adicionar(
        'dispositivos_snapshot',
        ['dispositivos' => $dispositivos],
        null,
        10
    );

    if (empty($adicao['sucesso']) || empty($adicao['uuid'])) {
        throw new RuntimeException('Não foi possível criar a operação de teste.');
    }

    $uuid = $adicao['uuid'];

    echo "FASE 1 - SIMULAR INDISPONIBILIDADE\n";
    echo "UUID: $uuid\n";

    $simulador = new CentralIndisponivelTeste();
    $processadorTeste = new ProcessadorFilaSincronizacaoService(
        $pdo,
        $simulador
    );

    $resultadoFalha = $processadorTeste->processar(1);

    echo json_encode(
        $resultadoFalha,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . "\n";

    // Confirmar que a operação foi reagendada.
    $stmt = $pdo->prepare("
        SELECT status, tentativas, max_tentativas,
               proxima_tentativa, lease_ate, ultimo_erro
        FROM sync_queue
        WHERE uuid = :uuid
        LIMIT 1
    ");

    $stmt->execute(['uuid' => $uuid]);
    $registo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$registo ||
        $registo['status'] !== 'pending' ||
        (int) $registo['tentativas'] !== 1 ||
        empty($registo['ultimo_erro'])
    ) {
        throw new RuntimeException(
            'A falha não produziu o reagendamento esperado.'
        );
    }

    echo "\nRESULTADO DA FASE 1:\n";
    echo json_encode(
        $registo,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . "\n";

    // Antecipar apenas esta operação para testar a recuperação imediatamente.
    $stmt = $pdo->prepare("
        UPDATE sync_queue
        SET proxima_tentativa = DATE_SUB(NOW(), INTERVAL 1 SECOND),
            lease_ate = NULL
        WHERE uuid = :uuid
          AND status = 'pending'
    ");

    $stmt->execute(['uuid' => $uuid]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'Não foi possível preparar a operação para a recuperação.'
        );
    }

    echo "\nFASE 2 - RESTABELECER COMUNICAÇÃO REAL\n";

    // Serviço real: utiliza a configuração e as credenciais existentes.
    $processadorReal = new ProcessadorFilaSincronizacaoService($pdo);
    $resultadoRecuperacao = $processadorReal->processar(1);

    echo json_encode(
        $resultadoRecuperacao,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . "\n";

    $stmt = $pdo->prepare("
        SELECT status, tentativas, proxima_tentativa,
               processado_em, ultimo_erro
        FROM sync_queue
        WHERE uuid = :uuid
        LIMIT 1
    ");

    $stmt->execute(['uuid' => $uuid]);
    $final = $stmt->fetch(PDO::FETCH_ASSOC);

    echo "\nESTADO FINAL DA OPERAÇÃO:\n";
    echo json_encode(
        $final,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    ) . "\n";

    if (!$final || $final['status'] !== 'completed') {
        throw new RuntimeException(
            'A recuperação não terminou com estado completed.'
        );
    }

    echo "\nTESTE CONCLUÍDO COM SUCESSO.\n";

} catch (Throwable $e) {
    fwrite(STDERR, "\nERRO NO TESTE: " . $e->getMessage() . "\n");
    exit(1);
}