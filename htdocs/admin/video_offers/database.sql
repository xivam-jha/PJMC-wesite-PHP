CREATE TABLE IF NOT EXISTS dashboard_video_offers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    poster VARCHAR(255) NOT NULL,
    video VARCHAR(255) NOT NULL,
    voice VARCHAR(255) NULL,

    target_type ENUM('all','class','student') NOT NULL DEFAULT 'all',
    target_value TEXT NULL,

    show_from DATETIME NULL,
    show_until DATETIME NULL,

    display_delay_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 10,

    frequency_type ENUM('every_login','once','daily','every_hours')
        NOT NULL DEFAULT 'daily',
    frequency_value INT UNSIGNED NULL,

    display_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,

    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    KEY idx_active_schedule (is_active, show_from, show_until),
    KEY idx_display_order (display_order),
    KEY idx_target_type (target_type)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
