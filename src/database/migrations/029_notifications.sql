-- In-app notifications (meeting events now, recommendations later). Run ONCE per database.
CREATE TABLE notifications (
    notification_id INT NOT NULL AUTO_INCREMENT,
    user_id INT NOT NULL,
    type VARCHAR(40) NOT NULL,
    title VARCHAR(150) NOT NULL,
    body VARCHAR(500) NOT NULL DEFAULT '',
    link VARCHAR(200) NULL DEFAULT NULL,
    dedupe_key VARCHAR(120) NULL DEFAULT NULL,
    created_at DATETIME NOT NULL,
    read_at DATETIME NULL DEFAULT NULL,
    dismissed_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (notification_id),
    UNIQUE KEY user_dedupe (user_id, dedupe_key),
    KEY user_recent (user_id, dismissed_at, created_at),
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
