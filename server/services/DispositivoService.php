<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/ValidacaoLicencaService.php';

class DispositivoService
{
    private PDO $pdo;
    private ValidacaoLicencaService $validador;

    private const LIMITES = [
        'teste' => 2,
        'mensal' => 8,
        'anual' => 12
    ];

    public function __construct(
        ?PDO $pdo = null,
        ?ValidacaoLicencaService $validador = null
    ) {
        $this->pdo = $pdo ?? Database::conectar();
        $this->validador = $validador ?? new ValidacaoLicencaService();

        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Obtém e valida a licença local.
     * Deve ser chamado dentro de uma transacção.
     * O bloqueio da linha serializa os registos de dispositivos.
     */
    private function obterLicencaValida(): array
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM licencas_backoffice
            ORDER BY validada_em DESC, id DESC
            LIMIT 1
            FOR UPDATE
        ");

        $licenca = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$licenca) {
            throw new RuntimeException(
                'Não existe uma licença sincronizada neste Back Office.'
            );
        }

        if (($licenca['estado_central'] ?? '') !== 'activa') {
            throw new RuntimeException('A licença não está activa.');
        }

        $tipo = (string) ($licenca['tipo'] ?? '');

        if (!isset(self::LIMITES[$tipo])) {
            throw new RuntimeException('Tipo de licença não reconhecido.');
        }

        $resultado = $this->validador->validar(
            (string) $licenca['licenca_assinada'],
            (string) $licenca['codigo_instalacao']
        );

        if (($resultado['valida'] ?? false) !== true) {
            throw new RuntimeException(
                'Licença local inválida: ' .
                ($resultado['motivo'] ?? 'Falha na validação.')
            );
        }

        $dados = $resultado['dados'] ?? null;

        if (!is_array($dados)) {
            throw new RuntimeException('Dados assinados da licença inválidos.');
        }

        if (
            (string) ($dados['estado'] ?? '') !== 'activa' ||
            (string) ($dados['tipo'] ?? '') !== $tipo ||
            (string) ($dados['codigo_instalacao'] ?? '') !==
                (string) $licenca['codigo_instalacao']
        ) {
            throw new RuntimeException(
                'Os dados assinados não correspondem à licença local.'
            );
        }

        if (
            isset($licenca['licenca_id']) &&
            $licenca['licenca_id'] !== null &&
            (int) ($dados['licenca_id'] ?? 0) !==
                (int) $licenca['licenca_id']
        ) {
            throw new RuntimeException('Identificador da licença divergente.');
        }

        if (
            isset($licenca['codigo_licenca']) &&
            $licenca['codigo_licenca'] !== null &&
            (string) ($dados['codigo_licenca'] ?? '') !==
                (string) $licenca['codigo_licenca']
        ) {
            throw new RuntimeException('Código da licença divergente.');
        }

        $utc = new DateTimeZone('UTC');

        $inicioAssinado = new DateTimeImmutable(
            (string) $dados['inicio'],
            $utc
        );

        $validadeAssinada = new DateTimeImmutable(
            (string) $dados['validade'],
            $utc
        );

        $inicioLocal = new DateTimeImmutable(
            (string) $licenca['inicio'],
            $utc
        );

        $validadeLocal = new DateTimeImmutable(
            (string) $licenca['validade'],
            $utc
        );

        if (
            $inicioAssinado->getTimestamp() !== $inicioLocal->getTimestamp() ||
            $validadeAssinada->getTimestamp() !== $validadeLocal->getTimestamp()
        ) {
            throw new RuntimeException(
                'As datas locais não correspondem às datas assinadas.'
            );
        }

