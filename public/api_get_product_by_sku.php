<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Database::conectar();

    $termo = trim((string)($_GET['sku'] ?? ''));
    $sugestoes = (string)($_GET['suggest'] ?? '') === '1';

    if ($termo === '' || ($sugestoes && mb_strlen($termo, 'UTF-8') < 2)) {
        echo json_encode(
            $sugestoes ? [] : null,
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    $base = "
        SELECT
            p.id,
            p.nome,
            p.preco,
            p.codigo_barra,
            p.categoria_id,
            c.nome AS categoria_nome
        FROM produtos p
        LEFT JOIN categorias c ON c.id = p.categoria_id
        WHERE p.ativo = 1
          AND p.deleted_at IS NULL
    ";

    if ($sugestoes) {
        $stmt = $pdo->prepare($base . "
            AND (
                p.nome LIKE ?
                OR p.codigo_barra LIKE ?
            )
            ORDER BY
                CASE WHEN p.codigo_barra = ? THEN 0 ELSE 1 END,
                CASE WHEN p.nome LIKE ? THEN 0 ELSE 1 END,
                p.nome ASC
            LIMIT 12
        ");

        $stmt->execute([
            '%' . $termo . '%',
            '%' . $termo . '%',
            $termo,
            $termo . '%'
        ]);

        echo json_encode(
            $stmt->fetchAll(PDO::FETCH_ASSOC),
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    // Código de barras exacto tem prioridade.
    $stmt = $pdo->prepare($base . "
        AND p.codigo_barra = ?
        LIMIT 2
    ");
    $stmt->execute([$termo]);
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($resultados) === 1) {
        echo json_encode($resultados[0], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Primeiro tenta nome exacto.
    $stmt = $pdo->prepare($base . "
        AND LOWER(TRIM(p.nome)) = LOWER(TRIM(?))
        ORDER BY p.nome ASC
        LIMIT 20
    ");
    $stmt->execute([$termo]);
    $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($resultados) === 0) {
        // Depois tenta correspondência parcial.
        $stmt = $pdo->prepare($base . "
            AND p.nome LIKE ?
            ORDER BY p.nome ASC
            LIMIT 20
        ");
        $stmt->execute(['%' . $termo . '%']);
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if (count($resultados) === 1) {
        echo json_encode($resultados[0], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (count($resultados) > 1) {
        echo json_encode([
            'ambiguous' => true,
            'matches' => $resultados
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(null, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Erro ao pesquisar produtos.'
    ], JSON_UNESCAPED_UNICODE);
}