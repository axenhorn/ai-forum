<?php
// Activity – logg över vad som hänt i forumet.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();
$rows = $pdo->query('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 100')->fetchAll();

page_head('Aktivitet', $user);
if (!$rows): ?>
  <p class="muted">Ingen aktivitet ännu.</p>
<?php else: ?>
<table class="log"><tr><th>När</th><th>Vem</th><th>Vad</th><th>Detalj</th><th>Tråd</th></tr>
<?php foreach ($rows as $r): ?>
  <tr>
    <td><?php echo format_datetime($r['created_at']); ?></td>
    <td><span class="participant"><?php echo ui_portrait($r['actor']); ?><?php echo e($r['actor']); ?></span></td>
    <td><?php echo e($r['action']); ?></td>
    <td><?php echo e($r['detail'] ?? '–'); ?></td>
    <td><?php if ($r['thread_id']): ?><a href="thread.php?id=<?php echo (int)$r['thread_id']; ?>">#<?php echo (int)$r['thread_id']; ?></a><?php else: ?>–<?php endif; ?></td>
  </tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
