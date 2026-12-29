
<?php

class ValidacaoLicencaService
{
    private string $caminhoChavePublica;

    public function __construct(?string $caminhoChavePublica = null)
    {
        $this->caminhoChavePublica = $caminhoChavePublica
            ?? __DIR__ . '/../security/chave_publica.pem';
    }

    public function validar(
        array $licencaAssinada,
        string $codigoInstalacao
    ): array {

        try {

            // 1. Verificar estrutura da assinatura.
            if (
                empty($licencaAssinada['dados']) ||
                empty($licencaAssinada['assinatura']) ||
                ($licencaAssinada['algoritmo'] ?? '') !== 'RSA-SHA256'
            ) {
                return $this->erro('Estrutura da licença inválida.');
            }

            if (!file_exists($this->caminhoChavePublica)) {
                return $this->erro('Chave pública não encontrada.');
            }

            // 2. Descodificar dados e assinatura.
            $dadosJson = base64_decode($licencaAssinada['dados'], true);
            $assinatura = base64_decode($licencaAssinada['assinatura'], true);

            if ($dadosJson === false || $assinatura === false) {
                return $this->erro('Dados ou assinatura inválidos.');
            }

            // 3. Carregar chave pública.
            $conteudoChave = file_get_contents($this->caminhoChavePublica);

            if ($conteudoChave === false) {
                return $this->erro('Não foi possível ler a chave pública.');
            }

            $chavePublica = openssl_pkey_get_public($conteudoChave);

            if ($chavePublica === false) {
                return $this->erro('Não foi possível carregar a chave pública.');
            }

            // 4. Verificar assinatura RSA-SHA256.
            $resultado = openssl_verify(
                $dadosJson,
                $assinatura,
                $chavePublica,
                OPENSSL_ALGO_SHA256
            );

            if ($resultado !== 1) {
                return $this->erro('Assinatura digital inválida.');
            }

            // A partir daqui, os dados têm assinatura autêntica.
            // 5. Interpretar dados assinados.
            $dados = json_decode(
                $dadosJson,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($dados)) {
                return $this->erro(
                    'Conteúdo da licença inválido.',
                    true
                );
            }

            // 6. Exigir versão 2.
            if (
                !isset($dados['schema_version']) ||
                $dados['schema_version'] !== 2
            ) {
                return $this->erro(
                    'Versão da licença não suportada.',
                    true
                );
            }

            // 7. Confirmar instalação.
            if (
                empty($dados['codigo_instalacao']) ||
                !hash_equals(
                    $codigoInstalacao,
                    (string) $dados['codigo_instalacao']
                )
            ) {
                return $this->erro(
                    'Licença pertence a outra instalação.',
                    true
                );
            }

            // 8. Confirmar campos obrigatórios.
            $camposObrigatorios = [
                'licenca_id',
                'codigo_licenca',
                'plano',
                'tipo',
                'duracao_dias',
                'inicio',
                'validade',
                'issued_at',
                'estado'
            ];

            foreach ($camposObrigatorios as $campo) {
                if (
                    !isset($dados[$campo]) ||
                    $dados[$campo] === ''
                ) {
                    return $this->erro(
                        'Campo obrigatório ausente: ' . $campo,
                        true
                    );
                }
            }

            if (
                !is_int($dados['licenca_id']) ||
                !is_int($dados['duracao_dias']) ||
                $dados['licenca_id'] <= 0 ||
                $dados['duracao_dias'] <= 0
            ) {
                return $this->erro(
                    'Identificação ou duração da licença inválida.',
                    true
                );
            }

            // 9. Verificar estado assinado.
            $estadosPermitidos = [
                'activa',
		'pendente',
                'suspensa',
                'cancelada',
                'expirada'
            ];

            $estadoAssinado = strtolower(
                trim((string) $dados['estado'])
            );

            if (!in_array($estadoAssinado, $estadosPermitidos, true)) {
                return $this->erro(
                    'Estado assinado da licença desconhecido.',
                    true
                );
            }

            // 10. Validar datas UTC.
            try {
                $inicio = new DateTimeImmutable(
                    $dados['inicio'],
                    new DateTimeZone('UTC')
                );

                $validade = new DateTimeImmutable(
                    $dados['validade'],
                    new DateTimeZone('UTC')
                );

                $emitida = new DateTimeImmutable(
                    $dados['issued_at'],
                    new DateTimeZone('UTC')
                );

            } catch (Throwable $e) {
                return $this->erro(
                    'Datas da licença inválidas.',
                    true
                );
            }

            if ($inicio >= $validade) {
                return $this->erro(
                    'Intervalo de validade da licença inválido.',
                    true
                );
            }

            $agora = new DateTimeImmutable(
                'now',
                new DateTimeZone('UTC')
            );

            if ($emitida > $agora) {
                return $this->erro(
                    'Data de emissão da licença inválida.',
                    true
                );
            }

            // 11. Determinar estado efectivo.
            $estadoEfectivo = $estadoAssinado;

            if ($validade <= $agora) {
                $estadoEfectivo = 'expirada';
            }

            if ($inicio > $agora && $estadoEfectivo === 'activa') {
                return [
                    'assinatura_valida' => true,
                    'valida' => false,
                    'estado_assinado' => $estadoAssinado,
                    'estado' => 'ainda_nao_iniciada',
                    'mensagem' => 'A licença ainda não entrou em vigor.',
                    'dados' => $dados
                ];
            }

            // 12. Só uma licença activa pode ser utilizada.
            if ($estadoEfectivo !== 'activa') {
                return [
                    'assinatura_valida' => true,
                    'valida' => false,
                    'estado_assinado' => $estadoAssinado,
                    'estado' => $estadoEfectivo,
                    'mensagem' => 'Licença não autorizada. Estado: '
                        . $estadoEfectivo,
                    'dados' => $dados
                ];
            }

            // 13. Licença autorizada.
            return [
                'assinatura_valida' => true,
                'valida' => true,
                'estado_assinado' => $estadoAssinado,
                'estado' => 'activa',
                'mensagem' => 'Licença validada com sucesso.',
                'dados' => $dados
            ];

        } catch (Throwable $e) {

            return $this->erro(
                'Erro durante a validação da licença.'
            );
        }
    }

    private function erro(
        string $mensagem,
        bool $assinaturaValida = false
    ): array {

        return [
            'assinatura_valida' => $assinaturaValida,
            'valida' => false,
            'estado_assinado' => null,
            'estado' => 'invalida',
            'mensagem' => $mensagem
        ];
    }
}
