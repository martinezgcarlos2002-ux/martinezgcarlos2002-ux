-- Titular con varias fincas o tipos de leche.
-- Cada productores.id sigue siendo una cuenta operativa. Idempotente.

SET @existe_titulares := (
    SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productores_titulares'
);
SET @sql_titulares := IF(
    @existe_titulares = 0,
    'CREATE TABLE productores_titulares (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        nombre VARCHAR(120) NOT NULL,
        documento VARCHAR(12) NULL,
        telefono VARCHAR(20) NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_titular_documento (documento)
    ) ENGINE=InnoDB',
    'SELECT 1'
);
PREPARE adara_titulares FROM @sql_titulares;
EXECUTE adara_titulares;
DEALLOCATE PREPARE adara_titulares;

SET @existe_col := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productores' AND COLUMN_NAME = 'titular_id'
);
SET @sql_col := IF(
    @existe_col = 0,
    'ALTER TABLE productores
        ADD COLUMN titular_id INT UNSIGNED NULL AFTER id,
        ADD COLUMN nombre_finca VARCHAR(120) NULL AFTER nombre,
        ADD COLUMN tipo_leche ENUM(''vaca'',''bufala'',''cabra'',''oveja'',''otro'') NOT NULL DEFAULT ''vaca'' AFTER nombre_finca,
        ADD COLUMN tipo_leche_otro VARCHAR(40) NULL AFTER tipo_leche,
        ADD KEY ix_productores_titular (titular_id)',
    'SELECT 1'
);
PREPARE adara_prod_cols FROM @sql_col;
EXECUTE adara_prod_cols;
DEALLOCATE PREPARE adara_prod_cols;

INSERT INTO productores_titulares (nombre, documento, telefono)
SELECT p.nombre, p.documento, p.telefono
FROM productores p
WHERE p.titular_id IS NULL
  AND NOT EXISTS (
      SELECT 1 FROM productores_titulares t
      WHERE t.nombre = p.nombre AND t.documento <=> p.documento
  );

UPDATE productores p
INNER JOIN productores_titulares t
    ON t.nombre = p.nombre AND t.documento <=> p.documento
SET p.titular_id = t.id
WHERE p.titular_id IS NULL;

SET @existe_fk := (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productores' AND CONSTRAINT_NAME = 'fk_productores_titular'
);
SET @sql_fk := IF(
    @existe_fk = 0,
    'ALTER TABLE productores ADD CONSTRAINT fk_productores_titular FOREIGN KEY (titular_id) REFERENCES productores_titulares (id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'SELECT 1'
);
PREPARE adara_prod_fk FROM @sql_fk;
EXECUTE adara_prod_fk;
DEALLOCATE PREPARE adara_prod_fk;

SET @hay_nombre := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productores' AND INDEX_NAME = 'uq_productores_nombre'
);
SET @sql_nombre := IF(@hay_nombre > 0, 'ALTER TABLE productores DROP INDEX uq_productores_nombre', 'SELECT 1');
PREPARE adara_drop_nombre FROM @sql_nombre;
EXECUTE adara_drop_nombre;
DEALLOCATE PREPARE adara_drop_nombre;

SET @hay_doc := (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'productores' AND INDEX_NAME = 'uq_productores_documento'
);
SET @sql_doc := IF(@hay_doc > 0, 'ALTER TABLE productores DROP INDEX uq_productores_documento', 'SELECT 1');
PREPARE adara_drop_doc FROM @sql_doc;
EXECUTE adara_drop_doc;
DEALLOCATE PREPARE adara_drop_doc;
