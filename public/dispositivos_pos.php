<?php

declare(strict_types=1);

session_start();

/* =========================
   SEGURANCA E AUTENTICACAO
========================= */

if (empty($_SESSION['usuario_id'])) {
    header('Location: /Mambo_system_sales_95/client/auth/login.php');
    exit;
}

$nivel = strtolower(trim($_SESSION['nivel'] ?? ''));

if (!in_array($nivel, ['admin', 'administrador'], true)) {
    http_response_code(403);
    exit('Acesso reservado ao administrador.');
}

$timeout = 1800;

if (
    isset($_SESSION['ultimo_acesso']) &&
    (time() - $_SESSION['ultimo_acesso']) > $timeout
) {
    session_destroy();
    header('Location: /Mambo_system_sales_95/client/auth/login.php?expirado=1');
    exit;
}

$_SESSION['ultimo_acesso'] = time();

$usuario = htmlspecialchars(
    (string)($_SESSION['nome'] ?? 'Administrador'),
    ENT_QUOTES,
    'UTF-8'
);

?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Gestão de Dispositivos POS - Mambo System 95</title>

<link href="../bootstrap/bootstrap-5.3.3/css/bootstrap.min.css" rel="stylesheet">

<style>
body {
    background: #f5f6fa;
    font-family: Arial, sans-serif;
}

.topbar {
    background: #0d6efd;
    color: white;
    padding: 17px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.topbar a {
    color: white;
    text-decoration: none;
}

.container-main {
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 16px;
}

.panel {
    background: white;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 5px 20px rgba(0,0,0,.06);
    margin-bottom: 22px;
}

.metric {
    font-size: 28px;
    font-weight: bold;
    color: #0d6efd;
}

.metric-label {
    color: #666;
    font-size: 13px;
}

.table th {
    background: #f1f4f9;
    white-space: nowrap;
}

.table td {
    vertical-align: middle;
}

.status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.status-activo {
    background: #d1e7dd;
    color: #0f5132;
}

.status-pendente {
    background: #fff3cd;
    color: #664d03;
}

.status-bloqueado {
    background: #f8d7da;
    color: #842029;
}

.status-revogado {
    background: #e2e3e5;
    color: #41464b;
}

#mensagem {
    display: none;
}

.credential-box {
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 14px;
    overflow-wrap: anywhere;
}

.credential-value {
    font-family: Consolas, monospace;
    font-size: 13px;
    user-select: all;
}

.actions {
    display: flex;
    gap: 5px;
    flex-wrap: wrap;
}

@media(max-width: 700px) {
    .panel {
        padding: 15px;
    }

    .table {
        font-size: 13px;
    }
}
</style>
</head>

<body>

<header class="topbar">
    <div>
        <strong>Mambo System 95</strong>
        <span class="ms-2">/ Gestão de Dispositivos POS</span>
    </div>

    <div>
        <span class="me-3"><?= $usuario ?></span>
        <a href="index_admin.php">Voltar ao painel</a>
    </div>
</header>

<main class="container-main">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <div>
            <h2 class="mb-1">Gestão de dispositivos POS</h2>
            <p class="text-muted mb-0">
                Registo, activação, bloqueio e controlo dos dispositivos.
            </p>
        </div>

        <button class="btn btn-outline-primary" id="btnActualizar">
            Actualizar dados
        </button>
        <button class="btn btn-primary ms-2" id="btnSincronizarCentral" type="button">
            Sincronizar Central
        </button>
    </div>

    <div id="mensagem" class="alert" role="alert"></div>

    <!-- RESUMO DA LICENCA -->
    <section class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="panel h-100 mb-0">
                <div class="metric" id="plano">—</div>
                <div class="metric-label">Plano da licença</div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="panel h-100 mb-0">
                <div class="metric" id="limite">—</div>
                <div class="metric-label">Limite de dispositivos</div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="panel h-100 mb-0">
                <div class="metric" id="vagas">—</div>
                <div class="metric-label">Vagas disponíveis</div>
            </div>
        </div>

    </section>

    <!-- REGISTAR DISPOSITIVO -->
    <section class="panel">

        <h5 class="mb-3">Registar novo dispositivo POS</h5>

        <form id="formRegisto" class="row g-3">

            <div class="col-md-8">
                <label for="nomeDispositivo" class="form-label">
                    Nome do dispositivo
                </label>

                <input
                    type="text"
                    class="form-control"
                    id="nomeDispositivo"
                    maxlength="100"
                    placeholder="Ex.: POS Caixa 01"
                    required
                >
            </div>

            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100" id="btnRegistar">
                    Registar dispositivo
                </button>
            </div>

        </form>

        <div id="credenciais" class="mt-4" style="display:none;">

            <div class="alert alert-warning">
                <strong>Importante:</strong>
                estas credenciais são apresentadas apenas uma vez.
                Guarde-as num local seguro e configure o dispositivo POS.
            </div>

            <div class="credential-box mb-3">
                <div class="fw-bold mb-1">Código do dispositivo</div>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <span class="credential-value" id="codigoGerado"></span>
                    <button class="btn btn-sm btn-outline-primary"
                        type="button" id="copiarCodigo">Copiar</button>
                </div>
            </div>

            <div class="credential-box mb-3">
                <div class="fw-bold mb-1">Chave API</div>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <span class="credential-value" id="chaveGerada"></span>
                    <button class="btn btn-sm btn-outline-primary"
                        type="button" id="copiarChave">Copiar</button>
                </div>
            </div>

            <button class="btn btn-success" type="button" id="copiarCredenciais">
                Copiar todas as credenciais
            </button>

            <button class="btn btn-outline-secondary ms-2" type="button" id="fecharCredenciais">
                Fechar
            </button>

        </div>

    </section>

    <!-- LISTA -->
    <section class="panel">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h5 class="mb-0">Dispositivos registados</h5>
            <span class="text-muted" id="totalDispositivos">0 dispositivos</span>
        </div>

        <div class="table-responsive">

            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nome</th>
                        <th>Código</th>
                        <th>Estado</th>
                        <th>Última conexão</th>
                        <th>Registado em</th>
                        <th>Acções</th>
                    </tr>
                </thead>

                <tbody id="tabelaDispositivos">
                    <tr>
                        <td colspan="7" class="text-center text-muted">
                            A carregar dispositivos...
                        </td>
                    </tr>
                </tbody>
            </table>

        </div>

    </section>

