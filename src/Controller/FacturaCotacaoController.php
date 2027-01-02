<?php
declare(strict_types=1);

class FacturaCotacaoController
{
    public function gerar(): void
    {
        require __DIR__ . '/../View/factura_cotacao.view.php';
    }
}