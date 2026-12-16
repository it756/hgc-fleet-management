BEGIN;
CREATE TABLE IF NOT EXISTS certificate_import_exception_actions (
  exception_key CHAR(64) PRIMARY KEY,
  workbook_sha256 CHAR(64) NOT NULL,
  exception_type TEXT NOT NULL CHECK (exception_type IN ('EXPIRY_CONFLICT','UNMATCHED_ASSET','INVALID_EXPIRY')),
  resolution_status TEXT NOT NULL CHECK (resolution_status IN ('CORRECTED','IGNORED','ARCHIVED')),
  resolution_note VARCHAR(500) DEFAULT NULL,
  reviewed_by BIGINT DEFAULT NULL REFERENCES users(id) ON DELETE SET NULL,
  reviewed_at TIMESTAMP WITHOUT TIME ZONE NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_certificate_import_exception_history
  ON certificate_import_exception_actions (workbook_sha256,resolution_status,reviewed_at);
COMMIT;
