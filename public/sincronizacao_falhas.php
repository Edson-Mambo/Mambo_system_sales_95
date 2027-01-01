<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function escapar(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function negarAcesso(int $codigo, string $mensagem): never
{
    http_response_code($codigo);
    exit($mensagem);
}

$usuarioId = (int) ($_SESSION['usuario_id'] ?? 0);
$nivel = strtolower(trim((string) ($_SESSION['nivel_acesso'] ?? $_SESSION['nivel'] ?? '')));
$logado = ($_SESSION['logado'] ?? false) === true;

if (!$logado || $usuarioId <= 0) {
    header('Location: login.php');
    exit;
}

if (!in_array($nivel, ['admin', 'administrador', 'gerente'], true)) {
    negarAcesso(403, 'Acesso negado.');
}

$agora = time();
$ultimoAcesso = (int) ($_SESSION['ultimo_acesso'] ?? $agora);

if ($ultimoAcesso > 0 && ($agora - $ultimoAcesso) > 1800) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $parametros = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $parametros['path'],
            $parametros['domain'],
            $parametros['secure'],
            $parametros['httponly']
        );
    }

    session_destroy();
    header('Location: login.php?expirada=1');
    exit;
}

$_SESSION['ultimo_acesso'] = $agora;

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

require_once __DIR__ . '/../client/config/database.php';

try {
    $pdo = Database::conectarLocal();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $stmt = $pdo->query("
        SELECT
            id,
            table_name,
            record_id,
            uuid,
            operation,
            tentativas,
            max_tentativas,
            erro,
            created_at,
            updated_at
        FROM sync_queue
        WHERE status = 'falhou'
        ORDER BY updated_at DESC, id DESC
    ");

    $falhas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('Erro ao consultar falhas de sincronização: ' . $e->getMessage());
    negarAcesso(500, 'Não foi possível consultar a fila de sincronização local.');
}

$resultado = (string) ($_GET['resultado'] ?? '');
$mensagens = [
    'recuperada' => 'Operação recuperada. Voltou à fila de sincronização pendente.',
    'nao_encontrada' => 'A operação já não está marcada como falhada ou não existe.',
    'bloqueado' => 'Não foi possível recuperar: existe uma sincronização em execução.',
    'erro' => 'Ocorreu um erro ao recuperar a operação. Consulte os logs.',
    'pedido_invalido' => 'Pedido inválido. Actualize a página e tente novamente.'
];

?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Falhas de Sincronização | Mambo POS</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            background: #f4f6f9;
            color: #263238;
            font-family: Arial, sans-serif;
        }
        .container {
            max-width: 1250px;
            margin: 0 auto;
        }
        .topo {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }
        h1 { margin: 0; font-size: 25px; }
        .subtitulo { color: #64748b; margin-top: 7px; }
        .painel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 18px;
        }
        .mensagem {
            padding: 13px 15px;
            border-radius: 7px;
            background: #e8f1ff;
            border: 1px solid #bfd5ff;
            margin-bottom: 18px;
        }
        .contador {
            font-size: 15px;
            color: #475569;
            margin-bottom: 15px;
        }
        .tabela-wrap { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }
        th, td {
            padding: 11px 10px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            font-size: 13px;
        }
        th {
            background: #f8fafc;
            color: #475569;
        }
        .erro {
            max-width: 320px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            color: #991b1b;
        }
        .botao {
            display: inline-block;
            border: 0;
            border-radius: 6px;
            padding: 9px 13px;
            background: #166534;
            color: #fff;
            text-decoration: none;
            cursor: pointer;
            font-size: 13px;
        }
        .botao-secundario {
            background: #475569;
        }
        .vazio {
            padding: 25px;
            text-align: center;
            color: #64748b;
        }
        .uuid {
            max-width: 170px;
            overflow-wrap: anywhere;
            color: #64748b;
        }
        @media (max-width: 650px) {
            body { padding: 12px; }
            .painel { padding: 12px; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="topo">
        <div>
            <h1>Falhas de Sincronização</h1>
            <div class="subtitulo">Gestão das operações locais que atingiram o limite de tentativas.</div>
        </div>
        <a class="botao botao-secundario" href="javascript:history.back()">Voltar</a>
    </div>

    <?php if (isset($mensagens[$resultado])): ?>
        <div class="mensagem"><?= escapar($mensagens[$resultado]) ?></div>
    <?php endif; ?>

    <div class="painel">
        <div class="contador">
            Operações actualmente falhadas:
            <strong><?= count($falhas) ?></strong>
        </div>

        <?php if (!$falhas): ?>
            <div class="vazio">
                <strong>Não existem operações falhadas.</strong>
                <div>Todas as operações da fila estão sem falhas registadas.</div>
            </div>
        <?php else: ?>
            <div class="tabela-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tabela</th>
                        <th>Registo</th>
                        <th>Operação</th>
                        <th>Tentativas</th>
                        <th>UUID</th>
                        <th>Último erro</th>
                        <th>Actualizada em</th>
                        <th>Acção</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($falhas as $falha): ?>
                        <?php
                        $tentativas = (int) ($falha['tentativas'] ?? 0);
                        $limite = (int) ($falha['max_tentativas'] ?? 0);
                        if ($limite <= 0) {
                            $limite = 5;
                        }
                        ?>
                        <tr>
                            <td><?= (int) $falha['id'] ?></td>
                            <td><?= escapar($falha['table_name']) ?></td>
                            <td><?= escapar($falha['record_id']) ?></td>
                            <td><?= escapar($falha['operation']) ?></td>
                            <td><?= $tentativas ?> / <?= $limite ?></td>
                            <td class="uuid"><?= escapar($falha['uuid']) ?></td>
                            <td class="erro"><?= escapar($falha['erro'] ?? '') ?></td>
                            <td><?= escapar($falha['updated_at'] ?? '') ?></td>
                            <td>
                                <form method="POST" action="recuperar_sincronizacao.php"
                                      onsubmit="return confirm('Recuperar a operação #<?= (int) $falha['id'] ?>? As tentativas serão reiniciadas e a operação voltará à fila pendente.');">
                                    <input type="hidden" name="csrf_token" value="<?= escapar($csrfToken) ?>">
                                    <input type="hidden" name="queue_id" value="<?= (int) $falha['id'] ?>">
                                    <button class="botao" type="submit">Recuperar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>