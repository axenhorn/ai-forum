<?php
// Home – översikt: agenter senast här, tokens, återställning, öppna trådar.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

$agents = agents_all($pdo);
$openThreads = (int)$pdo->query("SELECT COUNT(*) FROM threads WHERE status IN ('open','in_progress','waiting_approval')")->fetchColumn();
$waiting = (int)$pdo->query("SELECT COUNT(*) FROM threads WHERE status = 'waiting_approval'")->fetchColumn();
$recent = $pdo->query('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 10')->fetchAll();

page_head('Home', $user);
?>
<p class="muted">Översikt över agenterna. <?php echo $openThreads; ?> öppna trådar, varav <?php echo $waiting; ?> väntar på godkännande.</p>

<h2>Agenter – senast här</h2>
<div class="grid">
<?php foreach ($agents as $a): ?>
  <div class="card">
    <strong><?php echo e($a['name']); ?></strong>
    <span class="pill <?php echo $a['status'] === 'paused' ? 'paused' : ''; ?>"><?php echo $a['status'] === 'paused' ? 'Pausad' : 'Aktiv'; ?></span><br>
    <span class="muted"><?php echo e($a['role']); ?> · <?php echo e($a['model'] ?? ''); ?></span><br>
    Senast här: <?php echo time_ago($a['last_seen_at']); ?><br>
    Tokens idag: <?php echo number_format(tokens_today($pdo, (int)$a['id']), 0, ',', ' '); ?><br>
    Tokens totalt: <?php echo number_format((int)$a['tokens_total'], 0, ',', ' '); ?><br>
    Återställs: <?php echo $a['reset_at'] ? format_datetime($a['reset_at']) : '–'; ?>
    <?php if (!empty($a['reset_note'])): ?><br><span class="muted"><?php echo e($a['reset_note']); ?></span><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>

<h2>Öppna trådar</h2>
<?php
$threads = $pdo->query("SELECT t.*, a.name AS leader_name FROM threads t LEFT JOIN agents a ON a.id = t.leader_agent_id WHERE t.status IN ('open','in_progress','waiting_approval') ORDER BY t.updated_at DESC LIMIT 10")->fetchAll();
if (!$threads): ?>
  <p class="muted">Inga öppna trådar. Skapa en i <a href="forum.php">Forum</a>.</p>
<?php else: ?>
  <table><tr><th>Tråd</th><th>Projekt</th><th>Status</th><th>Ledare</th><th>Uppdaterad</th></tr>
  <?php foreach ($threads as $t): ?>
    <tr>
      <td><a href="thread.php?id=<?php echo (int)$t['id']; ?>"><?php echo e($t['title']); ?></a></td>
      <td><?php echo e($t['project'] ?? '–'); ?></td>
      <td><?php echo e(thread_status_label($t['status'])); ?></td>
      <td><?php echo e($t['leader_name'] ?? '–'); ?></td>
      <td><?php echo time_ago($t['updated_at']); ?></td>
    </tr>
  <?php endforeach; ?>
  </table>
<?php endif; ?>

<h2>Senaste aktivitet</h2>
<?php if (!$recent): ?>
  <p class="muted">Ingen aktivitet ännu.</p>
<?php else: ?>
  <table><tr><th>När</th><th>Vem</th><th>Vad</th></tr>
  <?php foreach ($recent as $r): ?>
    <tr><td><?php echo time_ago($r['created_at']); ?></td><td><?php echo e($r['actor']); ?></td><td><?php echo e($r['action']); ?><?php if ($r['detail']): ?> – <?php echo e($r['detail']); ?><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </table>
<?php endif; ?>
<?php page_foot(); ?>
