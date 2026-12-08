-- Entregas del dinero recaudado a terceros.
-- No mueve caja_movimientos ni el neto de nómina: solo marca qué cobranzas ya se rindieron.
-- Idempotente: se puede ejecutar más de una vez.

SET @existe_tabla := (
    SELECT COUNT(*)
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cobranzas_terceros_entregas'
);

SET @sql_tabla := IF(
    @existe_tabla = 0,
    'CREATE TABLE cobranzas_terceros_entregas (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        tercero VARCHAR(80) NOT NULL,
        semana_descuento DATE NOT NULL,
        fecha_entrega DATE NOT NULL,
        monto_usd DECIMAL(12,2) NOT NULL,
        monto_bs DECIMAL(14,2) NULL,
        tasa_bcv DECIMAL(14,4) NULL,
        metodo_pago ENUM(''efectivo'',''pago_movil'',''transferencia'',''otro'') NOT NULL,
        referencia VARCHAR(60) NULL,
        observacion VARCHAR(255) NULL,
        estado ENUM(''activa'',''anulada'') NOT NULL DEFAULT ''activa'',
        registrado_por INT UNSIGNED NOT NULL,
        soporte_super_admin_id INT UNSIGNED NULL,
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        anulado_en DATETIME NULL,
        PRIMARY KEY (id),
        KEY ix_entrega_tercero_semana (tercero, semana_descuento, estado),
        CONSTRAINT fk_entrega_cobro_usuario FOREIGN KEY (registrado_por) REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
        CONSTRAINT ck_entrega_cobro_monto CHECK (monto_usd > 0),
        CONSTRAINT ck_entrega_cobro_tercero CHECK (CHAR_LENGTH(TRIM(tercero)) >= 2)
    ) ENGINE=InnoDB',
    'SELECT 1'
);

PREPARE adara_cob_entrega_tabla FROM @sql_tabla;
EXECUTE adara_cob_entrega_tabla;
DEALLOCATE PREPARE adara_cob_entrega_tabla;

SET @existe_col := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cobranzas_terceros'
      AND COLUMN_NAME = 'entrega_id'
);

SET @sql_col := IF(
    @existe_col = 0,
    'ALTER TABLE cobranzas_terceros ADD COLUMN entrega_id INT UNSIGNED NULL AFTER semana_descuento, ADD KEY ix_cobranzas_entrega (entrega_id)',
    'SELECT 1'
);

PREPARE adara_cob_entrega_col FROM @sql_col;
EXECUTE adara_cob_entrega_col;
DEALLOCATE PREPARE adara_cob_entrega_col;

SET @existe_fk := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'cobranzas_terceros'
      AND CONSTRAINT_NAME = 'fk_cobranzas_entrega'
);

SET @sql_fk := IF(
    @existe_fk = 0,
    'ALTER TABLE cobranzas_terceros ADD CONSTRAINT fk_cobranzas_entrega FOREIGN KEY (entrega_id) REFERENCES cobranzas_terceros_entregas (id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'SELECT 1'
);

PREPARE adara_cob_entrega_fk FROM @sql_fk;
EXECUTE adara_cob_entrega_fk;
DEALLOCATE PREPARE adara_cob_entrega_fk;
