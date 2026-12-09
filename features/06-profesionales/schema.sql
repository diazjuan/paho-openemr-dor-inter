-- Developed with the assistance of AI.
-- Feature 06-profesionales: DR practitioner data per OpenEMR user (D11, D12).
-- OpenEMR SQL Upgrade syntax. Statements outside an #If block run on every
-- apply, so the seed below carries its own NOT EXISTS guard.
-- Never edit a block that has shipped; add a new guarded block instead.

#IfNotTable paio_dor_practitioner
CREATE TABLE `paio_dor_practitioner` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT(20) NOT NULL COMMENT 'users.id; one profile per user',
  `id_type` VARCHAR(8) NULL COMMENT 'VSTipoIdentifProfDO code: CED, PAS or EX; NULL when not set',
  `id_value` VARCHAR(64) NULL COMMENT 'Identifier value; required when id_type is set',
  `specialty_code` VARCHAR(16) NULL COMMENT 'CSEspecialidadDO code; NULL means use the default specialty setting',
  `second_surname` VARCHAR(60) NULL COMMENT 'Second surname, sent in the SegundoApellidoDO extension (D12)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by` BIGINT(20) NULL COMMENT 'users.id of the last editor; NULL for the install seed',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_id` (`user_id`),
  CONSTRAINT `fk_paio_dor_practitioner_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='PAIO DOR: practitioner identifier, specialty and second surname (module-owned, upgrade-safe)';
#EndIf

-- Test data only: profiles for the local test doctors opsdoc01 to opsdoc10.
-- Identifier type EX with a test value in the style of the guide example
-- (EX-TEST-0001). The second surname is the last word of users.lname, which
-- holds both surnames for these test users; this split happens only here,
-- never at run time (D12). A user that already has a row is left alone, so a
-- rerun neither duplicates nor overwrites edits. Instances without these
-- usernames get no rows.
INSERT INTO `paio_dor_practitioner` (`user_id`, `id_type`, `id_value`, `specialty_code`, `second_surname`, `updated_by`) SELECT u.`id`, 'EX', s.`id_value`, s.`specialty_code`, IF(LOCATE(' ', TRIM(u.`lname`)) > 0, SUBSTRING_INDEX(TRIM(u.`lname`), ' ', -1), NULL), NULL FROM (SELECT 'opsdoc01' AS `username`, 'EX-TEST-0001' AS `id_value`, 'MG' AS `specialty_code` UNION ALL SELECT 'opsdoc02', 'EX-TEST-0002', 'MI' UNION ALL SELECT 'opsdoc03', 'EX-TEST-0003', 'PED' UNION ALL SELECT 'opsdoc04', 'EX-TEST-0004', 'GINOBS' UNION ALL SELECT 'opsdoc05', 'EX-TEST-0005', 'CARD' UNION ALL SELECT 'opsdoc06', 'EX-TEST-0006', 'MG' UNION ALL SELECT 'opsdoc07', 'EX-TEST-0007', 'ENF' UNION ALL SELECT 'opsdoc08', 'EX-TEST-0008', 'FARM' UNION ALL SELECT 'opsdoc09', 'EX-TEST-0009', 'MI' UNION ALL SELECT 'opsdoc10', 'EX-TEST-0010', 'PED') AS s INNER JOIN `users` u ON u.`username` = s.`username` WHERE NOT EXISTS (SELECT 1 FROM `paio_dor_practitioner` p WHERE p.`user_id` = u.`id`);
