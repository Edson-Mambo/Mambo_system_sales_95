<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function responder(int $codigo, array $dados): void
{
    http_response_code($codigo);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, [
        'sucesso' => false,
        'mensagem' => 'Método não permitido.'
    ]);
    exit;
}

$usuarioId = (int)($_SESSION['usuario_id'] ?? 0);
$nivel = strtolower(trim((string)(
    $_SESSION['nivel'] ?? $_SESSION['nivel_acesso'] ?? ''
)));

$permissoes = [
    'admin',
    'administrador',
    'gerente',
    'supervisor',
    'caixa'
];

if (
    $usuarioId <= 0 ||
    empty($_SESSION['logado']) ||
    !in_array($nivel, $permissoes, true)
) {
    responder(401, [
        'sucesso' => false,
        'mensagem' => 'Sessão não autenticada ou sem permissão.'
    ]);
    exit;
}

$tokenSessao = (string)($_SESSION['csrf_token'] ?? '');
$tokenRecebido = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

if (
    $tokenSessao === '' ||
    $tokenRecebido === '' ||
    !hash_equals($tokenSessao, $tokenRecebido)
) {
    responder(403, [
        'sucesso' => false,
        'mensagem' => 'Validação de segurança recusada.'
    ]);
    exit;
}

$sessaoId = (int)($_SESSION['sessao_id'] ?? 0);

if ($sessaoId <= 0) {
    responder(403, [
        'sucesso' => false,
        'mensagem' => 'Não existe uma sessão de caixa activa.'
    ]);
    exit;
}

try {
    require_once __DIR__ . '/../config/database.php';

    $pdo = Database::conectarLocal();

    $stmt = $pdo->prepare("
        SELECT id
        FROM caixa_sessoes
        WHERE id = ?
          AND usuario_id = ?
          AND status = 'aberta'
        LIMIT 1
    ");

    $stmt->execute([$sessaoId, $usuarioId]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        responder(403, [
            'sucesso' => false,
            'mensagem' => 'A sessão de caixa já não está aberta.'
        ]);
        exit;
    }

} catch (Throwable $e) {
    error_log('[AUTO_SYNC_AUTH] ' . $e->getMessage());

    responder(500, [
        'sucesso' => false,
        'mensagem' => 'Não foi possível validar a sessão de caixa.'
    ]);
    exit;
}

/*
 * Bloqueio contra duas sincronizações simultâneas.
 */
$lockPath = __DIR__ . '/../localdb/sync.lock';
$lockHandle = fopen($lockPath, 'c');

if ($lockHandle === false) {
    responder(500, [
        'sucesso' => false,
        'mensagem' => 'Não foi possível preparar a sincronização.'
    ]);
    exit;
}

if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fclose($lockHandle);

    responder(200, [
        'sucesso' => true,
        'em_execucao' => true,
        'mensagem' => 'Já existe uma sincronização em execução.'
    ]);
    exit;
}

/*
 * Libertar a sessão PHP antes da comunicação de rede.
 */
session_write_close();

$codigoHttp = 200;
$resultadoFinal = [];

try {
    require_once __DIR__ . '/../services/SyncService.php';
    require_once __DIR__ . '/../services/ConfiguracaoEmpresaService.php';

    // Sincronizacao operacional: vendas, clientes e movimentos.
    $resultado = (new SyncService())->sincronizarPendentes();

    // Configuracoes comerciais: processo independente da fila operacional.
    // Uma falha nesta etapa nao altera o resultado das vendas.
    try {
        $configuracoesEmpresa = (new ConfiguracaoEmpresaService())->sincronizar(true);
    } catch (Throwable $e) {
        error_log('[AUTO_SYNC_CONFIG_EMPRESA] Falha na actualizacao comercial.');

        $configuracoesEmpresa = [
            'sucesso' => false,
            'aplicado' => false,
            'mensagem' => 'Nao foi possivel actualizar as configuracoes comerciais.'
        ];
    }

    $resultado['configuracoes_empresa'] = [
        'sucesso' => (bool)($configuracoesEmpresa['sucesso'] ?? false),
        'aplicado' => (bool)($configuracoesEmpresa['aplicado'] ?? false),
        'mensagem' => (string)($configuracoesEmpresa['mensagem'] ?? '')
    ];

    // O estado HTTP continua a representar a sincronizacao operacional.
    $codigoHttp = !empty($resultado['sucesso']) ? 200 : 207;
    $resultadoFinal = $resultado;

} catch (Throwable $e) {
    error_log('[AUTO_SYNC] ' . $e->getMessage());

    $codigoHttp = 500;

    $resultadoFinal = [
        'sucesso' => false,
        'mensagem' => 'Falha ao executar a sincronização.'
    ];

} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

responder($codigoHttp, $resultadoFinal);