</main>

<script>
'use strict';

const API = '../server/api/dispositivos.php';

const mensagem = document.getElementById('mensagem');
const tabela = document.getElementById('tabelaDispositivos');

let credenciaisActuais = null;

function mostrarMensagem(texto, tipo = 'success') {
    mensagem.className = 'alert alert-' + tipo;
    mensagem.textContent = texto;
    mensagem.style.display = 'block';

    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function esconderMensagem() {
    mensagem.style.display = 'none';
}

async function chamarAPI(dados) {
    const resposta = await fetch(API, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify(dados)
    });

    let resultado;

    try {
        resultado = await resposta.json();
    } catch (e) {
        throw new Error('A API devolveu uma resposta inválida.');
    }

    if (resposta.status === 401) {
        window.location.href =
            '/Mambo_system_sales_95/client/auth/login.php?expirado=1';
        throw new Error('Sessão expirada.');
    }

    if (!resposta.ok || resultado.sucesso !== true) {
        throw new Error(
            resultado.mensagem || 'Não foi possível concluir a operação.'
        );
    }

    return resultado;
}

function criarCelula(texto) {
    const td = document.createElement('td');
    td.textContent = texto === null || texto === undefined || texto === ''
        ? '—'
        : String(texto);
    return td;
}

function criarBotao(texto, classe, callback) {
    const botao = document.createElement('button');

    botao.type = 'button';
    botao.className = 'btn btn-sm ' + classe;
    botao.textContent = texto;
    botao.addEventListener('click', callback);

    return botao;
}

function formatarData(valor) {
    if (!valor) return '—';

    const data = new Date(String(valor).replace(' ', 'T'));

    if (Number.isNaN(data.getTime())) {
        return String(valor);
    }

    return data.toLocaleString('pt-MZ');
}

function criarLinha(dispositivo) {
    const tr = document.createElement('tr');

    tr.appendChild(criarCelula(dispositivo.id));
    tr.appendChild(criarCelula(dispositivo.nome_dispositivo));
    tr.appendChild(criarCelula(dispositivo.codigo_dispositivo));

    const tdEstado = document.createElement('td');
    const estado = String(dispositivo.estado || '').toLowerCase();

    const etiqueta = document.createElement('span');
    etiqueta.className = 'status status-' + estado;
    etiqueta.textContent = estado || 'desconhecido';

    tdEstado.appendChild(etiqueta);
    tr.appendChild(tdEstado);

    tr.appendChild(criarCelula(formatarData(dispositivo.ultima_conexao)));
    tr.appendChild(criarCelula(formatarData(dispositivo.criado_em)));

    const tdAcoes = document.createElement('td');
    const acoes = document.createElement('div');
    acoes.className = 'actions';

    const id = Number(dispositivo.id);

    if (estado === 'activo') {
        acoes.appendChild(
            criarBotao(
                'Renovar chave API',
                'btn-primary',
                () => renovarChaveApi(id, dispositivo.codigo_dispositivo)
            )
        );
    }

    if (estado !== 'activo') {
        acoes.appendChild(
            criarBotao('Activar', 'btn-success', () => alterarEstado(id, 'activo'))
        );
    }

    if (estado === 'activo' || estado === 'pendente') {
        acoes.appendChild(
            criarBotao('Bloquear', 'btn-warning', () => alterarEstado(id, 'bloqueado'))
        );
    }

    if (estado !== 'revogado') {
        acoes.appendChild(
            criarBotao('Revogar', 'btn-danger', () => alterarEstado(id, 'revogado'))
        );
    }

    if (acoes.childElementCount === 0) {
        acoes.textContent = 'Sem acções disponíveis';
    }

    tdAcoes.appendChild(acoes);
    tr.appendChild(tdAcoes);

    return tr;
}

