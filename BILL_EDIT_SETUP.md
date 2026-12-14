> **Superseded for CSV billing and calculation:** follow `READING_CALCULATOR_SETUP.md` for the current version. Older assessed-total instructions below are historical.

# EBillCalcLibertad — Bill correction update

## Update your existing installation (Windows/XAMPP)
1. Disable the email scheduled task temporarily in Task Scheduler and wait for an active run to finish. Back up your existing project and export your current `mebillcal` database from phpMyAdmin. Keep the private `C:\xampp\ebillcalc-mail.php` file in place. Do not copy Gmail credentials into the project.
2. Start Apache and MySQL. In phpMyAdmin select `mebillcal`, Import `migration_bill_edit.sql`, and verify that it finishes without errors. This migration extends the existing email event enum and adds `bill_edit_history`. It does not replace customers, bills, or payment records. It assumes the previous CSV and email migrations have already been installed. **Do not import database.sql into your existing database.**
3. Extract the patch ZIP into `C:\xampp\htdocs\EBillCalcLibertad` and replace the matching files (keep your existing config/db.php, vendor, uploads and other files). The full ZIP is provided separately as an updated source backup; use the patch for your live project. The example SMTP configuration contains placeholders only. Your private SMTP configuration outside htdocs stays unchanged.
4. Open Bill Management and press Ctrl+F5. Select an unpaid or overdue bill and click Edit. The customer and bill number remain fixed. For a CSV bill, enter the corrected assessed total and optional meter readings; no VAT is added. For a calculated bill, the original rate and 12% VAT calculation apply. Enter a correction reason and save. Paid and pending bills cannot be edited. Bills with recorded payments or pending/approved submissions are also protected. Duplicate customer/month combinations are rejected.
5. Check the updated bill. The `bill_edit_history` table holds old/new values, bill number, administrator ID, correction reason and timestamp. In phpMyAdmin, browse that table to review corrections. If an earlier bill/reminder email was sent, a corrected-bill email is queued. Existing pending notices read the latest bill details and obsolete reminders are superseded. No correction email is generated for a no-op edit. Existing notifications and payment history are retained. If a bill's due date changes, future reminder eligibility follows the new date.
6. Verify authorized recipient addresses before enabling sending. With MySQL running, in CMD:

   ```bat
   cd /d C:\xampp\htdocs\EBillCalcLibertad
   C:\xampp\php\php.exe scripts\send_billing_emails.php --preview
   ```

   Preview does not send emails; the app can still update overdue statuses. When ready to send real notifications, check private SMTP config has `enabled` set to true, then execute `C:\xampp\php\php.exe scripts\send_billing_emails.php --run`. Refresh Email Notifications and verify delivery in the intended inbox. Re-enable your existing Task Scheduler task (same path and --run argument). The SQL reserved alias CURRENT_USER was quoted in both queries in this update.

## Validation
PHP syntax validation of all application PHP files and Node syntax validation of app.js passed. Five PHP test suites passed, covering bill editing, CSV fields, customer validation, recipient selection, reminder scheduling and templates. A real MySQL/MariaDB server and SMTP delivery are not available in this environment, so test the migration, saving, payments and email delivery on your XAMPP installation before use. No live database was changed and no emails were sent here.
