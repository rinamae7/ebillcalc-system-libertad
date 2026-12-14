-- Run after migration_customer_import.sql and migration_email_notifications.sql.
-- Preserves all existing records; allows a customer without a login to receive bills.
USE mebillcal;
ALTER TABLE email_notifications MODIFY user_id INT DEFAULT NULL;
