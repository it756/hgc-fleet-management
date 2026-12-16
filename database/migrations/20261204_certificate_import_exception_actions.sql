-- Reviewer decisions for imported workbook exceptions. Source values stay in
-- certificate_sheet_register_values; this table records only the resolution.
CREATE TABLE IF NOT EXISTS certificate_import_exception_actions (
    exception_key CHAR(64) NOT NULL,
    workbook_sha256 CHAR(64) NOT NULL,
    exception_type ENUM('EXPIRY_CONFLICT','UNMATCHED_ASSET','INVALID_EXPIRY') NOT NULL,
    resolution_status ENUM('CORRECTED','IGNORED','ARCHIVED') NOT NULL,
    resolution_note VARCHAR(500) DEFAULT NULL,
    reviewed_by BIGINT UNSIGNED DEFAULT NULL,
    reviewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (exception_key),
    KEY idx_certificate_import_exception_history (workbook_sha256,resolution_status,reviewed_at),
    CONSTRAINT fk_certificate_import_exception_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
