SET NAMES utf8mb4;
USE `mydb`;

-- =====================================================
-- Agregar campo 'referencia' a pagos (si no existe)
-- =====================================================
ALTER TABLE `pagos`
  ADD COLUMN IF NOT EXISTS `referencia` VARCHAR(100) NULL AFTER `metodoPago`;

-- =====================================================
-- Procedimiento de respaldo (wrapper para mysqldump)
-- No ejecuta el dump en sí, pero registra la solicitud
-- =====================================================
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS sp_registrar_respaldo(
    IN p_archivo VARCHAR(255),
    IN p_usuario_idusuario INT
)
BEGIN
    CREATE TABLE IF NOT EXISTS `log_respaldos` (
        `idrespaldo` INT NOT NULL AUTO_INCREMENT,
        `archivo` VARCHAR(255) NOT NULL,
        `usuario_idusuario` INT NOT NULL,
        `fechaRespaldo` DATETIME NOT NULL DEFAULT NOW(),
        PRIMARY KEY (`idrespaldo`)
    ) ENGINE=InnoDB;

    INSERT INTO `log_respaldos` (`archivo`, `usuario_idusuario`)
    VALUES (p_archivo, p_usuario_idusuario);
END //
DELIMITER ;

-- =====================================================
-- Procedimiento de recuperación
-- =====================================================
DELIMITER //
CREATE PROCEDURE IF NOT EXISTS sp_recuperar_respaldo(
    IN p_archivo VARCHAR(255)
)
BEGIN
    -- Este procedimiento es un placeholder.
    -- La recuperación real se ejecuta desde PHP con mysql CLI.
    SELECT CONCAT('Para restaurar, ejecutar: mysql -u root mydb < ', p_archivo) AS instruccion;
END //
DELIMITER ;
