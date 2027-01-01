<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['usuario_id'])) {
    header("Location: /Mambo_system_sales_95/client/auth/login.php");
    exit;
}

$nivel = strtolower(trim(
    $_SESSION['nivel'] ?? $_SESSION['nivel_acesso'] ?? ''
));

$permissoes = [
    'admin',
    'administrador',
    'gerente',
    'supervisor',
    'caixa'
];

if (!in_array($nivel, $permissoes, true)) {
    header("Location: /Mambo_system_sales_95/client/auth/login.php?erro=acesso");
    exit;
}

$pdo = Database::conectarLocal();
$usuario_id = (int) $_SESSION['usuario_id'];

$stmt = $pdo->prepare("
    SELECT id
    FROM caixa_sessoes
    WHERE usuario_id = ?
      AND status = 'aberta'
    ORDER BY id DESC
    LIMIT 1
");
$stmt->execute([$usuario_id]);

$sessao = $stmt->fetch(PDO::FETCH_ASSOC);

if ($sessao) {
    $_SESSION['sessao_id'] = (int) $sessao['id'];
    unset($_SESSION['abertura_id']);

    header("Location: /Mambo_system_sales_95/client/pos/index.php");
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valor_inicial = filter_var(
        $_POST['valor_inicial'] ?? 0,
        FILTER_VALIDATE_FLOAT
    );

    if ($valor_inicial === false || $valor_inicial < 0) {
        $erro = 'Introduza um valor inicial válido.';
    } else {
        try {
            $uuid = bin2hex(random_bytes(16));
            $agora = date('Y-m-d H:i:s');

            $stmt = $pdo->prepare("
                INSERT INTO caixa_sessoes (
                    uuid,
                    usuario_id,
                    saldo_inicial,
                    aberto_em,
                    status,
                    created_at,
                    updated_at,
                    sync_status
                ) VALUES (?, ?, ?, ?, 'aberta', ?, ?, 0)
            ");

            $stmt->execute([
                $uuid,
                $usuario_id,
                $valor_inicial,
                $agora,
                $agora,
                $agora
            ]);

            $_SESSION['sessao_id'] = (int) $pdo->lastInsertId();
            unset($_SESSION['abertura_id']);

            header("Location: /Mambo_system_sales_95/client/pos/index.php");
            exit;

        } catch (Throwable $e) {
            error_log('Erro ao abrir caixa: ' . $e->getMessage());
            $erro = 'Não foi possível abrir o caixa. Consulte o registo de erros.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Abertura de Caixa | Mambo POS</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f4f6;
            margin: 0;
            padding: 30px;
        }
        .container {
            max-width: 420px;
            margin: 70px auto;
            background: white;
            padding: 28px;
            border-radius: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,.08);
        }
        h2 { margin-top: 0; }
        label { display: block; margin-bottom: 8px; }
        input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            margin-bottom: 18px;
        }
        button {
            width: 100%;
            padding: 13px;
            border: 0;
            border-radius: 5px;
            background: #198754;
            color: white;
            font-weight: bold;
            cursor: pointer;
        }
        .erro { color: #b42318; margin-bottom: 15px; }
    </style>
</head>
<body>
<div class="container">
    <h2>Abertura de Caixa</h2>

    <?php if ($erro !== ''): ?>
        <div class="erro"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="POST">
        <label for="valor_inicial">Valor inicial do caixa (MZN)</label>
        <input
            type="number"
            id="valor_inicial"
            name="valor_inicial"
            min="0"
            step="0.01"
            value="0"
            required
        >
        <button type="submit">Abrir Caixa</button>
    </form>
</div>
</body>
</html>