<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: text/html; charset=utf-8');

$pdo = Database::conectar();

if (empty($_SESSION['csrf_password_reset'])) {
    $_SESSION['csrf_password_reset'] = bin2hex(random_bytes(32));
}

$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!is_string($csrf) ||
        !hash_equals($_SESSION['csrf_password_reset'], $csrf)) {
        http_response_code(403);
        exit('Pedido inválido. Actualize a página e tente novamente.');
    }

    $identificador = trim((string)($_POST['identificador'] ?? ''));

    // Resposta genérica: não revelar se a conta existe.
    $mensagem = 'Se os dados corresponderem a uma conta activa e o email estiver configurado, receberá instruções de recuperação.';

    if ($identificador !== '' && strlen($identificador) <= 255) {
        $stmt = $pdo->prepare("
            SELECT id, nome, email
            FROM usuarios
            WHERE (email = ? OR nome = ?)
              AND ativo = 1
              AND deleted_at IS NULL
            LIMIT 1
        ");
        $stmt->execute([$identificador, $identificador]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
            $config = $pdo->query("
                SELECT smtp_email, smtp_senha, smtp_host, smtp_port
                FROM configuracoes_empresa
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC);

            $smtpEmail = trim((string)($config['smtp_email'] ?? ''));
            $smtpSenha = (string)($config['smtp_senha'] ?? '');
            $smtpHost = trim((string)($config['smtp_host'] ?? ''));
            $smtpPort = (int)($config['smtp_port'] ?? 587);

            if ($smtpEmail !== '' && $smtpSenha !== '' &&
                $smtpHost !== '' && $smtpPort > 0 && $smtpPort <= 65535) {

                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);

                $stmt = $pdo->prepare("
                    UPDATE password_resets
                    SET used = 1
                    WHERE user_id = ? AND used = 0
                ");
                $stmt->execute([$user['id']]);

                $stmt = $pdo->prepare("
                    INSERT INTO password_resets
                        (user_id, token, expires_at, used)
                    VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), 0)
                ");
                $stmt->execute([$user['id'], $tokenHash]);

                $host = (string)($_SERVER['HTTP_HOST'] ?? '');
                $scriptPath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/public'));
                $scriptPath = rtrim($scriptPath, '/');

                // Aceitar apenas um hostname válido, sem caracteres de controlo.
                if (!preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$/', $host)) {
                    $host = '';
                }

                if ($host !== '') {
                    $scheme = (
                        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    ) ? 'https' : 'http';

                    $link = $scheme . '://' . $host . $scriptPath .
                        '/reset_password.php?token=' . urlencode($token);

                    try {
                        $mail = new PHPMailer(true);
                        $mail->isSMTP();
                        $mail->Host = $smtpHost;
                        $mail->SMTPAuth = true;
                        $mail->Username = $smtpEmail;
                        $mail->Password = $smtpSenha;
                        if ((int)$smtpPort === 465) {
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                        } else {
                            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                        }
                        $mail->Port = $smtpPort;
                        $mail->CharSet = 'UTF-8';

                        $mail->setFrom($smtpEmail, 'Mambo System Sales 95');
                        $mail->addAddress($user['email'], $user['nome']);
                        $mail->isHTML(true);
                        $mail->Subject = 'Recuperação de password';
                        $mail->Body = '
                            <p>Foi solicitado um reset da sua password.</p>
                            <p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Definir nova password</a></p>
                            <p>Este link expira em 15 minutos e só pode ser utilizado uma vez.</p>
                            <p>Se não solicitou esta alteração, ignore esta mensagem.</p>
                        ';
                        $mail->AltBody = "Defina a sua password através deste link: $link";

                        $mail->send();
                    } catch (Throwable $e) {
                        // Não expor credenciais SMTP nem detalhes internos ao utilizador.
                        $stmt = $pdo->prepare("
                            UPDATE password_resets
                            SET used = 1
                            WHERE user_id = ? AND token = ?
                        ");
                        $stmt->execute([$user['id'], $tokenHash]);
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recuperar password - Mambo System Sales 95</title>
</head>
<body>
    <h2>Recuperar password</h2>

    <?php if ($mensagem !== ''): ?>
        <p><?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_password_reset'], ENT_QUOTES, 'UTF-8') ?>">

        <label for="identificador">Email ou nome de utilizador</label>
        <input id="identificador" name="identificador" required maxlength="255">
        <button type="submit">Enviar instruções</button>
    </form>

    <p><a href="login.php">Voltar ao login</a></p>
</body>
</html>