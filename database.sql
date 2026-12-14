-- ============================================================
--  E-BillCalc System — Database Schema
--  Import via phpMyAdmin (Import tab) or:  mysql -u root < database.sql
--  Default password for ALL seeded accounts: Password@123
--    admin / maria.santos / juan.dc / ana.reyes
-- ============================================================
--  Already imported an older version of this file?
--  Do NOT re-import. Run migration_fixes.sql instead.
-- ============================================================

CREATE DATABASE IF NOT EXISTS mebillcal CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mebillcal;

CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(50)  UNIQUE NOT NULL,
    password   VARCHAR(255) NOT NULL,
    full_name  VARCHAR(100) NOT NULL,
    email      VARCHAR(100),
    contact    VARCHAR(20),
    role       ENUM('admin','user') DEFAULT 'user',
    status     ENUM('active','inactive') DEFAULT 'active',
    profile_photo VARCHAR(100) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customers (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    user_id      INT DEFAULT NULL,
    account_no   VARCHAR(20) UNIQUE NOT NULL,
    meter_no     VARCHAR(20) UNIQUE NOT NULL,
    full_name    VARCHAR(100) NOT NULL,
    address      TEXT,
    email        VARCHAR(100),
    contact      VARCHAR(20),
    UNIQUE KEY unique_customer_user (user_id),
    service_type ENUM('Residential','Commercial') DEFAULT 'Residential',
    status       ENUM('active','inactive') DEFAULT 'active',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- NOTE: 'pending' = customer submitted an online payment, waiting for admin approval.
CREATE TABLE IF NOT EXISTS bills (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    customer_id   INT NOT NULL,
    bill_no       VARCHAR(20) UNIQUE NOT NULL,
    billing_month VARCHAR(20) NOT NULL,
    prev_reading  DECIMAL(10,2) NULL,
    curr_reading  DECIMAL(10,2) NULL,
    consumption   DECIMAL(10,2) NULL,
    rate          DECIMAL(10,2) NULL DEFAULT 5.50,
    base_charge   DECIMAL(10,2) NULL,
    vat           DECIMAL(10,2) NULL,
    total_amount  DECIMAL(10,2) NOT NULL,
    due_date      DATE NOT NULL,
    status        ENUM('unpaid','pending','paid','overdue') DEFAULT 'unpaid',
    bill_source   ENUM('calculated','csv') NOT NULL DEFAULT 'calculated',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_customer_month (customer_id, billing_month),
    FOREIGN KEY (customer_id) REFERENCES customers(id)
);

CREATE TABLE IF NOT EXISTS payments (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    bill_id        INT NOT NULL,
    customer_id    INT NOT NULL,
    or_no          VARCHAR(20) UNIQUE NOT NULL,
    amount_paid    DECIMAL(10,2) NOT NULL,
    payment_date   DATE NOT NULL,
    payment_method ENUM('Cash','GCash','Bank Transfer') DEFAULT 'Cash',
    created_by     INT DEFAULT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bill_id)     REFERENCES bills(id),
    FOREIGN KEY (customer_id) REFERENCES customers(id),
    FOREIGN KEY (created_by)  REFERENCES users(id) ON DELETE SET NULL
);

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

CREATE TABLE IF NOT EXISTS email_notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bill_id INT NOT NULL,
    customer_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    event_key VARCHAR(80) NOT NULL,
    event_type ENUM('new_bill','due_7','due_3','due_today','overdue','payment_confirmed','payment_rejected','bill_corrected') NOT NULL,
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

-- Seed data (password for every account below: Password@123)
INSERT INTO users (username, password, full_name, email, contact, role) VALUES
('admin',        '$2y$10$5OPZGK54PyLSFY8FAccZI.BZDhp7fRvjMkP.uLJKhSOr84uARlERy', 'Admin User',     'admin@ebillcalc.com', '09171234567', 'admin'),
('maria.santos', '$2y$10$5OPZGK54PyLSFY8FAccZI.BZDhp7fRvjMkP.uLJKhSOr84uARlERy', 'Maria Santos',   'maria@email.com',     '09181234567', 'user'),
('juan.dc',      '$2y$10$5OPZGK54PyLSFY8FAccZI.BZDhp7fRvjMkP.uLJKhSOr84uARlERy', 'Juan Dela Cruz', 'juan@email.com',      '09191234567', 'user'),
('ana.reyes',    '$2y$10$5OPZGK54PyLSFY8FAccZI.BZDhp7fRvjMkP.uLJKhSOr84uARlERy', 'Ana Reyes',      'ana@email.com',       '09201234567', 'user');

INSERT INTO customers (user_id, account_no, meter_no, full_name, address, service_type) VALUES
(2, 'ACC-001', 'MTR-001', 'Maria Santos',   'Purok 1, Libertad, Hilongos, Leyte',    'Residential'),
(3, 'ACC-002', 'MTR-002', 'Juan Dela Cruz', 'Purok 2, Libertad, Hilongos, Leyte', 'Residential'),
(4, 'ACC-003', 'MTR-003', 'Ana Reyes',      'Purok 3, Libertad, Hilongos, Leyte',       'Commercial');

UPDATE customers c JOIN users u ON u.id = c.user_id SET c.email = u.email, c.contact = u.contact;

