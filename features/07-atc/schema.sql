-- Developed with the assistance of AI.
-- Feature 07-atc: ATC code type, curated ATC codes and the drug name to ATC
-- mapping table (D9). Data only; no OpenEMR core file changes.
--
-- Source of the codes and names:
-- WHO Collaborating Centre for Drug Statistics Methodology, ATC classification
-- index with DDDs, 2026 (index last updated 2026-01-20),
-- https://atcddd.fhi.no/atc_ddd_index/ . Codes and English names
-- are copied unchanged, as the Centre's terms require. Only the codes used by
-- the national guide examples and the Conectatón test collection are shipped;
-- the full index is licensed per organisation and must not be redistributed.
-- Administrators add other codes in Admin > Coding > Codes (code type ATC).
-- Checked 2026-12-08: A07CA00 (Postman example) is not in the index; oral
-- rehydration salts are the 4th level code A07CA.
--
-- OpenEMR SQL Upgrade syntax. Guarded blocks run once; the unguarded INSERTs
-- carry their own NOT EXISTS guard, so the file is safe to apply many times.
-- Never edit a block that has shipped; add a new guarded block instead.

-- ct_id starts at 900 so that a code type added later by an OpenEMR core
-- upgrade (core uses ids 1..114 today, one higher per new type) never collides
-- with ours. ct_drug=1 puts ATC in the medication issue code picker;
-- ct_nofs=1 keeps it off the Fee Sheet.
#IfNotRow code_types ct_key ATC
INSERT INTO `code_types` (`ct_key`, `ct_id`, `ct_seq`, `ct_mod`, `ct_just`, `ct_mask`, `ct_fee`, `ct_rel`, `ct_nofs`, `ct_diag`,
  `ct_active`, `ct_label`, `ct_external`, `ct_claim`, `ct_proc`, `ct_term`, `ct_problem`, `ct_drug`)
SELECT 'ATC', GREATEST(COALESCE(MAX(`ct_id`), 0) + 1, 900), COALESCE(MAX(`ct_seq`), 0) + 1, 0, '', '', 0, 0, 1, 0,
  1, 'ATC Medication', 0, 0, 0, 0, 0, 1
FROM `code_types`;
#EndIf

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'salbutamol', 'salbutamol', 'R03AC02', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'R03AC02');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'paracetamol', 'paracetamol', 'N02BE01', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'N02BE01');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'losartan', 'losartan', 'C09CA01', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'C09CA01');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'metformin', 'metformin', 'A10BA02', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'A10BA02');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'Oral rehydration salt formulations', 'Oral rehydration salt formulations', 'A07CA', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'A07CA');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'tamoxifen', 'tamoxifen', 'L02BA01', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'L02BA01');

INSERT INTO `codes` (`code_text`, `code_text_short`, `code`, `code_type`, `modifier`, `units`, `fee`, `superbill`, `related_code`, `taxrates`, `active`, `reportable`, `financial_reporting`, `revenue_code`)
SELECT 'amoxicillin', 'amoxicillin', 'J01CA04', ct.`ct_id`, '', 0, 0, '', '', '', 1, 0, 0, ''
FROM `code_types` ct WHERE ct.`ct_key` = 'ATC'
  AND NOT EXISTS (SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = 'J01CA04');

#IfNotTable paio_dor_atc_map
CREATE TABLE `paio_dor_atc_map` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `name_key` VARCHAR(191) NOT NULL COMMENT 'Drug name normalized by Atc\\DrugNameNormalizer: lower case, no accents, single spaces',
  `drug_name` VARCHAR(191) NOT NULL COMMENT 'Drug name as entered',
  `atc_code` VARCHAR(7) NOT NULL COMMENT 'ATC code, 4th level (5 characters) or 5th level (7 characters)',
  `atc_display` VARCHAR(255) NOT NULL COMMENT 'ATC name of the code, unchanged from the WHO index',
  `source` VARCHAR(16) NOT NULL DEFAULT 'user' COMMENT 'curated (shipped by the module) or user (added on site)',
  `created_by` INT NULL COMMENT 'users.id of the author; NULL for rows shipped by the module',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` INT NULL COMMENT 'users.id of the last editor',
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_name_key` (`name_key`),
  KEY `idx_atc_code` (`atc_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: drug name to ATC code for medications without a code (D9; module-owned, upgrade-safe)';
#EndIf

-- Curated mappings: the names used by the guide examples and the Conectatón
-- collection. name_key must equal DrugNameNormalizer::normalize(drug_name);
-- tests/Atc/AtcSchemaTest.php checks it.
INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'salbutamol', 'Salbutamol', 'R03AC02', 'salbutamol', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'salbutamol');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'salbutamol inhalado', 'Salbutamol inhalado', 'R03AC02', 'salbutamol', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'salbutamol inhalado');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'acetaminofen', 'Acetaminofén', 'N02BE01', 'paracetamol', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'acetaminofen');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'acetaminofen oral', 'Acetaminofén oral', 'N02BE01', 'paracetamol', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'acetaminofen oral');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'paracetamol', 'Paracetamol', 'N02BE01', 'paracetamol', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'paracetamol');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'losartan', 'Losartán', 'C09CA01', 'losartan', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'losartan');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'metformina', 'Metformina', 'A10BA02', 'metformin', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'metformina');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'sales de rehidratacion oral', 'Sales de rehidratación oral', 'A07CA', 'Oral rehydration salt formulations', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'sales de rehidratacion oral');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'tamoxifeno', 'Tamoxifeno', 'L02BA01', 'tamoxifen', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'tamoxifeno');

INSERT INTO `paio_dor_atc_map` (`name_key`, `drug_name`, `atc_code`, `atc_display`, `source`)
SELECT 'amoxicilina', 'Amoxicilina', 'J01CA04', 'amoxicillin', 'curated' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = 'amoxicilina');
