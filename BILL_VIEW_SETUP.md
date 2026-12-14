# View Bill update

Base: Reading Calculator full version plus Auto Rate and Bill Number Patch. This patch adds an admin-only read-only Bill Details page for all bill statuses. It does not modify payment, email worker, bill editing, CSV import, or number conversion logic. Existing database connection behavior (overdue status refresh) remains unchanged. Historical amounts are displayed as stored, not recalculated. Missing historical component values display as Not recorded.

## Install
1. Back up the current project, then extract this ZIP outside htdocs.
2. Copy the `admin`, `assets`, and `includes` folders into `C:\xampp\htdocs\EBillCalcSystem_LibertadFINAL` (or actual project directory). Merge folders and replace matching files, not the entire project. The ZIP contains four code files; no database migration is required.
3. Open admin Bill Management and press Ctrl+F5. Click View on a paid bill, then on an unpaid bill. Confirm readings, original saved amount, and recorded payments; use Back to Bills. Paid/pending bills remain locked and unpaid/overdue buttons remain as before.
4. This patch does not modify the email script or database schema. No scheduler settings need changing. If you temporarily disable your email task, restore it only after testing.

PHP and JavaScript syntax checks performed; live MariaDB/browser testing is required on XAMPP. Keep local changes not included in the previous supplied patch if any, by merging rather than blindly overwriting app.js or the includes files.
