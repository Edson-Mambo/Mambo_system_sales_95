<?php

declare(strict_types=1);

class ValidacaoLicencaService
{
    private string $caminhoChavePublica;

    public function __construct(?string $caminhoChavePublica = null)
    {
        $this->caminhoChavePublica = $caminhoChavePublica
            ?? __DIR__ . '/../security/chave_publica.pem';
    }

    public function validar(
        array|string $licencaAssinada,
        string $codigoInstalacao
    ): array {

        if (is_string($licencaAssinada)) {
            try {
                $licencaAssinada = json_decode(
                    $licencaAssinada,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                return [
                    'valida' => false,
                    'motivo' => 'Formato JSON da licença inválido.'
                ];
            }
        }

        if (
            !is_array($licencaAssinada) ||
            empty($licencaAssinada['dados']) ||
            empty($licencaAssinada['assinatura']) ||
            ($licencaAssinada['algoritmo'] ?? '') !== 'RSA-SHA256'
        ) {
            return [
                'valida' => false,
                'motivo' => 'Formato de licença inválido.'
            ];
        }

        $dados = base64_decode($licencaAssinada['dados'], true);
        $assinatura = base64_decode($licencaAssinada['assinatura'], true);

        if ($dados === false || $assinatura === false) {
            return [
                'valida' => false,
                'motivo' => 'Dados ou assinatura inválidos.'
            ];
        }

        if (!is_file($this->caminhoChavePublica)) {
            return [
                'valida' => false,
                'motivo' => 'Chave pública não encontrada.'
            ];
        }

        $conteudoChave = file_get_contents($this->caminhoChavePublica);

        if ($conteudoChave === false) {
            return [
                'valida' => false,
                'motivo' => 'Não foi possível ler a chave pública.'
            ];
        }

        $chavePublica = openssl_pkey_get_public($conteudoChave);

        if ($chavePublica === false) {
            return [
                'valida' => false,
                'motivo' => 'Não foi possível carregar a chave pública.'
            ];
        }

        $resultado = openssl_verify(
            $dados,
            $assinatura,
            $chavePublica,
            OPENSSL_ALGO_SHA256
        );

        if ($resultado !== 1) {
            return [
                'valida' => false,
                'motivo' => 'Assinatura digital não reconhecida.'
            ];
        }

        try {
            $dadosLicenca = json_decode(
                $dados,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            return [
                'valida' => false,
                'motivo' => 'Conteúdo da licença inválido.'
            ];
        }

        if (!is_array($dadosLicenca)) {
            return [
                'valida' => false,
                'motivo' => 'Estrutura da licença inválida.'
            ];
        }

        if (
            $codigoInstalacao === '' ||
            ($dadosLicenca['codigo_instalacao'] ?? '') !== $codigoInstalacao
        ) {
            return [
                'valida' => false,
                'motivo' => 'Licença pertence a outra instalação.'
            ];
        }

        if (
            empty($dadosLicenca['inicio']) ||
            empty($dadosLicenca['validade'])
        ) {
            return [
                'valida' => false,
                'motivo' => 'Datas da licença em falta.'
            ];
        }

        try {
            $utc = new DateTimeZone('UTC');

            $agora = new DateTimeImmutable('now', $utc);
            $inicio = new DateTimeImmutable($dadosLicenca['inicio'], $utc);
            $validade = new DateTimeImmutable($dadosLicenca['validade'], $utc);

        } catch (Exception $e) {
            return [
                'valida' => false,
                'motivo' => 'Datas da licença inválidas.'
            ];
        }

        if ($validade <= $inicio) {
            return [
                'valida' => false,
                'motivo' => 'Período de validade inválido.'
            ];
        }

        if ($agora < $inicio) {
            return [
                'valida' => false,
                'motivo' => 'Licença ainda não começou.'
            ];
        }

        if ($agora >= $validade) {
            return [
                'valida' => false,
                'motivo' => 'Licença expirada.'
            ];
        }

        return [
            'valida' => true,
            'motivo' => 'Licença válida.',
            'dados' => $dadosLicenca
        ];
    }
}