-- Every manual change to a Secret Santa matching after it was generated
-- (replace, remove, swap), with what is needed to undo it.
CREATE TABLE IF NOT EXISTS secret_santa_change_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    action VARCHAR(20) NOT NULL,
    leaving_user_id INT UNSIGNED NULL,
    replacement_user_id INT UNSIGNED NULL,
    santa_user_id INT UNSIGNED NULL,
    recipient_user_id INT UNSIGNED NULL,
    source_audit_id BIGINT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    undone_at DATETIME NULL,
    undone_by INT UNSIGNED NULL,
    KEY idx_sscl_event (event_id),
    CONSTRAINT fk_sscl_event FOREIGN KEY (event_id) REFERENCES secret_santa_events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
