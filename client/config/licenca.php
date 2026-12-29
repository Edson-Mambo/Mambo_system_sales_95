
<?php

/**
 * MAMBO SYSTEM 95
 * Configuração do licenciamento
 */

return [

    // Endereço da API central de licenciamento
    'api_url' => 'http://localhost/Mambo_Licencas_Central/api/licencas/consultar.php',

    // Identificação única desta instalação
    'codigo_instalacao' => 'M95-C057B527CD6140E4D725',

    // Chave API atribuída pelo servidor central
    'chave_api' => 'b02b98c1fa12cafe9954a2523e23f0a6133b17e17da9f7438a4fe62409fcf87a',

    // Chave pública RSA para validar as licenças
    'chave_publica' => __DIR__ . '/../security/chave_publica.pem',

    // Configurações de comunicação
    'timeout' => 15,

    // Fuso horário de Moçambique
    'timezone' => 'Africa/Maputo',

];
