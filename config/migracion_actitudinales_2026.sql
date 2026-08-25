-- Migración Incremental: Mejoras Actitudinales 2026
-- Liceo Técnico Puente Ñuble
-- No destructivo, compatible con MariaDB/MySQL

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;

-- 1. Agregar columna 'asincronico' a la tabla 'alumnos' si no existe
SET @dbname = DATABASE();
SET @tablename = "alumnos";
SET @columnname = "asincronico";
SET @preparedStatement = (SELECT IF(
  (
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
    WHERE
      TABLE_SCHEMA = @dbname
      AND TABLE_NAME = @tablename
      AND COLUMN_NAME = @columnname
  ) > 0,
  "SELECT 1",
  "ALTER TABLE alumnos ADD COLUMN asincronico tinyint(1) NOT NULL DEFAULT 0 AFTER estado;"
));
PREPARE alterIfNotExists FROM @preparedStatement;
EXECUTE alterIfNotExists;
DEALLOCATE PREPARE alterIfNotExists;

-- 2. Crear tabla de historial de estados para estudiantes
CREATE TABLE IF NOT EXISTS `historial_estado_estudiantes` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_alumno` int(11) NOT NULL,
  `estado_anterior` tinyint(1) DEFAULT NULL,
  `estado_nuevo` tinyint(1) NOT NULL,
  `asincronico_anterior` tinyint(1) DEFAULT NULL,
  `asincronico_nuevo` tinyint(1) NOT NULL DEFAULT 0,
  `motivo` varchar(255) DEFAULT NULL,
  `id_usuario_admin` int(11) NOT NULL,
  `fecha_cambio` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  KEY `idx_historial_estudiante_alumno` (`id_alumno`),
  KEY `idx_historial_estudiante_admin` (`id_usuario_admin`),
  KEY `idx_historial_estudiante_fecha` (`fecha_cambio`),
  CONSTRAINT `fk_historial_estudiante_alumno` FOREIGN KEY (`id_alumno`) REFERENCES `alumnos` (`id_alumno`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Crear tabla de historial de estados para funcionarios/profesores
CREATE TABLE IF NOT EXISTS `historial_estado_funcionarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `id_profesor` int(11) DEFAULT NULL,
  `id_usuario` int(11) DEFAULT NULL,
  `estado_anterior` tinyint(1) DEFAULT NULL,
  `estado_nuevo` tinyint(1) NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `id_usuario_admin` int(11) NOT NULL,
  `fecha_cambio` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  KEY `idx_historial_func_profesor` (`id_profesor`),
  KEY `idx_historial_func_usuario` (`id_usuario`),
  KEY `idx_historial_func_admin` (`id_usuario_admin`),
  KEY `idx_historial_func_fecha` (`fecha_cambio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. Crear tabla de configuración de recordatorio mensual a docentes
CREATE TABLE IF NOT EXISTS `configuracion_recordatorio_mensual` (
  `id` int(11) NOT NULL PRIMARY KEY,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `destinatario` varchar(180) NOT NULL DEFAULT 'profesores@liceotecnicopuentenuble.cl',
  `remitente` varchar(180) NOT NULL DEFAULT 'actitudinal@liceotecnicopuentenuble.cl',
  `asunto` varchar(255) NOT NULL DEFAULT 'Recordatorio Actitudinales',
  `mensaje` text NOT NULL,
  `dia_mes` int(11) NOT NULL DEFAULT 25,
  `hora` time NOT NULL DEFAULT '09:00:00',
  `actualizado_por` int(11) DEFAULT NULL,
  `actualizado_en` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Insertar configuración por defecto para el recordatorio
INSERT IGNORE INTO `configuracion_recordatorio_mensual`
  (`id`, `activo`, `destinatario`, `remitente`, `asunto`, `mensaje`, `dia_mes`, `hora`)
VALUES (
  1,
  1,
  'profesores@liceotecnicopuentenuble.cl',
  'actitudinal@liceotecnicopuentenuble.cl',
  'Recordatorio Actitudinales',
  'Estimados(as):\n\nEsperando que se encuentren bien, les recordamos realizar oportunamente el ingreso de las evaluaciones actitudinales correspondientes al periodo actual.\n\nAgradecemos desde ya su compromiso y colaboración.\n\nSaludos cordiales.',
  25,
  '09:00:00'
);

-- 5. Crear tabla de log de envío de recordatorios a docentes
CREATE TABLE IF NOT EXISTS `log_recordatorio_docentes` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `periodo_mes` varchar(7) NOT NULL, -- Formato YYYY-MM
  `destinatario` varchar(180) NOT NULL,
  `asunto` varchar(255) NOT NULL,
  `resultado` enum('exito','error') NOT NULL,
  `mensaje_error` text DEFAULT NULL,
  `modo` enum('cron','manual','prueba') NOT NULL DEFAULT 'cron',
  `ejecutado_por` int(11) DEFAULT NULL,
  `fecha_envio` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  KEY `idx_log_rec_periodo` (`periodo_mes`),
  KEY `idx_log_rec_fecha` (`fecha_envio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;
