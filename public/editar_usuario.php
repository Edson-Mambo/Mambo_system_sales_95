<?php

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/voltar_menu.php';

$pdo = Database::conectar();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header("Location: ../src/View/listar_usuario.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$id]);

$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    header("Location: ../src/View/listar_usuario.php");
    exit;
}

$mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $nivel = $_POST['nivel'] ?? '';
    $pin = trim($_POST['pin'] ?? '');

    $nivelsValidos = [
        'caixa',
        'supervisor',
        'gerente',
        'admin',
        'store',
        'teka_away'
    ];

    $exigePin = in_array($nivel, ['gerente', 'admin'], true);
    $temPinActual = !empty($usuario['pin_hash']);

    if (
        $nome === '' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !in_array($nivel, $nivelsValidos, true)
    ) {

        $mensagem = "Preencha correctamente os campos obrigatorios.";

    } elseif ($exigePin && $pin === '' && !$temPinActual) {

        $mensagem = "Este utilizador precisa de configurar um PIN de 6 digitos.";

    } elseif ($pin !== '' && !preg_match('/^[0-9]{6}$/', $pin)) {

        $mensagem = "O PIN deve conter exactamente 6 digitos.";

    } else {

        $check = $pdo->prepare("
            SELECT id
            FROM usuarios
            WHERE email = ?
              AND id <> ?
        ");

        $check->execute([$email, $id]);

        if ($check->fetch()) {

            $mensagem = "Este email ja esta a ser utilizado por outro utilizador.";

        } else {

            $senhaHash = $usuario['senha'];

            if ($senha !== '') {
                $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
            }

            $pinHash = $usuario['pin_hash'];

            if ($pin !== '') {
                $pinHash = password_hash($pin, PASSWORD_DEFAULT);
            }

            try {

                $stmt = $pdo->prepare("
                    UPDATE usuarios
                    SET nome = ?,
                        email = ?,
                        senha = ?,
                        nivel = ?,
                        pin_hash = ?,
                        pin_tentativas = CASE
                            WHEN ? = 1 THEN 0
                            ELSE pin_tentativas
                        END,
                        pin_bloqueado_ate = CASE
                            WHEN ? = 1 THEN NULL
                            ELSE pin_bloqueado_ate
                        END,
                        pin_actualizado_em = CASE
                            WHEN ? = 1 THEN NOW()
                            ELSE pin_actualizado_em
                        END,
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $alterouPin = $pin !== '' ? 1 : 0;

                $stmt->execute([
                    $nome,
                    $email,
                    $senhaHash,
                    $nivel,
                    $pinHash,
                    $alterouPin,
                    $alterouPin,
                    $alterouPin,
                    $id
                ]);

                header("Location: ../src/View/listar_usuario.php?success=1");
                exit;

            } catch (Throwable $e) {

                error_log("Edicao utilizador: " . $e->getMessage());
                $mensagem = "Erro ao actualizar o utilizador.";
            }
        }
    }

    $usuario['nome'] = $nome;
    $usuario['email'] = $email;
    $usuario['nivel'] = $nivel;
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar Usuário - ERP</title>
    <link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="container mt-5">

    <h3 class="mb-4">✏️ Editar Usuário</h3>

    <?php if ($mensagem): ?>
        <div class="alert alert-warning">
            <?= htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">

        <input type="hidden" name="id" value="<?= (int)$usuario['id'] ?>">

        <div class="mb-3">
            <label>Nome</label>
            <input
                type="text"
                name="nome"
                class="form-control"
                value="<?= htmlspecialchars($usuario['nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div class="mb-3">
            <label>Email</label>
            <input
                type="email"
                name="email"
                class="form-control"
                value="<?= htmlspecialchars($usuario['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                required
            >
        </div>

        <div class="mb-3">
            <label>Senha (deixar vazio para manter actual)</label>
            <input
                type="password"
                name="senha"
                class="form-control"
                placeholder="Nova senha"
                autocomplete="new-password"
            >
        </div>

        <div class="mb-3">
            <label>Nível de Acesso</label>

            <select name="nivel" id="nivel" class="form-select" required>
                <option value="gerente" <?= $usuario['nivel'] === 'gerente' ? 'selected' : '' ?>>Gerente</option>
                <option value="admin" <?= $usuario['nivel'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="supervisor" <?= $usuario['nivel'] === 'supervisor' ? 'selected' : '' ?>>Supervisor</option>
                <option value="caixa" <?= $usuario['nivel'] === 'caixa' ? 'selected' : '' ?>>Caixa</option>
                <option value="store" <?= $usuario['nivel'] === 'store' ? 'selected' : '' ?>>Store</option>
                <option value="teka_away" <?= $usuario['nivel'] === 'teka_away' ? 'selected' : '' ?>>Teka Away</option>
            </select>
        </div>

        <div class="mb-3" id="campo-pin" style="display:none;">

            <label>Novo PIN de autorização (6 dígitos)</label>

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
                placeholder="Deixar vazio para manter o PIN actual"
            >

            <small class="text-muted">
                O PIN actual nunca é apresentado. Deixe vazio para manter o PIN existente.
            </small>

            <?php if (empty($usuario['pin_hash'])): ?>
                <div class="text-warning small mt-1">
                    Este utilizador ainda não tem PIN configurado.
                </div>
            <?php endif; ?>

        </div>

        <button type="submit" class="btn btn-primary">
            💾 Salvar Alterações
        </button>

        <a href="../src/View/listar_usuario.php" class="btn btn-secondary">
            ← Voltar
        </a>

    </form>

<script>
const nivel = document.getElementById('nivel');
const campoPin = document.getElementById('campo-pin');

function actualizarCampoPin() {
    campoPin.style.display =
        ['gerente', 'admin'].includes(nivel.value) ? 'block' : 'none';
}

nivel.addEventListener('change', actualizarCampoPin);
actualizarCampoPin();
</script>

</body>
</html>