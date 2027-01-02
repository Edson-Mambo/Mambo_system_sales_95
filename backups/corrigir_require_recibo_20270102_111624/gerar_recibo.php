<?php

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/database.php';

use Dompdf\Dompdf;

function reciboEscapar($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$pdo = Database::conectarLocal();

$venda_id = filter_input(INPUT_GET, 'venda_id', FILTER_VALIDATE_INT);

if (!$venda_id || $venda_id <= 0) {
    http_response_code(400);
    exit('Venda inválida.');
}

$config = [];
$stmtConfig = $pdo->query("SELECT chave, valor FROM configuracoes");
foreach ($stmtConfig->fetchAll(PDO::FETCH_ASSOC) as $linhaConfig) {
    $config[$linhaConfig['chave']] = $linhaConfig['valor'];
}

$stmt = $pdo->prepare("
    SELECT
        v.*,
        c.nome AS cliente_nome,
        c.contacto AS cliente_telefone,
        c.email AS cliente_email,
        c.endereco AS cliente_morada,
        c.nif AS cliente_nuit,
        u.nome AS operador_nome
    FROM vendas v
    LEFT JOIN clientes c ON c.id = v.cliente_id
    LEFT JOIN usuarios u ON u.id = v.usuario_id
    WHERE v.id = ?
    LIMIT 1
");
$stmt->execute([$venda_id]);
$venda = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$venda) {
    http_response_code(404);
    exit('Venda não encontrada.');
}

$stmt = $pdo->prepare("
    SELECT
        vi.*,
        COALESCE(NULLIF(vi.nome_produto, ''), p.nome, 'Produto') AS nome
    FROM venda_itens vi
    LEFT JOIN produtos p ON p.id = vi.produto_id
    WHERE vi.venda_id = ?
      AND vi.deleted_at IS NULL
    ORDER BY vi.id ASC
");
$stmt->execute([$venda_id]);
$itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

$clienteNome = trim((string)($venda['cliente_nome'] ?? ''));

if ($clienteNome === '') {
    $clienteNome = 'Cliente Geral';
}
$codigoVenda = trim((string)($venda['codigo_venda'] ?? ''));

if ($codigoVenda === '') {
    $codigoVenda = '#' . (int)$venda['id'] . ' (venda histórica)';
}

$total = (float)($venda['total'] ?? 0);
$valorPago = (float)($venda['valor_pago'] ?? 0);
$troco = (float)($venda['troco'] ?? 0);

$dataVenda = 'Não disponível';
$horaVenda = 'Não disponível';
$dataOrigem = trim((string)($venda['data_hora'] ?? ''));

if ($dataOrigem === '') {
    $dataOrigem = trim((string)($venda['data_venda'] ?? ''));
}

if ($dataOrigem !== '') {
    try {
        $dataObj = new DateTimeImmutable(
            $dataOrigem,
            new DateTimeZone('Africa/Maputo')
        );
        $dataVenda = $dataObj->format('d/m/Y');
        $horaVenda = $dataObj->format('H:i:s');
    } catch (Throwable $e) {
        // Mantém a indicação de data indisponível se o valor estiver inválido.
    }
}

$logo = '';

if (!empty($config['logo'])) {
    $logoPath = __DIR__ . '/../public/uploads/' . basename((string)$config['logo']);

    if (is_file($logoPath)) {
        $extensao = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
        $mime = $extensao === 'png' ? 'image/png' : 'image/jpeg';
        $logo = '<img src="data:' . $mime . ';base64,' .
            base64_encode(file_get_contents($logoPath)) . '" class="logo">';
    }
}

$nomeEmpresa = reciboEscapar($config['nome_empresa'] ?? '');
$endereco = reciboEscapar($config['endereco'] ?? '');
$rua = reciboEscapar($config['rua_avenida'] ?? '');
$bairro = reciboEscapar($config['bairro'] ?? '');
$cidade = reciboEscapar($config['cidade'] ?? '');
$provincia = reciboEscapar($config['provincia'] ?? '');
$telefone = reciboEscapar($config['telefone'] ?? '');
$emailEmpresa = reciboEscapar($config['email_empresa'] ?? '');
$nuitEmpresa = reciboEscapar($config['nuit_empresa'] ?? '');
$rodape = reciboEscapar($config['mensagem_rodape'] ?? '');

$html = "
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #333; }
    .container { padding: 20px; }
    .header { text-align: center; border-bottom: 2px solid #222; padding-bottom: 10px; }
    .logo { max-height: 70px; margin-bottom: 8px; }
    .empresa { font-size: 18px; font-weight: bold; }
    .sub { font-size: 10px; color: #666; }
    .card { border: 1px solid #ddd; padding: 10px; margin-top: 10px; }
    .flex { width: 100%; }
    .flex td { border: 0; padding: 3px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th { background: #222; color: #fff; padding: 8px; }
    td { padding: 7px; border-bottom: 1px solid #eee; }
    .right { text-align: right; }
    .total { text-align: right; font-size: 13px; font-weight: bold; margin-top: 12px; line-height: 1.8; }
    .footer { text-align: center; font-size: 10px; margin-top: 20px; }
</style>

<div class='container'>
    <div class='header'>
        {$logo}
        <div class='empresa'>{$nomeEmpresa}</div>
        <div class='sub'>{$endereco}</div>
        <div class='sub'>{$rua}, {$bairro}, {$cidade}, {$provincia}</div>
        <div class='sub'>Tel: {$telefone} | {$emailEmpresa}</div>
        <div class='sub'>NUIT: {$nuitEmpresa}</div>
    </div>

    <div class='card'>
        <table class='flex'>
            <tr>
                <td><strong>Código:</strong> " . reciboEscapar($codigoVenda) . "</td>
                <td class='right'><strong>Data:</strong> " . reciboEscapar($dataVenda) . "</td>
            </tr>
            <tr>
                <td><strong>Hora:</strong> " . reciboEscapar($horaVenda) . "</td>
                <td class='right'><strong>Operador:</strong> " . reciboEscapar($venda['operador_nome'] ?? 'N/D') . "</td>
            </tr>
            <tr>
                <td><strong>Pagamento:</strong> " . reciboEscapar($venda['metodo_pagamento'] ?? '') . "</td>
                <td class='right'><strong>Venda:</strong> #" . (int)$venda_id . "</td>
            </tr>
        </table>
    </div>

    <div class='card'>
        <strong>Cliente:</strong> " . reciboEscapar($clienteNome) . "<br>
        Tel: " . reciboEscapar($venda['cliente_telefone'] ?? '') . "<br>
        Email: " . reciboEscapar($venda['cliente_email'] ?? '') . "<br>
        Morada: " . reciboEscapar($venda['cliente_morada'] ?? '') . "<br>
        NUIT: " . reciboEscapar($venda['cliente_nuit'] ?? '') . "
    </div>

    <table>
        <tr>
            <th>Produto</th>
            <th class='right'>Qtd</th>
            <th class='right'>Preço</th>
            <th class='right'>Subtotal</th>
        </tr>
";

foreach ($itens as $item) {
    $quantidade = (float)$item['quantidade'];
    $preco = (float)$item["preco"];
    $subtotalItem = (float)($item['subtotal'] ?? ($quantidade * $preco));

    $html .= "
        <tr>
            <td>" . reciboEscapar($item['nome']) . "</td>
            <td class='right'>" . number_format($quantidade, 0, ',', '.') . "</td>
            <td class='right'>" . number_format($preco, 2, ',', '.') . "</td>
            <td class='right'>" . number_format($subtotalItem, 2, ',', '.') . "</td>
        </tr>
    ";
}

$html .= "
    </table>

    <div class='total'>
        TOTAL: MT " . number_format($total, 2, ',', '.') . "<br>
        VALOR PAGO: MT " . number_format($valorPago, 2, ',', '.') . "<br>
        TROCO: MT " . number_format($troco, 2, ',', '.') . "
    </div>

    <div class='footer'>{$rodape}</div>
</div>
";

$dompdf = new Dompdf();
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('recibo_' . $venda_id . '.pdf', [
    'Attachment' => true
]);