<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/BackofficeApiClient.php';

class ConfiguracaoEmpresaService
{
    private PDO $pdo;
    private BackofficeApiClient $api;

    private const CAMPOS_PERMITIDOS = [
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

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::conectarLocal();
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->api = new BackofficeApiClient();
    }

    /**
     * Obtém as configurações comerciais do Back Office.
     *
     * $aplicar = false: valida e simula, sem alterar SQLite.
     * $aplicar = true: grava os campos válidos numa transacção.
     */
    public function sincronizar(bool $aplicar = true): array
    {
        try {
            $resposta = $this->api->obterConfiguracoesEmpresa();

            if (($resposta['sucesso'] ?? false) !== true) {
                return [
                    'sucesso' => false,
                    'aplicado' => false,
                    'campos' => [],
                    'mensagem' => (string)($resposta['mensagem'] ?? 'Não foi possível obter as configurações comerciais.')
                ];
            }

            $dadosRecebidos = $resposta['configuracoes'] ?? null;

            if (!is_array($dadosRecebidos)) {
                throw new RuntimeException('Resposta de configurações inválida.');
            }

            $validos = [];

            foreach (self::CAMPOS_PERMITIDOS as $campo) {
                if (!array_key_exists($campo, $dadosRecebidos)) {
                    continue;
                }

                $valor = $dadosRecebidos[$campo];

                if (!is_scalar($valor)) {
                    continue;
                }

                $valor = trim((string)$valor);

                // Valores vazios não apagam a última configuração local válida.
                if ($valor === '') {
                    continue;
                }

                $validos[$campo] = $valor;
            }

            if (
                !isset($validos['nome_empresa']) ||
                $validos['nome_empresa'] === ''
            ) {
                throw new RuntimeException('O nome da empresa não foi recebido. Configurações locais preservadas.');
            }

            $stmt = $this->pdo->prepare(
                'SELECT valor FROM configuracoes WHERE chave = :chave LIMIT 1'
            );

            $camposAlterados = [];

            foreach ($validos as $campo => $valor) {
                $stmt->execute([':chave' => $campo]);
                $atual = $stmt->fetchColumn();

                if ($atual === false || (string)$atual !== $valor) {
                    $camposAlterados[] = $campo;
                }
            }

            if (!$aplicar) {
                return [
                    'sucesso' => true,
                    'aplicado' => false,
                    'campos' => array_keys($validos),
                    'alteracoes_previstas' => $camposAlterados,
                    'mensagem' => 'Simulação concluída. Nenhuma configuração local foi alterada.'
                ];
            }

            $this->pdo->beginTransaction();

            try {
                $upsert = $this->pdo->prepare("
                    INSERT INTO configuracoes (chave, valor, updated_at)
                    VALUES (:chave, :valor, CURRENT_TIMESTAMP)
                    ON CONFLICT(chave) DO UPDATE SET
                        valor = excluded.valor,
                        updated_at = CURRENT_TIMESTAMP
                    WHERE configuracoes.valor IS NOT excluded.valor
                ");

                foreach ($validos as $campo => $valor) {
                    $upsert->execute([
                        ':chave' => $campo,
                        ':valor' => $valor
                    ]);
                }

                $this->pdo->commit();

            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                throw $e;
            }

            return [
                'sucesso' => true,
                'aplicado' => true,
                'campos' => array_keys($validos),
                'alterados' => $camposAlterados,
                'mensagem' => 'Configurações comerciais actualizadas localmente.'
            ];

        } catch (Throwable $e) {
            error_log('[CONFIG_EMPRESA] Falha na sincronização das configurações comerciais: ' . $e->getMessage());

            return [
                'sucesso' => false,
                'aplicado' => false,
                'campos' => [],
                'mensagem' => 'Não foi possível actualizar as configurações comerciais. Os dados locais foram preservados.'
            ];
        }
    }
}