async function carregarLimites() {
    const resultado = await chamarAPI({
        operacao: 'consultar_limites'
    });

    const dados = resultado.dados || {};

    document.getElementById('plano').textContent =
        dados.plano || '—';

    document.getElementById('limite').textContent =
        dados.limite ?? '—';

    document.getElementById('vagas').textContent =
        dados.vagas_disponiveis ?? '—';
}

async function carregarDispositivos() {
    const resultado = await chamarAPI({
        operacao: 'listar'
    });

    const dispositivos = Array.isArray(resultado.dados)
        ? resultado.dados
        : [];

    tabela.replaceChildren();

    if (dispositivos.length === 0) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');

        td.colSpan = 7;
        td.className = 'text-center text-muted py-4';
        td.textContent = 'Ainda não existem dispositivos registados.';

        tr.appendChild(td);
        tabela.appendChild(tr);
    } else {
        dispositivos.forEach(dispositivo => {
            tabela.appendChild(criarLinha(dispositivo));
        });
    }

    document.getElementById('totalDispositivos').textContent =
        dispositivos.length + (
            dispositivos.length === 1 ? ' dispositivo' : ' dispositivos'
        );
}

async function sincronizarCentral() {
    const botao = document.getElementById('btnSincronizarCentral');

    botao.disabled = true;
    botao.textContent = 'A sincronizar...';
    esconderMensagem();

    try {
        const resposta = await chamarAPI({
            operacao: 'sincronizar_central'
        });

        const dados = resposta.dados || {};
        const sync = dados.sincronizacao || {};
        const comandos = dados.comandos_central || {};

        const linhas = [
            'Sincronização com a Central:',
            sync.mensagem || 'Sincronização concluída.',
            'Dispositivos enviados: ' + (sync.total_dispositivos ?? 0),
            'Instalação: ' + (sync.instalacao_id ?? 'Não indicada'),
            '',
            'Comandos da Central:',
            'Recebidos: ' + (comandos.total_recebido ?? 0),
            'Processados: ' + (comandos.processados ?? 0),
            'Sucessos: ' + (comandos.sucessos ?? 0),
            'Falhas: ' + (comandos.falhas ?? 0)
        ];

        if (comandos.ocupado) {
            linhas.push('', 'Outro processamento está em curso. Tente novamente dentro de instantes.');
        }

        if (Array.isArray(comandos.erros) && comandos.erros.length > 0) {
            linhas.push('', 'Detalhes dos erros:');

            comandos.erros.forEach(function(item) {
                linhas.push(
                    typeof item === 'string'
                        ? item
                        : (item.erro || item.mensagem || JSON.stringify(item))
                );
            });
        }

        await actualizarTudo();

        const temFalhas =
            sync.sucesso !== true ||
            comandos.sucesso !== true ||
            comandos.ocupado === true ||
            Number(comandos.falhas || 0) > 0;

        mostrarMensagem(
            linhas.join('\n'),
            temFalhas ? 'warning' : 'success'
        );

    } catch (erro) {
        mostrarMensagem(
            'Erro na sincronização com a Central: ' + erro.message,
            'danger'
        );
    } finally {
        botao.disabled = false;
        botao.textContent = 'Sincronizar Central';
    }
}
async function actualizarTudo() {
    esconderMensagem();

    document.getElementById('btnActualizar').disabled = true;

    try {
        await Promise.all([
            carregarLimites(),
            carregarDispositivos()
        ]);
    } catch (erro) {
        mostrarMensagem(erro.message, 'danger');
    } finally {
        document.getElementById('btnActualizar').disabled = false;
    }
}

