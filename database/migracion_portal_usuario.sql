SET NAMES utf8mb4;
USE `mydb`;

-- =====================================================
-- Correo de recuperación en perfilCliente
-- =====================================================
ALTER TABLE `perfilCliente`
  ADD COLUMN IF NOT EXISTS `correoRecuperacion` VARCHAR(100) NULL AFTER `padecimientos`;

-- =====================================================
-- Beneficios opcionales en planesMembresia
-- =====================================================
ALTER TABLE `planesMembresia`
  ADD COLUMN IF NOT EXISTS `beneficios` TEXT NULL AFTER `duracionDias`;

-- =====================================================
-- Tabla de anuncios del gimnasio (Aviso Rápido)
-- =====================================================
CREATE TABLE IF NOT EXISTS `anuncios_gimnasio` (
  `idanuncio` INT NOT NULL AUTO_INCREMENT,
  `titulo` VARCHAR(120) NOT NULL,
  `mensaje` TEXT NOT NULL,
  `tipo` VARCHAR(20) NOT NULL DEFAULT 'info',
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `fechaPublicacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idanuncio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `anuncios_gimnasio` (`titulo`, `mensaje`, `tipo`, `activo`)
SELECT 'Horario de atención', 'Lunes a viernes de 6:00 a 22:00 h · Sábados y domingos de 7:00 a 16:00 h.', 'info', 1
WHERE NOT EXISTS (SELECT 1 FROM `anuncios_gimnasio` LIMIT 1);

INSERT INTO `anuncios_gimnasio` (`titulo`, `mensaje`, `tipo`, `activo`)
SELECT 'Mantenimiento preventivo', 'El área de regaderas tendrá mantenimiento este domingo de 14:00 a 16:00 h.', 'aviso', 1
WHERE (SELECT COUNT(*) FROM `anuncios_gimnasio`) < 2;

-- =====================================================
-- Tabla de solicitudes de renovación o cambio de plan
-- =====================================================
CREATE TABLE IF NOT EXISTS `solicitudes_membresia` (
  `idsolicitud` INT NOT NULL AUTO_INCREMENT,
  `cliente_idcliente` INT NOT NULL,
  `planesMembresia_idplan` INT NOT NULL,
  `tipoSolicitud` VARCHAR(30) NOT NULL,
  `comentario` VARCHAR(255) NULL,
  `estado` VARCHAR(20) NOT NULL DEFAULT 'Pendiente',
  `fechaSolicitud` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`idsolicitud`),
  INDEX `fk_solicitud_cliente_idx` (`cliente_idcliente` ASC),
  INDEX `fk_solicitud_plan_idx` (`planesMembresia_idplan` ASC),
  CONSTRAINT `fk_solicitud_cliente`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `cliente` (`idcliente`)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT `fk_solicitud_plan`
    FOREIGN KEY (`planesMembresia_idplan`)
    REFERENCES `planesMembresia` (`idplan`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
