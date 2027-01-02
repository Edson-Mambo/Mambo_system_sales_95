<?php
declare(strict_types=1);

class CotacaoController
{
    public function gerar(): void
    {
        require __DIR__ . '/../View/cotacao_local.view.php';
    }
}