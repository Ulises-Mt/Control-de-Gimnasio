USE `mydb`;

-- Ejecuta este script una sola vez en instalaciones existentes.
ALTER TABLE `pagos`
  ADD COLUMN `cliente_idcliente` INT NULL AFTER `idpagos`,
  ADD INDEX `fk_pagos_cliente_idx` (`cliente_idcliente` ASC),
  ADD CONSTRAINT `fk_pagos_cliente`
    FOREIGN KEY (`cliente_idcliente`)
    REFERENCES `cliente` (`idcliente`)
    ON DELETE SET NULL
    ON UPDATE CASCADE;
