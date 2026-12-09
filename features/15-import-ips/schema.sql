-- Developed with the assistance of AI.
-- Feature 15-import-ips: items imported from a received IPS into the chart.
-- One row per (pid, document_id, resource_id). The unique key is what stops
-- an item from being imported twice, also on a double submit: the row is
-- claimed before the chart row is created (src/ImportIps/ImportItemRepository.php).
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_import_item
CREATE TABLE `paio_dor_import_item` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `pid` BIGINT(20) NOT NULL COMMENT 'patient_data.pid of the chart the item was imported into',
  `document_id` VARCHAR(128) NOT NULL COMMENT 'Mediator retrieval id (ITI-68) of the received IPS',
  `resource_id` VARCHAR(200) NOT NULL COMMENT 'Bundle entry fullUrl (or Type/id) of the resource inside the document',
  `resource_type` VARCHAR(32) NOT NULL COMMENT 'Condition, AllergyIntolerance or MedicationStatement',
  `source_code` VARCHAR(255) NULL COMMENT 'Coded value as stored in lists.diagnosis, for example ICD10:A97.9 or ATC:R03AC02; NULL for text only items',
  `list_id` BIGINT(20) NULL COMMENT 'lists.id created for the item; NULL only while the import of the item is running',
  `list_type` VARCHAR(32) NULL COMMENT 'lists.type: medical_problem, allergy or medication',
  `user_id` INT NULL COMMENT 'users.id of the clinician who imported the item',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pid_document_resource` (`pid`, `document_id`, `resource_id`),
  KEY `idx_list_id` (`list_id`),
  CONSTRAINT `fk_paio_dor_import_item_pid` FOREIGN KEY (`pid`) REFERENCES `patient_data` (`pid`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: IPS items imported into the chart (module-owned, upgrade-safe)';
#EndIf
