<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../middleware/auth.php';

$pdo = Database::conectar();

requireRole(['admin']);
/* =========================================
   GRAVAR CONFIGURACOES DA EMPRESA
========================================= */
$mensagemSistema = '';
$tipoMensagemSistema = 'success';

if (empty($_SESSION['csrf_config_empresa'])) {
    $_SESSION['csrf_config_empresa'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $csrfRecebido = $_POST['csrf_token'] ?? '';

        if (
            !is_string($csrfRecebido) ||
            !hash_equals($_SESSION['csrf_config_empresa'], $csrfRecebido)
        ) {
            throw new RuntimeException('Sessão do formulário inválida. Actualize a página.');
        }

        $stmtAtual = $pdo->query(
            "SELECT id FROM configuracoes_empresa ORDER BY id ASC LIMIT 1"
        );
        $idConfig = $stmtAtual->fetchColumn();

        if (!$idConfig) {
            throw new RuntimeException('Configuração da empresa não encontrada.');
        }

        $campos = [
            'nome_empresa',
            'telefone',
            'email_empresa',
            'nuit_empresa',
            'provincia',
            'cidade',
            'bairro',
            'rua_avenida',
            'nome_impressora',
            'mensagem_rodape',
            'mensagem_email',
            'smtp_host',
            'smtp_email'
        ];

        $dados = [];

        foreach ($campos as $campo) {
            $valor = $_POST[$campo] ?? '';
            if (!is_string($valor)) {
                throw new RuntimeException('Valor inválido no formulário.');
            }
            $dados[$campo] = trim($valor);
        }

        if (
            $dados['email_empresa'] !== '' &&
            !filter_var($dados['email_empresa'], FILTER_VALIDATE_EMAIL)
        ) {
            throw new RuntimeException('O email da empresa não é válido.');
        }

        if (
            $dados['smtp_email'] !== '' &&
            !filter_var($dados['smtp_email'], FILTER_VALIDATE_EMAIL)
        ) {
            throw new RuntimeException('O email de autenticação SMTP não é válido.');
        }

        $portaTexto = trim((string)($_POST['smtp_port'] ?? ''));

        if ($portaTexto !== '' && (
            !ctype_digit($portaTexto) ||
            (int)$portaTexto < 1 ||
            (int)$portaTexto > 65535
        )) {
            throw new RuntimeException('A porta SMTP deve estar entre 1 e 65535.');
        }

        $dados['smtp_port'] = $portaTexto === '' ? null : (int)$portaTexto;

        $atribuicoes = [];
        foreach (array_keys($dados) as $campo) {
            $atribuicoes[] = "`{$campo}` = :{$campo}";
        }

        $senhaNova = trim((string)($_POST['smtp_senha'] ?? ''));

        if ($senhaNova !== '') {
            $atribuicoes[] = "`smtp_senha` = :smtp_senha";
            $dados['smtp_senha'] = $senhaNova;
        }

        $dados['id_config'] = (int)$idConfig;

        $sql = "UPDATE configuracoes_empresa SET "
             . implode(', ', $atribuicoes)
             . " WHERE id = :id_config";

        $stmtGuardar = $pdo->prepare($sql);
        $stmtGuardar->execute($dados);

        $_SESSION['csrf_config_empresa'] = bin2hex(random_bytes(32));

        $mensagemSistema = 'Configurações guardadas com sucesso.';
        $configAtualizada = $pdo->prepare(
            "SELECT * FROM configuracoes_empresa WHERE id = ? LIMIT 1"
        );
        $configAtualizada->execute([(int)$idConfig]);
        $config = $configAtualizada->fetch(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        $tipoMensagemSistema = 'danger';
        $mensagemSistema = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Não foi possível guardar as configurações. Verifique os dados e tente novamente.';
    }
}


/* =========================
   CONFIG
========================= */
$stmt = $pdo->query("SELECT * FROM configuracoes_empresa LIMIT 1");
$config = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   VOLTAR ERP
========================= */
$nivel = $_SESSION['nivel_acesso'] ?? '';

$voltar = match($nivel) {
    'admin' => 'index_admin.php',
    'gerente' => 'index_gerente.php',
    'supervisor' => 'index_supervisor.php',
    default => 'index.php'
};
?>

<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<title>Configurações Empresa</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body{
    background:#f4f6f9;
}

/* HEADER ERP */
.erp-header{
    background:#111827;
    color:#fff;
    padding:18px;
    border-radius:12px;
    margin-bottom:20px;
}

/* CARD */
.erp-card{
    border:0;
    border-radius:12px;
    box-shadow:0 2px 12px rgba(0,0,0,0.08);
}

/* TABS LIMPO ERP */
.nav-tabs .nav-link{
    font-weight:500;
}

.logo-preview{
    max-height:120px;
    border:1px solid #ddd;
    padding:5px;
    border-radius:8px;
    margin-top:10px;
}
</style>
</head>

<body>

<div class="container py-4">

    <!-- HEADER -->
    <div class="erp-header d-flex justify-content-between align-items-center">
        <div>
            <h5 class="mb-0">🏢 Configurações da Empresa</h5>
            <small>Mambo System Sales 95</small>
        </div>

        <a href="<?= $voltar ?>" class="btn btn-light btn-sm">
            ← Voltar
        </a>
    </div>

    <!-- CARD -->
    <div class="card erp-card">
        <div class="card-body">
            <?php if ($mensagemSistema !== ''): ?>
                <div class="alert alert-<?= htmlspecialchars($tipoMensagemSistema, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($mensagemSistema, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token"
                       value="<?= htmlspecialchars($_SESSION['csrf_config_empresa'], ENT_QUOTES, 'UTF-8') ?>">

                <!-- TABS -->
                <ul class="nav nav-tabs mb-3">

                    <li class="nav-item">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#empresa">Empresa</button>
                    </li>

                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#endereco">Endereço</button>
                    </li>

                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#impressao">Impressão</button>
                    </li>

                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#email">Email</button>
                    </li>

                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#smtp">SMTP</button>
                    </li>

                    <li class="nav-item">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#logo">Logo</button>
                    </li>

                </ul>

                <!-- CONTENT -->
                <div class="tab-content">

                    <!-- EMPRESA -->
                    <div class="tab-pane fade show active" id="empresa">
                        <input class="form-control mb-2" name="nome_empresa" placeholder="Nome empresa" value="<?= htmlspecialchars((string)($config['nome_empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="telefone" placeholder="Telefone" value="<?= htmlspecialchars((string)($config['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="email_empresa" placeholder="Email" value="<?= htmlspecialchars((string)($config['email_empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="nuit_empresa" placeholder="NUIT" value="<?= htmlspecialchars((string)($config['nuit_empresa'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <!-- ENDEREÇO -->
                    <div class="tab-pane fade" id="endereco">
                        <input class="form-control mb-2" name="provincia" placeholder="Província" value="<?= htmlspecialchars((string)($config['provincia'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="cidade" placeholder="Cidade" value="<?= htmlspecialchars((string)($config['cidade'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="bairro" placeholder="Bairro" value="<?= htmlspecialchars((string)($config['bairro'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="rua_avenida" placeholder="Rua/Avenida" value="<?= htmlspecialchars((string)($config['rua_avenida'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    </div>

                    <!-- IMPRESSÃO -->
                    <div class="tab-pane fade" id="impressao">
                        <input class="form-control mb-2" name="nome_impressora" placeholder="Impressora" value="<?= htmlspecialchars((string)($config['nome_impressora'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <textarea class="form-control" name="mensagem_rodape" placeholder="Mensagem rodapé"><?= $config['mensagem_rodape'] ?? '' ?></textarea>
                    </div>

                    <!-- EMAIL -->
                    <div class="tab-pane fade" id="email">
                        <textarea class="form-control" name="mensagem_email" placeholder="Mensagem email"><?= $config['mensagem_email'] ?? '' ?></textarea>
                    </div>

                    <!-- SMTP -->
                    <div class="tab-pane fade" id="smtp">
                        <input class="form-control mb-2" name="smtp_host" placeholder="Host" value="<?= htmlspecialchars((string)($config['smtp_host'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="smtp_port" placeholder="Porta" value="<?= htmlspecialchars((string)($config['smtp_port'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input class="form-control mb-2" name="smtp_email" placeholder="Email" value="<?= htmlspecialchars((string)($config['smtp_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="password" class="form-control mb-2" name="smtp_senha" placeholder="Deixe vazio para manter a senha actual" autocomplete="new-password">
                    </div>

                   <!-- LOGO -->
<div class="tab-pane fade" id="logo">

    <input type="file" class="form-control mb-2" name="logo">

    <?php if (!empty($config['logo'])): ?>
        <img class="logo-preview" src="../public/uploads/<?= htmlspecialchars($config['logo']) ?>">
    <?php endif; ?>

</div>

</div>

<br>

<button class="btn btn-primary w-100">💾 Salvar</button>

</form>

</div>
</div>

<!-- VOLTAR -->
<div class="text-center mt-4">
<?php
$nivel = $_SESSION['usuario_nivel'] ?? '';

$voltar = match($nivel) {
    'admin' => 'index_admin.php',
    'supervisor' => 'index_supervisor.php',
    'gerente' => 'index_gerente.php',
    default => 'index.php'
};
?>



<!-- =========================
     JS BOOTSTRAP (OBRIGATÓRIO)
========================= -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- (OPCIONAL MAS RECOMENDADO) ativa tabs automaticamente -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const triggerTabList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tab"]'));
    triggerTabList.forEach(function (triggerEl) {
        triggerEl.addEventListener('click', function (event) {
            event.preventDefault();
            const tab = new bootstrap.Tab(triggerEl);
            tab.show();
        });
    });
});
</script>

</body>
</html>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>