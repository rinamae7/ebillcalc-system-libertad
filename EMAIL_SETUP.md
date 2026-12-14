# E-BillCalc – Automated Email Notifications

**Latest instructions:** follow `START_REAL_EMAILS.md` for the Libertad version, real-bill sending, and the additional `migration_live_email.sql` migration.

## 1. Back up and install the updated project

1. Back up your original `EBillCalcLibertad` folder and export `mebillcal` in phpMyAdmin.
2. Extract the updated ZIP into `C:\xampp\htdocs\` so the folder is `C:\xampp\htdocs\EBillCalcLibertad`. If your existing system has uploaded photos or custom settings, preserve those files and your existing `config/db.php` credentials. Do not overwrite live data.
3. Start Apache and MySQL in XAMPP. Open `http://localhost/phpmyadmin`, select `mebillcal`, then import **migration_email_notifications.sql**. This creates only the new table. Do NOT import `database.sql` again into an existing database. For a fresh installation, `database.sql` already includes the table.

## 2. Install PHPMailer

Install Composer for Windows from https://getcomposer.org/download/ if it is not installed. Select your XAMPP PHP executable during setup. Open a new Command Prompt and run:

```bat
cd /d C:\xampp\htdocs\EBillCalcLibertad
composer require phpmailer/phpmailer
```

Composer downloads PHPMailer into `vendor/`; retain the bundled/installed vendor directory, or run Composer if it is missing. Ensure the XAMPP PHP extensions `openssl` and `mysqli` are enabled. The project assumes PHP 8+.

## 3. Set up the sender Gmail account

Use a dedicated project Gmail account. Enable 2-Step Verification at https://myaccount.google.com/security, then create an App Password at https://myaccount.google.com/apppasswords (if eligible). Some managed accounts or security settings do not permit app passwords; use an eligible sender account or configure a compatible SMTP service instead.

Copy `config\mail.example.php` to **C:\xampp\ebillcalc-mail.php** (outside the web root). Edit the copy only:

```php
<?php
return [
    'enabled' => false,
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'YOUR_PROJECT_GMAIL@gmail.com',
    'app_password' => 'YOUR_GOOGLE_APP_PASSWORD',
    'from_name' => 'E-BillCalc System',
    'test_recipient' => 'YOUR_OWN_EMAIL@gmail.com',
];
```

Keep this file private. Do not share credentials, put the file in htdocs, or upload it with your project. For nonstandard installation locations, set the `EBILLCALC_MAIL_CONFIG` environment variable to the private config file's full path. The scheduled task's Windows account must have read access to that file.

## 4. Test safely before enabling automation

In Command Prompt:

```bat
cd /d C:\xampp\htdocs\EBillCalcLibertad
C:\xampp\php\php.exe tests\email_templates_test.php
C:\xampp\php\php.exe scripts\send_billing_emails.php --test
C:\xampp\php\php.exe scripts\send_billing_emails.php --preview
```

`--test` sends a connection-check message only to `test_recipient`, even while automation is disabled. `--bill BILL-NUMBER` sends a real selected payable bill to its registered recipient. It does not use customer data. Check your inbox and spam. `--preview` lists reminder candidates and queue counts without sending or queuing emails (the original app's overdue-status update still runs).

**Important:** Existing sample accounts have addresses like `maria@email.com`, which may belong to real unrelated people. Before enabling automation, replace or clear ALL sample addresses in Admin > Users or customer Profile. Only use authorized, verified recipient addresses. The system checks email syntax, but does not verify ownership. For a defense demo, use your own email on a test customer, and clear other sample email addresses. Do not use real billing information without authorization.

Generate a new test bill due three days from today. Run `--preview` again. It should show a new-bill queue item and a due_3 candidate. Then set `'enabled' => true` in your private config and run:

```bat
C:\xampp\php\php.exe scripts\send_billing_emails.php --run
```

The worker may send both the new bill notice and a due reminder if a newly generated bill is already within seven days. Run it again to check that successful notifications are not repeated. Submit a test online payment and leave it pending: no due reminders should be sent for that bill. Approve the payment and run the worker again to check receipt confirmation. For rejection, test on a separate pending submission. Open phpMyAdmin > mebillcal > email_notifications to inspect the results.

## 5. Make it automatic on Windows

1. Open Task Scheduler and choose **Create Task**. Name it `E-BillCalc Email Notifications`.
2. Create a daily trigger starting at a convenient time (e.g. 8:00 AM), repeat every 5 minutes for a duration of Indefinitely (or 1 day on versions without that choice).
3. Add a Start a program action:
   - Program/script: `C:\xampp\php\php.exe`
   - Add arguments: `"C:\xampp\htdocs\EBillCalcLibertad\scripts\send_billing_emails.php" --run`
   - Start in: `C:\xampp\htdocs\EBillCalcLibertad`
4. Choose the Windows account with access to the private config; configure Run whether user is logged on or not if appropriate. Under Settings, choose Do not start a new instance if already running; optionally enable Run task as soon as possible after a scheduled start is missed.
5. Save, then right-click the task and Run. Check Last Run Result and the database log.

MySQL, the computer and internet must be available. Apache is needed for the web app but not the CLI worker. This cannot send while the PC is off. For a live deployment, use a continuously running server and cron or another scheduler. Example Linux cron (adjust PHP, project and config paths):

```cron
*/5 * * * * EBILLCALC_MAIL_CONFIG=/etc/ebillcalc-mail.php /usr/bin/php /var/www/EBillCalcLibertad/scripts/send_billing_emails.php --run
```

## 6. What is implemented

- New bill: queued when the admin successfully creates a bill for an active customer.
- Due reminder: once per bill and due date in each window (7–4 days, 3–1 days, due today, overdue). If the PC misses a window, the next available applicable stage is used. Overdue reminders are one-time, not daily spam.
- Payment confirmation: queued for recorded manual payments and approved online payments, including the receipt number and amount paid.
- Payment rejection: queued when a rejected online submission reopens the bill. The recipient is directed to the system to review the reason.
- Reminders exclude paid and pending bills, inactive customers and inactive/non-customer user accounts. The worker rechecks the current status and customer association before sending. A changed due date creates a new reminder schedule. It skips stale events.
- Failed email attempts are retried after 30 minutes, up to five attempts. `sent` means the SMTP server accepted the message, not a guarantee of inbox delivery. The unique key and worker lock prevent ordinary repeated sends; an abrupt crash between SMTP acceptance and logging can still cause a duplicate.
- The worker uses `users.email` for an active linked customer account, or `customers.email` for an unlinked customer. Admin > Email Notifications displays the delivery log.
- Event queue writes are best-effort after billing/payment success. If the migration is missing or a database error occurs, normal billing continues and the queue error is written to the PHP error log. Run the migration before generating test bills. Preexisting bills do not receive retroactive new-bill notices or payment confirmations, but eligible unpaid bills can receive reminders.

## 7. Files added/modified

Added: `migration_email_notifications.sql`, `config/mail.example.php`, `includes/email_queue.php`, `includes/email_templates.php`, `scripts/send_billing_emails.php`, `tests/email_templates_test.php`, `EMAIL_SETUP.md`.

Modified: `ajax/bills.php`, `ajax/payments.php`, `database.sql`. Existing pages and CSS remain unchanged.

Validation performed: PHP syntax checks across the project and unit tests for reminder windows/email templates. No live MySQL/Gmail credentials or PHPMailer installation were available in the build environment; run the integration steps above on your XAMPP installation before final defense. This is an extension of a classroom application, not a production security audit.

References: https://github.com/PHPMailer/PHPMailer ; https://support.google.com/accounts/answer/185833
