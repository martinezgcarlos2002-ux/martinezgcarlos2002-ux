-- ADARA · Migración de producción de la base maestra
-- Base: u980302731_master (selecciónala en phpMyAdmin antes de ejecutar).
-- No la ejecutes sobre la base de un cliente.
--
-- Une 007 (auditoría y bitácora), 008 (suscripciones, contrato y tickets)
-- y 009 (billetera, suspensión, Binance/Otros y avisos). La 009 va incluida
-- porque el PHP de este paquete lee esas columnas; sin ella el panel maestro
-- no abre.
--
-- Idempotente. En phpMyAdmin deja el delimitador en ; (estos triggers no usan BEGIN).
-- No ejecutes sql/master/006_hostinger_master.sql sobre esta base: ya existe
-- y ese archivo inserta el propietario.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 007 · Auditoría inmutable y bitácora
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS soporte_auditoria (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_maestro        INT UNSIGNED    NOT NULL,
    id_cliente        INT UNSIGNED    NULL,
    accion_realizada  VARCHAR(500)    NOT NULL,
    fecha_hora        DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    direccion_ip      VARCHAR(45)     NOT NULL,
    PRIMARY KEY (id),
    KEY ix_soporte_auditoria_fecha (fecha_hora),
    KEY ix_soporte_auditoria_maestro (id_maestro, fecha_hora),
    CONSTRAINT fk_soporte_auditoria_maestro
        FOREIGN KEY (id_maestro) REFERENCES super_admins (id),
    CONSTRAINT fk_soporte_auditoria_cliente
        FOREIGN KEY (id_cliente) REFERENCES clientes_saas (id),
    CONSTRAINT ck_soporte_auditoria_accion CHECK (CHAR_LENGTH(accion_realizada) BETWEEN 1 AND 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS soporte_bitacora (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_maestro         INT UNSIGNED    NOT NULL,
    id_cliente         INT UNSIGNED    NOT NULL,
    descripcion_tarea  VARCHAR(500)    NOT NULL,
    estado_tarea       ENUM('en_curso', 'resuelta', 'en_espera') NOT NULL,
    fecha              DATE            NOT NULL,
    PRIMARY KEY (id),
    KEY ix_soporte_bitacora_fecha (fecha, id_maestro),
    CONSTRAINT fk_soporte_bitacora_maestro
        FOREIGN KEY (id_maestro) REFERENCES super_admins (id),
    CONSTRAINT fk_soporte_bitacora_cliente
        FOREIGN KEY (id_cliente) REFERENCES clientes_saas (id),
    CONSTRAINT ck_soporte_bitacora_texto CHECK (CHAR_LENGTH(descripcion_tarea) BETWEEN 8 AND 500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS trg_soporte_auditoria_no_update;
DROP TRIGGER IF EXISTS trg_soporte_auditoria_no_delete;
DROP TRIGGER IF EXISTS trg_soporte_bitacora_no_update;
DROP TRIGGER IF EXISTS trg_soporte_bitacora_no_delete;

CREATE TRIGGER trg_soporte_auditoria_no_update
    BEFORE UPDATE ON soporte_auditoria FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'soporte_auditoria es de solo inserción.';

CREATE TRIGGER trg_soporte_auditoria_no_delete
    BEFORE DELETE ON soporte_auditoria FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'soporte_auditoria es de solo inserción.';

CREATE TRIGGER trg_soporte_bitacora_no_update
    BEFORE UPDATE ON soporte_bitacora FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'soporte_bitacora es de solo inserción: no se edita ni se borra.';

CREATE TRIGGER trg_soporte_bitacora_no_delete
    BEFORE DELETE ON soporte_bitacora FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'soporte_bitacora es de solo inserción: no se edita ni se borra.';

-- ---------------------------------------------------------------------------
-- 008 · Contrato aceptado, suscripciones y tickets
-- ---------------------------------------------------------------------------

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clientes_saas' AND COLUMN_NAME = 'contrato_aceptado') = 0,
    'ALTER TABLE clientes_saas ADD COLUMN contrato_aceptado TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_aceptacion_contrato',
    'SELECT 1'
);
PREPARE adara_contrato FROM @sql;
EXECUTE adara_contrato;
DEALLOCATE PREPARE adara_contrato;

UPDATE clientes_saas
SET contrato_aceptado = 1
WHERE contrato_aceptado = 0
  AND fecha_aceptacion_contrato IS NOT NULL;

CREATE TABLE IF NOT EXISTS saas_suscripciones (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_cliente      INT UNSIGNED    NOT NULL,
    tarifa_usd      DECIMAL(12,2)   NOT NULL,
    dia_inicio      DATE            NOT NULL,
    dia_corte       DATE            NOT NULL,
    modo_pago       ENUM('efectivo','transferencia','pago_movil','zelle') NOT NULL,
    referencia      VARCHAR(80)     NULL,
    fecha_pago      DATE            NOT NULL,
    tasa_bcv_dia    DECIMAL(12,4)   NULL,
    registrado_por  INT UNSIGNED    NOT NULL,
    creado_en       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_saas_suscripciones_cliente (id_cliente, id),
    CONSTRAINT fk_saas_suscripciones_cliente
        FOREIGN KEY (id_cliente) REFERENCES clientes_saas (id),
    CONSTRAINT fk_saas_suscripciones_maestro
        FOREIGN KEY (registrado_por) REFERENCES super_admins (id),
    CONSTRAINT ck_saas_suscripciones_tarifa CHECK (tarifa_usd > 0),
    CONSTRAINT ck_saas_suscripciones_periodo CHECK (dia_corte >= dia_inicio),
    CONSTRAINT ck_saas_suscripciones_tasa CHECK (tasa_bcv_dia IS NULL OR tasa_bcv_dia > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saas_tickets_soporte (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_cliente          INT UNSIGNED    NOT NULL,
    id_usuario_cliente  INT UNSIGNED    NOT NULL,
    asunto              VARCHAR(140)    NOT NULL,
    tipo_solicitud      ENUM('falla_critica','asistencia','sugerencia') NOT NULL,
    descripcion         VARCHAR(2000)   NOT NULL,
    estado              ENUM('nuevo','pendiente','en_atencion','cerrado') NOT NULL DEFAULT 'nuevo',
    fecha_creacion      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_saas_tickets_estado (estado, fecha_creacion),
    KEY ix_saas_tickets_cliente (id_cliente, fecha_creacion),
    CONSTRAINT fk_saas_tickets_cliente
        FOREIGN KEY (id_cliente) REFERENCES clientes_saas (id),
    CONSTRAINT ck_saas_tickets_asunto CHECK (CHAR_LENGTH(asunto) BETWEEN 4 AND 140),
    CONSTRAINT ck_saas_tickets_texto CHECK (CHAR_LENGTH(descripcion) BETWEEN 10 AND 2000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 009 · Billetera, suspensión, detalle de pago y avisos de vencimiento
-- ---------------------------------------------------------------------------

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clientes_saas' AND COLUMN_NAME = 'saldo_a_favor') = 0,
    'ALTER TABLE clientes_saas ADD COLUMN saldo_a_favor DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER contrato_aceptado',
    'SELECT 1'
);
PREPARE adara_saldo FROM @sql;
EXECUTE adara_saldo;
DEALLOCATE PREPARE adara_saldo;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clientes_saas' AND COLUMN_NAME = 'estado_suscripcion') = 0,
    'ALTER TABLE clientes_saas ADD COLUMN estado_suscripcion ENUM(''activa'',''Suspendido'') NOT NULL DEFAULT ''activa'' AFTER saldo_a_favor',
    'SELECT 1'
);
PREPARE adara_estado_sus FROM @sql;
EXECUTE adara_estado_sus;
DEALLOCATE PREPARE adara_estado_sus;

ALTER TABLE saas_suscripciones
    MODIFY modo_pago ENUM('efectivo','transferencia','pago_movil','zelle','binance','otros') NOT NULL;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saas_suscripciones' AND COLUMN_NAME = 'monto_pagado') = 0,
    'ALTER TABLE saas_suscripciones ADD COLUMN monto_pagado DECIMAL(12,2) NULL AFTER tarifa_usd',
    'SELECT 1'
);
PREPARE adara_monto FROM @sql;
EXECUTE adara_monto;
DEALLOCATE PREPARE adara_monto;

UPDATE saas_suscripciones SET monto_pagado = tarifa_usd WHERE monto_pagado IS NULL;

ALTER TABLE saas_suscripciones
    MODIFY monto_pagado DECIMAL(12,2) NOT NULL;

SET @sql := IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saas_suscripciones' AND COLUMN_NAME = 'descripcion_pago') = 0,
    'ALTER TABLE saas_suscripciones ADD COLUMN descripcion_pago VARCHAR(500) NULL AFTER referencia',
    'SELECT 1'
);
PREPARE adara_desc_pago FROM @sql;
EXECUTE adara_desc_pago;
DEALLOCATE PREPARE adara_desc_pago;

CREATE TABLE IF NOT EXISTS cliente_notificaciones (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_cliente  INT UNSIGNED    NOT NULL,
    mensaje     VARCHAR(255)    NOT NULL,
    leido       TINYINT(1)      NOT NULL DEFAULT 0,
    fecha       DATE            NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cliente_notificaciones (id_cliente, fecha, mensaje),
    KEY ix_cliente_notificaciones_leido (id_cliente, leido, fecha),
    CONSTRAINT fk_cliente_notificaciones_cliente
        FOREIGN KEY (id_cliente) REFERENCES clientes_saas (id),
    CONSTRAINT ck_cliente_notificaciones_mensaje CHECK (CHAR_LENGTH(mensaje) BETWEEN 1 AND 255)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
