<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/DispositivoService.php';
require_once __DIR__ . '/CentralLicencaService.php';

class ProcessamentoComandosCentralService
{
    private PDO $pdo;
    private CentralLicencaService $central;
    private DispositivoService $dispositivos;

    private const CAMINHO_CREDENCIAIS =
        'C:/Mambo_Seguranca/central_credentials.php';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null,
        ?DispositivoService $dispositivos = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();

        $this->central = $central ?? new CentralLicencaService();

        $this->dispositivos = $dispositivos
            ?? new DispositivoService($this->pdo);
    }

    private function carregarCredenciais(): array
    {
        if (!is_file(self::CAMINHO_CREDENCIAIS)) {
            throw new RuntimeException(
                'Ficheiro de credenciais da Central nao encontrado.'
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

        if (
            $codigo === '' ||
            strlen($chave) < 32 ||
            strlen($chave) > 128
        ) {
            throw new RuntimeException(
                'Credenciais da Central invalidas.'
            );
        }

        return [
            'codigo_instalacao' => $codigo,
            'chave_api' => $chave
        ];
    }

    private function limitarTexto(string $texto, int $limite = 5000): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($texto, 0, $limite, 'UTF-8');
        }

        return substr($texto, 0, $limite);
    }

    private function obterRegistoLocal(string $comandoUuid): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                comando_uuid,
                dispositivo_uuid,
                acao,
                estado,
                resultado,
                erro
            FROM comandos_central_processados
            WHERE comando_uuid = :uuid
            LIMIT 1
        ");

        $stmt->execute([':uuid' => $comandoUuid]);

        $registo = $stmt->fetch(PDO::FETCH_ASSOC);

        return $registo ?: null;
    }

    private function gravarResultadoLocal(
        string $comandoUuid,
        string $dispositivoUuid,
        string $acao,
        bool $sucesso,
        ?string $resultado,
        ?string $erro
    ): void {

        $stmt = $this->pdo->prepare("
            INSERT INTO comandos_central_processados
            (
                comando_uuid,
                dispositivo_uuid,
                acao,
                estado,
                resultado,
                erro,
                processado_em
            )
            VALUES
            (
                :comando_uuid,
                :dispositivo_uuid,
                :acao,
                :estado,
                :resultado,
                :erro,
                UTC_TIMESTAMP()
            )
        ");

        $stmt->execute([
            ':comando_uuid' => $comandoUuid,
            ':dispositivo_uuid' => $dispositivoUuid,
            ':acao' => $acao,
            ':estado' => $sucesso ? 'concluido' : 'falhou',
            ':resultado' => $resultado,
            ':erro' => $erro
        ]);
    }

    private function obterEstadoDispositivo(string $uuid): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, uuid, estado
            FROM dispositivos_pos
            WHERE uuid = :uuid
            LIMIT 1
        ");

        $stmt->execute([':uuid' => $uuid]);

        $dispositivo = $stmt->fetch(PDO::FETCH_ASSOC);

        return $dispositivo ?: null;
    }

    private function executarAcao(
        string $dispositivoUuid,
        string $acao
    ): array {

        $estadosDestino = [
            'bloquear' => 'bloqueado',
            'desbloquear' => 'activo',
            'revogar' => 'revogado'
        ];

        if (!isset($estadosDestino[$acao])) {
            throw new InvalidArgumentException(
                'Acao de comando nao reconhecida.'
            );
        }

        $dispositivo = $this->obterEstadoDispositivo(
            $dispositivoUuid
        );

        if (!$dispositivo) {
            throw new RuntimeException(
                'Dispositivo nao encontrado neste Back Office.'
            );
        }

        $estadoDestino = $estadosDestino[$acao];
        $estadoActual = (string) $dispositivo['estado'];

        // O comando ja foi aplicado anteriormente.
        if ($estadoActual === $estadoDestino) {
            return [
                'sucesso' => true,
                'resultado' => 'O dispositivo ja se encontrava no estado pretendido: ' .
                    $estadoDestino . '.'
            ];
        }

        $alterado = $this->dispositivos->alterarEstado(
            (int) $dispositivo['id'],
            $estadoDestino
        );

        if (!$alterado) {
            // Verificacao adicional para tratar operacoes repetidas.
            $actualizado = $this->obterEstadoDispositivo(
                $dispositivoUuid
            );

            if (
                $actualizado &&
                (string) $actualizado['estado'] === $estadoDestino
            ) {
                return [
                    'sucesso' => true,
                    'resultado' => 'Estado confirmado: ' .
                        $estadoDestino . '.'
                ];
            }

            throw new RuntimeException(
                'Nao foi possivel alterar o estado do dispositivo.'
            );
        }

        return [
            'sucesso' => true,
            'resultado' => 'Acao ' . $acao .
                ' executada. Estado local: ' . $estadoDestino . '.'
        ];
    }

    /**
     * Impede reutilizacao de um UUID com dados de comando diferentes.
     */
    private function validarCorrespondenciaRegisto(
        array $existente,
        string $comandoUuid,
        string $dispositivoUuid,
        string $acao
    ): void {

        $uuidLocal = strtolower(trim((string) ($existente['comando_uuid'] ?? '')));
        $uuidRecebido = strtolower(trim($comandoUuid));

        $dispositivoLocal = strtolower(trim((string) ($existente['dispositivo_uuid'] ?? '')));
        $dispositivoRecebido = strtolower(trim($dispositivoUuid));

        $acaoLocal = trim((string) ($existente['acao'] ?? ''));

        if (
            $uuidLocal !== $uuidRecebido ||
            $dispositivoLocal !== $dispositivoRecebido ||
            $acaoLocal !== $acao
        ) {
            throw new RuntimeException(
                'Conflito de idempotencia: o UUID do comando ja esta associado a outro dispositivo ou acao.'
            );
        }
    }
    private function confirmarRegisto(
        array $credenciais,
        array $registo
    ): array {

        $sucesso = ($registo['estado'] ?? '') === 'concluido';

        return $this->central->confirmarComando(
            $credenciais['codigo_instalacao'],
            $credenciais['chave_api'],
            (string) $registo['comando_uuid'],
            $sucesso,
            $registo['resultado'] !== null
                ? (string) $registo['resultado']
                : null,
            $registo['erro'] !== null
                ? (string) $registo['erro']
                : null
        );
    }

    private function processarComando(
        array $credenciais,
        array $comando
    ): array {

        $uuid = trim((string) ($comando['uuid'] ?? ''));
        $dispositivoUuid = trim(
            (string) ($comando['dispositivo_uuid'] ?? '')
        );
        $acao = trim((string) ($comando['acao'] ?? ''));

        $padraoUuid =
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

        if (
            !preg_match($padraoUuid, $uuid) ||
            !preg_match($padraoUuid, $dispositivoUuid)
        ) {
            throw new InvalidArgumentException(
                'UUID do comando ou dispositivo invalido.'
            );
        }

        if (!in_array(
            $acao,
            ['bloquear', 'desbloquear', 'revogar'],
            true
        )) {
            throw new InvalidArgumentException(
                'Acao de comando invalida.'
            );
        }

        // Nunca executar novamente um comando ja registado.
        $existente = $this->obterRegistoLocal($uuid);

        if ($existente) {
            $this->validarCorrespondenciaRegisto(
                $existente,
                $uuid,
                $dispositivoUuid,
                $acao
            );

            $confirmacao = $this->confirmarRegisto(
                $credenciais,
                $existente
            );

            return [
                'comando_uuid' => $uuid,
                'estado' => $existente['estado'],
                'repetido_local' => true,
                'confirmacao' => $confirmacao
            ];
        }

        $sucesso = false;
        $resultado = null;
        $erro = null;

        try {
            $execucao = $this->executarAcao(
                $dispositivoUuid,
                $acao
            );

            $sucesso = true;
            $resultado = $this->limitarTexto(
                (string) $execucao['resultado']
            );

        } catch (Throwable $e) {
            $sucesso = false;
            $erro = $this->limitarTexto($e->getMessage());
        }

        try {
            $this->gravarResultadoLocal(
                $uuid,
                $dispositivoUuid,
                $acao,
                $sucesso,
                $resultado,
                $erro
            );
        } catch (PDOException $e) {
            // Se outro processamento ja gravou o comando,
            // recuperar o resultado existente sem executar novamente.
            $existente = $this->obterRegistoLocal($uuid);

            if (!$existente) {
                throw $e;
            }

            $this->validarCorrespondenciaRegisto(
                $existente,
                $uuid,
                $dispositivoUuid,
                $acao
            );

            $confirmacao = $this->confirmarRegisto(
                $credenciais,
                $existente
            );

            return [
                'comando_uuid' => $uuid,
                'estado' => $existente['estado'],
                'repetido_local' => true,
                'confirmacao' => $confirmacao
            ];
        }

        $registo = $this->obterRegistoLocal($uuid);

        if (!$registo) {
            throw new RuntimeException(
                'Nao foi possivel recuperar o registo local do comando.'
            );
        }

        // A confirmacao so acontece depois de o resultado estar gravado.
        $confirmacao = $this->confirmarRegisto(
            $credenciais,
            $registo
        );

        return [
            'comando_uuid' => $uuid,
            'estado' => $registo['estado'],
            'repetido_local' => false,
            'confirmacao' => $confirmacao
        ];
    }

    /**
     * Consulta e executa os comandos enviados pela Central.
     */
    public function processar(): array
    {
        $nomeBloqueio = 'mambo_bo_comandos_central';

        $stmtLock = $this->pdo->query(
            "SELECT GET_LOCK('$nomeBloqueio', 0)"
        );

        $bloqueado = (int) $stmtLock->fetchColumn();

        if ($bloqueado !== 1) {
            return [
                'sucesso' => false,
                'ocupado' => true,
                'mensagem' => 'Ja existe outro processamento de comandos em curso.',
                'total_recebido' => 0,
                'processados' => 0,
                'sucessos' => 0,
                'falhas' => 0,
                'erros' => []
            ];
        }

        try {
            $credenciais = $this->carregarCredenciais();

            $resposta = $this->central->consultarComandosPendentes(
                $credenciais['codigo_instalacao'],
                $credenciais['chave_api']
            );

            $comandos = $resposta['comandos'];

            $processados = 0;
            $sucessos = 0;
            $falhas = 0;
            $erros = [];

            foreach ($comandos as $comando) {
                if (!is_array($comando)) {
                    $falhas++;
                    $erros[] = 'Comando recebido com formato invalido.';
                    continue;
                }

                try {
                    $resultado = $this->processarComando(
                        $credenciais,
                        $comando
                    );

                    $processados++;

                    if (($resultado['estado'] ?? '') === 'concluido') {
                        $sucessos++;
                    } else {
                        $falhas++;
                    }

                } catch (Throwable $e) {
                    $falhas++;

                    $erros[] = [
                        'comando_uuid' => $comando['uuid'] ?? null,
                        'erro' => $this->limitarTexto(
                            $e->getMessage(),
                            1000
                        )
                    ];

                    error_log(
                        'Processamento de comando Central: ' .
                        $e->getMessage()
                    );
                }
            }

            return [
                'sucesso' => $falhas === 0,
                'ocupado' => false,
                'total_recebido' => count($comandos),
                'processados' => $processados,
                'sucessos' => $sucessos,
                'falhas' => $falhas,
                'erros' => $erros
            ];

        } finally {
            try {
                $this->pdo->query(
                    "SELECT RELEASE_LOCK('$nomeBloqueio')"
                );
            } catch (Throwable $e) {
                error_log(
                    'Erro ao libertar bloqueio de comandos Central: ' .
                    $e->getMessage()
                );
            }
        }
    }
}