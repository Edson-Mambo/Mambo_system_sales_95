<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict'
]);

session_start();

if (empty($_SESSION['csrf_instalador'])) {
    $_SESSION['csrf_instalador'] = bin2hex(random_bytes(32));
}

$resultado = null;
$erro = null;
$host = 'localhost';
$porta = '3306';
$base = '';
$utilizador = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_instalador'], $token)) {
        $erro = 'Pedido inválido. Actualize a página e tente novamente.';
    } else {
        $host = trim((string)($_POST['host'] ?? ''));
        $porta = trim((string)($_POST['porta'] ?? '3306'));
        $base = trim((string)($_POST['base_dados'] ?? ''));
        $utilizador = trim((string)($_POST['utilizador'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');

        $hostValido = preg_match(
            '/\A(?=.{1,253}\z)(?:localhost|(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)(?:\.(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?))*)\z/i',
            $host
        );

        $portaValida = ctype_digit($porta)
            && (int)$porta >= 1
            && (int)$porta <= 65535;

        $baseValida = preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $base) === 1;

        if (!$hostValido || !$portaValida || !$baseValida || $utilizador === '' || strlen($utilizador) > 128 || strlen($senha) > 4096) {
            $erro = 'Verifique o servidor, a porta, o nome da base de dados e o utilizador.';
        } else {
            try {
                $dsn = "mysql:host={$host};port={$porta};dbname={$base};charset=utf8mb4";

                $pdo = new PDO($dsn, $utilizador, $senha, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 5
                ]);

                $teste = $pdo->query('SELECT 1')->fetchColumn();
                $tabelas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

                $resultado = [
                    'ligacao' => ((int)$teste === 1),
                    'tabelas' => count($tabelas)
                ];

                $pdo = null;
            } catch (Throwable $e) {
                $erro = 'Não foi possível estabelecer a ligação. Confirme os dados e se a base de dados já existe.';
            }
        }

        unset($senha);
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Configuração MariaDB | Mambo System 95</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f3f4f6;color:#171717;font-family:Arial,sans-serif}
main{max-width:700px;margin:45px auto;padding:0 20px}
header{background:#111;color:#fff;padding:25px 30px;border-radius:12px 12px 0 0}
header h1{margin:0 0 8px;font-size:23px}
header p{margin:0;color:#ccc}
section{background:#fff;padding:28px 30px;border-radius:0 0 12px 12px}
label{display:block;font-weight:600;margin:17px 0 7px}
input{width:100%;padding:12px;border:1px solid #ccc;border-radius:6px;font-size:15px}
button,.botao{display:inline-block;margin-top:23px;background:#111;color:#fff;padding:13px 20px;border:0;border-radius:7px;text-decoration:none;font-size:15px;cursor:pointer}
.aviso{margin-top:20px;padding:15px;background:#f3f4f6;border-radius:7px;line-height:1.5}
.sucesso{color:#18794e}
.erro{color:#b42318}
a.voltar{display:block;margin-top:22px;color:#333}
</style>
</head>
<body>
<main>
<header>
<h1>Ligação à base de dados</h1>
<p>Mambo System Sales 95 — Back Office</p>
</header>
<section>
<p>Introduza os dados da base de dados MariaDB que pretende testar.</p>

<form method="post" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_instalador'], ENT_QUOTES, 'UTF-8') ?>">

<label for="host">Servidor</label>
<input id="host" name="host" value="<?= htmlspecialchars($host, ENT_QUOTES, 'UTF-8') ?>" required>

<label for="porta">Porta</label>
<input id="porta" name="porta" type="number" min="1" max="65535" value="<?= htmlspecialchars($porta, ENT_QUOTES, 'UTF-8') ?>" required>

<label for="base_dados">Nome da base de dados</label>
<input id="base_dados" name="base_dados" value="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>" maxlength="64" required>

<label for="utilizador">Utilizador</label>
<input id="utilizador" name="utilizador" value="<?= htmlspecialchars($utilizador, ENT_QUOTES, 'UTF-8') ?>" maxlength="128" required>

<label for="senha">Palavra-passe</label>
<input id="senha" name="senha" type="password" autocomplete="new-password" maxlength="4096">

<button type="submit">Testar ligação</button>
</form>

<?php if ($erro !== null): ?>
<div class="aviso erro">
<strong>Ligação não aprovada.</strong><br>
<?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?>
</div>
<?php endif; ?>

<?php if ($resultado !== null): ?>
<div class="aviso sucesso">
<strong>Ligação estabelecida com sucesso.</strong><br>
Teste de leitura: aprovado.<br>
Tabelas encontradas: <?= (int)$resultado['tabelas'] ?>.
<?php if ($resultado['tabelas'] > 0): ?>
<br><strong>Atenção:</strong> esta base de dados não está vazia. A instalação inicial não deve avançar.
<?php else: ?>
<br>A base de dados não contém tabelas. Ainda não foi efectuada qualquer alteração.
<?php endif; ?>
</div>
<?php endif; ?>

<div class="aviso">
Este teste não cria bases de dados, tabelas ou utilizadores. Os dados introduzidos não são guardados pelo instalador.
</div>

<a class="voltar" href="requisitos_backoffice.php">← Voltar aos requisitos</a>
</section>
</main>
</body>
</html>