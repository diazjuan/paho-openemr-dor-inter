-- Developed with the assistance of AI.
-- Feature 11-publish: one row per IPS publication attempt (ITI-65), success or error.
-- The four platform ids are kept in separate columns and never mixed
-- (spec "Identifier Rules"). No token, secret or request body is stored:
-- only a SHA-256 of the body sent, the parsed OperationOutcome issues and a
-- short message. Slice 13 fills replaced_index_id.
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_publication
CREATE TABLE `paio_dor_publication` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid of the published chart',
  `encounter` BIGINT(20) NULL COMMENT 'form_encounter.encounter open when publishing, checked against pid; NULL when none',
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Time the attempt started (server time)',
  `user_id` INT NULL COMMENT 'users.id of the clinician who pressed Publicar',
  `status` VARCHAR(16) NOT NULL COMMENT 'ok or error',
  `http_status` SMALLINT NOT NULL DEFAULT 0 COMMENT 'HTTP status of the ITI-65 answer; 0 when no answer arrived or nothing was sent',
  `index_id` VARCHAR(64) NULL COMMENT 'DocumentReference.id in the index registry',
  `bundle_id` VARCHAR(128) NULL COMMENT 'Bundle.id of the document in the repository',
  `document_id` VARCHAR(128) NULL COMMENT 'Mediator retrieval id (ITI-68), from content.attachment.url',
  `document_identifier` VARCHAR(64) NULL COMMENT 'Bundle.identifier.value of the document Bundle (UUID)',
  `master_identifier` VARCHAR(80) NULL COMMENT 'DocumentReference.masterIdentifier.value, urn:uuid:...',
  `replaced_index_id` VARCHAR(64) NULL COMMENT 'index_id of the earlier IPS this one replaces (relatesTo replaces, D7, slice 13)',
  `message` VARCHAR(255) NULL COMMENT 'Short English summary of the result; never a token or secret',
  `outcome_issues` TEXT NULL COMMENT 'JSON list of OperationOutcome issues (severity, code, diagnostics, expression), at most 50',
  `request_hash` CHAR(64) NULL COMMENT 'SHA-256 of the transaction body sent',
  `submit_key` CHAR(32) NULL COMMENT 'Random key of the Publicar form; a second POST with the same key is not sent again (double click)',
  `verify_status` VARCHAR(16) NULL COMMENT 'ok or error of the last Verificar (ITI-67 and ITI-68); NULL when never run',
  `verify_message` VARCHAR(255) NULL COMMENT 'Short English summary of the last Verificar',
  `verified_at` DATETIME NULL COMMENT 'Time of the last Verificar',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pid_attempted` (`pid`, `attempted_at`),
  KEY `idx_attempted` (`attempted_at`),
  KEY `idx_index_id` (`index_id`),
  UNIQUE KEY `uq_submit_key` (`submit_key`),
  CONSTRAINT `fk_paio_dor_publication_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: IPS publication history (module-owned, upgrade-safe)';
#EndIf
