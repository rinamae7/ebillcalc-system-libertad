# Auto-fill rate and standard bill numbers (incremental patch)
Prerequisite: the Reading Calculator update and its previous migrations are already installed. In particular, `migration_reading_calculator.sql` must have been imported. Use a recent backup of your project and database, and disable the scheduled email task. Confirm no active email worker or manual script is running. Ask other users to stop billing/payment activity during this maintenance.

1. Extract this patch and copy its contents into your **actual** project folder, replacing matching files. The latest screenshot shows `C:\xampp\htdocs\EBillCalcSystem_LibertadFINAL`. If yours differs, substitute your own folder. Keep private mail configuration and database credentials unchanged.
2. Start MySQL. Open CMD and run:
   ```bat
   cd /d C:\xampp\htdocs\EBillCalcSystem_LibertadFINAL
   C:\xampp\php\php.exe scripts\renumber_csv_bills.php --preview
   ```
   Review the CSV numbers, including any paid or pending bills. This does not change bill numbers. Old numbers may appear on previously issued receipts or emails. The next command changes identifiers only, keeping each bill ID, amount, payment and notification history. It records old/new numbers in `bill_number_history` for reconciliation. Do not run if your billing office requires original numbers to be immutable.
3. To apply, run:
   ```bat
   C:\xampp\php\php.exe scripts\renumber_csv_bills.php --apply
   ```
   Successful output lists each old number and its new sequential BILL number. Repeat preview to verify 0 remaining. Do not reimport database.sql. The script creates its mapping table automatically. It does not send emails or recalculate historical amounts. Previously delivered emails will retain the old number. If the sequence table is missing, import `migration_reading_calculator.sql` from the previous update and retry.
4. Start Apache and open Bills in the correct project URL. Press Ctrl+F5. Click Edit on an unpaid/overdue bill. For legacy imported bills, the rate defaults to 5.50 (the project's existing sample/default rate). For previously calculated bills, the saved positive rate is used. Review the tariff; change `DEFAULT_BILL_RATE` in `config/billing.php` if your approved tariff differs. The rate can also be adjusted in the form. Selecting a different customer opens their own editable bill; confirmation is shown only when form fields have changed. Missing raw meter readings cannot be inferred and must be supplied. For new bills, Generate Bill loads the available raw readings and default rate. The browser calculates charges; PHP validates and recalculates on Save Bill. Saving a legacy bill converts it to calculated; a correction reason is required, and a corrected email is queued when an earlier notice was sent. Paid or pending bills remain locked for financial edits.
5. Verify amounts, any historical reference mapping, and authorized recipients before resuming email. If your project was renamed, update Task Scheduler Actions > Program/script `C:\xampp\php\php.exe`, arguments `"C:\xampp\htdocs\EBillCalcSystem_LibertadFINAL\scripts\send_billing_emails.php" --run`, Start in `C:\xampp\htdocs\EBillCalcSystem_LibertadFINAL`. Run the worker with `--preview` first. Only enable after reviewing the queue and testing locally.

No CSV columns are added. PHP and JavaScript syntax and existing unit tests were checked; live MariaDB integration and browser behavior require local verification.
