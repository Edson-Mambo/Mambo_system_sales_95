ALTER TABLE licencas_backoffice
    ADD COLUMN licenca_id BIGINT UNSIGNED NULL AFTER instalacao_id,
    ADD COLUMN codigo_licenca VARCHAR(100) NULL AFTER licenca_id;