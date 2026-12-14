-- Existing database: back up first. No data is deleted.
USE mebillcal;
ALTER TABLE bills
  MODIFY prev_reading DECIMAL(10,2) NULL,
  MODIFY curr_reading DECIMAL(10,2) NULL,
  MODIFY consumption DECIMAL(10,2) NULL,
  MODIFY rate DECIMAL(10,2) NULL DEFAULT 5.50,
  MODIFY base_charge DECIMAL(10,2) NULL,
  MODIFY vat DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS bill_source ENUM('calculated','csv') NOT NULL DEFAULT 'calculated';
-- Ensure older installations also enforce one bill per customer/month.
-- If duplicate records already exist, resolve them manually before retrying.
ALTER TABLE bills ADD UNIQUE INDEX IF NOT EXISTS unique_customer_month (customer_id, billing_month);
