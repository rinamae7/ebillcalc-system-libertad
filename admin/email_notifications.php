<?php
require_once __DIR__ . '/../includes/session.php';
startPortalSession('admin');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/page_top.php';
requireAdmin();
$labels = ['new_bill'=>'New monthly bill','bill_corrected'=>'Corrected bill','due_7'=>'Due within 7 days','due_3'=>'Due within 3 days','due_today'=>'Due today','overdue'=>'Overdue','payment_confirmed'=>'Payment confirmed','payment_rejected'=>'Payment rejected'];
$filter = $_GET['status'] ?? '';
if (!in_array($filter,['','queued','sent','failed','skipped'],true)) $filter='';
$counts = ['queued'=>0,'sent'=>0,'failed'=>0,'skipped'=>0];
$countRows = $conn->query('SELECT status, COUNT(*) AS n FROM email_notifications GROUP BY status');
if ($countRows) foreach ($countRows as $r) $counts[$r['status']] = (int)$r['n'];
$where = $filter === '' ? '' : " WHERE n.status='" . $conn->real_escape_string($filter) . "'";
$rows = $countRows ? $conn->query("SELECT n.id,n.event_type,n.status,n.attempts,n.created_at,n.sent_at,n.next_attempt_at,n.last_error,b.bill_no,c.full_name
    FROM email_notifications n JOIN bills b ON b.id=n.bill_id JOIN customers c ON c.id=n.customer_id" . $where . ' ORDER BY n.id DESC LIMIT 200') : false;
$esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
include_page_top('Email Notifications','Track actual billing email delivery','admin');
?>
<div class="page-header"><div><h1 class="page-title">Email Notifications</h1><p class="page-sub">Real bill notices, due-date reminders and payment updates.</p></div><a href="email_notifications.php?status=<?= $esc($filter) ?>" class="btn btn-primary-glow">Refresh</a></div>
<?php if (!$rows): ?>
<div class="alert alert-warning">Email log unavailable. Import migration_email_notifications.sql and migration_live_email.sql into your existing database.</div>
<?php else: ?>
<div class="row g-2 mb-3">
<?php foreach ($counts as $key=>$count): ?>
<div class="col-6 col-lg-3"><a class="btn btn-outline-secondary w-100" href="?status=<?= $esc($key) ?>"><?= $esc(ucfirst($key)) ?>: <?= $count ?></a></div>
<?php endforeach; ?>
</div>
<div class="info-box info mb-3">The scheduled worker sends queued emails when enabled. A Sent status means the mail server accepted the email, not that the customer has opened it. Failed messages retry up to five times; missing addresses wait for correction. <a href="?">Show all</a>.</div>
<div class="table-wrap"><table class="table-dark-custom"><thead><tr><th>Bill No.</th><th>Customer</th><th>Notification</th><th>Status</th><th>Attempts</th><th>Created</th><th>Sent / next retry</th><th>Details</th></tr></thead><tbody>
<?php if (!$rows->num_rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No notifications for this filter.</td></tr><?php endif; ?>
<?php foreach ($rows as $r): ?>
<tr><td><?= $esc($r['bill_no']) ?></td><td><?= $esc($r['full_name']) ?></td><td><?= $esc($labels[$r['event_type']] ?? $r['event_type']) ?></td><td><?= $esc(ucfirst($r['status'])) ?></td><td><?= (int)$r['attempts'] ?></td><td><?= $esc($r['created_at']) ?></td><td><?= $esc($r['status']==='sent' ? $r['sent_at'] : (in_array($r['status'],['queued','failed'],true) && (int)$r['attempts']<5 ? $r['next_attempt_at'] : '—')) ?></td><td><?= $esc($r['last_error'] ?: '—') ?></td></tr>
<?php endforeach; ?>
</tbody></table></div><p class="text-muted small mt-2">Showing up to 200 most recent notifications.</p>
<?php endif; include_page_bottom(); ?>
