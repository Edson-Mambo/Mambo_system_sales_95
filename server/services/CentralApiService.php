<?php

declare(strict_types=1);

class CentralApiService
{
    private array $config;
    private string $baseUrl;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? require __DIR__ . '/../config/central.php';

        $ambiente = $this->config['ambiente'] ?? '';
        $urls = $this->config['urls'] ?? [];

        if (
            !is_string($ambiente) ||
            !isset($urls[$ambiente]) ||
            !is_string($urls[$ambiente])
        ) {
            throw new RuntimeException(
                'Configuração da Mambo Licenças Central inválida.'
            );
        }

        $this->baseUrl = rtrim($urls[$ambiente], '/');

        if (!function_exists('curl_init')) {
            throw new RuntimeException('A extensão cURL não está disponível.');
        }
    }

    public function post(string $endpoint, array $dados): array
    {
        $endpoint = trim($endpoint);

        if (
            $endpoint === '' ||
            str_starts_with($endpoint, '/') ||
            str_contains($endpoint, '..') ||
            str_contains($endpoint, '://')
        ) {
            throw new InvalidArgumentException('Endpoint inválido.');
        }

        $url = $this->baseUrl . '/' . $endpoint;

        $json = json_encode(
            $dados,
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException('Não foi possível iniciar a comunicação.');
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => (int) ($this->config['connect_timeout'] ?? 10),
            CURLOPT_TIMEOUT => (int) ($this->config['timeout'] ?? 20),
            CURLOPT_SSL_VERIFYPEER => (bool) ($this->config['verificar_ssl'] ?? true),
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        try {
            $resposta = curl_exec($curl);
            $codigoHttp = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

            if ($resposta === false) {
                throw new RuntimeException(
                    'Falha de comunicação com a Mambo Licenças Central: ' .
                    curl_error($curl)
                );
            }

            if ($codigoHttp < 200 || $codigoHttp >= 300) {
                $dadosErro = json_decode($resposta, true);

                $mensagemCentral = null;

                if (
                    is_array($dadosErro) &&
                    isset($dadosErro['mensagem']) &&
                    is_string($dadosErro['mensagem'])
                ) {
                    $mensagemCentral = trim($dadosErro['mensagem']);
                }

                if ($mensagemCentral === null || $mensagemCentral === '') {
                    $mensagemCentral = 'A Central nao forneceu detalhes adicionais.';
                }

                throw new RuntimeException(
                    'A Central respondeu com HTTP ' .
                    $codigoHttp . ': ' . $mensagemCentral
                );
            }

            try {
                $resultado = json_decode(
                    $resposta,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            } catch (JsonException $e) {
                throw new RuntimeException(
                    'A Central devolveu uma resposta JSON inválida.'
                );
            }

            if (!is_array($resultado)) {
                throw new RuntimeException(
                    'Formato de resposta da Central inválido.'
                );
            }

            return $resultado;

        } finally {
            curl_close($curl);
        }
    }
}