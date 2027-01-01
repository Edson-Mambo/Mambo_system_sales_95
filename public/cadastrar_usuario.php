<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/uuid.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../helpers/voltar_menu.php';

if (empty($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

$mensagem = '';
$nome = '';
$email = '';
$nivel = '';

$nivels_validos = [
    'caixa',
    'supervisor',
    'gerente',
    'admin',
    'store',
    'teka_away'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $nivel = $_POST['nivel'] ?? '';
    $pin = trim($_POST['pin'] ?? '');

    $exigePin = in_array($nivel, ['gerente', 'admin'], true);

    if (
        $nome === '' ||
        $email === '' ||
        $senha === '' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($nivel, $nivels_validos, true)
    ) {
        $mensagem = "Preencha todos os campos correctamente.";

    } elseif ($exigePin && !preg_match('/^[0-9]{6}$/', $pin)) {
        $mensagem = "Gerentes e administradores precisam de um PIN de exactamente 6 digitos.";

    } else {

        try {

            $pdo = Database::conectar();
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $check = $pdo->prepare("SELECT id FROM usuarios WHERE email = ?");
            $check->execute([$email]);

            if ($check->fetch()) {

                $mensagem = "Este email ja esta em uso.";

            } else {

                $hashSenha = password_hash($senha, PASSWORD_DEFAULT);

                $hashPin = $exigePin
                    ? password_hash($pin, PASSWORD_DEFAULT)
                    : null;

                $uuid = mamboGerarUuidV4();

                $stmt = $pdo->prepare("
                    INSERT INTO usuarios
                        (uuid, nome, email, senha, nivel,
                         pin_hash, pin_tentativas, pin_bloqueado_ate)
                    VALUES (?, ?, ?, ?, ?, ?, 0, NULL)
                ");

                $stmt->execute([
                    $uuid,
                    $nome,
                    $email,
                    $hashSenha,
                    $nivel,
                    $hashPin
                ]);

                $mensagem = "Utilizador cadastrado com sucesso!";

                $nome = '';
                $email = '';
                $nivel = '';
            }

        } catch (Throwable $e) {

            error_log("Cadastro utilizador: " . $e->getMessage());
            $mensagem = "Ocorreu um erro ao cadastrar o utilizador.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ERP - Cadastrar Utilizador</title>
<link rel="stylesheet" href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css">
<style>
body { background: #eef2f7; }

.card-erp {
    max-width: 600px;
    margin: 40px auto;
    padding: 25px;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
}

.header {
    text-align: center;
    margin-bottom: 20px;
}

.voltar {
    text-align: center;
    margin-top: 20px;
}
</style>
</head>
<body>

<div class="container">

    <div class="card-erp">

        <div class="header">
            <h3>👤 Cadastro de Usuário</h3>
            <small>Sistema ERP</small>
        </div>

        <?php if ($mensagem): ?>
            <div class="alert alert-info text-center">
                <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">

            <div class="mb-3">
                <label>Nome Completo</label>
                <input
                    type="text"
                    name="nome"
                    class="form-control"
                    value="<?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >
            </div>

            <div class="mb-3">
                <label>Email</label>
                <input
                    type="email"
                    name="email"
                    class="form-control"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >
            </div>

            <div class="mb-3">
                <label>Senha</label>
                <input
                    type="password"
                    name="senha"
                    class="form-control"
                    autocomplete="new-password"
                    required
                >
            </div>

            <div class="mb-3">
                <label>Nível de Acesso</label>

                <select name="nivel" id="nivel" class="form-select" required>
                    <option value="">Selecione</option>
                    <option value="caixa" <?= $nivel === 'caixa' ? 'selected' : '' ?>>Caixa</option>
                    <option value="supervisor" <?= $nivel === 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                    <option value="gerente" <?= $nivel === 'gerente' ? 'selected' : '' ?>>Gerente</option>
                    <option value="admin" <?= $nivel === 'admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="store" <?= $nivel === 'store' ? 'selected' : '' ?>>Store</option>
                    <option value="teka_away" <?= $nivel === 'teka_away' ? 'selected' : '' ?>>Teka Away</option>
                </select>
            </div>

            <div class="mb-3" id="campo-pin" style="display:none;">

                <label>PIN de autorização (6 dígitos)</label>

                <input
                    type="password"
                    name="pin"
                    id="pin"
                    class="form-control"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    minlength="6"
                    autocomplete="new-password"
                >

                <small class="text-muted">
                    Obrigatório para gerente e administrador.
                    O PIN será armazenado através de hash seguro.
                </small>

            </div>

            <button type="submit" class="btn btn-primary w-100">
                Criar Usuário
            </button>

        </form>

    </div>

    <div class="voltar">
        <a
            href="<?= htmlspecialchars(voltarMenu(), ENT_QUOTES, 'UTF-8') ?>"
            class="btn btn-outline-secondary"
        >← Voltar</a>
    </div>

</div>

<script>
const nivel = document.getElementById('nivel');
const campoPin = document.getElementById('campo-pin');
const pin = document.getElementById('pin');

function actualizarCampoPin() {

    const exige = ['gerente', 'admin'].includes(nivel.value);

    campoPin.style.display = exige ? 'block' : 'none';
    pin.required = exige;

    if (!exige) {
        pin.value = '';
    }
}

nivel.addEventListener('change', actualizarCampoPin);
actualizarCampoPin();
</script>

</body>
</html>