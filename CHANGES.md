# Fixes applied

## How to set up
1. Start Apache + MySQL (XAMPP). Put this folder in `htdocs`.
2. **New install:** phpMyAdmin → Import → `database.sql`.
   **Already imported the old file?** Don't re-import — run `migration_fixes.sql` (SQL tab, database `mebillcal`).
3. Open `http://localhost/<folder>/login.php` — all seeded accounts use **Password@123**
   (`admin`, `maria.santos`, `juan.dc`, `ana.reyes`).
4. `config/db.php` = DB credentials (default root / no password / `mebillcal`).

## What was broken -> fixed
| Problem | Fix |
|---|---|
| Login with the password shown on the page (`Password@123`) always failed (hashes were for `password`) | New hashes in `database.sql` / `migration_fixes.sql` |
| `ajax/customers.php` was a **0-byte file** -> Customers page empty / every action failed | Written (list, get, add, edit, delete, auto account/meter numbers, validation) |
| `ajax/location.php` and `ajax/profile.php` didn't exist -> address picker, profile edit, password change, photo upload all failed | Both created |
| PHP 8.1+ throws mysqli exceptions -> blank HTTP 500 on any DB error (duplicate username, etc.) | `mysqli_report(OFF)` in `config/db.php`; connection error is now readable |
| Online payment crashed: code set bill status `'pending'` but the column didn't allow it (left a half-saved submission) | Added `pending` to the ENUM; submission + status update now in one transaction |
| `includes/db.php` pointed to a non-existent DB (`electricity_db`); `functions.php` redeclared `requireAdmin()` | Removed unused/conflicting `includes/db.php`, `functions.php`, `head.php`, `scripts.php` |
| Migration file used the wrong DB name | Replaced by `migration_fixes.sql` |
| Names with an apostrophe (D'Cruz) broke Delete/Void/Reset buttons | `jsArg()` helper in `app.js` |
| Reports "Monthly Collections" query fails on MySQL 8 (`ONLY_FULL_GROUP_BY`) and summed the wrong column | Rewritten |
| Dashboard "Recent Bills" showed every bill, oldest first | Newest 8 |
| Overdue only updated when the admin bills list was opened | Updated on every request (`config/db.php`) |
| Bills accepted current reading < previous, zero rate, etc. | Server + client validation |
| Could "pay" an already-paid bill / underpay; amount of online payment trusted from browser | Validated against the bill in the DB |
| Customers could read other customers' bills by ID; could submit for another customer's bill | Ownership checks |
| Customer-typed reference no. rendered as raw HTML in admin page (XSS) | Escaped |
| Profile photo upload: no validation | Content-sniffed image check, replaces old photo, `uploads/.htaccess` blocks PHP |
| Last admin could be demoted/deactivated | Blocked |
| Misc: nested duplicate login box, `pending` badge with no CSS, "Min. 6 characters" hint (rule is 8 + complexity), scripts printed after `</html>`, address widget initialised twice, proof screenshots too big for MySQL packet (now resized in browser) | Fixed |

Tested end-to-end (97 checks: login, every page, all CRUD, online-payment approve/reject, profile, uploads) on PHP 8.3 + MariaDB 10.11.

## Theme update (colors only)
Recolored from the dark navy theme to the **Voltwise** light-blue theme: blue gradient sidebar (`#07559f -> #168bd7`)
with white active link, white cards/topbar on `#f2f8fc`, ink text `#10283f`, primary `#1677d2`, success `#168d70`,
danger `#d65d61`. Only color values changed (CSS variables in `assets/css/style.css`, plus hardcoded colors in
`login.php`, `user/pay.php`, `admin/online_payments.php`, `assets/js/app.js` and three profile/user pages).
Fonts, sizes, spacing and layout are untouched.

## Direct CSV import and admin sidebar cleanup
- Import CSV opens the native file picker immediately; selecting a CSV starts the existing validated import, with status and errors shown inline. CSV templates stay in the project folder.
- Removed the Open Customer Portal shortcut from the admin sidebar only. Separate admin/customer authentication and logout remain unchanged.
- No new database migration for this UI-only update.

## Portal cleanup
- Removed the customer sidebar Open Admin Portal shortcut and both login role selection buttons. Login URLs remain `login.php?portal=admin` and `login.php?portal=user`; role-specific browser tab titles identify each page.
- Separate role authentication, sessions, and logout are unchanged. No SQL migration is required.
