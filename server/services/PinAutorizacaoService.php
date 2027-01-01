<?php

require_once __DIR__ . '/../../config/database.php';

class PinAutorizacaoService
{
    private PDO $pdo;

    private const MAX_TENTATIVAS = 5;
    private const BLOQUEIO_MINUTOS = 15;

    private const NIVEIS_AUTORIZADOS = [
        'gerente',
        'admin'
    ];

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::conectar();

        $this->pdo->setAttribute(
            PDO::ATTR_ERRMODE,
            PDO::ERRMODE_EXCEPTION
        );
    }

    /**
     * Valida o PIN individual de um gerente ou administrador.
     *
     * Esta operação gere a sua própria transação para garantir
     * que as tentativas falhadas e os registos de segurança
     * não sejam perdidos por rollback de uma venda.
     *
     * @return array
     */
    public function validarPin(
        int $autorizadorId,
        string $pin,
        ?int $operadorId = null
    ): array {
        if ($autorizadorId <= 0) {
            return [
                'sucesso' => false,
                'codigo' => 'AUTORIZADOR_INVALIDO',
                'mensagem' => 'Identificador do autorizador inválido.'
            ];
        }

        if ($this->pdo->inTransaction()) {
            throw new LogicException(
                'A validacao do PIN deve ser executada fora de uma transacao externa.'
            );
        }

        $this->pdo->beginTransaction();

        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    id,
                    nome,
                    nivel,
                    ativo,
                    deleted_at,
                    pin_hash,
                    pin_tentativas,
                    pin_bloqueado_ate,
                    CASE
                        WHEN pin_bloqueado_ate IS NOT NULL
                         AND pin_bloqueado_ate > NOW()
                        THEN 1
                        ELSE 0
                    END AS esta_bloqueado
                FROM usuarios
                WHERE id = :id
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                ':id' => $autorizadorId
            ]);

            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$usuario) {
                $this->registarEvento(
                    null,
                    $operadorId,
                    'PIN_AUTORIZADOR_INEXISTENTE',
                    'Tentativa de autorização com utilizador inexistente.'
                );

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'codigo' => 'AUTORIZADOR_INEXISTENTE',
                    'mensagem' => 'Autorizador não encontrado.'
                ];
            }

            $nivel = strtolower((string) $usuario['nivel']);

            if (
                !in_array($nivel, self::NIVEIS_AUTORIZADOS, true) ||
                (int) $usuario['ativo'] !== 1 ||
                $usuario['deleted_at'] !== null
            ) {
                $this->registarEvento(
                    $autorizadorId,
                    $operadorId,
                    'PIN_ACESSO_NEGADO',
                    'Autorização recusada: utilizador sem permissões ou inativo.'
                );

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'codigo' => 'SEM_PERMISSAO',
                    'mensagem' => 'Este utilizador não pode autorizar stock negativo.'
                ];
            }

            if (
                empty($usuario['pin_hash'])
            ) {
                $this->registarEvento(
                    $autorizadorId,
                    $operadorId,
                    'PIN_NAO_CONFIGURADO',
                    'Tentativa de autorização sem PIN configurado.'
                );

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'codigo' => 'PIN_NAO_CONFIGURADO',
                    'mensagem' => 'Este utilizador ainda não configurou o PIN.'
                ];
            }

            if ((int) $usuario['esta_bloqueado'] === 1) {
                $this->registarEvento(
                    $autorizadorId,
                    $operadorId,
                    'PIN_BLOQUEADO',
                    'Tentativa de utilização de PIN durante bloqueio temporário.'
                );

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'codigo' => 'PIN_BLOQUEADO',
                    'mensagem' => 'PIN temporariamente bloqueado. Tente novamente mais tarde.',
                    'bloqueado_ate' => $usuario['pin_bloqueado_ate']
                ];
            }

            $tentativas = (int) $usuario['pin_tentativas'];

            // Se o bloqueio anterior expirou, reiniciar o contador.
            if ($usuario['pin_bloqueado_ate'] !== null) {
                $limpar = $this->pdo->prepare("
                    UPDATE usuarios
                    SET pin_tentativas = 0,
                        pin_bloqueado_ate = NULL
                    WHERE id = :id
                ");

                $limpar->execute([
                    ':id' => $autorizadorId
                ]);

                $tentativas = 0;
            }

            $pinValido = preg_match('/^[0-9]{6}$/', $pin) === 1
                && password_verify($pin, $usuario['pin_hash']);

            if (!$pinValido) {
                $tentativas++;

                $bloquear = $tentativas >= self::MAX_TENTATIVAS;

                if ($bloquear) {
                    $actualizar = $this->pdo->prepare("
                        UPDATE usuarios
                        SET pin_tentativas = :tentativas,
                            pin_bloqueado_ate = DATE_ADD(
                                NOW(),
                                INTERVAL " . self::BLOQUEIO_MINUTOS . " MINUTE
                            )
                        WHERE id = :id
                    ");
                } else {
                    $actualizar = $this->pdo->prepare("
                        UPDATE usuarios
                        SET pin_tentativas = :tentativas
                        WHERE id = :id
                    ");
                }

                $actualizar->execute([
                    ':tentativas' => $tentativas,
                    ':id' => $autorizadorId
                ]);

                $bloqueadoAte = null;

                if ($bloquear) {
                    $consulta = $this->pdo->prepare("
                        SELECT pin_bloqueado_ate
                        FROM usuarios
                        WHERE id = :id
                    ");

                    $consulta->execute([
                        ':id' => $autorizadorId
                    ]);

                    $bloqueadoAte = $consulta->fetchColumn();
                }

                $this->registarEvento(
                    $autorizadorId,
                    $operadorId,
                    $bloquear
                        ? 'PIN_BLOQUEIO_ACTIVADO'
                        : 'PIN_VALIDACAO_FALHOU',
                    'PIN incorrecto. Tentativa ' . $tentativas .
                    ' de ' . self::MAX_TENTATIVAS . '.'
                );

                $this->pdo->commit();

                return [
                    'sucesso' => false,
                    'codigo' => $bloquear
                        ? 'PIN_BLOQUEADO'
                        : 'PIN_INCORRECTO',
                    'mensagem' => $bloquear
                        ? 'Limite de tentativas atingido. PIN bloqueado por 15 minutos.'
                        : 'PIN incorrecto.',
                    'tentativas_restantes' => max(
                        0,
                        self::MAX_TENTATIVAS - $tentativas
                    ),
                    'bloqueado_ate' => $bloqueadoAte
                ];
            }

            // PIN correcto: limpar tentativas e bloqueio.
            $actualizar = $this->pdo->prepare("
                UPDATE usuarios
                SET pin_tentativas = 0,
                    pin_bloqueado_ate = NULL
                WHERE id = :id
            ");

            $actualizar->execute([
                ':id' => $autorizadorId
            ]);

            $this->registarEvento(
                $autorizadorId,
                $operadorId,
                'PIN_VALIDACAO_SUCESSO',
                'PIN validado com sucesso para autorização operacional.'
            );

            $this->pdo->commit();

            return [
                'sucesso' => true,
                'codigo' => 'PIN_VALIDO',
                'mensagem' => 'PIN validado com sucesso.',
                'autorizador' => [
                    'id' => (int) $usuario['id'],
                    'nome' => $usuario['nome'],
                    'nivel' => $nivel
                ]
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Registar eventos de segurança sem guardar o PIN.
     */
    private function registarEvento(
        ?int $usuarioId,
        ?int $operadorId,
        string $tipo,
        string $descricao
    ): void {
        $detalhes = $descricao;

        if ($operadorId !== null && $operadorId > 0) {
            $detalhes .= ' Operador ID: ' . $operadorId . '.';
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO logs (
                usuario_id,
                tipo,
                descricao,
                type,
                created_at
            ) VALUES (
                :usuario_id,
                :tipo,
                :descricao,
                'SECURITY',
                NOW()
            )
        ");

        $stmt->execute([
            ':usuario_id' => $usuarioId,
            ':tipo' => $tipo,
            ':descricao' => $detalhes
        ]);
    }
}