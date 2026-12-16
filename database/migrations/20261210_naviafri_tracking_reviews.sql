CREATE TABLE IF NOT EXISTS naviafri_match_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_vehicle_id VARCHAR(120) NOT NULL,
  registration VARCHAR(150) NOT NULL,
  provider_type VARCHAR(80) NOT NULL,
  issue_type ENUM('UNMATCHED','TYPE_CONFLICT','AMBIGUOUS','LINK_CONFLICT') NOT NULL,
  issue_detail VARCHAR(500) NOT NULL,
  candidate_asset_id BIGINT UNSIGNED DEFAULT NULL,
  review_status ENUM('PENDING','LINKED','IGNORED','RESOLVED') NOT NULL DEFAULT 'PENDING',
  first_seen_at DATETIME NOT NULL,
  last_seen_at DATETIME NOT NULL,
  reviewed_by BIGINT UNSIGNED DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_naviafri_review_vehicle_issue (provider_vehicle_id,issue_type),
  KEY idx_naviafri_review_status (review_status,last_seen_at),
  CONSTRAINT fk_naviafri_review_asset FOREIGN KEY (candidate_asset_id) REFERENCES assets(id) ON DELETE SET NULL,
  CONSTRAINT fk_naviafri_review_user FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

