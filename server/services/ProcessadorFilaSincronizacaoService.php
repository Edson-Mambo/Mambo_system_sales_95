<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/CentralLicencaService.php';
require_once __DIR__ . '/FilaSincronizacaoService.php';

class ProcessadorFilaSincronizacaoService
{
    private PDO $pdo;
    private CentralLicencaService $central;
    private FilaSincronizacaoService $fila;

    private const CAMINHO_CREDENCIAIS =
        'C:/Mambo_Seguranca/central_credentials.php';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->central = $central ?? new CentralLicencaService();
        $this->fila = new FilaSincronizacaoService($this->pdo);
    }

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
            throw new RuntimeException('Credenciais da Central inválidas.');
        }

        return [
            'codigo_instalacao' => $codigo,
            'chave_api' => $chave
        ];
    }

    public function processar(int $limite = 10): array
    {
        $limite = max(1, min(50, $limite));

        $resultado = [
            'sucesso' => true,
            'total_reservado' => 0,
            'concluidos' => 0,
            'reagendados' => 0,
            'falhas' => 0,
            'ocupado' => false,
            'detalhes' => []
        ];

        try {
            // O método devolverá uma estrutura com sucesso,
            // ocupado, total e operacoes.
            $reserva = $this->fila->reservarLote($limite);

            if (!is_array($reserva)) {
                throw new RuntimeException(
                    'Resultado da reserva da fila inválido.'
                );
            }

            if (empty($reserva['sucesso'])) {
                if (!empty($reserva['ocupado'])) {
                    $resultado['ocupado'] = true;
                    return $resultado;
                }

                throw new RuntimeException(
                    'Não foi possível reservar operações da fila.'
                );
            }

            // CORRECÇÃO: percorrer apenas as operações reservadas.
            $operacoes = $reserva['operacoes'] ?? [];

            if (!is_array($operacoes)) {
                throw new RuntimeException(
                    'Lista de operações reservadas inválida.'
                );
            }

            $resultado['total_reservado'] = count($operacoes);

            foreach ($operacoes as $operacao) {
                $uuid = trim((string) ($operacao['uuid'] ?? ''));
                $tipo = trim((string) ($operacao['tipo'] ?? ''));

                try {
                    if ($uuid === '') {
                        throw new RuntimeException(
                            'Operação sem UUID válido.'
                        );
                    }

                    if ($tipo === '') {
                        throw new RuntimeException(
                            'Operação sem tipo definido.'
                        );
                    }

                    $payload = $operacao['payload'] ?? null;

                    if (is_string($payload)) {
                        $payload = json_decode(
                            $payload,
                            true,
                            512,
                            JSON_THROW_ON_ERROR
                        );
                    }

                    if (!is_array($payload)) {
                        throw new RuntimeException(
                            'Payload da operação inválido.'
                        );
                    }

                    $this->executarOperacao($tipo, $payload);

                    if (!$this->fila->concluir($uuid)) {
                        throw new RuntimeException(
                            'Não foi possível confirmar a conclusão na fila.'
                        );
                    }

                    $resultado['concluidos']++;

                    $resultado['detalhes'][] = [
                        'uuid' => $uuid,
                        'tipo' => $tipo,
                        'estado' => 'completed',
                        'mensagem' => 'Operação concluída.'
                    ];

                } catch (Throwable $e) {
                    if ($uuid === '') {
                        $resultado['falhas']++;

                        $resultado['detalhes'][] = [
                            'tipo' => $tipo,
                            'estado' => 'erro',
                            'mensagem' => $e->getMessage()
                        ];

                        continue;
                    }

                    try {
                        $reagendamento = $this->fila->reagendarFalha(
                            $uuid,
                            $e->getMessage()
                        );

                        $estado = (string) (
                            $reagendamento['estado'] ?? 'pending'
                        );

                        if ($estado === 'failed') {
                            $resultado['falhas']++;
                        } else {
                            $resultado['reagendados']++;
                        }

                        $resultado['detalhes'][] = [
                            'uuid' => $uuid,
                            'tipo' => $tipo,
                            'estado' => $estado,
                            'mensagem' => $e->getMessage()
                        ];

                    } catch (Throwable $erroFila) {
                        $resultado['falhas']++;

                        $resultado['detalhes'][] = [
                            'uuid' => $uuid,
                            'tipo' => $tipo,
                            'estado' => 'erro_fila',
                            'mensagem' => $erroFila->getMessage()
                        ];
                    }
                }
            }

        } catch (Throwable $e) {
            $resultado['sucesso'] = false;
            $resultado['erro'] = $e->getMessage();
        }

        return $resultado;
    }

    private function executarOperacao(
        string $tipo,
        array $payload
    ): void {
        switch ($tipo) {
            case 'dispositivos_snapshot':
                $this->sincronizarDispositivos($payload);
                break;

            default:
                throw new RuntimeException(
                    'Tipo de sincronização ainda não implementado: ' . $tipo
                );
        }
    }

    private function sincronizarDispositivos(array $payload): void
    {
        $dispositivos = $payload['dispositivos'] ?? null;

        if (!is_array($dispositivos)) {
            throw new RuntimeException(
                'Lista de dispositivos inexistente ou inválida.'
            );
        }

        if (count($dispositivos) > 100) {
            throw new RuntimeException(
                'A operação excede o limite de 100 dispositivos.'
            );
        }

        foreach ($dispositivos as $dispositivo) {
            if (
                !is_array($dispositivo) ||
                empty($dispositivo['uuid']) ||
                empty($dispositivo['nome_dispositivo']) ||
                empty($dispositivo['codigo_dispositivo']) ||
                empty($dispositivo['estado'])
            ) {
                throw new RuntimeException(
                    'A operação contém dados incompletos de um dispositivo.'
                );
            }
        }

        $credenciais = $this->carregarCredenciais();

        $this->central->sincronizarDispositivos(
            $credenciais['codigo_instalacao'],
            $credenciais['chave_api'],
            $dispositivos
        );
    }
}