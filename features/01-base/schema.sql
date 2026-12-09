-- Developed with the assistance of AI.
-- Feature 01-base: tables every later feature relies on.
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true,
-- so the file is safe to apply on every install, enable and upgrade.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_audit
CREATE TABLE `paio_dor_audit` (
  `id` BIGINT(20) NOT NULL AUTO_INCREMENT,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `user_id` INT NULL COMMENT 'users.id of the actor, NULL for system actions',
  `action` VARCHAR(64) NOT NULL COMMENT 'Short verb, for example connection_test, settings_save',
  `pid` BIGINT(20) NULL COMMENT 'patient_data.pid when the action concerns a patient; no FK so the trail survives patient deletion',
  `target_id` VARCHAR(128) NULL COMMENT 'Platform id involved (index_id, bundle_id, document_id, mpi_patient_id); never a token',
  `outcome` VARCHAR(16) NOT NULL COMMENT 'ok or error',
  `message` VARCHAR(255) NULL COMMENT 'Short note, scrubbed of tokens and secrets',
  PRIMARY KEY (`id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_action` (`action`),
  KEY `idx_pid` (`pid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: audit trail of module actions (module-owned, upgrade-safe)';
#EndIf

#IfNotTable paio_dor_translation
CREATE TABLE `paio_dor_translation` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `cons_id` INT NOT NULL COMMENT 'lang_constants.cons_id of the English source',
  `lang_id` INT NOT NULL COMMENT 'lang_languages.lang_id',
  `definition` MEDIUMTEXT NOT NULL COMMENT 'Text last written by the module; a definition that still matches may be updated, one edited by a person is kept',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cons_lang` (`cons_id`, `lang_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: translations shipped by the module (module-owned, upgrade-safe)';
#EndIf