-- One bill per customer for each month from June through November 2026.
-- June-October bills are paid; November bills are due November 15, 2026.
INSERT INTO bills (customer_id, bill_no, billing_month, prev_reading, curr_reading, consumption, rate, base_charge, vat, total_amount, due_date, status) VALUES
(1, 'BILL-001', 'June 2026',      1234, 1494, 260, 5.50, 1430.00, 171.60, 1601.60, '2026-06-15', 'paid'),
(1, 'BILL-002', 'July 2026',      1494, 1769, 275, 5.50, 1512.50, 181.50, 1694.00, '2026-07-15', 'paid'),
(1, 'BILL-003', 'August 2026',    1769, 2059, 290, 5.50, 1595.00, 191.40, 1786.40, '2026-08-15', 'paid'),
(1, 'BILL-004', 'September 2026', 2059, 2364, 305, 5.50, 1677.50, 201.30, 1878.80, '2026-09-15', 'paid'),
(1, 'BILL-005', 'October 2026',   2364, 2684, 320, 5.50, 1760.00, 211.20, 1971.20, '2026-10-15', 'paid'),
(1, 'BILL-006', 'November 2026',  2684, 3019, 335, 5.50, 1842.50, 221.10, 2063.60, '2026-11-15', 'unpaid'),
(2, 'BILL-007', 'June 2026',       430,  630, 200, 5.50, 1100.00, 132.00, 1232.00, '2026-06-15', 'paid'),
(2, 'BILL-008', 'July 2026',       630,  840, 210, 5.50, 1155.00, 138.60, 1293.60, '2026-07-15', 'paid'),
(2, 'BILL-009', 'August 2026',     840, 1060, 220, 5.50, 1210.00, 145.20, 1355.20, '2026-08-15', 'paid'),
(2, 'BILL-010', 'September 2026', 1060, 1290, 230, 5.50, 1265.00, 151.80, 1416.80, '2026-09-15', 'paid'),
(2, 'BILL-011', 'October 2026',   1290, 1530, 240, 5.50, 1320.00, 158.40, 1478.40, '2026-10-15', 'paid'),
(2, 'BILL-012', 'November 2026',  1530, 1780, 250, 5.50, 1375.00, 165.00, 1540.00, '2026-11-15', 'unpaid'),
(3, 'BILL-013', 'June 2026',      2100, 2460, 360, 5.50, 1980.00, 237.60, 2217.60, '2026-06-15', 'paid'),
(3, 'BILL-014', 'July 2026',      2460, 2830, 370, 5.50, 2035.00, 244.20, 2279.20, '2026-07-15', 'paid'),
(3, 'BILL-015', 'August 2026',    2830, 3210, 380, 5.50, 2090.00, 250.80, 2340.80, '2026-08-15', 'paid'),
(3, 'BILL-016', 'September 2026', 3210, 3600, 390, 5.50, 2145.00, 257.40, 2402.40, '2026-09-15', 'paid'),
(3, 'BILL-017', 'October 2026',   3600, 4000, 400, 5.50, 2200.00, 264.00, 2464.00, '2026-10-15', 'paid'),
(3, 'BILL-018', 'November 2026',  4000, 4410, 410, 5.50, 2255.00, 270.60, 2525.60, '2026-11-15', 'unpaid');

INSERT INTO payments (bill_id, customer_id, or_no, amount_paid, payment_date, payment_method, created_by) VALUES
(1,  1, 'OR-001', 1601.60, '2026-06-10', 'Cash',           1),
(2,  1, 'OR-002', 1694.00, '2026-07-10', 'GCash',          1),
(3,  1, 'OR-003', 1786.40, '2026-08-10', 'Cash',           1),
(4,  1, 'OR-004', 1878.80, '2026-09-10', 'Bank Transfer', 1),
(5,  1, 'OR-005', 1971.20, '2026-10-10', 'Cash',           1),
(7,  2, 'OR-006', 1232.00, '2026-06-10', 'Cash',           1),
(8,  2, 'OR-007', 1293.60, '2026-07-10', 'GCash',          1),
(9,  2, 'OR-008', 1355.20, '2026-08-10', 'Cash',           1),
(10, 2, 'OR-009', 1416.80, '2026-09-10', 'Bank Transfer', 1),
(11, 2, 'OR-010', 1478.40, '2026-10-10', 'Cash',           1),
(13, 3, 'OR-011', 2217.60, '2026-06-10', 'Cash',           1),
(14, 3, 'OR-012', 2279.20, '2026-07-10', 'GCash',          1),
(15, 3, 'OR-013', 2340.80, '2026-08-10', 'Cash',           1),
(16, 3, 'OR-014', 2402.40, '2026-09-10', 'Bank Transfer', 1),
(17, 3, 'OR-015', 2464.00, '2026-10-10', 'Cash',           1);

-- Run after previous migrations, on a backed-up existing database.
USE mebillcal;
CREATE TABLE IF NOT EXISTS meter_reading_imports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  billing_month VARCHAR(20) NOT NULL,
  prev_reading DECIMAL(10,2) NOT NULL,
  curr_reading DECIMAL(10,2) NOT NULL,
  due_date DATE NOT NULL,
  generated_bill_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_reading_month (customer_id,billing_month),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (generated_bill_id) REFERENCES bills(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bill_number_sequence (
  id INT PRIMARY KEY,
  last_number BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
INSERT INTO bill_number_sequence (id,last_number)
SELECT 1, COALESCE(MAX(CAST(SUBSTRING(bill_no,6) AS UNSIGNED)),0)
FROM bills WHERE bill_no REGEXP '^BILL-[0-9]+$'
ON DUPLICATE KEY UPDATE last_number=GREATEST(last_number,VALUES(last_number));
-- Existing bills, payments and notifications are intentionally left unchanged.
