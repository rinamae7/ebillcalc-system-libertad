-- Back up your current database first. Run after the existing email/CSV migrations.
USE mebillcal;
ALTER TABLE email_notifications MODIFY event_type ENUM('new_bill','due_7','due_3','due_today','overdue','payment_confirmed','payment_rejected','bill_corrected') NOT NULL;
-- Keep an independent correction history even if a bill is later deleted.
CREATE TABLE IF NOT EXISTS bill_edit_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bill_id INT NOT NULL,
    bill_no VARCHAR(20) NOT NULL,
    admin_id INT NOT NULL,
    reason VARCHAR(255) NOT NULL,
    before_values LONGTEXT NOT NULL,
    after_values LONGTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY bill_history (bill_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