document.getElementById('formRegisto').addEventListener('submit', async function(e) {
    e.preventDefault();
    esconderMensagem();

    const nome = document.getElementById('nomeDispositivo').value.trim();
    const botao = document.getElementById('btnRegistar');

    if (!nome) {
        mostrarMensagem('Indique o nome do dispositivo.', 'warning');
        return;
    }

    botao.disabled = true;
    botao.textContent = 'A registar...';

    try {
        const resultado = await chamarAPI({
            operacao: 'registar',
            nome_dispositivo: nome
        });

        const credenciais = resultado.credenciais || {};

        credenciaisActuais = {
            codigo_dispositivo: credenciais.codigo_dispositivo || '',
            chave_api: credenciais.chave_api || ''
        };

        document.getElementById('codigoGerado').textContent =
            credenciaisActuais.codigo_dispositivo;

        document.getElementById('chaveGerada').textContent =
            credenciaisActuais.chave_api;

        document.getElementById('credenciais').style.display = 'block';

        document.getElementById('nomeDispositivo').value = '';

        mostrarMensagem(
            resultado.mensagem || 'Dispositivo registado com sucesso.',
            'success'
        );

        await actualizarTudo();

    } catch (erro) {
        mostrarMensagem(erro.message, 'danger');
    } finally {
        botao.disabled = false;
        botao.textContent = 'Registar dispositivo';
    }
});

async function renovarChaveApi(id, codigoDispositivo) {

    if (!Number.isInteger(Number(id)) || Number(id) <= 0) {
        mostrarMensagem('ID de dispositivo inválido.', 'danger');
        return;
    }

    const confirmado = confirm(
        'ATENÇÃO!\n\n' +
        'A chave API actual deste dispositivo será substituída.\n\n' +
        'A nova chave será apresentada apenas uma vez.\n' +
        'Terá de configurar a nova chave no POS antes de voltar a autenticar.\n\n' +
        'Deseja continuar?'
    );

    if (!confirmado) {
        return;
    }

    esconderMensagem();

    try {

        const resultado = await chamarAPI({
            operacao: 'renovar_chave',
            id: Number(id)
        });

        const credenciais = resultado.credenciais || {};
        const novaChave = credenciais.chave_api || '';

        if (!/^[a-f0-9]{64}$/i.test(novaChave)) {
            throw new Error(
                'A API não devolveu uma chave válida. Contacte o administrador.'
            );
        }

        credenciaisActuais = {
            codigo_dispositivo: codigoDispositivo || '',
            chave_api: novaChave
        };

        document.getElementById('codigoGerado').textContent =
            credenciaisActuais.codigo_dispositivo;

        document.getElementById('chaveGerada').textContent =
            credenciaisActuais.chave_api;

        document.getElementById('credenciais').style.display = 'block';

        document.getElementById('credenciais').scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });

        mostrarMensagem(
            'Chave API renovada. Guarde a nova credencial antes de fechar esta área. A chave anterior já não é válida.',
            'warning'
        );

    } catch (erro) {

        mostrarMensagem(
            'Erro ao renovar a chave API: ' + erro.message,
            'danger'
        );
    }
}

async function alterarEstado(id, estado) {
    const nomes = {
        activo: 'activar',
        bloqueado: 'bloquear',
        revogado: 'revogar'
    };

    const acao = nomes[estado] || estado;

    if (!confirm('Tem a certeza de que pretende ' + acao + ' este dispositivo?')) {
        return;
    }

    esconderMensagem();

    try {
        const resultado = await chamarAPI({
            operacao: 'alterar_estado',
            id: id,
            estado: estado
        });

        mostrarMensagem(resultado.mensagem || 'Estado actualizado.', 'success');
        await actualizarTudo();

    } catch (erro) {
        mostrarMensagem(erro.message, 'danger');
    }
}

async function copiarTexto(texto) {
    if (!texto) {
        mostrarMensagem('Não existe conteúdo para copiar.', 'warning');
        return;
    }

    try {
        await navigator.clipboard.writeText(texto);
        mostrarMensagem('Copiado para a área de transferência.', 'success');
    } catch (erro) {
        mostrarMensagem(
            'Não foi possível copiar automaticamente. Seleccione e copie o texto.',
            'warning'
        );
    }
}

document.getElementById('copiarCodigo').addEventListener('click', () => {
    copiarTexto(credenciaisActuais?.codigo_dispositivo || '');
});

document.getElementById('copiarChave').addEventListener('click', () => {
    copiarTexto(credenciaisActuais?.chave_api || '');
});

document.getElementById('copiarCredenciais').addEventListener('click', () => {
    if (!credenciaisActuais) return;

    copiarTexto(
        'Codigo do dispositivo: ' + credenciaisActuais.codigo_dispositivo +
        '\nChave API: ' + credenciaisActuais.chave_api
    );
});

document.getElementById('fecharCredenciais').addEventListener('click', () => {
    document.getElementById('credenciais').style.display = 'none';
    document.getElementById('codigoGerado').textContent = '';
    document.getElementById('chaveGerada').textContent = '';
    credenciaisActuais = null;
});

document.getElementById('btnSincronizarCentral').addEventListener('click', sincronizarCentral);
document.getElementById('btnActualizar').addEventListener('click', actualizarTudo);

actualizarTudo();
</script>

</body>
</html>