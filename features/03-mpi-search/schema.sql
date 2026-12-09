-- Developed with the assistance of AI.
-- Feature 03-mpi-search: link between a PAIO chart and its MPI record.
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true,
-- so the file is safe to apply on every install, enable and upgrade.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_patient_link
CREATE TABLE `paio_dor_patient_link` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid of the PAIO chart; one link per chart',
  `identifier_system` VARCHAR(255) NOT NULL COMMENT 'National identifier system, for example https://digital.msp.gob.do/fhir/sid/cedula',
  `identifier_value` VARCHAR(64) NOT NULL COMMENT 'National identifier value as returned by the MPI',
  `identifier_type` VARCHAR(16) NULL COMMENT 'Identifier type code from VSTipoIdentifPacDO, for example CED',
  `mpi_patient_id` VARCHAR(64) NULL COMMENT 'MPI Patient.id; never a URL',
  `second_surname` VARCHAR(100) NULL COMMENT 'Second surname from the SegundoApellidoDO extension (D12); never split from the last name',
  `imported_by` INT NULL COMMENT 'users.id of the user who imported the chart',
  `imported_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Time of the import from the MPI',
  `last_compared_at` DATETIME NULL COMMENT 'Last demographics comparison with the MPI (D1)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pid` (`pid`),
  UNIQUE KEY `uq_identifier` (`identifier_system`, `identifier_value`),
  KEY `idx_mpi_patient_id` (`mpi_patient_id`),
  CONSTRAINT `fk_paio_dor_patient_link_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: PAIO chart to MPI patient link (module-owned, upgrade-safe)';
#EndIf
