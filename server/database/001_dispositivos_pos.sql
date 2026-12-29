CREATE TABLE IF NOT EXISTS dispositivos_pos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,

    uuid CHAR(36) NOT NULL,
    nome_dispositivo VARCHAR(100) NOT NULL,
    codigo_dispositivo VARCHAR(50) NOT NULL,

    chave_api_hash CHAR(64) NOT NULL,

    estado ENUM(
        'pendente',
        'activo',
        'bloqueado',
        'revogado'
    ) NOT NULL DEFAULT 'pendente',

    ultima_conexao DATETIME NULL,

    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    actualizado_em DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    UNIQUE KEY uq_dispositivo_uuid (uuid),
    UNIQUE KEY uq_dispositivo_codigo (codigo_dispositivo),

    KEY idx_dispositivo_estado (estado),
    KEY idx_dispositivo_ultima_conexao (ultima_conexao)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;