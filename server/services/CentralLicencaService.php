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

    private function prepararPedido(
        string $codigoInstalacao,
        string $chaveApi
    ): array {

        $codigoInstalacao = trim($codigoInstalacao);
        $chaveApi = trim($chaveApi);

        if ($codigoInstalacao === '') {
            throw new InvalidArgumentException(
                'Codigo de instalacao obrigatorio.'
            );
        }

        if (strlen($chaveApi) < 32 || strlen($chaveApi) > 128) {
            throw new InvalidArgumentException('Chave API invalida.');
        }

        return [
            'codigo_instalacao' => $codigoInstalacao,
            'chave_api' => $chaveApi,
            'timestamp' => time(),
            'nonce' => bin2hex(random_bytes(32))
        ];
    }

    private function validarOperacaoUuid(?string $uuid): string
    {
        if ($uuid === null || trim($uuid) === '') {
            return $this->gerarUuid();
        }

        $uuid = trim($uuid);

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            throw new InvalidArgumentException(
                'UUID da operacao invalido.'
            );
        }

        return strtolower($uuid);
    }

    private function gerarUuid(): string
    {
        $bytes = random_bytes(16);

        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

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
                'Resposta da Central sem indicador de sucesso valido.'
            );
        }

        if ($resposta['sucesso'] !== true) {
            $mensagem = $resposta['mensagem']
                ?? 'Pedido recusado pela Central.';

            throw new RuntimeException((string) $mensagem);
        }

        if (
            !isset($resposta['dados']) ||
            !is_array($resposta['dados'])
        ) {
            throw new RuntimeException(
                'A Central devolveu dados invalidos.'
            );
        }

        return $resposta['dados'];
    }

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
                'A resposta da Central nao contem uma lista valida de licencas.'
            );
        }

        return $dados;
    }

    public function sincronizarDispositivos(
        string $codigoInstalacao,
        string $chaveApi,
        array $dispositivos,
        ?string $operacaoUuid = null
    ): array {

        if (!array_is_list($dispositivos) || count($dispositivos) > 100) {
            throw new InvalidArgumentException(
                'Lista de dispositivos invalida.'
            );
        }

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $pedido['operacao_uuid'] =
            $this->validarOperacaoUuid($operacaoUuid);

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
                'A Central nao confirmou a sincronizacao dos dispositivos.'
            );
        }

        return $dados;
    }

    /**
     * Consulta comandos reservados para esta instalacao.
     */
    public function consultarComandosPendentes(
        string $codigoInstalacao,
        string $chaveApi
    ): array {

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $dados = $this->enviarPedido(
            'api/dispositivos/comandos_pendentes.php',
            $pedido
        );

        if (
            !isset($dados['comandos']) ||
            !is_array($dados['comandos']) ||
            !array_is_list($dados['comandos'])
        ) {
            throw new RuntimeException(
                'A Central devolveu uma lista de comandos invalida.'
            );
        }

        if (
            (int) ($dados['total'] ?? -1) !== count($dados['comandos'])
        ) {
            throw new RuntimeException(
                'O total de comandos recebido nao corresponde a lista.'
            );
        }

        return $dados;
    }

    /**
     * Envia a confirmacao de execucao de um comando.
     */
    public function confirmarComando(
        string $codigoInstalacao,
        string $chaveApi,
        string $comandoUuid,
        bool $sucesso,
        ?string $resultado = null,
        ?string $erro = null
    ): array {

        $comandoUuid = trim($comandoUuid);

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $comandoUuid
        )) {
            throw new InvalidArgumentException(
                'UUID do comando invalido.'
            );
        }

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $pedido['comando_uuid'] = $comandoUuid;
        $pedido['sucesso'] = $sucesso;
        $pedido['resultado'] = $resultado;
        $pedido['erro'] = $erro;

        $dados = $this->enviarPedido(
            'api/dispositivos/confirmar_comando.php',
            $pedido
        );

        if (($dados['confirmado'] ?? false) !== true) {
            throw new RuntimeException(
                'A Central nao confirmou o resultado do comando.'
            );
        }

        return $dados;
    }

    /**
     * Envia os metadados desta instalacao para a Central.
     */
    public function sincronizarMetadados(
        string $codigoInstalacao,
        string $chaveApi,
        array $metadados,
        ?string $operacaoUuid = null
    ): array {

        $camposObrigatorios = [
            'nome_computador' => 150,
            'sistema_operativo' => 100,
            'versao_sistema' => 50
        ];

        foreach ($camposObrigatorios as $campo => $limite) {
            if (
                !isset($metadados[$campo]) ||
                !is_string($metadados[$campo]) ||
                trim($metadados[$campo]) === '' ||
                strlen(trim($metadados[$campo])) > $limite
            ) {
                throw new InvalidArgumentException(
                    'Metadado invalido: ' . $campo
                );
            }

            $metadados[$campo] = trim($metadados[$campo]);
        }

        if (isset($metadados['ip_tailscale'])) {
            if (
                $metadados['ip_tailscale'] !== null &&
                !is_string($metadados['ip_tailscale'])
            ) {
                throw new InvalidArgumentException(
                    'IP Tailscale invalido.'
                );
            }

            if (is_string($metadados['ip_tailscale'])) {
                $metadados['ip_tailscale'] =
                    trim($metadados['ip_tailscale']);

                if ($metadados['ip_tailscale'] === '') {
                    $metadados['ip_tailscale'] = null;
                }
            }
        }

        $pedido = $this->prepararPedido(
            $codigoInstalacao,
            $chaveApi
        );

        $pedido['operacao_uuid'] =
            $this->validarOperacaoUuid($operacaoUuid);

        $pedido['metadados'] = $metadados;

        $dados = $this->enviarPedido(
            'api/instalacoes/sincronizar_metadados.php',
            $pedido
        );

        if (($dados['sincronizado'] ?? false) !== true) {
            throw new RuntimeException(
                'A Central nao confirmou a sincronizacao dos metadados.'
            );
        }

        return $dados;
    }
}
