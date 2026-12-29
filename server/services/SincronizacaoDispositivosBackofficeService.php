<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/CentralLicencaService.php';

class SincronizacaoDispositivosBackofficeService
{
    private PDO $pdo;
    private CentralLicencaService $central;

    private const CAMINHO_CREDENCIAIS =
        'C:/Mambo_Seguranca/central_credentials.php';

    public function __construct(
        ?PDO $pdo = null,
        ?CentralLicencaService $central = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->central = $central ?? new CentralLicencaService();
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
            throw new RuntimeException(
                'Credenciais da Central inválidas.'
            );
        }

        return [
            'codigo_instalacao' => $codigo,
            'chave_api' => $chave
        ];
    }

    public function sincronizar(): array
    {
        $credenciais = $this->carregarCredenciais();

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

        $resposta = $this->central->sincronizarDispositivos(
            $credenciais['codigo_instalacao'],
            $credenciais['chave_api'],
            $dispositivos
        );

        return [
            'sucesso' => true,
            'mensagem' => 'Sincronização dos dispositivos concluída.',
            'total_dispositivos' => count($dispositivos),
            'instalacao_id' => (int) ($resposta['instalacao_id'] ?? 0)
        ];
    }
}