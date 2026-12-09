-- Developed with the assistance of AI.
-- Feature 08-documents: network documents listed for each PAIO chart.
-- One row per (pid, document_id). Slice 09 reads first_seen_at for "Nuevo".
-- The four platform ids are kept in separate columns and never mixed
-- (spec "Identifier Rules"); mpi_patient_id stays in paio_dor_patient_link.
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_document_seen
CREATE TABLE `paio_dor_document_seen` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid of the chart the list was opened for',
  `document_id` VARCHAR(128) NOT NULL COMMENT 'Mediator retrieval id (ITI-68), taken from content.attachment.url; 40 characters on the DR platform',
  `index_id` VARCHAR(64) NULL COMMENT 'DocumentReference.id in the index registry (ITI-67)',
  `bundle_id` VARCHAR(128) NULL COMMENT 'Bundle.id of the document in the repository, known after the first retrieve',
  `type_code` VARCHAR(32) NULL COMMENT 'LOINC code of DocumentReference.type, for example 11502-2',
  `status` VARCHAR(32) NULL COMMENT 'DocumentReference.status: current, superseded or entered-in-error',
  `issuing_org` VARCHAR(255) NULL COMMENT 'Issuing organization name, from the index or from the document custodian',
  `document_date` DATETIME NULL COMMENT 'DocumentReference.date converted to server time',
  `first_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'First time this document was listed for this chart',
  `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Last time this document was listed for this chart',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pid_document` (`pid`, `document_id`),
  KEY `idx_document_id` (`document_id`),
  CONSTRAINT `fk_paio_dor_document_seen_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: network documents listed per chart (module-owned, upgrade-safe)';
#EndIf
