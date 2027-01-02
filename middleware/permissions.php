<?php

function hasPermission($pdo, $nivel, $modulo, $acao = 'pode_ver')
{
    $acoesPermitidas = [
        'pode_ver',
        'pode_criar',
        'pode_editar',
        'pode_eliminar'
    ];

    if (!in_array($acao, $acoesPermitidas, true)) {
        return false;
    }

    if (!($pdo instanceof PDO) || !is_string($nivel) || !is_string($modulo)) {
        return false;
    }

    if ($nivel === '' || $modulo === '') {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT `$acao`
        FROM permissoes
        WHERE nivel = ? AND modulo = ?
        LIMIT 1
    ");

    $stmt->execute([$nivel, $modulo]);
    $perm = $stmt->fetchColumn();

    return (int)$perm === 1;
}