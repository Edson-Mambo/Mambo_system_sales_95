<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function responder(int $codigo, string $mensagem): never
{
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    exit($mensagem);
}

function redirecionar(string $resultado): never
{
    header('Location: sincronizacao_falhas.php?resultado=' . rawurlencode($resultado), true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, 'Método não permitido.');
}

$usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
$nivel = strtolower(trim((string) ($_SESSION['nivel_acesso'] ?? $_SESSION['nivel'] ?? '')));
$logado = ($_SESSION['logado'] ?? false) === true;

if (!$logado || $usuarioId <= 0) {
    responder(401, 'Sessão não autenticada.');
}

if (!in_array($nivel, ['admin', 'administrador', 'gerente'], true)) {
    responder(403, 'Acesso negado.');
}

$agora = time();
$ultimoAcesso = (int) ($_SESSION['ultimo_acesso'] ?? $agora);

if ($ultimoAcesso > 0 && ($agora - $ultimoAcesso) > 1800) {
    responder(401, 'Sessão expirada. Inicie sessão novamente.');
}

$_SESSION['ultimo_acesso'] = $agora;

$csrfSessao = $_SESSION['csrf_token'] ?? '';
$csrfPedido = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfSessao) ||
    !is_string($csrfPedido) ||
    $csrfSessao === '' ||
    !hash_equals($csrfSessao, $csrfPedido)
) {
    responder(403, 'Token de segurança inválido.');
}

$queueId = filter_var($_POST['queue_id'] ?? null, FILTER_VALIDATE_INT);

if ($queueId === false || $queueId === null || $queueId <= 0) {
    redirecionar('pedido_invalido');
}

require_once __DIR__ . '/../client/config/database.php';

$lockPath = __DIR__ . '/../client/localdb/sync.lock';
$lockHandle = null;
$pdo = null;
$transacaoIniciada = false;

try {
    $lockHandle = fopen($lockPath, 'c');

    if ($lockHandle === false) {
        throw new RuntimeException('Não foi possível abrir o lock da sincronização.');
    }

    if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
        redirecionar('bloqueado');
    }

    $pdo = Database::conectarLocal();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->beginTransaction();
    $transacaoIniciada = true;

    $consulta = $pdo->prepare("
        SELECT
            id,
            table_name,
            record_id,
            uuid,
            operation,
            tentativas,
            max_tentativas,
            status
        FROM sync_queue
        WHERE id = :id
        LIMIT 1
    ");
    $consulta->execute([':id' => $queueId]);
    $operacao = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$operacao || $operacao['status'] !== 'falhou') {
        $pdo->rollBack();
        $transacaoIniciada = false;
        redirecionar('nao_encontrada');
    }

    $actualizar = $pdo->prepare("
        UPDATE sync_queue
        SET
            status = 'pendente',
            tentativas = 0,
            erro = NULL,
            updated_at = datetime('now')
        WHERE id = :id
          AND status = 'falhou'
    ");
    $actualizar->execute([':id' => $queueId]);

    if ($actualizar->rowCount() !== 1) {
        throw new RuntimeException('A operação deixou de estar disponível para recuperação.');
    }

    $detalhes = [
        'queue_id' => (int) $operacao['id'],
        'table_name' => (string) $operacao['table_name'],
        'record_id' => $operacao['record_id'] !== null ? (int) $operacao['record_id'] : null,
        'operation' => (string) $operacao['operation'],
        'uuid' => (string) $operacao['uuid'],
        'tentativas_anteriores' => (int) $operacao['tentativas'],
        'max_tentativas' => (int) $operacao['max_tentativas'],
        'recuperado_por' => $usuarioId
    ];

    $inserirLog = $pdo->prepare("
        INSERT INTO logs (
            tipo,
            nivel,
            mensagem,
            detalhe,
            usuario_id
        ) VALUES (
            'sync',
            'aviso',
            :mensagem,
            :detalhe,
            :usuario_id
        )
    ");

    $inserirLog->execute([
        ':mensagem' => 'Operação de sincronização recuperada manualmente. Fila ID: ' . $queueId,
        ':detalhe' => json_encode(
            $detalhes,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ),
        ':usuario_id' => $usuarioId
    ]);

    $pdo->commit();
    $transacaoIniciada = false;

    redirecionar('recuperada');

} catch (Throwable $e) {
    if ($transacaoIniciada && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Erro na recuperação de sincronização: ' . $e->getMessage());
    redirecionar('erro');

} finally {
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}