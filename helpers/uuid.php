<?php

if (!function_exists('mamboGerarUuidV4')) {
    function mamboGerarUuidV4(): string
    {
        $data = random_bytes(16);

        // Versão 4
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);

        // Variante RFC 4122
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

        $hex = bin2hex($data);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}