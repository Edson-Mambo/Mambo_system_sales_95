
<?php

require_once __DIR__ . '/ValidacaoLicencaService.php';

class LicencaService
{
    private PDO $pdo;
    private array $config;
    private ValidacaoLicencaService $validador;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?: new PDO(
            'sqlite:' . __DIR__ . '/../localdb/mambo_local.db',
            null,
            null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $this->pdo->exec('PRAGMA foreign_keys = ON');

        $this->config = require __DIR__ . '/../config/licenca.php';

        $this->validador = new ValidacaoLicencaService(
            $this->config['chave_publica']
        );
    }

    public function sincronizar(): array
    {
        try {
            // 1. Verificar configuração.
            $campos = [
                'api_url',
                'codigo_instalacao',
                'chave_api'
            ];

            foreach ($campos as $campo) {
                if (empty($this->config[$campo])) {
                    return $this->erro(
                        "Configuração ausente: $campo"
                    );
                }
            }

            // 2. Preparar autenticação.
            $timestamp = time();
            $nonce = bin2hex(random_bytes(32));

            $payload = [
                'codigo_instalacao' => $this->config['codigo_instalacao'],
                'chave_api' => $this->config['chave_api'],
                'timestamp' => $timestamp,
                'nonce' => $nonce
            ];

            // 3. Consultar Central.
            $ch = curl_init($this->config['api_url']);

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode(
                    $payload,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES |
                    JSON_THROW_ON_ERROR
                ),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json'
                ],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => (int) (
                    $this->config['timeout'] ?? 15
                )
            ]);

            $resposta = curl_exec($ch);
            $erroCurl = curl_error($ch);
            $http = (int) curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );

            curl_close($ch);

            if ($resposta === false) {
                return $this->erro(
                    'Falha de comunicação: ' . $erroCurl
                );
            }

            if ($http !== 200) {
                return $this->erro(
                    'Central respondeu com HTTP ' . $http
                );
            }

            // 4. Interpretar resposta.
            $json = json_decode(
                $resposta,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (
                !is_array($json) ||
                empty($json['sucesso']) ||
                !isset($json['dados']['licencas']) ||
                !is_array($json['dados']['licencas'])
            ) {
                return $this->erro(
                    'Resposta da Central inválida.'
                );
            }

            if (
                ($json['dados']['codigo_instalacao'] ?? '') !==
                $this->config['codigo_instalacao']
            ) {
                return $this->erro(
                    'Código de instalação não corresponde.'
                );
            }

            $licencasConhecidas = [];
            $licencasActivas = [];
            $errosValidacao = [];

            // 5. Validar todas as licenças recebidas.
            foreach ($json['dados']['licencas'] as $licenca) {

                if (
                    empty($licenca['licenca_assinada']) ||
                    !is_string($licenca['licenca_assinada'])
                ) {
                    continue;
                }

                $assinada = $licenca['licenca_assinada'];

                $estrutura = json_decode($assinada, true);

                if (!is_array($estrutura)) {
                    $errosValidacao[] =
                        'Estrutura assinada inválida.';
                    continue;
                }

                $resultado = $this->validador->validar(
                    $estrutura,
                    $this->config['codigo_instalacao']
                );

                /*
                 * Só guardar licenças cuja assinatura foi
                 * confirmada e cujos dados foram interpretados.
                 */
                if (
                    empty($resultado['assinatura_valida']) ||
                    empty($resultado['dados']) ||
                    !is_array($resultado['dados'])
                ) {
                    $errosValidacao[] =
                        $resultado['mensagem'] ?? 'Licença inválida.';
                    continue;
                }

                $dados = $resultado['dados'];

                $item = [
                    'dados' => $dados,
                    'assinada' => $assinada,
                    'estado' => $resultado['estado']
                ];

                $licencasConhecidas[] = $item;

                if (!empty($resultado['valida'])) {
                    $licencasActivas[] = $item;
                }
            }

            /*
             * 6. Se a Central confirmou que não existem
             * licenças para esta instalação, actualizar o estado.
             */
            if (empty($json['dados']['licencas'])) {

    $this->pdo->beginTransaction();

    try {
        $this->gravarConfiguracao(
            'licenca_estado_local',
            'sem_licenca'
        );

        $this->gravarConfiguracao(
            'licenca_ultima_sincronizacao',
            gmdate('Y-m-d H:i:s')
        );

        $this->pdo->commit();

    } catch (Throwable $e) {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        throw $e;
    }

    return [
        'sucesso' => true,
        'mensagem' => 'A Central confirmou que não existem licenças.',
        'estado' => 'sem_licenca',
        'total_validas' => 0
    ];
}

            /*
             * Se chegaram registos, mas nenhum tem assinatura
             * autenticada e dados reconhecidos, preservar
             * integralmente o estado local anterior.
             */
            if (empty($licencasConhecidas)) {
                return $this->erro(
                    empty($errosValidacao)
                        ? 'Nenhuma licença autenticada foi recebida.'
                        : implode(
                            ' | ',
                            array_unique($errosValidacao)
                        )
                );
            }

            /*
             * 7. Seleccionar licença activa deterministicamente.
             *
             * Prioridade:
             * issued_at mais recente;
             * depois início mais recente;
             * depois maior ID.
             */
            if (!empty($licencasActivas)) {

                usort(
                    $licencasActivas,
                    function ($a, $b) {
                        $comparacao = strcmp(
                            $b['dados']['issued_at'],
                            $a['dados']['issued_at']
                        );

                        if ($comparacao !== 0) {
                            return $comparacao;
                        }

                        $comparacao = strcmp(
                            $b['dados']['inicio'],
                            $a['dados']['inicio']
                        );

                        if ($comparacao !== 0) {
                            return $comparacao;
                        }

                        return
                            $b['dados']['licenca_id']
                            <=>
                            $a['dados']['licenca_id'];
                    }
                );

                $seleccionada = $licencasActivas[0];
                $estadoLocal = 'valida';

            } else {

                /*
                 * Nenhuma licença utilizável.
                 * Seleccionar o registo assinado mais recente
                 * para identificar o estado confirmado.
                 */
                usort(
                    $licencasConhecidas,
                    function ($a, $b) {
                        $comparacao = strcmp(
                            $b['dados']['issued_at'],
                            $a['dados']['issued_at']
                        );

                        if ($comparacao !== 0) {
                            return $comparacao;
                        }

                        return
                            $b['dados']['licenca_id']
                            <=>
                            $a['dados']['licenca_id'];
                    }
                );

                $seleccionada = $licencasConhecidas[0];

                $estadoLocal = $seleccionada['estado'];

                if ($estadoLocal === 'ainda_nao_iniciada') {
                    $estadoLocal = 'pendente';
                }
            }

            // 8. Guardar histórico e estado actual.
            $this->pdo->beginTransaction();

            try {

                foreach ($licencasConhecidas as $item) {

                    $codigo = $item['dados']['codigo_licenca'];

                    $this->gravarConfiguracao(
                        'licenca_assinada_' . $codigo,
                        $item['assinada']
                    );
                }

                $this->gravarConfiguracao(
                    'licenca_assinada_actual',
                    $seleccionada['assinada']
                );

                $this->gravarConfiguracao(
                    'licenca_estado_local',
                    $estadoLocal
                );

                $this->gravarConfiguracao(
                    'licenca_ultima_sincronizacao',
                    gmdate('Y-m-d H:i:s')
                );

                $this->pdo->commit();

            } catch (Throwable $e) {

                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                throw $e;
            }

            return [
                'sucesso' => true,
                'mensagem' => $estadoLocal === 'valida'
                    ? 'Licenças sincronizadas e validadas.'
                    : 'Sincronização concluída. Licença não autorizada.',
                'estado' => $estadoLocal,
                'total_validas' => count($licencasActivas),
                'total_assinadas' => count($licencasConhecidas)
            ];

        } catch (Throwable $e) {

            return $this->erro(
                'Erro no licenciamento: ' . $e->getMessage()
            );
        }
    }

    private function gravarConfiguracao(
        string $chave,
        string $valor
    ): void {

        $stmt = $this->pdo->prepare("
            INSERT OR REPLACE INTO configuracoes
            (chave, valor, updated_at)
            VALUES (?, ?, datetime('now'))
        ");

        $stmt->execute([$chave, $valor]);
    }

    private function erro(string $mensagem): array
    {
        return [
            'sucesso' => false,
            'mensagem' => $mensagem
        ];
    }
}
