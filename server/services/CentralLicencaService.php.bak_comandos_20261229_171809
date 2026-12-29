<?php

declare(strict_types=1);

require_once __DIR__ . '/CentralApiService.php';

class CentralLicencaService
{
    private CentralApiService $api;

    public function __construct(?CentralApiService $api = null)
    {
        $this->api = $api ?? new CentralApiService();
    }

    /**
     * Prepara os dados de autenticação exigidos pela Central.
     */
    private function prepararPedido(
        string $codigoInstalacao,
        string $chaveApi
    ): array {

        $codigoInstalacao = trim($codigoInstalacao);
        $chaveApi = trim($chaveApi);

        if ($codigoInstalacao === '') {
            throw new InvalidArgumentException(
                'Código de instalação obrigatório.'
            );
        }

        if (strlen($chaveApi) < 32 || strlen($chaveApi) > 128) {
            throw new InvalidArgumentException(
                'Chave API inválida.'
            );
        }

        return [
            'codigo_instalacao' => $codigoInstalacao,
            'chave_api' => $chaveApi,
            'timestamp' => time(),
            'nonce' => bin2hex(random_bytes(32))
        ];
    }

    /**
     * Envia o pedido e interpreta a resposta da Central.
     */
    private function enviarPedido(
        string $endpoint,
        array $dados
    ): array {

        $resposta = $this->api->post($endpoint, $dados);

        if (
            !isset($resposta['sucesso']) ||
            !is_bool($resposta['sucesso'])
        ) {
            throw new RuntimeException(
                'Resposta da Central sem indicador de sucesso válido.'
            );
        }

        if ($resposta['sucesso'] !== true) {
            $mensagem = $resposta['mensagem'] ?? 'Pedido recusado pela Central.';

            throw new RuntimeException((string) $mensagem);
        }

        if (
            !isset($resposta['dados']) ||
            !is_array($resposta['dados'])
        ) {
            throw new RuntimeException(
                'A Central devolveu dados inválidos.'
            );
        }

        return $resposta['dados'];
    }

    /**
     * Autentica a instalação na Mambo Licenças Central.
     */
    public function autenticarInstalacao(
        string $codigoInstalacao,
        string $chaveApi
    ): array {

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        return $this->enviarPedido(
            'api/activacao/autenticar.php',
            $pedido
        );
    }

    /**
     * Consulta as licenças associadas à instalação.
     */
    public function consultarLicencas(
        string $codigoInstalacao,
        string $chaveApi
    ): array {

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $dados = $this->enviarPedido(
            'api/licencas/consultar.php',
            $pedido
        );

        if (
            !isset($dados['licencas']) ||
            !is_array($dados['licencas'])
        ) {
            throw new RuntimeException(
                'A resposta da Central não contém uma lista válida de licenças.'
            );
        }

        return $dados;
    }
    /**
     * Sincroniza os dispositivos POS do Back Office com a Central.
     */
    public function sincronizarDispositivos(
        string $codigoInstalacao,
        string $chaveApi,
        array $dispositivos
    ): array {

        if (!array_is_list($dispositivos) || count($dispositivos) > 100) {
            throw new InvalidArgumentException(
                'Lista de dispositivos inválida.'
            );
        }

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $pedido['dispositivos'] = $dispositivos;

        $dados = $this->enviarPedido(
            'api/dispositivos/sincronizar.php',
            $pedido
        );

        if (
            ($dados['sincronizado'] ?? false) !== true ||
            (int) ($dados['total_recebido'] ?? -1) !== count($dispositivos)
        ) {
            throw new RuntimeException(
                'A Central não confirmou a sincronização dos dispositivos.'
            );
        }

        return $dados;
    }
}