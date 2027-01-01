<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../services/AutenticacaoApiService.php';
require_once __DIR__ . '/../../services/ProtecaoReplayService.php';
require_once __DIR__ . '/../../services/RateLimitService.php';
require_once __DIR__ . '/../../services/SincronizacaoInstalacaoService.php';
require_once __DIR__ . '/../../services/IdempotenciaApiService.php';

exigirMetodo('POST');

$dados = receberJson();

$codigoInstalacao = $dados['codigo_instalacao'] ?? null;
$chaveApi = $dados['chave_api'] ?? null;
$timestamp = $dados['timestamp'] ?? null;
$nonce = $dados['nonce'] ?? null;
$metadados = $dados['metadados'] ?? null;

$operacaoUuid = $dados['operacao_uuid'] ?? null;

if (
    !is_string($operacaoUuid) ||
    !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $operacaoUuid)
) {
    respostaJson(false, 'UUID da operação inválido.', [], 400);
}

if (
    !is_string($codigoInstalacao) ||
    trim($codigoInstalacao) === '' ||
    !is_string($chaveApi) ||
    $chaveApi === '' ||
    !is_int($timestamp) ||
    !is_string($nonce) ||
    !is_array($metadados) ||
    array_is_list($metadados)
) {
    respostaJson(false, 'Dados de sincronizacao invalidos.', [], 400);
}

$ip = obterEnderecoIp();
$pdo = null;
$rateLimit = null;
$autenticacaoConcluida = false;

try {
    $nome = $metadados['nome_computador'] ?? null;
    $sistema = $metadados['sistema_operativo'] ?? null;
    $versao = $metadados['versao_sistema'] ?? null;
    $ipTailscale = $metadados['ip_tailscale'] ?? null;

    if (
        !is_string($nome) ||
        !is_string($sistema) ||
        !is_string($versao) ||
        ($ipTailscale !== null && !is_string($ipTailscale))
    ) {
        respostaJson(false, 'Metadados invalidos.', [], 400);
    }

    $pdo = obterLigacaoApi();
    $rateLimit = new RateLimitService($pdo);

    try {
        $rateLimit->verificar($codigoInstalacao, $ip);
    } catch (RuntimeException $e) {
        respostaJson(
            false,
            'Limite de tentativas atingido. Tente novamente mais tarde.',
            [],
            429
        );
    }

    if (strlen($chaveApi) < 32 || strlen($chaveApi) > 128) {
        $rateLimit->registarFalha($codigoInstalacao, $ip);

        respostaJson(
            false,
            'Autenticacao recusada ou pedido invalido.',
            [],
            401
        );
    }

    $pdo->beginTransaction();

    $autenticacao = new AutenticacaoApiService($pdo);

    $resultado = $autenticacao->autenticar(
        $codigoInstalacao,
        $chaveApi,
        $ip
    );

    $autenticacaoConcluida = true;

    $protecao = new ProtecaoReplayService($pdo);

    $protecao->validar(
        (int) $resultado['instalacao_id'],
        $timestamp,
        $nonce
    );

    $idempotencia = new IdempotenciaApiService($pdo);

    $estadoOperacao = $idempotencia->verificarOuReservar(
        (int) $resultado['instalacao_id'],
        $operacaoUuid,
        'api/instalacoes/sincronizar_metadados.php',
        ['metadados' => $metadados]
    );

    if ($estadoOperacao['estado'] === 'conflito') {
        $pdo->rollBack();
        respostaJson(false, 'Este UUID já foi utilizado com outro conteúdo ou endpoint.', [], 409);
        return;
    }

    if ($estadoOperacao['estado'] === 'ocupada') {
        $pdo->rollBack();
        respostaJson(false, 'Esta operação encontra-se em processamento.', [], 409);
        return;
    }

    if ($estadoOperacao['estado'] === 'concluida') {
        $pdo->commit();
        respostaJson(true, 'Metadados da instalacao sincronizados com sucesso.', $estadoOperacao['dados']);
        return;
    }

    $servico = new SincronizacaoInstalacaoService($pdo);

    $sincronizacao = $servico->sincronizar(
        (int) $resultado['instalacao_id'],
        $metadados,
        $ip
    );

    $dadosResposta = [
        'instalacao_id' => (int) $resultado['instalacao_id'],
        'codigo_instalacao' => $resultado['codigo_instalacao'],
        'sincronizado' => true,
        'ip_tailscale_actualizado' =>
            $sincronizacao['ip_tailscale_actualizado']
    ];

    $idempotencia->concluir(
        (int) $resultado['instalacao_id'],
        $operacaoUuid,
        $dadosResposta
    );

    $pdo->commit();

    respostaJson(
        true,
        'Metadados da instalacao sincronizados com sucesso.',
        $dadosResposta
    );

} catch (InvalidArgumentException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respostaJson(false, $e->getMessage(), [], 400);

} catch (RuntimeException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (!$autenticacaoConcluida && $rateLimit instanceof RateLimitService) {
        try {
            $rateLimit->registarFalha($codigoInstalacao, $ip);
        } catch (Throwable $erroRateLimit) {
            error_log('Erro ao registar falha de autenticacao: ' .
                $erroRateLimit->getMessage());
        }
    }

    error_log('Falha na sincronizacao de metadados: ' . $e->getMessage());

    error_log(
        'Falha na sincronizacao: ' .
        $e->getMessage()
    );

    $codigoResposta = $autenticacaoConcluida ? 500 : 401;

    $mensagemResposta = $autenticacaoConcluida
        ? 'Erro durante o processamento da sincronizacao.'
        : 'Autenticacao recusada ou pedido invalido.';

    respostaJson(
        false,
        $mensagemResposta,
        [],
        $codigoResposta
    );

} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Erro interno na sincronizacao de metadados: ' .
        $e->getMessage()
    );

    respostaJson(false, 'Erro interno do servidor.', [], 500);
}