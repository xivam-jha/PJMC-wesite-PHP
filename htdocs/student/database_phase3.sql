CREATE TABLE IF NOT EXISTS dashboard_video_offer_views (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id INT UNSIGNED NOT NULL,
    student_id INT NOT NULL,
    login_key VARCHAR(128) NULL,

    shown_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    played_at DATETIME NULL,
    completed_at DATETIME NULL,
    closed_at DATETIME NULL,

    PRIMARY KEY (id),
    KEY idx_offer_student (offer_id, student_id),
    KEY idx_student_offer (student_id, offer_id),
    KEY idx_student_shown (student_id, shown_at),
    KEY idx_login_offer (login_key, offer_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
