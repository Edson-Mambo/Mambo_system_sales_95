<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/CentralLicencaService.php';
require_once __DIR__ . '/ValidacaoLicencaService.php';

class GestaoLicencaBackofficeService
{
    private PDO $pdo;
    private CentralLicencaService $central;
    private ValidacaoLicencaService $validador;

    private const CAMINHO_CREDENCIAIS =
        'C:/Mambo_Seguranca/central_credentials.php';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null,
        ?ValidacaoLicencaService $validador = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->central = $central ?? new CentralLicencaService();
        $this->validador = $validador ?? new ValidacaoLicencaService();
    }

    /**
     * Lê as credenciais protegidas da instalação.
     */
    private function carregarCredenciais(): array
    {
        if (!is_file(self::CAMINHO_CREDENCIAIS)) {
            throw new RuntimeException(
                'Ficheiro de credenciais da Central não encontrado.'
            );
        }

        $credenciais = require self::CAMINHO_CREDENCIAIS;

        if (
            !is_array($credenciais) ||
            empty($credenciais['codigo_instalacao']) ||
            empty($credenciais['chave_api'])
        ) {
            throw new RuntimeException(
                'Credenciais da Central incompletas.'
            );
        }

        $codigo = trim((string) $credenciais['codigo_instalacao']);
        $chave = trim((string) $credenciais['chave_api']);

        if ($codigo === '' || strlen($chave) < 32 || strlen($chave) > 128) {
            throw new RuntimeException(
                'Credenciais da Central inválidas.'
            );
        }

        return [
            'codigo_instalacao' => $codigo,
            'chave_api' => $chave
        ];
    }

    /**
     * Converte uma data para timestamp UTC.
     */
    private function timestampData(string $data): int
    {
        $data = trim($data);

        if ($data === '') {
            throw new RuntimeException('Data de licença vazia.');
        }

        try {
            return (new DateTimeImmutable(
                $data,
                new DateTimeZone('UTC')
            ))->getTimestamp();
        } catch (Throwable $e) {
            throw new RuntimeException('Data de licença inválida.');
        }
    }

    /**
     * Verifica se os dados recebidos correspondem
     * exactamente aos dados protegidos pela assinatura.
     */
    private function verificarCorrespondencia(
        array $licencaCentral,
        array $dadosAssinados,
        string $codigoInstalacao
    ): bool {

        $camposObrigatorios = [
            'id',
            'codigo_licenca',
            'tipo',
            'inicio',
            'validade',
            'estado',
            'licenca_assinada'
        ];

        foreach ($camposObrigatorios as $campo) {
            if (
                !array_key_exists($campo, $licencaCentral) ||
                $licencaCentral[$campo] === null ||
                $licencaCentral[$campo] === ''
            ) {
                return false;
            }
        }

        if (
            !isset(
                $dadosAssinados['licenca_id'],
                $dadosAssinados['codigo_licenca'],
                $dadosAssinados['codigo_instalacao'],
                $dadosAssinados['tipo'],
                $dadosAssinados['estado'],
                $dadosAssinados['inicio'],
                $dadosAssinados['validade']
            )
        ) {
            return false;
        }

        if ((int) $dadosAssinados['licenca_id'] !== (int) $licencaCentral['id']) {
            return false;
        }

        if (
            (string) $dadosAssinados['codigo_licenca'] !==
            (string) $licencaCentral['codigo_licenca']
        ) {
            return false;
        }

        if (
            (string) $dadosAssinados['codigo_instalacao'] !==
            $codigoInstalacao
        ) {
            return false;
        }

        if (
            (string) $dadosAssinados['tipo'] !==
            (string) $licencaCentral['tipo']
        ) {
            return false;
        }

        if (
            (string) $dadosAssinados['estado'] !== 'activa' ||
            (string) $licencaCentral['estado'] !== 'activa'
        ) {
            return false;
        }

        if (
            $this->timestampData((string) $dadosAssinados['inicio']) !==
            $this->timestampData((string) $licencaCentral['inicio'])
        ) {
            return false;
        }

        if (
            $this->timestampData((string) $dadosAssinados['validade']) !==
            $this->timestampData((string) $licencaCentral['validade'])
        ) {
            return false;
        }

        return true;
    }

    /**
     * Guarda a licença validada.
     *
     * Só é chamado depois de todas as verificações.
     */
    private function guardarLicenca(
        int $instalacaoId,
        string $codigoInstalacao,
        array $licenca
    ): void {

        $dados = $licenca['dados_assinados'];

        $inicio = (new DateTimeImmutable(
            (string) $dados['inicio'],
            new DateTimeZone('UTC')
        ))->setTimezone(new DateTimeZone('UTC'));

        $validade = (new DateTimeImmutable(
            (string) $dados['validade'],
            new DateTimeZone('UTC')
        ))->setTimezone(new DateTimeZone('UTC'));

        $sql = "
            INSERT INTO licencas_backoffice (
                codigo_instalacao,
                instalacao_id,
                licenca_id,
                codigo_licenca,
                licenca_assinada,
                tipo,
                estado_central,
                inicio,
                validade,
                ultima_consulta,
                validada_em
            ) VALUES (
                :codigo_instalacao,
                :instalacao_id,
                :licenca_id,
                :codigo_licenca,
                :licenca_assinada,
                :tipo,
                :estado_central,
                :inicio,
                :validade,
                UTC_TIMESTAMP(),
                UTC_TIMESTAMP()
            )
            ON DUPLICATE KEY UPDATE
                instalacao_id = VALUES(instalacao_id),
                licenca_id = VALUES(licenca_id),
                codigo_licenca = VALUES(codigo_licenca),
                licenca_assinada = VALUES(licenca_assinada),
                tipo = VALUES(tipo),
                estado_central = VALUES(estado_central),
                inicio = VALUES(inicio),
                validade = VALUES(validade),
                ultima_consulta = UTC_TIMESTAMP(),
                validada_em = UTC_TIMESTAMP()
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':codigo_instalacao' => $codigoInstalacao,
            ':instalacao_id' => $instalacaoId,
            ':licenca_id' => (int) $licenca['id'],
            ':codigo_licenca' => (string) $licenca['codigo_licenca'],
            ':licenca_assinada' => is_string($licenca['licenca_assinada'])
                ? $licenca['licenca_assinada']
                : json_encode(
                    $licenca['licenca_assinada'],
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                ),
            ':tipo' => (string) $licenca['tipo'],
            ':estado_central' => (string) $licenca['estado'],
            ':inicio' => $inicio->format('Y-m-d H:i:s'),
            ':validade' => $validade->format('Y-m-d H:i:s')
        ]);
    }

    /**
     * Sincroniza a licença da instalação com a Central.
     */
    public function sincronizar(): array
    {
        $credenciais = $this->carregarCredenciais();

        $codigoInstalacao = $credenciais['codigo_instalacao'];
        $chaveApi = $credenciais['chave_api'];

        // 1. Autenticar a instalação.
        $autenticacao = $this->central->autenticarInstalacao(
            $codigoInstalacao,
            $chaveApi
        );

        $instalacaoId = (int) ($autenticacao['instalacao_id'] ?? 0);
        $empresaId = (int) ($autenticacao['empresa_id'] ?? 0);

        if (
            $instalacaoId <= 0 ||
            $empresaId <= 0 ||
            ($autenticacao['codigo_instalacao'] ?? '') !== $codigoInstalacao ||
            ($autenticacao['estado'] ?? '') !== 'activa'
        ) {
            throw new RuntimeException(
                'A Central não confirmou uma instalação activa e correspondente.'
            );
        }

        // 2. Consultar as licenças.
        $consulta = $this->central->consultarLicencas(
            $codigoInstalacao,
            $chaveApi
        );

        if (
            (int) ($consulta['instalacao_id'] ?? 0) !== $instalacaoId ||
            ($consulta['codigo_instalacao'] ?? '') !== $codigoInstalacao ||
            !isset($consulta['licencas']) ||
            !is_array($consulta['licencas'])
        ) {
            throw new RuntimeException(
                'A resposta da consulta não corresponde à instalação autenticada.'
            );
        }

        // 3. Validar individualmente as licenças activas.
        $candidatas = [];

        foreach ($consulta['licencas'] as $licenca) {
            if (!is_array($licenca)) {
                continue;
            }

            if (($licenca['estado'] ?? '') !== 'activa') {
                continue;
            }

            if (
                !in_array(
                    $licenca['tipo'] ?? '',
                    ['teste', 'mensal', 'anual'],
                    true
                )
            ) {
                continue;
            }

            if (
                empty($licenca['licenca_assinada']) ||
                !isset($licenca['id'])
            ) {
                continue;
            }

            $resultado = $this->validador->validar(
                $licenca['licenca_assinada'],
                $codigoInstalacao
            );

            if (
                ($resultado['valida'] ?? false) !== true ||
                !isset($resultado['dados']) ||
                !is_array($resultado['dados'])
            ) {
                continue;
            }

            try {
                if (!$this->verificarCorrespondencia(
                    $licenca,
                    $resultado['dados'],
                    $codigoInstalacao
                )) {
                    continue;
                }

                $inicioTimestamp = $this->timestampData(
                    (string) $resultado['dados']['inicio']
                );
            } catch (Throwable $e) {
                continue;
            }

            $licenca['dados_assinados'] = $resultado['dados'];
            $licenca['_inicio_timestamp'] = $inicioTimestamp;

            $candidatas[] = $licenca;
        }

        // 4. Seleccionar a licença válida mais recente.
        if (empty($candidatas)) {
            throw new RuntimeException(
                'Não foi encontrada nenhuma licença activa com assinatura válida.'
            );
        }

        usort($candidatas, function (array $a, array $b): int {
            $comparacao = $b['_inicio_timestamp'] <=> $a['_inicio_timestamp'];

            if ($comparacao !== 0) {
                return $comparacao;
            }

            return (int) $b['id'] <=> (int) $a['id'];
        });

        $seleccionada = $candidatas[0];

        // 5. Guardar apenas a licença validada.
        $this->pdo->beginTransaction();

        try {
            $this->guardarLicenca(
                $instalacaoId,
                $codigoInstalacao,
                $seleccionada
            );

            $this->pdo->commit();

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw new RuntimeException(
                'Não foi possível guardar a licença validada.',
                0,
                $e
            );
        }

        // 6. Devolver apenas informação não secreta.
        return [
            'sucesso' => true,
            'mensagem' => 'Licença sincronizada e validada com sucesso.',
            'instalacao_id' => $instalacaoId,
            'empresa_id' => $empresaId,
            'licenca_id' => (int) $seleccionada['id'],
            'codigo_licenca' => (string) $seleccionada['codigo_licenca'],
            'tipo' => (string) $seleccionada['tipo'],
            'estado' => (string) $seleccionada['estado'],
            'inicio' => (string) $seleccionada['inicio'],
            'validade' => (string) $seleccionada['validade']
        ];
    }
}
