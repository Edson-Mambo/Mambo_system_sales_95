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
$config = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$voltar = match ($nivel) {
    'admin' => '../index_admin.php',
    'gerente' => '../index_gerente.php',
    default => '../index.php'
};

function h($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$website = trim((string)($config['website'] ?? ''));
$websiteValido = filter_var($website, FILTER_VALIDATE_URL)
    && in_array(strtolower((string)parse_url($website, PHP_URL_SCHEME)), ['http', 'https'], true);

$mensagem = $_SESSION['config_mensagem'] ?? '';
unset($_SESSION['config_mensagem']);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Configurações do Sistema | Mambo System 95</title>
    <link href="../../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --erp-dark: #202124;
            --erp-muted: #6b7280;
            --erp-border: #dedfe3;
            --erp-bg: #f1f2f4;
        }

        * { box-sizing: border-box; }

        body {
            background: var(--erp-bg);
            color: #292929;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 14px;
        }

        .page-wrap {
            max-width: 1180px;
            margin: 0 auto;
        }

        .erp-header {
            background: var(--erp-dark);
            color: #fff;
            border: 1px solid #111;
            padding: 21px 24px;
            margin-bottom: 22px;
        }

        .erp-header h1 {
            font-size: 21px;
            font-weight: 700;
            margin: 0 0 5px;
        }

        .erp-header p {
            color: #c9c9c9;
            margin: 0;
            font-size: 13px;
        }

        .btn-classic {
            border-radius: 3px;
            font-weight: 600;
            padding: 9px 15px;
        }

        .erp-card {
            background: #fff;
            border: 1px solid var(--erp-border);
            border-radius: 3px;
            margin-bottom: 20px;
            box-shadow: 0 1px 2px rgba(0,0,0,.035);
        }

        .erp-card-header {
            padding: 14px 18px;
            border-bottom: 1px solid var(--erp-border);
            background: #fafafa;
            font-weight: 700;
            color: #252525;
            font-size: 14px;
        }

        .erp-card-body { padding: 20px; }

        .section-caption {
            color: var(--erp-muted);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
            margin-bottom: 15px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 30px;
        }

        .info-item {
            padding: 12px 0;
            border-bottom: 1px solid #ececec;
            min-width: 0;
        }

        .info-label {
            color: var(--erp-muted);
            font-size: 12px;
            margin-bottom: 5px;
        }

        .info-value {
            color: #252525;
            font-size: 14px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .technical-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }

        .technical-item {
            border: 1px solid var(--erp-border);
            background: #fff;
            padding: 16px;
        }

        .technical-label {
            color: var(--erp-muted);
            font-size: 12px;
            margin-bottom: 9px;
        }

        .technical-value {
            font-size: 19px;
            font-weight: 700;
            color: #222;
        }

        .status {
            display: inline-block;
            padding: 4px 9px;
            border-radius: 2px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-on { background: #e8f1e9; color: #28613a; }
        .status-off { background: #f3e9e9; color: #873737; }

        .action-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .action-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 15px;
            border: 1px solid var(--erp-border);
            color: #292929;
            background: #fff;
            text-decoration: none;
            font-weight: 600;
            transition: background .15s ease, border-color .15s ease;
        }

        .action-link:hover {
            background: #f6f6f6;
            border-color: #aeb1b6;
            color: #111;
        }

        .action-icon {
            width: 34px;
            height: 34px;
            display: grid;
            place-items: center;
            background: #eeeeee;
            color: #333;
            font-size: 17px;
            flex: 0 0 34px;
        }

        .action-description {
            display: block;
            color: var(--erp-muted);
            font-size: 11px;
            font-weight: 400;
            margin-top: 3px;
        }

        .website-link {
            color: #333;
            text-decoration: underline;
            overflow-wrap: anywhere;
        }

        .page-footer {
            color: #777;
            font-size: 11px;
            border-top: 1px solid #ddd;
            padding: 14px 0;
            margin-top: 8px;
        }

        @media (max-width: 767px) {
            .erp-header {
                padding: 17px;
                gap: 14px;
                align-items: flex-start !important;
            }

            .erp-header h1 { font-size: 18px; }
            .info-grid { grid-template-columns: 1fr; }
            .technical-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .action-list { grid-template-columns: 1fr; }
            .erp-card-body { padding: 15px; }
        }

        @media (max-width: 380px) {
            .technical-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="container-fluid px-3 px-md-4 py-4">
    <main class="page-wrap">

        <header class="erp-header d-flex justify-content-between align-items-center">
            <div>
                <h1>Configurações do Sistema</h1>
                <p>Mambo System Sales 95 · Administração e controlo do sistema</p>
            </div>
            <a href="<?= h($voltar) ?>" class="btn btn-light btn-sm btn-classic">
                &larr; Voltar
            </a>
        </header>

        <?php if ($mensagem !== ''): ?>
            <div class="alert alert-success py-2" role="status"><?= h($mensagem) ?></div>
        <?php endif; ?>

        <section class="erp-card">
            <div class="erp-card-header">Informações do Administrador</div>
            <div class="erp-card-body">
                <div class="section-caption">Dados institucionais e contactos</div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Título</div>
                        <div class="info-value"><?= h($config['titulo'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Nome</div>
                        <div class="info-value"><?= h($config['nome_admin'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Email</div>
                        <div class="info-value"><?= h($config['email_admin'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Telefone</div>
                        <div class="info-value"><?= h($config['telefone_suporte'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Endereço</div>
                        <div class="info-value"><?= h($config['endereco'] ?? '—') ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Horário de Atendimento</div>
                        <div class="info-value"><?= h($config['horario_atendimento'] ?? '—') ?></div>
                    </div>
                </div>

                <div class="info-item border-bottom-0">
                    <div class="info-label">Website</div>
                    <div class="info-value">
                        <?php if ($websiteValido): ?>
                            <a class="website-link" href="<?= h($website) ?>" target="_blank" rel="noopener noreferrer"><?= h($website) ?></a>
                        <?php else: ?>
                            <?= h($website !== '' ? $website : 'Não definido') ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <section class="erp-card">
            <div class="erp-card-header">Configurações Técnicas</div>
            <div class="erp-card-body">
                <div class="technical-grid">
                    <div class="technical-item">
                        <div class="technical-label">Segurança SSL</div>
                        <div class="technical-value">
                            <?php if (!empty($config['ssl_ativado'])): ?>
                                <span class="status status-on">Ativo</span>
                            <?php else: ?>
                                <span class="status status-off">Inativo</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="technical-item">
                        <div class="technical-label">Limite de Conexões</div>
                        <div class="technical-value"><?= h($config['limite_conexoes'] ?? 100) ?></div>
                    </div>
                    <div class="technical-item">
                        <div class="technical-label">Expiração da Sessão</div>
                        <div class="technical-value"><?= h($config['tempo_expiracao'] ?? 30) ?> <small>min</small></div>
                    </div>
                    <div class="technical-item">
                        <div class="technical-label">Modo de Exibição</div>
                        <div class="technical-value"><?= h($config['modo_exibicao'] ?? 'Normal') ?></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="erp-card">
            <div class="erp-card-header">Ações do Sistema</div>
            <div class="erp-card-body">
                <div class="action-list">
                    <a href="backup.php" class="action-link">
                        <span class="action-icon">↓</span>
                        <span>Backup do Sistema<span class="action-description">Criar e descarregar uma cópia de segurança</span></span>
                    </a>

                    <a href="restaurar_backup.php" class="action-link">
                        <span class="action-icon">↻</span>
                        <span>Restaurar Backup<span class="action-description">Recuperar dados a partir de uma cópia</span></span>
                    </a>

                    <a href="ver_logs.php" class="action-link">
                        <span class="action-icon">≡</span>
                        <span>Ver Logs<span class="action-description">Consultar o histórico de actividades</span></span>
                    </a>

                    <a href="editar_configuracoes.php" class="action-link">
                        <span class="action-icon">✎</span>
                        <span>Editar Configurações<span class="action-description">Actualizar os dados e parâmetros do sistema</span></span>
                    </a>
                </div>
            </div>
        </section>

        <footer class="page-footer">
            Mambo System Sales 95 · Painel de Administração
        </footer>

    </main>
</div>
</body>
</html>