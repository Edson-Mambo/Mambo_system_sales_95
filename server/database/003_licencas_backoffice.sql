CREATE TABLE IF NOT EXISTS licencas_backoffice (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    codigo_instalacao VARCHAR(100) NOT NULL,
    instalacao_id BIGINT UNSIGNED NULL,

    licenca_assinada LONGTEXT NOT NULL,

    tipo ENUM('teste', 'mensal', 'anual') NOT NULL,
    estado_central VARCHAR(30) NOT NULL,

    inicio DATETIME NOT NULL,
    validade DATETIME NOT NULL,

    ultima_consulta DATETIME NULL,
    validada_em DATETIME NULL,

    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uq_licenca_codigo_instalacao (codigo_instalacao),

    KEY idx_licenca_estado (estado_central),
    KEY idx_licenca_validade (validade)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;