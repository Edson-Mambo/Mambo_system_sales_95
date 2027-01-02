<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: configuracoes.php');
    exit;
}

if (empty($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel = $_SESSION['nivel_acesso'] ?? $_SESSION['nivel'] ?? '';

if (!in_array($nivel, ['admin', 'gerente'], true)) {
    http_response_code(403);
    exit('Acesso não autorizado.');
}

$tokenRecebido = (string)($_POST['csrf_token'] ?? '');
$tokenSessao = (string)($_SESSION['csrf_config'] ?? '');

if ($tokenSessao === '' || !hash_equals($tokenSessao, $tokenRecebido)) {
    $_SESSION['config_erro'] = 'A sessão do formulário expirou. Volte a abrir a página e tente novamente.';
    header('Location: editar_configuracoes.php');
    exit;
}

function campo(string $nome): string {
    return trim((string)($_POST[$nome] ?? ''));
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$titulo = campo('titulo');
$nome = campo('nome_admin');
$email = campo('email_admin');
$telefone = campo('telefone_suporte');
$endereco = campo('endereco');
$horario = campo('horario_atendimento');
$website = campo('website');
$modo = campo('modo_exibicao');
$ssl = (string)($_POST['ssl_ativado'] ?? '');
$limite = filter_var($_POST['limite_conexoes'] ?? null, FILTER_VALIDATE_INT);
$expiracao = filter_var($_POST['tempo_expiracao'] ?? null, FILTER_VALIDATE_INT);

$erro = null;

if (!$id || $id < 1) {
    $erro = 'Identificador de configuração inválido.';
} elseif ($nome === '') {
    $erro = 'O nome do administrador é obrigatório.';
} elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $erro = 'O endereço de email não é válido.';
} elseif ($website !== '' && (
    !filter_var($website, FILTER_VALIDATE_URL) ||
    !in_array(strtolower((string)parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true)
)) {
    $erro = 'O website deve utilizar um endereço HTTP ou HTTPS válido.';
} elseif (!in_array($ssl, ['0', '1'], true)) {
    $erro = 'O estado de SSL seleccionado é inválido.';
} elseif ($limite === false || $limite < 1 || $limite > 10000) {
    $erro = 'O limite de conexões deve estar entre 1 e 10000.';
} elseif ($expiracao === false || $expiracao < 1 || $expiracao > 1440) {
    $erro = 'A expiração da sessão deve estar entre 1 e 1440 minutos.';
}

if ($erro !== null) {
    $_SESSION['config_erro'] = $erro;
    header('Location: editar_configuracoes.php');
    exit;
}

try {
    $pdo = Database::conectar();

    $sql = "UPDATE configuracoes SET
                titulo = :titulo,
                nome_admin = :nome_admin,
                email_admin = :email_admin,
                telefone_suporte = :telefone_suporte,
                endereco = :endereco,
                horario_atendimento = :horario_atendimento,
                website = :website,
                ssl_ativado = :ssl_ativado,
                limite_conexoes = :limite_conexoes,
                tempo_expiracao = :tempo_expiracao,
                modo_exibicao = :modo_exibicao
            WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':titulo' => $titulo,
        ':nome_admin' => $nome,
        ':email_admin' => $email,
        ':telefone_suporte' => $telefone,
        ':endereco' => $endereco,
        ':horario_atendimento' => $horario,
        ':website' => $website,
        ':ssl_ativado' => (int)$ssl,
        ':limite_conexoes' => $limite,
        ':tempo_expiracao' => $expiracao,
        ':modo_exibicao' => $modo,
        ':id' => $id
    ]);

    $_SESSION['csrf_config'] = bin2hex(random_bytes(32));
    $_SESSION['config_mensagem'] = 'Configurações actualizadas com sucesso.';

    header('Location: configuracoes.php');
    exit;

} catch (Throwable $e) {
    error_log('Erro ao actualizar configurações: ' . $e->getMessage());
    $_SESSION['config_erro'] = 'Não foi possível guardar as configurações. Verifique os dados e tente novamente.';
    header('Location: editar_configuracoes.php');
    exit;
}