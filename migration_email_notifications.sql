-- Safe to run on the existing mebillcal database. Does not replace existing data.
USE mebillcal;
CREATE TABLE IF NOT EXISTS email_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bill_id INT NOT NULL,
    customer_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    event_key VARCHAR(80) NOT NULL,
    event_type ENUM('new_bill','due_7','due_3','due_today','overdue','payment_confirmed','payment_rejected') NOT NULL,
    source_id INT DEFAULT NULL,
    due_date DATE DEFAULT NULL,
    status ENUM('queued','sent','failed','skipped') NOT NULL DEFAULT 'queued',
    attempts INT NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME DEFAULT NULL,
    last_error VARCHAR(255) DEFAULT NULL,
    UNIQUE KEY unique_notification (bill_id, event_key),
    KEY queue_lookup (status, next_attempt_at),
    FOREIGN KEY (bill_id) REFERENCES bills(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
