<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/FilaSincronizacaoService.php';
require_once __DIR__ . '/CentralLicencaService.php';

class SincronizacaoDispositivosBackofficeService
{
    private PDO $pdo;
    private CentralLicencaService $central;
    private FilaSincronizacaoService $fila;

    private const TIPO_FILA = 'dispositivos_snapshot';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->central = $central ?? new CentralLicencaService();
        $this->fila = new FilaSincronizacaoService($this->pdo);
    }

    /**
     * Recolhe o estado actual dos dispositivos e regista
     * um snapshot na fila para processamento pelo worker único.
     */
    public function sincronizar(): array
    {
        $dispositivos = $this->obterDispositivos();

        if (count($dispositivos) > 100) {
            throw new RuntimeException(
                'O snapshot excede o limite de 100 dispositivos.'
            );
        }

        $resultadoFila = $this->fila->adicionar(
            self::TIPO_FILA,
            [
                'dispositivos' => $dispositivos
            ],
            null,
            10
        );

        if (
            empty($resultadoFila['sucesso']) ||
            empty($resultadoFila['uuid'])
        ) {
            throw new RuntimeException(
                'Não foi possível registar o snapshot na fila.'
            );
        }

        return [
            'sucesso' => true,
            'mensagem' => 'Snapshot registado na fila. O processador central efectuará o envio.',
            'total_dispositivos' => count($dispositivos),
            'instalacao_id' => null,
            'fila_uuid' => $resultadoFila['uuid'],
            'enfileirada' => true,
            'fila_pendente' => true,
            'erro' => null
        ];
    }

    /**
     * Obtém os dispositivos registados no Back Office.
     */
    private function obterDispositivos(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                uuid,
                nome_dispositivo,
                codigo_dispositivo,
                estado,
                ultima_conexao
            FROM dispositivos_pos
            ORDER BY id ASC
        ");

        $dispositivos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return is_array($dispositivos) ? $dispositivos : [];
    }
}