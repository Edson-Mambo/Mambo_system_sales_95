<?php
declare(strict_types=1);

session_start();
date_default_timezone_set('Africa/Maputo');

require_once __DIR__ . '/../../config/database.php';
$pdo = Database::conectar();

if (empty($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel = $_SESSION['nivel_acesso'] ?? $_SESSION['nivel'] ?? '';

if (!in_array($nivel, ['admin', 'gerente'], true)) {
    header('Location: ../index.php');
    exit;
}

$stmt = $pdo->query("SELECT * FROM configuracoes LIMIT 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$config) {
    http_response_code(500);
    exit('Não foi possível carregar as configurações do sistema.');
}

$voltar = match ($nivel) {
    'admin' => '../index_admin.php',
    'gerente' => '../index_gerente.php',
    default => '../index.php'
};

if (empty($_SESSION['csrf_config'])) {
    $_SESSION['csrf_config'] = bin2hex(random_bytes(32));
}

function h($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$erro = $_SESSION['config_erro'] ?? '';
unset($_SESSION['config_erro']);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar Configurações | Mambo System 95</title>
    <link href="../../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f1f2f4;
            color: #292929;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 14px;
        }

        .page-wrap { max-width: 1050px; margin: 0 auto; }

        .erp-header {
            background: #202124;
            color: #fff;
            border: 1px solid #111;
            padding: 20px 24px;
            margin-bottom: 22px;
        }

        .erp-header h1 { font-size: 20px; font-weight: 700; margin: 0 0 5px; }
        .erp-header p { color: #c9c9c9; margin: 0; font-size: 12px; }

        .erp-card {
            background: #fff;
            border: 1px solid #dedfe3;
            border-radius: 3px;
            box-shadow: 0 1px 2px rgba(0,0,0,.035);
        }

        .erp-card-header {
            background: #fafafa;
            border-bottom: 1px solid #dedfe3;
            padding: 14px 20px;
            font-weight: 700;
        }

        .erp-card-body { padding: 24px; }

        .section-heading {
            color: #555;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
            border-bottom: 1px solid #e6e6e6;
            padding-bottom: 10px;
            margin: 8px 0 18px;
        }

        .form-label { font-weight: 600; color: #444; font-size: 13px; }
        .form-control, .form-select { border-radius: 3px; min-height: 40px; font-size: 14px; }
        .form-control:focus, .form-select:focus {
            border-color: #777;
            box-shadow: 0 0 0 .15rem rgba(0,0,0,.08);
        }

        .btn-classic { border-radius: 3px; font-weight: 600; padding: 9px 16px; }

        .help-text { color: #777; font-size: 11px; margin-top: 5px; }

        @media(max-width: 767px) {
            .erp-card-body { padding: 17px; }
            .erp-header { padding: 17px; }
            .erp-header h1 { font-size: 18px; }
        }
    </style>
</head>
<body>
<div class="container-fluid px-3 px-md-4 py-4">
    <main class="page-wrap">

        <header class="erp-header d-flex justify-content-between align-items-center gap-3">
            <div>
                <h1>Editar Configurações</h1>
                <p>Mambo System Sales 95 · Dados institucionais e parâmetros técnicos</p>
            </div>
            <a href="configuracoes.php" class="btn btn-light btn-sm btn-classic">&larr; Voltar</a>
        </header>

        <?php if ($erro !== ''): ?>
            <div class="alert alert-danger"><?= h($erro) ?></div>
        <?php endif; ?>

        <section class="erp-card">
            <div class="erp-card-header">Dados e parâmetros do sistema</div>
            <div class="erp-card-body">
                <form action="config_controller.php" method="POST">
                    <input type="hidden" name="id" value="<?= h($config['id']) ?>">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_config']) ?>">

                    <div class="section-heading">Informações institucionais</div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="titulo" class="form-label">Título</label>
                            <input type="text" id="titulo" name="titulo" class="form-control"
                                   maxlength="150" value="<?= h($config['titulo'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label for="nome_admin" class="form-label">Nome do Administrador</label>
                            <input type="text" id="nome_admin" name="nome_admin" class="form-control"
                                   maxlength="150" value="<?= h($config['nome_admin'] ?? '') ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label for="email_admin" class="form-label">Email</label>
                            <input type="email" id="email_admin" name="email_admin" class="form-control"
                                   maxlength="190" value="<?= h($config['email_admin'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label for="telefone_suporte" class="form-label">Telefone</label>
                            <input type="text" id="telefone_suporte" name="telefone_suporte" class="form-control"
                                   maxlength="50" value="<?= h($config['telefone_suporte'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label for="website" class="form-label">Website</label>
                            <input type="url" id="website" name="website" class="form-control"
                                   maxlength="255" placeholder="https://exemplo.co.mz"
                                   value="<?= h($config['website'] ?? '') ?>">
                        </div>

                        <div class="col-md-6">
                            <label for="horario_atendimento" class="form-label">Horário de Atendimento</label>
                            <input type="text" id="horario_atendimento" name="horario_atendimento" class="form-control"
                                   maxlength="100" value="<?= h($config['horario_atendimento'] ?? '') ?>">
                        </div>

                        <div class="col-12">
                            <label for="endereco" class="form-label">Endereço</label>
                            <input type="text" id="endereco" name="endereco" class="form-control"
                                   maxlength="255" value="<?= h($config['endereco'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="section-heading mt-4">Parâmetros técnicos</div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="ssl_ativado" class="form-label">Segurança SSL</label>
                            <select id="ssl_ativado" name="ssl_ativado" class="form-select">
                                <option value="1" <?= !empty($config['ssl_ativado']) ? 'selected' : '' ?>>Ativo</option>
                                <option value="0" <?= empty($config['ssl_ativado']) ? 'selected' : '' ?>>Inativo</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label for="modo_exibicao" class="form-label">Modo de Exibição</label>
                            <input type="text" id="modo_exibicao" name="modo_exibicao" class="form-control"
                                   maxlength="50" value="<?= h($config['modo_exibicao'] ?? 'Normal') ?>">
                        </div>

                        <div class="col-md-4">
                            <label for="limite_conexoes" class="form-label">Limite de Conexões</label>
                            <input type="number" id="limite_conexoes" name="limite_conexoes" class="form-control"
                                   min="1" max="10000" required value="<?= h($config['limite_conexoes'] ?? 100) ?>">
                        </div>

                        <div class="col-md-4">
                            <label for="tempo_expiracao" class="form-label">Expiração da Sessão (minutos)</label>
                            <input type="number" id="tempo_expiracao" name="tempo_expiracao" class="form-control"
                                   min="1" max="1440" required value="<?= h($config['tempo_expiracao'] ?? 30) ?>">
                            <div class="help-text">Intervalo permitido: 1 a 1440 minutos.</div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4 pt-3 border-top">
                        <button type="submit" class="btn btn-dark btn-classic">Guardar Alterações</button>
                        <a href="configuracoes.php" class="btn btn-outline-secondary btn-classic">Cancelar</a>
                    </div>
                </form>
            </div>
        </section>

        <div class="text-muted small mt-3">
            As alterações só serão aplicadas depois de guardar o formulário.
        </div>
    </main>
</div>
</body>
</html>