-- For an existing XAMPP/MariaDB database. Back up first. No records are deleted.
USE mebillcal;
ALTER TABLE customers ADD COLUMN IF NOT EXISTS email VARCHAR(100), ADD COLUMN IF NOT EXISTS contact VARCHAR(20);
UPDATE customers c JOIN users u ON u.id = c.user_id
SET c.email = COALESCE(c.email, u.email), c.contact = COALESCE(c.contact, u.contact);
-- If this returns any rows, resolve duplicate links manually before adding the unique index.
SELECT user_id, COUNT(*) AS linked_customers FROM customers WHERE user_id IS NOT NULL GROUP BY user_id HAVING COUNT(*) > 1;
ALTER TABLE customers ADD UNIQUE INDEX IF NOT EXISTS unique_customer_user (user_id);
-- Existing addresses are preserved; correct any out-of-area address in Customers.
