-- MySQL Workbench Forward Engineering

SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;
SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- -----------------------------------------------------
-- Schema mydb
-- -----------------------------------------------------
CREATE SCHEMA IF NOT EXISTS `mydb` DEFAULT CHARACTER SET utf8 ;
USE `mydb` ;

-- -----------------------------------------------------
-- Table `mydb`.`roles`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`roles` (
  `idrole` INT NOT NULL AUTO_INCREMENT,
  `nombreRol` VARCHAR(45) NOT NULL,
  PRIMARY KEY (`idrole`),
  UNIQUE INDEX `idrole_UNIQUE` (`idrole` ASC))
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`usuario`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`usuario` (
  `idusuario` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  `correo` VARCHAR(100) NULL,
  `password` VARCHAR(255) NULL,
  `roles_idrole` INT NOT NULL,
  PRIMARY KEY (`idusuario`),
  UNIQUE INDEX `idusuario_UNIQUE` (`idusuario` ASC),
  INDEX `fk_usuario_roles_idx` (`roles_idrole` ASC),
  CONSTRAINT `fk_usuario_roles`
    FOREIGN KEY (`roles_idrole`)
    REFERENCES `mydb`.`roles` (`idrole`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`cliente`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`cliente` (
  `idcliente` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(45) NULL,
  `apellidos` VARCHAR(100) NULL,
  `telefono` VARCHAR(45) NULL,
  `correo` VARCHAR(45) NULL,
  `fechaRegistro` DATE NULL,
  `estado` VARCHAR(20) NULL,
  PRIMARY KEY (`idcliente`),
  UNIQUE INDEX `idcliente_UNIQUE` (`idcliente` ASC))
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`perfilCliente`
-- Datos complementarios del socio y registro físico opcional
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`perfilCliente` (
  `cliente_idcliente` INT NOT NULL,
  `foto` VARCHAR(255) NULL,
  `contactoEmergencia` VARCHAR(100) NULL,
  `telefonoEmergencia` VARCHAR(45) NULL,
  `relacionEmergencia` VARCHAR(45) NULL,
  `pesoKg` DECIMAL(5,2) NULL,
  `alturaCm` DECIMAL(5,2) NULL,
  `padecimientos` TEXT NULL,
  PRIMARY KEY (`cliente_idcliente`),
  CONSTRAINT `fk_perfilCliente_cliente`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `mydb`.`cliente` (`idcliente`)
    ON DELETE CASCADE
    ON UPDATE CASCADE)
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`planesMembresia`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`planesMembresia` (
  `idplan` INT NOT NULL AUTO_INCREMENT,
  `nombreplan` VARCHAR(45) NULL,
  `costo` DOUBLE NULL,
  `duracionDias` INT NULL,
  PRIMARY KEY (`idplan`),
  UNIQUE INDEX `idplan_UNIQUE` (`idplan` ASC))
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`membresia`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`membresia` (
  `idmembresia` INT NOT NULL AUTO_INCREMENT,
  `fechaInicio` DATE NULL,
  `fechaVencimiento` DATE NULL,
  `estadoMembresia` VARCHAR(20) NULL,
  `cliente_idcliente` INT NOT NULL,
  `planesMembresia_idplan` INT NOT NULL,
  PRIMARY KEY (`idmembresia`),
  UNIQUE INDEX `idmembresia_UNIQUE` (`idmembresia` ASC),
  INDEX `fk_membresia_cliente1_idx` (`cliente_idcliente` ASC),
  INDEX `fk_membresia_planesMembresia1_idx` (`planesMembresia_idplan` ASC),
  CONSTRAINT `fk_membresia_cliente1`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `mydb`.`cliente` (`idcliente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION,
  CONSTRAINT `fk_membresia_planesMembresia1`
    FOREIGN KEY (`planesMembresia_idplan`)
    REFERENCES `mydb`.`planesMembresia` (`idplan`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`asistencia`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`asistencia` (
  `idasistencia` INT NOT NULL AUTO_INCREMENT,
  `fechaHoraEntrada` DATETIME NULL,
  `cliente_idcliente` INT NOT NULL,
  PRIMARY KEY (`idasistencia`),
  INDEX `fk_asistencia_cliente1_idx` (`cliente_idcliente` ASC),
  CONSTRAINT `fk_asistencia_cliente1`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `mydb`.`cliente` (`idcliente`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;

-- -----------------------------------------------------
-- Table `mydb`.`pagos`
-- -----------------------------------------------------
CREATE TABLE IF NOT EXISTS `mydb`.`pagos` (
  `idpagos` INT NOT NULL AUTO_INCREMENT,
  `cliente_idcliente` INT NULL,
  `montoPagado` DOUBLE NULL,
  `fechaPago` DATE NULL,
  `metodoPago` VARCHAR(45) NULL,
  `usuario_idusuario` INT NOT NULL,
  PRIMARY KEY (`idpagos`),
  UNIQUE INDEX `idpagos_UNIQUE` (`idpagos` ASC),
  INDEX `fk_pagos_cliente_idx` (`cliente_idcliente` ASC),
  INDEX `fk_pagos_usuario1_idx` (`usuario_idusuario` ASC),
  CONSTRAINT `fk_pagos_cliente`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `mydb`.`cliente` (`idcliente`)
    ON DELETE SET NULL
    ON UPDATE CASCADE,
  CONSTRAINT `fk_pagos_usuario1`
    FOREIGN KEY (`usuario_idusuario`)
    REFERENCES `mydb`.`usuario` (`idusuario`)
    ON DELETE NO ACTION
    ON UPDATE NO ACTION)
ENGINE = InnoDB;

-- =====================================================
-- TABLA DE AUDITORÍA PARA PAGOS
-- =====================================================
CREATE TABLE IF NOT EXISTS `mydb`.`auditoria_pagos` (
  `idauditoria` INT NOT NULL AUTO_INCREMENT,
  `idpagos` INT NOT NULL,
  `montoPagado` DOUBLE NULL,
  `fechaPago` DATE NULL,
  `metodoPago` VARCHAR(45) NULL,
  `usuario_idusuario` INT NOT NULL,
  `accion` VARCHAR(20) NOT NULL,
  `fechaRegistroAuditoria` DATETIME NOT NULL,
  PRIMARY KEY (`idauditoria`)
) ENGINE = InnoDB;

-- =====================================================
-- TABLA DE LOG DE CAMBIOS DE MEMBRESÍA
-- =====================================================
CREATE TABLE IF NOT EXISTS `mydb`.`log_membresia` (
  `idlog` INT NOT NULL AUTO_INCREMENT,
  `idmembresia` INT NOT NULL,
  `cliente_idcliente` INT NOT NULL,
  `estadoAnterior` VARCHAR(20) NULL,
  `estadoNuevo` VARCHAR(20) NULL,
  `fechaCambio` DATETIME NOT NULL,
  PRIMARY KEY (`idlog`)
) ENGINE = InnoDB;

-- =====================================================
-- TRIGGERS
-- =====================================================

-- ---------------------------------------------------------
-- TRIGGER 1: Asignar fecha de registro automática al cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_cliente_fecha_registro
BEFORE INSERT ON `mydb`.`cliente`
FOR EACH ROW
BEGIN
    IF NEW.fechaRegistro IS NULL THEN
        SET NEW.fechaRegistro = CURDATE();
    END IF;
    -- Estado por defecto 'Activo'
    IF NEW.estado IS NULL THEN
        SET NEW.estado = 'Activo';
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 2: Calcular fecha de vencimiento de membresía
-- al insertar, basándose en la duración del plan
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_membresia_calcular_vencimiento
BEFORE INSERT ON `mydb`.`membresia`
FOR EACH ROW
BEGIN
    DECLARE v_duracion INT;

    -- Obtener la duración en días del plan seleccionado
    SELECT duracionDias INTO v_duracion
    FROM `mydb`.`planesMembresia`
    WHERE idplan = NEW.planesMembresia_idplan;

    -- Si no se proporcionó fecha de inicio, usar la fecha actual
    IF NEW.fechaInicio IS NULL THEN
        SET NEW.fechaInicio = CURDATE();
    END IF;

    -- Calcular fecha de vencimiento automáticamente
    IF v_duracion IS NOT NULL THEN
        SET NEW.fechaVencimiento = DATE_ADD(NEW.fechaInicio, INTERVAL v_duracion DAY);
    END IF;

    -- Estado por defecto 'Activa'
    IF NEW.estadoMembresia IS NULL THEN
        SET NEW.estadoMembresia = 'Activa';
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 3: Registrar en log cuando cambia el estado
-- de una membresía (UPDATE)
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_membresia_log_cambio_estado
AFTER UPDATE ON `mydb`.`membresia`
FOR EACH ROW
BEGIN
    IF OLD.estadoMembresia <> NEW.estadoMembresia THEN
        INSERT INTO `mydb`.`log_membresia`
            (idmembresia, cliente_idcliente, estadoAnterior, estadoNuevo, fechaCambio)
        VALUES
            (NEW.idmembresia, NEW.cliente_idcliente, OLD.estadoMembresia, NEW.estadoMembresia, NOW());
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 4: Validar que el cliente tenga membresía activa
-- antes de registrar asistencia
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_asistencia_validar_membresia
BEFORE INSERT ON `mydb`.`asistencia`
FOR EACH ROW
BEGIN
    DECLARE v_membresias_activas INT;

    -- Verificar si el cliente tiene al menos una membresía activa y vigente
    SELECT COUNT(*) INTO v_membresias_activas
    FROM `mydb`.`membresia`
    WHERE cliente_idcliente = NEW.cliente_idcliente
      AND estadoMembresia = 'Activa'
      AND fechaVencimiento >= CURDATE();

    IF v_membresias_activas = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: El cliente no tiene una membresía activa vigente. No se puede registrar asistencia.';
    END IF;

    -- Si no se proporcionó fecha/hora de entrada, usar la actual
    IF NEW.fechaHoraEntrada IS NULL THEN
        SET NEW.fechaHoraEntrada = NOW();
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 5: Asignar fecha de pago automáticamente
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_pagos_fecha_automatica
BEFORE INSERT ON `mydb`.`pagos`
FOR EACH ROW
BEGIN
    IF NEW.fechaPago IS NULL THEN
        SET NEW.fechaPago = CURDATE();
    END IF;

    -- Validar que el monto sea positivo
    IF NEW.montoPagado IS NOT NULL AND NEW.montoPagado <= 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: El monto del pago debe ser mayor a cero.';
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 6: Auditoría de pagos (registrar cada nuevo pago)
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_pagos_auditoria_insert
AFTER INSERT ON `mydb`.`pagos`
FOR EACH ROW
BEGIN
    INSERT INTO `mydb`.`auditoria_pagos`
        (idpagos, montoPagado, fechaPago, metodoPago, usuario_idusuario, accion, fechaRegistroAuditoria)
    VALUES
        (NEW.idpagos, NEW.montoPagado, NEW.fechaPago, NEW.metodoPago, NEW.usuario_idusuario, 'INSERT', NOW());
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 7: Auditoría de pagos (registrar eliminación)
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_pagos_auditoria_delete
AFTER DELETE ON `mydb`.`pagos`
FOR EACH ROW
BEGIN
    INSERT INTO `mydb`.`auditoria_pagos`
        (idpagos, montoPagado, fechaPago, metodoPago, usuario_idusuario, accion, fechaRegistroAuditoria)
    VALUES
        (OLD.idpagos, OLD.montoPagado, OLD.fechaPago, OLD.metodoPago, OLD.usuario_idusuario, 'DELETE', NOW());
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 8: Validar formato de correo del cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_cliente_validar_correo
BEFORE INSERT ON `mydb`.`cliente`
FOR EACH ROW
BEGIN
    IF NEW.correo IS NOT NULL AND NEW.correo NOT LIKE '%_@_%.__%' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: El formato del correo electrónico no es válido.';
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 9: Validar correo al actualizar cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_cliente_validar_correo_update
BEFORE UPDATE ON `mydb`.`cliente`
FOR EACH ROW
BEGIN
    IF NEW.correo IS NOT NULL AND NEW.correo NOT LIKE '%_@_%.__%' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: El formato del correo electrónico no es válido.';
    END IF;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- TRIGGER 10: Desactivar cliente cuando todas sus
-- membresías están vencidas
-- ---------------------------------------------------------
DELIMITER //
CREATE TRIGGER trg_membresia_desactivar_cliente
AFTER UPDATE ON `mydb`.`membresia`
FOR EACH ROW
BEGIN
    DECLARE v_activas INT;

    IF NEW.estadoMembresia = 'Vencida' OR NEW.estadoMembresia = 'Cancelada' THEN
        -- Contar membresías activas restantes del cliente
        SELECT COUNT(*) INTO v_activas
        FROM `mydb`.`membresia`
        WHERE cliente_idcliente = NEW.cliente_idcliente
          AND estadoMembresia = 'Activa';

        -- Si no quedan membresías activas, marcar cliente como Inactivo
        IF v_activas = 0 THEN
            UPDATE `mydb`.`cliente`
            SET estado = 'Inactivo'
            WHERE idcliente = NEW.cliente_idcliente;
        END IF;
    END IF;
END //
DELIMITER ;

-- =====================================================
-- FUNCIONES
-- =====================================================

-- ---------------------------------------------------------
-- FUNCIÓN 1: Obtener días restantes de membresía de un cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_dias_restantes_membresia(p_idcliente INT)
RETURNS INT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_dias INT;

    SELECT DATEDIFF(fechaVencimiento, CURDATE()) INTO v_dias
    FROM `mydb`.`membresia`
    WHERE cliente_idcliente = p_idcliente
      AND estadoMembresia = 'Activa'
    ORDER BY fechaVencimiento DESC
    LIMIT 1;

    IF v_dias IS NULL THEN
        SET v_dias = 0;
    END IF;

    RETURN v_dias;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 2: Verificar si un cliente tiene membresía activa
-- Retorna 1 (sí) o 0 (no)
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_cliente_tiene_membresia_activa(p_idcliente INT)
RETURNS TINYINT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_resultado TINYINT;

    SELECT COUNT(*) > 0 INTO v_resultado
    FROM `mydb`.`membresia`
    WHERE cliente_idcliente = p_idcliente
      AND estadoMembresia = 'Activa'
      AND fechaVencimiento >= CURDATE();

    RETURN v_resultado;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 3: Calcular el total de pagos de un usuario
-- en un rango de fechas
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_total_pagos_periodo(p_fecha_inicio DATE, p_fecha_fin DATE)
RETURNS DOUBLE
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_total DOUBLE;

    SELECT IFNULL(SUM(montoPagado), 0) INTO v_total
    FROM `mydb`.`pagos`
    WHERE fechaPago BETWEEN p_fecha_inicio AND p_fecha_fin;

    RETURN v_total;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 4: Contar asistencias de un cliente en el mes actual
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_asistencias_mes_actual(p_idcliente INT)
RETURNS INT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_asistencias INT;

    SELECT COUNT(*) INTO v_asistencias
    FROM `mydb`.`asistencia`
    WHERE cliente_idcliente = p_idcliente
      AND MONTH(fechaHoraEntrada) = MONTH(CURDATE())
      AND YEAR(fechaHoraEntrada) = YEAR(CURDATE());

    RETURN v_asistencias;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 5: Obtener el nombre completo de un cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_nombre_completo_cliente(p_idcliente INT)
RETURNS VARCHAR(150)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_nombre_completo VARCHAR(150);

    SELECT CONCAT(IFNULL(nombre, ''), ' ', IFNULL(apellidos, '')) INTO v_nombre_completo
    FROM `mydb`.`cliente`
    WHERE idcliente = p_idcliente;

    RETURN TRIM(v_nombre_completo);
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 6: Obtener el nombre del plan de membresía
-- activo de un cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_plan_activo_cliente(p_idcliente INT)
RETURNS VARCHAR(45)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_plan VARCHAR(45);

    SELECT pm.nombreplan INTO v_plan
    FROM `mydb`.`membresia` m
    INNER JOIN `mydb`.`planesMembresia` pm ON m.planesMembresia_idplan = pm.idplan
    WHERE m.cliente_idcliente = p_idcliente
      AND m.estadoMembresia = 'Activa'
    ORDER BY m.fechaVencimiento DESC
    LIMIT 1;

    IF v_plan IS NULL THEN
        SET v_plan = 'Sin plan activo';
    END IF;

    RETURN v_plan;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 7: Contar clientes activos en el gimnasio
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_total_clientes_activos()
RETURNS INT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_total INT;

    SELECT COUNT(*) INTO v_total
    FROM `mydb`.`cliente`
    WHERE estado = 'Activo';

    RETURN v_total;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- FUNCIÓN 8: Calcular ingresos totales del gimnasio
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_ingresos_totales()
RETURNS DOUBLE
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_total DOUBLE;

    SELECT IFNULL(SUM(montoPagado), 0) INTO v_total
    FROM `mydb`.`pagos`;

    RETURN v_total;
END //
DELIMITER ;

-- =====================================================
-- PROCEDIMIENTOS ALMACENADOS
-- =====================================================

-- ---------------------------------------------------------
-- PROCEDIMIENTO 1: Actualizar membresías vencidas
-- (Para ejecutar periódicamente)
-- ---------------------------------------------------------
DELIMITER //
CREATE PROCEDURE sp_actualizar_membresias_vencidas()
BEGIN
    UPDATE `mydb`.`membresia`
    SET estadoMembresia = 'Vencida'
    WHERE fechaVencimiento < CURDATE()
      AND estadoMembresia = 'Activa';
END //
DELIMITER ;

-- ---------------------------------------------------------
-- PROCEDIMIENTO 2: Reporte de asistencias por cliente
-- ---------------------------------------------------------
DELIMITER //
CREATE PROCEDURE sp_reporte_asistencias_cliente(IN p_idcliente INT)
BEGIN
    SELECT
        c.nombre,
        c.apellidos,
        a.fechaHoraEntrada,
        fn_plan_activo_cliente(c.idcliente) AS planActivo,
        fn_dias_restantes_membresia(c.idcliente) AS diasRestantes
    FROM `mydb`.`asistencia` a
    INNER JOIN `mydb`.`cliente` c ON a.cliente_idcliente = c.idcliente
    WHERE a.cliente_idcliente = p_idcliente
    ORDER BY a.fechaHoraEntrada DESC;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- PROCEDIMIENTO 3: Registrar nuevo cliente con membresía
-- ---------------------------------------------------------
DELIMITER //
CREATE PROCEDURE sp_registrar_cliente_con_membresia(
    IN p_nombre VARCHAR(45),
    IN p_apellidos VARCHAR(100),
    IN p_telefono VARCHAR(45),
    IN p_correo VARCHAR(45),
    IN p_idplan INT
)
BEGIN
    DECLARE v_idcliente INT;

    -- Insertar cliente (el trigger asigna fecha y estado)
    INSERT INTO `mydb`.`cliente` (nombre, apellidos, telefono, correo)
    VALUES (p_nombre, p_apellidos, p_telefono, p_correo);

    SET v_idcliente = LAST_INSERT_ID();

    -- Insertar membresía (el trigger calcula vencimiento y estado)
    INSERT INTO `mydb`.`membresia` (cliente_idcliente, planesMembresia_idplan)
    VALUES (v_idcliente, p_idplan);
END //
DELIMITER ;

-- =====================================================
-- EVENTOS PROGRAMADOS
-- =====================================================

-- Habilitar el programador de eventos de MySQL
SET GLOBAL event_scheduler = ON;

-- ---------------------------------------------------------
-- EVENTO: Caducar membresías vencidas todos los días
-- a medianoche automáticamente
-- ---------------------------------------------------------
DELIMITER //
CREATE EVENT IF NOT EXISTS evt_caducar_membresias_diario
ON SCHEDULE EVERY 1 DAY
STARTS CONCAT(CURDATE() + INTERVAL 1 DAY, ' 00:00:00')
DO
BEGIN
    CALL sp_actualizar_membresias_vencidas();
END //
DELIMITER ;

-- =====================================================
-- DATOS INICIALES: ROLES Y USUARIOS DE PRUEBA
-- =====================================================

-- ---------------------------------------------------------
-- Insertar los dos tipos de roles del sistema
-- ---------------------------------------------------------
INSERT INTO `mydb`.`roles` (`nombreRol`) VALUES ('Administrador');
INSERT INTO `mydb`.`roles` (`nombreRol`) VALUES ('Normal');

-- ---------------------------------------------------------
-- Usuario Administrador de prueba
-- Correo: admin@gimnasio.com
-- Contraseña en texto plano: Admin123!
-- (almacenada con SHA2-256 para seguridad básica)
-- ---------------------------------------------------------
INSERT INTO `mydb`.`usuario` (`nombre`, `correo`, `password`, `roles_idrole`)
VALUES (
    'Carlos Admin',
    'admin@gimnasio.com',
    SHA2('Admin123!', 256),
    1  -- idrole 1 = Administrador
);

-- ---------------------------------------------------------
-- Usuario Normal de prueba
-- Correo: usuario@gimnasio.com
-- Contraseña en texto plano: User123!
-- (almacenada con SHA2-256 para seguridad básica)
-- ---------------------------------------------------------
INSERT INTO `mydb`.`usuario` (`nombre`, `correo`, `password`, `roles_idrole`)
VALUES (
    'María Recepción',
    'usuario@gimnasio.com',
    SHA2('User123!', 256),
    2  -- idrole 2 = Normal
);

-- ---------------------------------------------------------
-- Procedimiento para autenticar un usuario (login)
-- Recibe correo y contraseña, retorna los datos si coinciden
-- ---------------------------------------------------------
DELIMITER //
CREATE PROCEDURE sp_login_usuario(
    IN p_correo VARCHAR(100),
    IN p_password VARCHAR(45)
)
BEGIN
    SELECT
        u.idusuario,
        u.nombre,
        u.correo,
        r.idrole,
        r.nombreRol
    FROM `mydb`.`usuario` u
    INNER JOIN `mydb`.`roles` r ON u.roles_idrole = r.idrole
    WHERE u.correo = p_correo
      AND u.password = SHA2(p_password, 256);
END //
DELIMITER ;

-- ---------------------------------------------------------
-- Procedimiento para registrar un nuevo usuario
-- Solo un Administrador debería poder ejecutar esto
-- ---------------------------------------------------------
DELIMITER //
CREATE PROCEDURE sp_registrar_usuario(
    IN p_nombre VARCHAR(100),
    IN p_correo VARCHAR(100),
    IN p_password VARCHAR(255),
    IN p_idrole INT
)
BEGIN
    DECLARE v_rol_existe INT;
    DECLARE v_correo_existe INT;

    -- Validar que el rol exista
    SELECT COUNT(*) INTO v_rol_existe
    FROM `mydb`.`roles`
    WHERE idrole = p_idrole;

    IF v_rol_existe = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: El rol especificado no existe.';
    END IF;

    -- Validar que el correo no esté duplicado
    SELECT COUNT(*) INTO v_correo_existe
    FROM `mydb`.`usuario`
    WHERE correo = p_correo;

    IF v_correo_existe > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Error: Ya existe un usuario con ese correo.';
    END IF;

    -- Insertar usuario con contraseña hasheada
    INSERT INTO `mydb`.`usuario` (`nombre`, `correo`, `password`, `roles_idrole`)
    VALUES (p_nombre, p_correo, SHA2(p_password, 256), p_idrole);

    SELECT LAST_INSERT_ID() AS idusuario_creado;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- Función para verificar si un usuario es Administrador
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_es_administrador(p_idusuario INT)
RETURNS TINYINT
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_es_admin TINYINT;

    SELECT (r.nombreRol = 'Administrador') INTO v_es_admin
    FROM `mydb`.`usuario` u
    INNER JOIN `mydb`.`roles` r ON u.roles_idrole = r.idrole
    WHERE u.idusuario = p_idusuario;

    IF v_es_admin IS NULL THEN
        SET v_es_admin = 0;
    END IF;

    RETURN v_es_admin;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- Función para obtener el rol de un usuario
-- ---------------------------------------------------------
DELIMITER //
CREATE FUNCTION fn_obtener_rol_usuario(p_idusuario INT)
RETURNS VARCHAR(45)
DETERMINISTIC
READS SQL DATA
BEGIN
    DECLARE v_rol VARCHAR(45);

    SELECT r.nombreRol INTO v_rol
    FROM `mydb`.`usuario` u
    INNER JOIN `mydb`.`roles` r ON u.roles_idrole = r.idrole
    WHERE u.idusuario = p_idusuario;

    IF v_rol IS NULL THEN
        SET v_rol = 'Desconocido';
    END IF;

    RETURN v_rol;
END //
DELIMITER ;

-- ---------------------------------------------------------
-- Vista para consultar usuarios con su rol fácilmente
-- ---------------------------------------------------------
CREATE OR REPLACE VIEW `mydb`.`vw_usuarios_con_rol` AS
SELECT
    u.idusuario,
    u.nombre,
    u.correo,
    r.idrole,
    r.nombreRol
FROM `mydb`.`usuario` u
INNER JOIN `mydb`.`roles` r ON u.roles_idrole = r.idrole;

SET SQL_MODE=@OLD_SQL_MODE;
SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;