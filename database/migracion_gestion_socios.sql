USE `mydb`;

CREATE TABLE IF NOT EXISTS `perfilCliente` (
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
    REFERENCES `cliente` (`idcliente`)
    ON DELETE CASCADE
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4;
