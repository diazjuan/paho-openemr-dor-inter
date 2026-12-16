-- Developed with the assistance of AI.
-- Feature 25-case-reports: the publication history keeps the type of each document, so a case
-- notification (ECR) or an oncology document (ONCO) is never taken as the IPS an IPS replaces.
-- Rows written before this block are patient summaries (IPS).
-- OpenEMR SQL Upgrade syntax: each block runs only when its guard is true.

#IfMissingColumn paio_dor_publication doc_type
ALTER TABLE `paio_dor_publication` ADD COLUMN `doc_type` VARCHAR(8) NOT NULL DEFAULT 'IPS' COMMENT 'IPS, ECR (case notification) or ONCO (oncology document)' AFTER `pid`;
#EndIf
