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
