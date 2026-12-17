-- Pairs the Super Admin fixes in advance for an event ("X must be Y's
-- Santa"). The matching honours them and randomises everyone else.
CREATE TABLE IF NOT EXISTS secret_santa_fixed_pairs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    santa_user_id INT UNSIGNED NOT NULL,
    recipient_user_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssfp_event_santa (event_id, santa_user_id),
    UNIQUE KEY uq_ssfp_event_recipient (event_id, recipient_user_id),
    CONSTRAINT fk_ssfp_event FOREIGN KEY (event_id) REFERENCES secret_santa_events(id) ON DELETE CASCADE,
    CONSTRAINT fk_ssfp_santa FOREIGN KEY (santa_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ssfp_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_ssfp_not_self CHECK (santa_user_id <> recipient_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
