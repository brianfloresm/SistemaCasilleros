-- =====================================================================
--  Sistema Web de Control de Pagos de Alquiler de Casilleros
--  Base de datos: casilleros_db
--  Compatible con: MariaDB 10.4+ (XAMPP 8.2.12) / MySQL 5.7+ / 8.x
--  Colación: utf8mb4_unicode_ci   (NO usar utf8mb4_0900_ai_ci)
--  Dinero: DECIMAL(10,2) en todas las columnas monetarias (REQ-SIS-01)
-- =====================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
SET time_zone = '-04:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS casilleros_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE casilleros_db;

-- Reimportación limpia (orden inverso a las dependencias)
DROP TABLE IF EXISTS bitacora_pagos;
DROP TABLE IF EXISTS pagos;
DROP TABLE IF EXISTS alquileres;
DROP TABLE IF EXISTS casilleros;
DROP TABLE IF EXISTS estudiantes;
DROP TABLE IF EXISTS usuarios;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. usuarios  (autenticación y roles - REQ-SEG-01)
-- ---------------------------------------------------------------------
CREATE TABLE usuarios (
    id_usuario     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username       VARCHAR(50)  NOT NULL,
    password_hash  VARCHAR(255) NOT NULL,          -- password_hash() (bcrypt/argon)
    rol            ENUM('ADMIN','ESTUDIANTE') NOT NULL DEFAULT 'ESTUDIANTE',
    creado_en      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario),
    UNIQUE KEY uq_usuarios_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. estudiantes  (REQ-DOM-01 / CU-01)
-- ---------------------------------------------------------------------
CREATE TABLE estudiantes (
    id_estudiante    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    matricula        VARCHAR(20)  NOT NULL,
    nombre_completo  VARCHAR(150) NOT NULL,
    ci               VARCHAR(20)  NOT NULL,
    correo           VARCHAR(120) NOT NULL,
    telefono         VARCHAR(20)  NOT NULL,
    creado_en        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_estudiante),
    UNIQUE KEY uq_estudiantes_matricula (matricula),
    UNIQUE KEY uq_estudiantes_ci (ci)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. casilleros  (REQ-DOM-02 / CU-02)
-- ---------------------------------------------------------------------
CREATE TABLE casilleros (
    id_casillero    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    codigo          VARCHAR(20)   NOT NULL,
    ubicacion       VARCHAR(120)  NOT NULL,
    tarifa_mensual  DECIMAL(10,2) NOT NULL,
    estado          ENUM('Disponible','Ocupado','Mantenimiento') NOT NULL DEFAULT 'Disponible',
    PRIMARY KEY (id_casillero),
    UNIQUE KEY uq_casilleros_codigo (codigo),
    KEY idx_casilleros_estado (estado),
    CONSTRAINT chk_casilleros_tarifa CHECK (tarifa_mensual > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. alquileres  (asignación casillero -> estudiante)
--    monto_total = meses_contratados * tarifa_mensual (calculado con BCMath)
-- ---------------------------------------------------------------------
CREATE TABLE alquileres (
    id_alquiler        INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    id_estudiante      INT UNSIGNED      NOT NULL,
    id_casillero       INT UNSIGNED      NOT NULL,
    fecha_inicio       DATE              NOT NULL,
    fecha_fin          DATE              NOT NULL,
    meses_contratados  SMALLINT UNSIGNED NOT NULL,
    monto_total        DECIMAL(10,2)     NOT NULL,
    estado             ENUM('Activo','Pagado','Cancelado') NOT NULL DEFAULT 'Activo',
    creado_en          TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_alquiler),
    KEY idx_alquileres_estudiante (id_estudiante),
    KEY idx_alquileres_casillero (id_casillero),
    KEY idx_alquileres_estado (estado),
    CONSTRAINT fk_alquileres_estudiante FOREIGN KEY (id_estudiante)
        REFERENCES estudiantes (id_estudiante) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_alquileres_casillero FOREIGN KEY (id_casillero)
        REFERENCES casilleros (id_casillero) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_alquileres_meses  CHECK (meses_contratados > 0),
    CONSTRAINT chk_alquileres_monto  CHECK (monto_total >= 0),
    CONSTRAINT chk_alquileres_fechas CHECK (fecha_fin > fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. pagos  (REQ-DOM-03 / CU-03)
--    estado permite anular sin borrar: solo los 'Valido' suman a la deuda.
-- ---------------------------------------------------------------------
CREATE TABLE pagos (
    id_pago        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    id_alquiler    INT UNSIGNED  NOT NULL,
    id_usuario     INT UNSIGNED  NOT NULL,          -- quién registró el pago
    fecha_pago     DATE          NOT NULL,
    monto          DECIMAL(10,2) NOT NULL,
    metodo_pago    ENUM('Efectivo','Transferencia','Tarjeta','QR') NOT NULL,
    comprobante    VARCHAR(50)   NOT NULL,
    estado         ENUM('Valido','Anulado') NOT NULL DEFAULT 'Valido',
    registrado_en  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_pago),
    UNIQUE KEY uq_pagos_comprobante (comprobante),
    KEY idx_pagos_alquiler_estado (id_alquiler, estado),
    KEY idx_pagos_usuario (id_usuario),
    CONSTRAINT fk_pagos_alquiler FOREIGN KEY (id_alquiler)
        REFERENCES alquileres (id_alquiler) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pagos_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT chk_pagos_monto CHECK (monto > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. bitacora_pagos  (auditoría - REQ-SEG-01)
-- ---------------------------------------------------------------------
CREATE TABLE bitacora_pagos (
    id_bitacora  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario   INT UNSIGNED NOT NULL,
    id_pago      INT UNSIGNED NOT NULL,
    accion       VARCHAR(50)  NOT NULL,             -- p.ej. REGISTRO_PAGO, ANULACION_PAGO
    detalle      VARCHAR(255) NULL,
    ip_origen    VARCHAR(45)  NULL,                 -- IPv4 / IPv6
    fecha_hora   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_bitacora),
    KEY idx_bitacora_pago (id_pago),
    KEY idx_bitacora_usuario (id_usuario),
    KEY idx_bitacora_fecha (fecha_hora),
    CONSTRAINT fk_bitacora_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_bitacora_pago FOREIGN KEY (id_pago)
        REFERENCES pagos (id_pago) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Los usuarios iniciales se crean con public/setup_usuarios.php
-- (usa password_hash() real de PHP; nunca se guardan contraseñas en texto plano).
