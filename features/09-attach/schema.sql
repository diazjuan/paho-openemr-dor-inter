-- Developed with the assistance of AI.
-- Feature 09-attach: received documents saved to the chart, start of each
-- care for the "Nuevo" marker, and the default Documents category.
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_attachment
CREATE TABLE `paio_dor_attachment` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid of the chart the document was attached to',
  `document_id` VARCHAR(128) NOT NULL COMMENT 'Mediator retrieval id (ITI-68) of the received document',
  `kind` VARCHAR(16) NOT NULL COMMENT 'pdf (PDF carried by the document) or summary (generated from the document)',
  `openemr_document_id` INT NULL COMMENT 'documents.id written by the OpenEMR document service; NULL while the save runs',
  `category_id` INT NULL COMMENT 'categories.id the file was saved in',
  `file_name` VARCHAR(255) NULL COMMENT 'File name shown in the patient Documents',
  `user_id` INT NULL COMMENT 'users.id of the clinician who attached it',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pid_document_kind` (`pid`, `document_id`, `kind`),
  KEY `idx_document_id` (`document_id`),
  CONSTRAINT `fk_paio_dor_attachment_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: received documents attached to the chart, once per kind (module-owned, upgrade-safe)';
#EndIf

#IfNotTable paio_dor_care_start
CREATE TABLE `paio_dor_care_start` (
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid opened with Abrir',
  `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Last Abrir of this chart; documents first listed at or after it are new',
  `user_id` INT NULL COMMENT 'users.id of the clinician who opened the chart',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`pid`),
  CONSTRAINT `fk_paio_dor_care_start_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: start of the current care per chart, drives the Nuevo marker (module-owned, upgrade-safe)';
#EndIf

-- Default value of setting documents_category. Same nested-set insert as the
-- core upgrade scripts use for their own categories (7_0_1-to-7_0_2, Invoices).
-- A different category name set later is created at run time by
-- DocumentCategoryService.
#IfNotRow categories name Red Nacional
INSERT INTO categories(`id`, `name`, `value`, `parent`, `lft`, `rght`, `aco_spec`) SELECT (SELECT MAX(id) FROM categories) + 1, 'Red Nacional', '', 1, rght, rght + 1, 'patients|docs' FROM categories WHERE name = 'Categories';
UPDATE categories SET rght = rght + 2 WHERE name = 'Categories';
UPDATE categories_seq SET id = (SELECT MAX(id) FROM categories);
#EndIf
