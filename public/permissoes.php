<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../helpers/voltar_menu.php';

if (empty($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

requireRole(['admin']);

$pdo = Database::conectar();

$nivelUser = $_SESSION['nivel_acesso'] ?? 'admin';
$voltar = voltarMenu($nivelUser);

$niveisPermitidos = [
    'admin',
    'gerente',
    'supervisor',
    'caixa',
    'store',
    'teka_away'
];

if (empty($_SESSION['csrf_permissoes'])) {
    $_SESSION['csrf_permissoes'] = bin2hex(random_bytes(32));
}

$mensagem = '';
$tipoMensagem = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['csrf_permissoes'], $csrf)
    ) {
        http_response_code(403);
        exit('Pedido inválido. Actualize a página e tente novamente.');
    }

    /* GUARDAR PERMISSÃO */
    if (isset($_POST['salvar'])) {
        $nivel = trim((string)($_POST['nivel'] ?? ''));
        $modulo = trim((string)($_POST['modulo'] ?? ''));

        $ver = isset($_POST['ver']) ? 1 : 0;
        $criar = isset($_POST['criar']) ? 1 : 0;
        $editar = isset($_POST['editar']) ? 1 : 0;
        $eliminar = isset($_POST['eliminar']) ? 1 : 0;

        if (
            !in_array($nivel, $niveisPermitidos, true) ||
            $modulo === '' ||
            mb_strlen($modulo, 'UTF-8') > 100
        ) {
            $mensagem = 'Nível ou módulo inválido.';
            $tipoMensagem = 'danger';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    SELECT id
                    FROM permissoes
                    WHERE nivel = ? AND modulo = ?
                    LIMIT 1
                ");
                $stmt->execute([$nivel, $modulo]);
                $idExistente = $stmt->fetchColumn();

                if ($idExistente !== false) {
                    $stmt = $pdo->prepare("
                        UPDATE permissoes
                        SET pode_ver = ?,
                            pode_criar = ?,
                            pode_editar = ?,
                            pode_eliminar = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([
                        $ver,
                        $criar,
                        $editar,
                        $eliminar,
                        (int)$idExistente
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO permissoes
                            (nivel, modulo, pode_ver, pode_criar, pode_editar, pode_eliminar)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $nivel,
                        $modulo,
                        $ver,
                        $criar,
                        $editar,
                        $eliminar
                    ]);
                }

                $pdo->commit();

                $mensagem = 'Permissão guardada com sucesso.';
                $tipoMensagem = 'success';
                $_SESSION['csrf_permissoes'] = bin2hex(random_bytes(32));
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $mensagem = 'Não foi possível guardar a permissão.';
                $tipoMensagem = 'danger';
            }
        }
    }

    /* ELIMINAR PERMISSÃO */
    if (isset($_POST['eliminar_id'])) {
        $id = (int)$_POST['eliminar_id'];

        if ($id <= 0) {
            $mensagem = 'Identificador inválido.';
            $tipoMensagem = 'danger';
        } else {
            $stmt = $pdo->prepare("
                SELECT nivel
                FROM permissoes
                WHERE id = ?
                LIMIT 1
            ");
            $stmt->execute([$id]);
            $nivelAlvo = $stmt->fetchColumn();

            if ($nivelAlvo === false) {
                $mensagem = 'Permissão não encontrada.';
                $tipoMensagem = 'warning';
            } elseif ($nivelAlvo === 'admin') {
                $mensagem = 'Não é permitido eliminar permissões do administrador.';
                $tipoMensagem = 'danger';
            } else {
                $stmt = $pdo->prepare("DELETE FROM permissoes WHERE id = ?");
                $stmt->execute([$id]);

                $mensagem = 'Permissão eliminada.';
                $tipoMensagem = 'success';
                $_SESSION['csrf_permissoes'] = bin2hex(random_bytes(32));
            }
        }
    }
}

$permissoes = $pdo->query("
    SELECT id, nivel, modulo, pode_ver, pode_criar, pode_editar, pode_eliminar
    FROM permissoes
    ORDER BY nivel, modulo
")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gestão de Permissões</title>
<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background: #f4f6f9; }
.card { border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
.table td, .table th { vertical-align: middle; }
</style>
</head>
<body class="container py-4">

<div class="card p-4">
    <h2 class="mb-4">Gestão de Permissões</h2>

    <?php if ($mensagem !== ''): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensagem) ?>">
            <?= htmlspecialchars($mensagem) ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="row g-3 mb-4">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_permissoes']) ?>">

        <div class="col-md-3">
            <label class="form-label" for="nivel">Nível</label>
            <select id="nivel" name="nivel" class="form-select" required>
                <option value="">Seleccionar</option>
                <?php foreach ($niveisPermitidos as $nivel): ?>
                    <option value="<?= htmlspecialchars($nivel) ?>">
                        <?= htmlspecialchars($nivel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-3">
            <label class="form-label" for="modulo">Módulo</label>
            <input id="modulo" name="modulo" class="form-control"
                   maxlength="100" required>
        </div>

        <div class="col-md-6 d-flex align-items-end flex-wrap gap-3">
            <label><input type="checkbox" name="ver"> Ver</label>
            <label><input type="checkbox" name="criar"> Criar</label>
            <label><input type="checkbox" name="editar"> Editar</label>
            <label><input type="checkbox" name="eliminar"> Eliminar</label>
        </div>

        <div class="col-12">
            <button type="submit" name="salvar" value="1"
                    class="btn btn-primary w-100">
                Guardar Permissão
            </button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead class="table-dark">
                <tr>
                    <th>Nível</th>
                    <th>Módulo</th>
                    <th>Ver</th>
                    <th>Criar</th>
                    <th>Editar</th>
                    <th>Eliminar</th>
                    <th>Acção</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($permissoes as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['nivel']) ?></td>
                    <td><?= htmlspecialchars($p['modulo']) ?></td>
                    <td><?= (int)$p['pode_ver'] === 1 ? 'Sim' : 'Não' ?></td>
                    <td><?= (int)$p['pode_criar'] === 1 ? 'Sim' : 'Não' ?></td>
                    <td><?= (int)$p['pode_editar'] === 1 ? 'Sim' : 'Não' ?></td>
                    <td><?= (int)$p['pode_eliminar'] === 1 ? 'Sim' : 'Não' ?></td>
                    <td>
                        <?php if ($p['nivel'] !== 'admin'): ?>
                            <form method="POST"
                                  onsubmit="return confirm('Eliminar esta permissão?')">
                                <input type="hidden" name="csrf_token"
                                       value="<?= htmlspecialchars($_SESSION['csrf_permissoes']) ?>">
                                <input type="hidden" name="eliminar_id"
                                       value="<?= (int)$p['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    Eliminar
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted">Protegida</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="text-center mt-4">
        <a href="<?= htmlspecialchars($voltar) ?>"
           class="btn btn-outline-secondary">
            Voltar ao Menu
        </a>
    </div>
</div>

</body>
</html>