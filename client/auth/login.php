<?php
declare(strict_types=1);

session_start();

$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim((string)($_POST['email'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');

    if ($email === '' || $senha === '') {

        $erro = 'Preencha email e senha.';

    } else {

        $apiUrl = 'http://localhost/Mambo_system_sales_95/server/api/login.php';

        $data = json_encode([
            'email' => $email,
            'senha' => $senha
        ]);

        $ch = curl_init($apiUrl);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $data,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json'
            ],
            CURLOPT_TIMEOUT => 10
        ]);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false) {

            $erro = 'Erro de ligação ao servidor: ' . $curlError;

        } else {

            $res = json_decode($response, true);

            if (
                !is_array($res) ||
                ($res['status'] ?? '') !== 'success'
            ) {

                $erro = $res['mensagem'] ?? 'Não foi possível validar o login.';

            } else {

                $remoteUser = $res['usuario'] ?? [];

                $uuid = strtolower(trim(
                    (string)($remoteUser['uuid'] ?? '')
                ));

                $nome = trim((string)($remoteUser['nome'] ?? ''));
                $emailRemoto = trim((string)($remoteUser['email'] ?? ''));
                $nivel = strtolower(trim((string)($remoteUser['nivel'] ?? '')));

                $niveisPermitidos = [
                    'admin',
                    'administrador',
                    'gerente',
                    'supervisor',
                    'caixa'
                ];

                if (
                    !preg_match(
                        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
                        $uuid
                    ) ||
                    $nome === '' ||
                    $emailRemoto === '' ||
                    !in_array($nivel, $niveisPermitidos, true) ||
                    (int)($remoteUser['ativo'] ?? 0) !== 1
                ) {

                    $erro = 'Dados de identidade ou perfil inválidos.';

                } else {

                    require_once __DIR__ . '/../config/database.php';

                    try {

                        $pdo = Database::conectarLocal();

                        $pdo->setAttribute(
                            PDO::ATTR_ERRMODE,
                            PDO::ERRMODE_EXCEPTION
                        );

                        $pdo->exec('PRAGMA foreign_keys = ON');

                        $pdo->beginTransaction();

                        // Procurar sempre pelo UUID, nunca pelo ID remoto.
                        $stmt = $pdo->prepare("
                            SELECT id, uuid, nome, username, nivel, ativo, deleted_at
                            FROM usuarios
                            WHERE uuid = ?
                            LIMIT 1
                        ");

                        $stmt->execute([$uuid]);
                        $localUser = $stmt->fetch(PDO::FETCH_ASSOC);

                        // Impedir que o email pertença a outra conta local.
                        $stmt = $pdo->prepare("
                            SELECT id, uuid
                            FROM usuarios
                            WHERE LOWER(username) = LOWER(?)
                            LIMIT 1
                        ");

                        $stmt->execute([$emailRemoto]);
                        $emailExistente = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (
                            $emailExistente &&
                            (
                                !$localUser ||
                                (int)$emailExistente['id'] !== (int)$localUser['id']
                            )
                        ) {
                            throw new RuntimeException(
                                'Este email já pertence a outra conta local.'
                            );
                        }

                        if ($localUser) {

                            if (
                                !(int)$localUser['ativo'] ||
                                !empty($localUser['deleted_at'])
                            ) {
                                throw new RuntimeException(
                                    'A conta local está desactivada.'
                                );
                            }

                            // Actualizar identidade e perfil.
                            // Não alterar password, PIN ou dados de segurança.
                            $stmt = $pdo->prepare("
                                UPDATE usuarios
                                SET
                                    nome = ?,
                                    username = ?,
                                    nivel = ?,
                                    ativo = 1,
                                    updated_at = datetime('now')
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $nome,
                                $emailRemoto,
                                $nivel,
                                (int)$localUser['id']
                            ]);

                            $usuarioLocalId = (int)$localUser['id'];

                        } else {

                            // Criar credencial local a partir da senha
                            // que acabou de ser validada no servidor.
                            // Nunca guardar senha em texto simples.
                            $hashLocal = password_hash(
                                $senha,
                                PASSWORD_DEFAULT
                            );

                            if ($hashLocal === false) {
                                throw new RuntimeException(
                                    'Não foi possível proteger a credencial local.'
                                );
                            }

                            $stmt = $pdo->prepare("
                                INSERT INTO usuarios (
                                    uuid,
                                    nome,
                                    username,
                                    password,
                                    nivel,
                                    ativo,
                                    sync_status
                                ) VALUES (?, ?, ?, ?, ?, 1, 1)
                            ");

                            $stmt->execute([
                                $uuid,
                                $nome,
                                $emailRemoto,
                                $hashLocal,
                                $nivel
                            ]);

                            $usuarioLocalId = (int)$pdo->lastInsertId();
                        }

                        if ($usuarioLocalId <= 0) {
                            throw new RuntimeException(
                                'Não foi possível identificar a conta local.'
                            );
                        }

                        $pdo->commit();

                        // A sessão usa sempre o ID SQLite.
                        session_regenerate_id(true);

                        $_SESSION['usuario_id'] = $usuarioLocalId;
                        $_SESSION['usuario_uuid'] = $uuid;
                        $_SESSION['nome'] = $nome;
                        $_SESSION['usuario_nome'] = $nome;
                        $_SESSION['usuario_login'] = $emailRemoto;

                        $_SESSION['nivel'] = $nivel;
                        $_SESSION['nivel_acesso'] = $nivel;

                        $_SESSION['logado'] = true;
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $_SESSION['ultimo_acesso'] = time();

                        $_SESSION['caixa_id'] = 1;

                        // Não reutilizar identificadores antigos da sessão.
                        unset(
                            $_SESSION['sessao_id'],
                            $_SESSION['abertura_id']
                        );

                        switch ($nivel) {

                            case 'admin':
                            case 'administrador':
                                header(
                                    'Location: /Mambo_system_sales_95/public/index_admin.php'
                                );
                                exit;

                            case 'gerente':
                                header(
                                    'Location: /Mambo_system_sales_95/public/index_gerente.php'
                                );
                                exit;

                            case 'supervisor':
                                header(
                                    'Location: /Mambo_system_sales_95/public/index_supervisor.php'
                                );
                                exit;

                            case 'caixa':
                                header(
                                    'Location: /Mambo_system_sales_95/client/pos/index.php'
                                );
                                exit;
                        }

                    } catch (Throwable $e) {

                        if (
                            isset($pdo) &&
                            $pdo instanceof PDO &&
                            $pdo->inTransaction()
                        ) {
                            $pdo->rollBack();
                        }

                        error_log(
                            '[LOGIN UUID] ' . $e->getMessage()
                        );

                        $erro = $e->getMessage();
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
<title>POS - Mambo System</title>
<link href="../../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
<script src="../../bootstrap/bootstrap-5.3.3/js/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</head>

<body class="bg-dark">

<div class="container mt-5">
    <div class="col-md-4 mx-auto">
        <div class="card shadow-lg">

            <div class="card-header bg-primary text-white text-center">
                <h4>Mambo System 95</h4>
            </div>

            <div class="card-body">

                <form method="POST">
                    <input
                        name="email"
                        type="email"
                        class="form-control mb-3"
                        placeholder="Email"
                        required
                    >

                    <input
                        name="senha"
                        class="form-control mb-3"
                        type="password"
                        placeholder="Senha"
                        required
                    >

                    <button class="btn btn-primary w-100" type="submit">
                        Entrar
                    </button>

                    <?php if (!empty($erro)): ?>
                        <div class="alert alert-danger mt-3">
                            <?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>
                </form>

            </div>
        </div>
    </div>
</div>

</body>
</html>