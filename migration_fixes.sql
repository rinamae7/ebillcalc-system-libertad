-- ============================================================
--  E-BillCalc — migration for databases imported from the OLD database.sql
--  Safe to run more than once.  Run in phpMyAdmin (SQL tab) with the
--  'mebillcal' database selected, or:  mysql -u root < migration_fixes.sql
--  (Requires MariaDB 10.0+/XAMPP; on MySQL remove the "IF NOT EXISTS" in step 3.)
-- ============================================================
USE mebillcal;

-- 1) Bills need a 'pending' status (online payment waiting for admin approval).
--    Without it, submitting an online payment crashes with "Data truncated".
ALTER TABLE bills
  MODIFY status ENUM('unpaid','pending','paid','overdue') DEFAULT 'unpaid';

-- 2) Seeded accounts: the login page says Password@123 but the old hash was for "password".
UPDATE users SET password = '$2y$10$5OPZGK54PyLSFY8FAccZI.BZDhp7fRvjMkP.uLJKhSOr84uARlERy'
WHERE username IN ('admin','maria.santos','juan.dc','ana.reyes')
  AND password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

-- 3) Profile photo column + online-payment table (older databases may lack them)
ALTER TABLE users ADD COLUMN IF NOT EXISTS profile_photo VARCHAR(100) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS online_payment_submissions (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    bill_id        INT NOT NULL,
    customer_id    INT NOT NULL,
    amount_paid    DECIMAL(10,2) NOT NULL,
    payment_method ENUM('GCash','Bank Transfer') NOT NULL,
    reference_no   VARCHAR(100) NOT NULL,
    proof_image    LONGTEXT DEFAULT NULL,
    status         ENUM('pending','approved','rejected') DEFAULT 'pending',
    admin_note     VARCHAR(255) DEFAULT NULL,
    submitted_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at    TIMESTAMP NULL,
    reviewed_by    INT DEFAULT NULL,
    FOREIGN KEY (bill_id)     REFERENCES bills(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);

-- 4) Repair bills left in a broken state by the old online-payment bug (the submission was saved but the
--    bill's status update failed). A bill with a pending submission must itself be 'pending';
--    any bill with an empty status goes back to 'unpaid'.
UPDATE bills b SET b.status = 'pending'
WHERE (b.status IS NULL OR b.status = '' OR b.status IN ('unpaid','overdue'))
  AND EXISTS (SELECT 1 FROM online_payment_submissions s WHERE s.bill_id = b.id AND s.status = 'pending');
UPDATE bills SET status = 'unpaid' WHERE status IS NULL OR status = '';

-- 5) The old online_payment_requests table was never used by any page.
DROP TABLE IF EXISTS online_payment_requests;
