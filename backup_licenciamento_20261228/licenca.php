
<?php

/**
 * MAMBO SYSTEM 95
 * Configuração do licenciamento
 */

return [

    // Endereço da API central de licenciamento
    'api_url' => 'http://localhost/Mambo_Licencas_Central/api/licencas/consultar.php',

    // Identificação única desta instalação
    'codigo_instalacao' => '',

    // Chave API atribuída pelo servidor central
    'chave_api' => '',

    // Chave pública RSA para validar as licenças
    'chave_publica' => __DIR__ . '/../security/chave_publica.pem',

    // Configurações de comunicação
    'timeout' => 15,

    // Fuso horário de Moçambique
    'timezone' => 'Africa/Maputo',

];
