<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class BackofficeApiClient
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = Database::conectarLocal();
    }

    private function configuracao(string $chave): string
    {
        $stmt = $this->pdo->prepare(
            "SELECT valor FROM configuracoes WHERE chave = ? LIMIT 1"
        );
        $stmt->execute([$chave]);

        return trim((string)$stmt->fetchColumn());
    }

    private function credenciais(): array
    {
        $baseUrl = rtrim($this->configuracao('backoffice_url'), '/');
        $uuid = $this->configuracao('dispositivo_uuid');
        $chave = $this->configuracao('dispositivo_chave_api');

        $partes = parse_url($baseUrl);

        if (
            $baseUrl === '' ||
            $partes === false ||
            !in_array($partes['scheme'] ?? '', ['http', 'https'], true) ||
            empty($partes['host']) ||
            isset($partes['user']) ||
            isset($partes['pass']) ||
            isset($partes['query']) ||
            isset($partes['fragment'])
        ) {
            throw new RuntimeException('URL do Back Office inválida.');
        }

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            throw new RuntimeException('UUID do dispositivo inválido.');
        }

        if (!preg_match('/^[a-f0-9]{64}$/i', $chave)) {
            throw new RuntimeException('Chave API inválida.');
        }

        return [
            'base_url' => $baseUrl,
            'uuid' => $uuid,
            'chave_api' => $chave
        ];
    }

    private function post(string $url, array $dados): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Extensão cURL não disponível.');
        }

        $json = json_encode(
            $dados,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            throw new RuntimeException('Não foi possível preparar o JSON.');
        }

        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json'
            ],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $resposta = curl_exec($curl);
        $erro = curl_error($curl);
        $codigo = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

        curl_close($curl);

        if ($resposta === false) {
            throw new RuntimeException(
                'Falha de comunicação com o Back Office: ' . $erro
            );
        }

        $dadosResposta = json_decode($resposta, true);

        if (!is_array($dadosResposta)) {
            throw new RuntimeException(
                'Resposta inválida do Back Office. HTTP ' . $codigo
            );
        }

        return [
            'http' => $codigo,
            'dados' => $dadosResposta
        ];
    }

    public function autenticarDispositivo(): array
    {
        try {
            $c = $this->credenciais();

            $resultado = $this->post(
                $c['base_url'] . '/server/api/pos/conectar.php',
                [
                    'uuid' => $c['uuid'],
                    'chave_api' => $c['chave_api']
                ]
            );

            if (
                $resultado['http'] !== 200 ||
                ($resultado['dados']['sucesso'] ?? false) !== true
            ) {
                return [
                    'sucesso' => false,
                    'http' => $resultado['http'],
                    'mensagem' => $resultado['dados']['mensagem']
                        ?? 'Autenticação recusada.'
                ];
            }

            return [
                'sucesso' => true,
                'http' => 200,
                'mensagem' => 'Dispositivo autenticado.',
                'dados' => $resultado['dados']['dados'] ?? []
            ];

        } catch (Throwable $e) {
            error_log('[BACKOFFICE_API] ' . $e->getMessage());

            return [
                'sucesso' => false,
                'http' => 0,
                'mensagem' => $e->getMessage()
            ];
        }
    }

    public function enviarOperacoes(array $operacoes): array
    {
        try {
            if (count($operacoes) === 0 || count($operacoes) > 100) {
                throw new RuntimeException('Quantidade de operações inválida.');
            }

            $c = $this->credenciais();

            $resultado = $this->post(
                $c['base_url'] . '/server/api/pos/sincronizar.php',
                [
                    'uuid' => $c['uuid'],
                    'chave_api' => $c['chave_api'],
                    'operacoes' => $operacoes
                ]
            );

            if (
                $resultado['http'] !== 200 ||
                ($resultado['dados']['sucesso'] ?? false) !== true
            ) {
                return [
                    'sucesso' => false,
                    'http' => $resultado['http'],
                    'mensagem' => $resultado['dados']['mensagem']
                        ?? 'O Back Office recusou a sincronização.',
                    'resultados' => []
                ];
            }

            return [
                'sucesso' => true,
                'http' => 200,
                'mensagem' => $resultado['dados']['mensagem'] ?? 'Processado.',
                'resultados' => $resultado['dados']['resultados'] ?? []
            ];

        } catch (Throwable $e) {
            error_log('[BACKOFFICE_SYNC] ' . $e->getMessage());

            return [
                'sucesso' => false,
                'http' => 0,
                'mensagem' => $e->getMessage(),
                'resultados' => []
            ];
        }
    }

    /**
     * Obtém as configurações comerciais do Back Office.
     * Não guarda dados localmente e não interfere com a fila de sincronização.
     */
    public function obterConfiguracoesEmpresa(): array
    {
        try {
            $c = $this->credenciais();

            $resultado = $this->post(
                $c['base_url'] . '/server/api/pos/configuracoes.php',
                [
                    'uuid' => $c['uuid'],
                    'chave_api' => $c['chave_api']
                ]
            );

            if (
                $resultado['http'] !== 200 ||
                ($resultado['dados']['sucesso'] ?? false) !== true
            ) {
                return [
                    'sucesso' => false,
                    'http' => $resultado['http'],
                    'mensagem' => $resultado['dados']['mensagem']
                        ?? 'Não foi possível obter as configurações do Back Office.',
                    'configuracoes' => []
                ];
            }

            $dados = $resultado['dados']['dados'] ?? [];
            $configuracoes = $dados['configuracoes'] ?? null;

            if (!is_array($configuracoes) || count($configuracoes) === 0) {
                return [
                    'sucesso' => false,
                    'http' => 502,
                    'mensagem' => 'Resposta sem configurações comerciais válidas.',
                    'configuracoes' => []
                ];
            }

            $permitidas = [
                'nome_empresa',
                'telefone',
                'endereco',
                'email_empresa',
                'mensagem_rodape',
                'nome_impressora',
                'logo',
                'bairro',
                'rua_avenida',
                'provincia',
                'cidade',
                'tipo_impressora',
                'ip_impressora',
                'porta_impressora',
                'nuit_empresa',
                'impressora_backup'
            ];

            $configuracoes = array_intersect_key(
                $configuracoes,
                array_flip($permitidas)
            );

            return [
                'sucesso' => true,
                'http' => 200,
                'mensagem' => 'Configurações comerciais recebidas.',
                'configuracoes' => $configuracoes
            ];

        } catch (Throwable $e) {
            error_log('[BACKOFFICE_CONFIG] ' . $e->getMessage());

            return [
                'sucesso' => false,
                'http' => 0,
                'mensagem' => 'Falha de comunicação ao obter configurações comerciais.',
                'configuracoes' => []
            ];
        }
    }
}
