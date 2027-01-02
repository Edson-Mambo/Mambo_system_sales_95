<?php

namespace Services;

require_once __DIR__ . '/../../helpers/uuid.php';

use PDO;
use Throwable;

require_once __DIR__ . '/../config/database.php';

class ClienteService
{
    private PDO $pdo;

    public function __construct()
    {
        $this->pdo = \Database::conectarLocal();

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    private function agora(): string
    {
        return (new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Africa/Maputo')
        ))->format('Y-m-d H:i:s');
    }

    private function executarTransacao(callable $callback)
    {
        $propria = !$this->pdo->inTransaction();

        if ($propria) {
            $this->pdo->beginTransaction();
        }

        try {
            $resultado = $callback();

            if ($propria) {
                $this->pdo->commit();
            }

            return $resultado;

        } catch (Throwable $e) {
            if ($propria && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    private function valor(array $dados, array $chaves, string $padrao = ''): string
    {
        foreach ($chaves as $chave) {
            if (array_key_exists($chave, $dados)) {
                return trim((string)($dados[$chave] ?? ''));
            }
        }

        return $padrao;
    }

    /**
     * Prepara uma operaÃ§Ã£o INSERT na fila.
     *
     * O UUID da fila identifica a operaÃ§Ã£o.
     * O UUID dentro do payload identifica o cliente.
     */
    private function enfileirarCliente(array $cliente): bool
    {
        $id = (int)$cliente['id'];

        // Nunca recriar um cliente que jÃ¡ foi confirmado no servidor.
        $historico = $this->pdo->prepare("
            SELECT 1
            FROM sync_queue
            WHERE table_name = 'clientes'
              AND record_id = ?
              AND operation = 'INSERT'
              AND status = 'sincronizado'
            LIMIT 1
        ");
        $historico->execute([$id]);

        if ($historico->fetchColumn()) {
            return false;
        }

        $telefone = trim((string)($cliente['contacto'] ?? ''));

        // Sem telefone: cancelar eventual INSERT ainda pendente.
        if ($telefone === '') {
            $cancelar = $this->pdo->prepare("
                DELETE FROM sync_queue
                WHERE table_name = 'clientes'
                  AND record_id = ?
                  AND operation = 'INSERT'
                  AND status = 'pendente'
            ");
            $cancelar->execute([$id]);

            return false;
        }

        $payload = [
            'uuid'       => (string)$cliente['uuid'],
            'nome'       => (string)$cliente['nome'],
            'telefone'   => $telefone,
            'email'      => $cliente['email'] ?? null,
            'morada'     => $cliente['endereco'] ?? null,
            'nuit'       => $cliente['nif'] ?? null,
            'created_at' => $cliente['created_at'] ?? null,
            'updated_at' => $cliente['updated_at'] ?? null,
            'deleted_at' => $cliente['deleted_at'] ?? null
        ];

        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
        );

        $hash = hash('sha256', $json);
        $agora = $this->agora();

        // Se jÃ¡ existe INSERT pendente, actualizar o seu conteÃºdo.
        // O UUID da operaÃ§Ã£o original Ã© preservado.
        $pendente = $this->pdo->prepare("
            SELECT id
            FROM sync_queue
            WHERE table_name = 'clientes'
              AND record_id = ?
              AND operation = 'INSERT'
              AND status = 'pendente'
            ORDER BY id DESC
            LIMIT 1
        ");
        $pendente->execute([$id]);

        $filaExistente = $pendente->fetch(\PDO::FETCH_ASSOC);

        if ($filaExistente) {
            $actualizar = $this->pdo->prepare("
                UPDATE sync_queue
                SET payload = ?,
                    payload_hash = ?,
                    tentativas = 0,
                    erro = NULL,
                    updated_at = ?
                WHERE id = ?
            ");

            $actualizar->execute([
                $json,
                $hash,
                $agora,
                (int)$filaExistente['id']
            ]);

            return true;
        }

        // Novo cliente: criar operaÃ§Ã£o com UUID prÃ³prio.
        $uuidOperacao = \mamboGerarUuidV4();

        $stmt = $this->pdo->prepare("
            INSERT INTO sync_queue (
                table_name,
                record_id,
                uuid,
                operation,
                payload,
                payload_hash,
                prioridade,
                status,
                tentativas,
                max_tentativas,
                erro,
                sincronizado_em,
                created_at,
                updated_at
            ) VALUES (
                'clientes',
                :record_id,
                :uuid,
                'INSERT',
                :payload,
                :payload_hash,
                5,
                'pendente',
                0,
                10,
                NULL,
                NULL,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':record_id'    => $id,
            ':uuid'         => $uuidOperacao,
            ':payload'      => $json,
            ':payload_hash' => $hash,
            ':created_at'   => $agora,
            ':updated_at'   => $agora
        ]);

        return true;
    }
    /**
     * Formato compatÃ­vel com o ecrÃ£ de vendas.
     */
    /**
     * Prepara todos os clientes locais activos para sincronização.
     *
     * Reutiliza enfileirarCliente(), preservando o UUID do cliente
     * e evitando recriar operações já confirmadas no servidor.
     */
    public function prepararClientesParaSincronizacao(): array
    {
        return $this->executarTransacao(function (): array {
            $stmt = $this->pdo->query("
                SELECT
                    id,
                    uuid,
                    nome,
                    contacto,
                    email,
                    nif,
                    endereco,
                    created_at,
                    updated_at,
                    deleted_at
                FROM clientes
                WHERE deleted_at IS NULL
                ORDER BY id ASC
            ");

            $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $resumo = [
                'total' => count($clientes),
                'preparados' => 0,
                'ignorados' => 0
            ];

            foreach ($clientes as $cliente) {
                if ($this->enfileirarCliente($cliente)) {
                    $resumo['preparados']++;
                } else {
                    $resumo['ignorados']++;
                }
            }

            return $resumo;
        });
    }
    public function buscar(string $termo = ''): array
    {
        try {
            $termo = trim($termo);

            $sql = "
                SELECT
                    id,
                    uuid,
                    nome,
                    NULL AS apelido,
                    contacto AS telefone,
                    contacto,
                    email,
                    endereco AS morada,
                    nif AS nuit
                FROM clientes
                WHERE deleted_at IS NULL
            ";

            if ($termo !== '') {
                $sql .= "
                    AND (
                        nome LIKE :termo
                        OR contacto LIKE :termo
                        OR nif LIKE :termo
                        OR email LIKE :termo
                    )
                ";
            }

            $sql .= " ORDER BY nome ASC LIMIT 50";

            $stmt = $this->pdo->prepare($sql);

            if ($termo !== '') {
                $stmt->execute([
                    ':termo' => "%{$termo}%"
                ]);
            } else {
                $stmt->execute();
            }

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Throwable $e) {
            error_log('[CLIENTE_BUSCAR] ' . $e->getMessage());
            return [];
        }
    }

    public function buscarPorId(int $id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM clientes
            WHERE id = ?
              AND deleted_at IS NULL
            LIMIT 1
        ");

        $stmt->execute([$id]);

        $cliente = $stmt->fetch(PDO::FETCH_ASSOC);

        return $cliente ?: null;
    }

    public function cadastrar(array $dados): array
    {
        try {
            return $this->executarTransacao(function () use ($dados) {

                $nome = $this->valor($dados, ['nome']);

                if ($nome === '') {
                    throw new \RuntimeException('Nome obrigatÃ³rio.');
                }

                $telefone = $this->valor(
                    $dados,
                    ['contacto', 'telefone']
                );

                $email = $this->valor($dados, ['email']);
                $endereco = $this->valor($dados, ['endereco', 'morada']);
                $nif = $this->valor($dados, ['nif', 'nuit']);

                if ($telefone !== '') {
                    $check = $this->pdo->prepare("
                        SELECT id
                        FROM clientes
                        WHERE contacto = ?
                          AND deleted_at IS NULL
                        LIMIT 1
                    ");

                    $check->execute([$telefone]);

                    if ($check->fetch()) {
                        throw new \RuntimeException(
                            'Telefone jÃ¡ cadastrado.'
                        );
                    }
                }

                $uuid = \mamboGerarUuidV4();
                $agora = $this->agora();

                $stmt = $this->pdo->prepare("
                    INSERT INTO clientes (
                        uuid,
                        nome,
                        contacto,
                        email,
                        nif,
                        endereco,
                        created_at,
                        updated_at,
                        sync_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
                ");

                $stmt->execute([
                    $uuid,
                    $nome,
                    $telefone !== '' ? $telefone : null,
                    $email !== '' ? $email : null,
                    $nif !== '' ? $nif : null,
                    $endereco !== '' ? $endereco : null,
                    $agora,
                    $agora
                ]);

                $id = (int)$this->pdo->lastInsertId();
                $cliente = $this->buscarPorId($id);

                if (!$cliente) {
                    throw new \RuntimeException(
                        'NÃ£o foi possÃ­vel recuperar o cliente criado.'
                    );
                }

                $enfileirado = $this->enfileirarCliente($cliente);

                return [
                    'success' => true,
                    'message' => $enfileirado
                        ? 'Cliente cadastrado e preparado para sincronizaÃ§Ã£o.'
                        : 'Cliente cadastrado localmente. Aguarda telefone para sincronizaÃ§Ã£o.',
                    'cliente' => $cliente,
                    'sincronizacao_preparada' => $enfileirado
                ];
            });

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function atualizar(int $id, array $dados): array
    {
        try {
            return $this->executarTransacao(function () use ($id, $dados) {

                $cliente = $this->buscarPorId($id);

                if (!$cliente) {
                    throw new \RuntimeException('Cliente nÃ£o encontrado.');
                }

                $nome = $this->valor(
                    $dados,
                    ['nome'],
                    (string)$cliente['nome']
                );

                if ($nome === '') {
                    throw new \RuntimeException('Nome obrigatÃ³rio.');
                }

                $telefone = $this->valor(
                    $dados,
                    ['contacto', 'telefone'],
                    (string)($cliente['contacto'] ?? '')
                );

                $email = $this->valor(
                    $dados,
                    ['email'],
                    (string)($cliente['email'] ?? '')
                );

                $endereco = $this->valor(
                    $dados,
                    ['endereco', 'morada'],
                    (string)($cliente['endereco'] ?? '')
                );

                $nif = $this->valor(
                    $dados,
                    ['nif', 'nuit'],
                    (string)($cliente['nif'] ?? '')
                );

                if ($telefone !== '') {
                    $check = $this->pdo->prepare("
                        SELECT id
                        FROM clientes
                        WHERE contacto = ?
                          AND id <> ?
                          AND deleted_at IS NULL
                        LIMIT 1
                    ");

                    $check->execute([$telefone, $id]);

                    if ($check->fetch()) {
                        throw new \RuntimeException(
                            'Telefone jÃ¡ utilizado por outro cliente.'
                        );
                    }
                }

                $agora = $this->agora();

                $stmt = $this->pdo->prepare("
                    UPDATE clientes
                    SET nome = ?,
                        contacto = ?,
                        email = ?,
                        nif = ?,
                        endereco = ?,
                        updated_at = ?,
                        sync_status = 0
                    WHERE id = ?
                ");

                $stmt->execute([
                    $nome,
                    $telefone !== '' ? $telefone : null,
                    $email !== '' ? $email : null,
                    $nif !== '' ? $nif : null,
                    $endereco !== '' ? $endereco : null,
                    $agora,
                    $id
                ]);

                $clienteAtualizado = $this->buscarPorId($id);
                $enfileirado = false;

                if ($clienteAtualizado) {
                    $enfileirado = $this->enfileirarCliente($clienteAtualizado);
                }

                return [
                    'success' => true,
                    'message' => $enfileirado
                        ? 'Cliente atualizado localmente e operaÃ§Ã£o pendente actualizada para sincronizaÃ§Ã£o.'
                        : 'Cliente atualizado localmente. A atualizaÃ§Ã£o remota serÃ¡ implementada na etapa UPDATE.',
                    'sincronizacao_preparada' => $enfileirado,
                    'cliente' => $clienteAtualizado
                ];
            });

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    public function remover(int $id): array
    {
        try {
            return $this->executarTransacao(function () use ($id) {

                $cliente = $this->buscarPorId($id);

                if (!$cliente) {
                    throw new \RuntimeException('Cliente nÃ£o encontrado.');
                }

                $agora = $this->agora();

                $stmt = $this->pdo->prepare("
                    UPDATE clientes
                    SET deleted_at = ?,
                        updated_at = ?,
                        sync_status = 0
                    WHERE id = ?
                ");

                $stmt->execute([$agora, $agora, $id]);

                // Cancelar apenas uma criaÃ§Ã£o que ainda nÃ£o chegou ao servidor.
                $cancelar = $this->pdo->prepare("
                    DELETE FROM sync_queue
                    WHERE table_name = 'clientes'
                      AND record_id = ?
                      AND operation = 'INSERT'
                      AND status = 'pendente'
                ");

                $cancelar->execute([$id]);
                $criacaoCancelada = $cancelar->rowCount() > 0;

                if ((int)($_SESSION['cliente_id'] ?? 0) === $id) {
                    $this->limparCliente();
                }

                return [
                    'success' => true,
                    'message' => $criacaoCancelada
                        ? 'Cliente removido localmente. A criaÃ§Ã£o pendente foi cancelada.'
                        : 'Cliente removido localmente. A remoÃ§Ã£o no servidor serÃ¡ implementada na etapa DELETE.',
                    'sincronizacao_preparada' => false,
                    'criacao_pendente_cancelada' => $criacaoCancelada
                ];
            });

        } catch (Throwable $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Importa ou actualiza um cliente do Back Office.
     * A correspondência é feita exclusivamente pelo UUID.
     */
    public function importarDoBackOffice(array $remoto): array
    {
        $uuid = trim((string)($remoto['uuid'] ?? ''));

        if ($uuid === '') {
            throw new RuntimeException(
                'O cliente remoto não possui UUID. Não é seguro importar pelo ID numérico.'
            );
        }

        $nome = trim((string)($remoto['nome'] ?? ''));

        if ($nome === '') {
            throw new RuntimeException('O cliente remoto não possui nome.');
        }

        $agora = (new \DateTimeImmutable(
            'now',
            new \DateTimeZone('Africa/Maputo')
        ))->format('Y-m-d H:i:s');

        $dados = [
            $nome,
            trim((string)($remoto['telefone'] ?? '')),
            $remoto['email'] ?? null,
            $remoto['nuit'] ?? null,
            $remoto['morada'] ?? null,
            $agora,
            $uuid
        ];

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare("
                SELECT id
                FROM clientes
                WHERE uuid = ?
                LIMIT 1
            ");
            $stmt->execute([$uuid]);
            $localId = $stmt->fetchColumn();

            if ($localId !== false) {
                $stmt = $this->pdo->prepare("
                    UPDATE clientes
                    SET nome = ?,
                        contacto = ?,
                        email = ?,
                        nif = ?,
                        endereco = ?,
                        updated_at = ?,
                        deleted_at = NULL,
                        sync_status = 1
                    WHERE uuid = ?
                ");
                $stmt->execute($dados);
                $localId = (int)$localId;
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO clientes (
                        uuid,
                        nome,
                        contacto,
                        email,
                        nif,
                        endereco,
                        created_at,
                        updated_at,
                        sync_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                ");

                $stmt->execute([
                    $uuid,
                    $nome,
                    trim((string)($remoto['telefone'] ?? '')),
                    $remoto['email'] ?? null,
                    $remoto['nuit'] ?? null,
                    $remoto['morada'] ?? null,
                    $agora,
                    $agora
                ]);

                $localId = (int)$this->pdo->lastInsertId();
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'cliente_id' => $localId,
                'uuid' => $uuid
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    public function selecionarCliente(int $clienteId): array
    {
        $cliente = $this->buscarPorId($clienteId);

        if (!$cliente) {
            return [
                'success' => false,
                'message' => 'Cliente invÃ¡lido.'
            ];
        }

        $_SESSION['cliente_id'] = $cliente['id'];
        $_SESSION['cliente_nome'] = $cliente['nome'];

        return [
            'success' => true,
            'cliente' => $cliente
        ];
    }

    public function clienteAtual(): array
    {
        if (empty($_SESSION['cliente_id'])) {
            return [
                'id' => null,
                'nome' => 'Cliente Geral'
            ];
        }

        $cliente = $this->buscarPorId(
            (int)$_SESSION['cliente_id']
        );

        if (!$cliente) {
            // Limpar referÃªncia antiga ou cliente jÃ¡ removido.
            $this->limparCliente();

            return [
                'id' => null,
                'nome' => 'Cliente Geral'
            ];
        }

        return [
            'id' => $cliente['id'],
            'nome' => $cliente['nome'],
            'telefone' => $cliente['contacto'] ?? '',
            'email' => $cliente['email'] ?? '',
            'morada' => $cliente['endereco'] ?? '',
            'nuit' => $cliente['nif'] ?? ''
        ];
    }

    public function limparCliente(): void
    {
        unset($_SESSION['cliente_id']);
        unset($_SESSION['cliente_nome']);
    }

    public function pendentesSync(): array
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM clientes
            WHERE sync_status = 0
              AND contacto IS NOT NULL
              AND TRIM(contacto) <> ''
            ORDER BY id ASC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function marcarSincronizado(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE clientes
            SET sync_status = 1
            WHERE id = ?
        ");

        return $stmt->execute([$id]);
    }
}
