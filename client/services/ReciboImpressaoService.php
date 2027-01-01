<?php

require_once __DIR__ . '/../pos/impressao/ImpressoraFactory.php';

use Mike42\Escpos\Printer;

class ReciboImpressaoService
{
    public static function imprimir($venda_id, $pdoLocal, $config)
    {
        $printer = null;

        try {
            $config = array_merge([
                'nome_empresa' => 'EMPRESA',
                'endereco' => '',
                'rua_avenida' => '',
                'bairro' => '',
                'cidade' => '',
                'provincia' => '',
                'telefone' => '',
                'email_empresa' => '',
                'nuit_empresa' => ''
            ], $config ?? []);

            $stmt = $pdoLocal->prepare("
                SELECT v.*, u.nome AS operador
                FROM vendas v
                LEFT JOIN usuarios u ON u.id = v.usuario_id
                WHERE v.id = ?
                LIMIT 1
            ");
            $stmt->execute([(int)$venda_id]);
            $venda = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$venda) {
                throw new RuntimeException('Venda não encontrada.');
            }

            $stmt = $pdoLocal->prepare("
                SELECT
                    vi.*,
                    COALESCE(NULLIF(vi.nome_produto, ''), p.nome, 'Produto') AS nome
                FROM venda_itens vi
                LEFT JOIN produtos p ON p.id = vi.produto_id
                WHERE vi.venda_id = ?
                ORDER BY vi.id ASC
            ");
            $stmt->execute([(int)$venda_id]);
            $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $codigoVenda = trim((string)($venda['codigo_venda'] ?? ''));

            if ($codigoVenda === '') {
                $codigoVenda = '#' . (int)$venda['id'] . ' (venda histórica)';
            }

            $cliente = 'Cliente Geral';

            if (!empty($venda['cliente_id'])) {
                $stmtCli = $pdoLocal->prepare("
                    SELECT nome, apelido FROM clientes WHERE id = ? LIMIT 1
                ");
                $stmtCli->execute([(int)$venda['cliente_id']]);
                $cli = $stmtCli->fetch(PDO::FETCH_ASSOC);

                if ($cli) {
                    $cliente = trim(
                        (string)$cli['nome'] . ' ' . (string)($cli['apelido'] ?? '')
                    );
                }
            }

            $fuso = new DateTimeZone('Africa/Maputo');
            $dataHora = trim((string)($venda['created_at'] ?? ''));

            if ($dataHora !== '') {
                $dataObj = new DateTimeImmutable($dataHora, $fuso);
                $dataFormatada = $dataObj->format('d/m/Y');
                $horaFormatada = $dataObj->format('H:i:s');
            } else {
                $dataFormatada = 'Não disponível';
                $horaFormatada = 'Não disponível';
            }

            $total = (float)($venda['total'] ?? 0);
            $valorPago = (float)($venda['valor_recebido'] ?? 0);
            $troco = (float)($venda['troco'] ?? 0);

            $printer = ImpressoraFactory::criar($config);

            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->setEmphasis(true);
            $printer->text($config['nome_empresa'] . "\n");
            $printer->setEmphasis(false);

            foreach (['endereco', 'rua_avenida', 'bairro', 'cidade', 'provincia'] as $campo) {
                if (trim((string)$config[$campo]) !== '') {
                    $printer->text($config[$campo] . "\n");
                }
            }

            if ($config['telefone'] !== '') {
                $printer->text('Tel: ' . $config['telefone'] . "\n");
            }
            if ($config['email_empresa'] !== '') {
                $printer->text($config['email_empresa'] . "\n");
            }
            if ($config['nuit_empresa'] !== '') {
                $printer->text('NUIT: ' . $config['nuit_empresa'] . "\n");
            }

            $printer->text("--------------------------------\n");
            $printer->setJustification(Printer::JUSTIFY_LEFT);

            $printer->setEmphasis(true);
            $printer->text("Venda: {$codigoVenda}\n");
            $printer->setEmphasis(false);
            $printer->text("Data: {$dataFormatada}\n");
            $printer->text("Hora: {$horaFormatada}\n");
            $printer->text("Operador: " . (string)($venda['operador'] ?? 'N/D') . "\n");
            $printer->text("Cliente: {$cliente}\n");
            $printer->text("Pagamento: " . (string)$venda['metodo_pagamento'] . "\n");
            $printer->text("--------------------------------\n");

            foreach ($itens as $item) {
                $quantidade = (float)$item['quantidade'];
                $preco = (float)$item['preco'];
                $subtotalItem = (float)($item['subtotal'] ?? ($quantidade * $preco));
                $nome = (string)$item['nome'];

                if (function_exists('mb_strimwidth')) {
                    $nome = mb_strimwidth($nome, 0, 32, '...', 'UTF-8');
                } else {
                    $nome = substr($nome, 0, 32);
                }

                $printer->text($nome . "\n");
                $printer->text(
                    number_format($quantidade, 3, ',', '.') .
                    ' x MT ' . number_format($preco, 2, ',', '.') .
                    ' = MT ' . number_format($subtotalItem, 2, ',', '.') . "\n"
                );
            }

            $printer->text("--------------------------------\n");
            $printer->setEmphasis(true);
            $printer->text("TOTAL: MT " . number_format($total, 2, ',', '.') . "\n");
            $printer->setEmphasis(false);
            $printer->text("VALOR PAGO: MT " . number_format($valorPago, 2, ',', '.') . "\n");
            $printer->text("TROCO: MT " . number_format($troco, 2, ',', '.') . "\n");
            $printer->text("--------------------------------\n");

            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->text("Obrigado pela preferência!\n");
            $printer->feed(3);
            $printer->cut();
            $printer->close();
            $printer = null;

            return true;

        } catch (Throwable $e) {
            if ($printer !== null) {
                try {
                    $printer->close();
                } catch (Throwable $ignorado) {
                }
            }

            error_log("ERRO RECIBO: " . $e->getMessage());
            return false;
        }
    }
}