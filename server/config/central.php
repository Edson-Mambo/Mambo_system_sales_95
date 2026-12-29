<?php

return [

    /*
     * Ambiente activo:
     * desenvolvimento ou producao
     */
    'ambiente' => 'desenvolvimento',

    /*
     * Endereços da Mambo Licenças Central.
     */
    'urls' => [
        'desenvolvimento' => 'http://localhost/Mambo_Licencas_Central',
        'producao' => 'https://licencas.mambosystem.com'
    ],

    /*
     * Segurança da comunicação HTTP.
     */
    'timeout' => 20,
    'connect_timeout' => 10,
    'verificar_ssl' => true

];