        return [
            'tipo' => $tipo,
            'limite' => self::LIMITES[$tipo],
            'licenca_id' => (int) ($licenca['licenca_id'] ?? 0)
        ];
    }

    /**
     * Conta todos os dispositivos que ocupam vagas.
     * Apenas os revogados são excluídos.
     */
    private function contarDispositivos(): int
    {
        $stmt = $this->pdo->query("
            SELECT COUNT(*)
            FROM dispositivos_pos
            WHERE estado <> 'revogado'
        ");

        return (int) $stmt->fetchColumn();
    }

    /**
     * Regista um dispositivo pendente.
     */
    public function registar(
        string $uuid,
        string $nomeDispositivo,
        string $codigoDispositivo,
        string $chaveApi
    ): array {

        $uuid = trim($uuid);
        $nomeDispositivo = trim($nomeDispositivo);
        $codigoDispositivo = trim($codigoDispositivo);

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            throw new InvalidArgumentException('UUID inválido.');
        }

        if ($nomeDispositivo === '' || $codigoDispositivo === '') {
            throw new InvalidArgumentException(
                'Nome e código são obrigatórios.'
            );
        }

        if (strlen($chaveApi) < 32) {
            throw new InvalidArgumentException('Chave API demasiado curta.');
        }

        $this->pdo->beginTransaction();

        try {
            $licenca = $this->obterLicencaValida();
            $ocupados = $this->contarDispositivos();

            if ($ocupados >= $licenca['limite']) {
                throw new RuntimeException(
                    'Limite de dispositivos atingido. Plano ' .
                    $licenca['tipo'] . ': máximo de ' .
                    $licenca['limite'] . ' dispositivos.'
                );
            }

            $stmt = $this->pdo->prepare("
                INSERT INTO dispositivos_pos
                (
                    uuid,
                    nome_dispositivo,
                    codigo_dispositivo,
                    chave_api_hash,
                    estado
                )
                VALUES (:uuid, :nome, :codigo, :hash, 'pendente')
            ");

            $stmt->execute([
                ':uuid' => $uuid,
                ':nome' => $nomeDispositivo,
                ':codigo' => $codigoDispositivo,
                ':hash' => hash('sha256', $chaveApi)
            ]);

            $id = (int) $this->pdo->lastInsertId();

            $this->pdo->commit();

            return [
                'id' => $id,
                'uuid' => $uuid,
                'estado' => 'pendente',
                'plano' => $licenca['tipo'],
                'limite' => $licenca['limite'],
                'dispositivos_ocupados' => $ocupados + 1
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Renova a chave API de um dispositivo activo.
     * Guarda apenas o hash SHA-256.
     */
    public function renovarChaveApi(int $id, string $chaveApi): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'ID de dispositivo inválido.'
            );
        }

        if (!preg_match('/^[a-f0-9]{64}$/i', $chaveApi)) {
            throw new InvalidArgumentException(
                'Chave API inválida.'
            );
        }

        $stmt = $this->pdo->prepare("
            UPDATE dispositivos_pos
            SET chave_api_hash = :hash
            WHERE id = :id
              AND estado = 'activo'
        ");

        $stmt->execute([
            ':hash' => hash('sha256', $chaveApi),
            ':id' => $id
        ]);

        return $stmt->rowCount() === 1;
    }
    /**
     * Autentica apenas dispositivos activos.
     */
    public function autenticar(string $uuid, string $chaveApi): bool
    {
        if ($uuid === '' || $chaveApi === '') {
            return false;
        }

        $stmt = $this->pdo->prepare("
            SELECT id, chave_api_hash, estado
            FROM dispositivos_pos
            WHERE uuid = :uuid
            LIMIT 1
        ");

        $stmt->execute([':uuid' => $uuid]);
        $dispositivo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$dispositivo ||
            $dispositivo['estado'] !== 'activo'
        ) {
            return false;
        }

        if (!hash_equals(
            $dispositivo['chave_api_hash'],
            hash('sha256', $chaveApi)
        )) {
            return false;
        }

        $actualizar = $this->pdo->prepare("
            UPDATE dispositivos_pos
            SET ultima_conexao = UTC_TIMESTAMP()
            WHERE id = :id
        ");

        $actualizar->execute([':id' => $dispositivo['id']]);

        return true;
    }

    /**
     * Altera o estado de um dispositivo.
     *
     * A revogação não depende de licença válida.
     * Activar ou recuperar um dispositivo revogado exige
     * licença válida e disponibilidade de vagas.
     */
    public function alterarEstado(int $id, string $estado): bool
    {
        $permitidos = [
            'pendente',
            'activo',
            'bloqueado',
            'revogado'
        ];

        if (!in_array($estado, $permitidos, true)) {
            throw new InvalidArgumentException('Estado inválido.');
        }

        if ($id <= 0) {
            throw new InvalidArgumentException('Identificador inválido.');
        }

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare("
                SELECT id, estado
                FROM dispositivos_pos
                WHERE id = :id
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([':id' => $id]);
            $dispositivo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$dispositivo) {
                $this->pdo->commit();
                return false;
            }

            $estadoActual = (string) $dispositivo['estado'];

            if ($estadoActual === $estado) {
                $this->pdo->commit();
                return false;
            }

            // Revogar nunca exige licença válida.
            if ($estado !== 'revogado') {

                // Activação e recuperação de revogados exigem licença válida.
                if (
                    $estado === 'activo' ||
                    $estadoActual === 'revogado'
                ) {
                    $licenca = $this->obterLicencaValida();
                    $ocupados = $this->contarDispositivos();

                    if ($estadoActual === 'revogado') {
                        if ($ocupados >= $licenca['limite']) {
                            throw new RuntimeException(
                                'Não existe vaga disponível para recuperar este dispositivo.'
                            );
                        }
                    } elseif ($ocupados > $licenca['limite']) {
                        throw new RuntimeException(
                            'O número actual de dispositivos excede o limite do plano.'
                        );
                    }
                }
            }

            $actualizar = $this->pdo->prepare("
                UPDATE dispositivos_pos
                SET estado = :estado
                WHERE id = :id
            ");

            $actualizar->execute([
                ':estado' => $estado,
                ':id' => $id
            ]);

            $alterado = $actualizar->rowCount() > 0;

            $this->pdo->commit();

            return $alterado;

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Lista dispositivos e apresenta a ocupação actual.
     */
    public function listar(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                id,
                uuid,
                nome_dispositivo,
                codigo_dispositivo,
                estado,
                ultima_conexao,
                criado_em,
                actualizado_em
            FROM dispositivos_pos
            ORDER BY criado_em DESC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Devolve o resumo dos limites do plano actual.
     */
    public function consultarLimites(): array
    {
        $this->pdo->beginTransaction();

        try {
            $licenca = $this->obterLicencaValida();
            $ocupados = $this->contarDispositivos();

            $this->pdo->commit();

            return [
                'plano' => $licenca['tipo'],
                'limite' => $licenca['limite'],
                'dispositivos_ocupados' => $ocupados,
                'vagas_disponiveis' => max(
                    0,
                    $licenca['limite'] - $ocupados
                )
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}