<?php

require_once __DIR__ . '/AutenticacaoBackofficeService.php';

class AutorizacaoBackoffice
{
    public static function exigirAdmin(): array
    {
        $headers = function_exists('getallheaders')
            ? getallheaders()
            : [];

        $authorization = $headers['Authorization']
            ?? $headers['authorization']
            ?? $_SERVER['HTTP_AUTHORIZATION']
            ?? '';

        if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim($authorization), $matches)) {
            http_response_code(401);

            echo json_encode([
                'success' => false,
                'message' => 'Token de autenticação obrigatório ou inválido.'
            ], JSON_UNESCAPED_UNICODE);

            exit;
        }

        try {
            $service = new AutenticacaoBackofficeService();

            $admin = $service->validarToken($matches[1]);

            if (!$admin) {
                http_response_code(401);

                echo json_encode([
                    'success' => false,
                    'message' => 'Token expirado, revogado ou sem autorização.'
                ], JSON_UNESCAPED_UNICODE);

                exit;
            }

            return $admin;

        } catch (Throwable $e) {
            error_log('Erro na autorização Back Office: ' . $e->getMessage());

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Erro interno de autenticação.'
            ], JSON_UNESCAPED_UNICODE);

            exit;
        }
    }
}