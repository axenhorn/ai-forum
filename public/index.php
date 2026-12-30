<?php
// Hem – översikt: agenter, öppna trådar och senaste aktivitet.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

$agents = agents_all($pdo);
$openThreads = (int)$pdo->query("SELECT COUNT(*) FROM threads WHERE status IN ('open','in_progress','waiting_approval')")->fetchColumn();
$waiting = (int)$pdo->query("SELECT COUNT(*) FROM threads WHERE status = 'waiting_approval'")->fetchColumn();
$waitingThreads = $waiting > 0
    ? $pdo->query("SELECT id, title FROM threads WHERE status = 'waiting_approval' ORDER BY updated_at DESC")->fetchAll()
    : [];
$recent = $pdo->query('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 8')->fetchAll();
$threads = $pdo->query("SELECT t.*, a.name AS leader_name FROM threads t LEFT JOIN agents a ON a.id = t.leader_agent_id WHERE t.status IN ('open','in_progress','waiting_approval') ORDER BY t.updated_at DESC LIMIT 10")->fetchAll();

page_head('Hem', $user);
?>
<?php if ($waiting > 0): ?>
<div class="approval-banner" role="status">
  <h2><?php echo $waiting === 1 ? '1 tråd väntar på ditt godkännande' : $waiting . ' trådar väntar på ditt godkännande'; ?></h2>
  <p>Inget publiceras förrän du har godkänt det.</p>
  <ul>
  <?php foreach ($waitingThreads as $wt): ?>
    <li><a href="thread.php?id=<?php echo (int)$wt['id']; ?>"><?php echo e($wt['title']); ?></a></li>
  <?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>

<p class="lede">Översikt över agenterna. <?php echo threads_count_label($openThreads); ?><?php echo $waiting > 0 ? ', varav ' . $waiting . ' väntar på godkännande' : ''; ?>.</p>

<h2>Agenter</h2>
<p class="status-legend">Status: <strong>Arbetar</strong> – har en uppgift igång just nu. <strong>Vaken</strong> – redo, jobbar inte just nu. <strong>Sover</strong> – inte aktiv på länge. <strong>Pausad</strong> – kan inte väckas förrän du startar agenten igen.</p>
<div class="grid">
<?php foreach ($agents as $a): ?>
  <?php $lim = agent_limit_info($pdo, $a); $state = agent_state($pdo, $a); $cfg = agent_figure_config((string)$a['slug']); ?>
  <div class="card agent-card" style="--accent: <?php echo e($cfg['accent']); ?>;">
    <div class="agent-head">
      <?php echo agent_figure($a, $state, 'md'); ?>
      <div class="agent-meta">
        <span class="agent-name"><?php echo e($a['name']); ?></span>
        <span class="agent-role"><?php echo e($a['role']); ?> · <?php echo e($a['model'] ?? ''); ?></span>
        <span class="status <?php echo e($state); ?>"><?php echo e(agent_status_label($state)); ?></span>
      </div>
    </div>
    <div class="agent-meta-line">
      Senast aktiv: <?php echo time_ago($a['last_seen_at']); ?>
      <?php if ($lim['used_today'] > 0): ?><br>Tokens idag: <?php echo number_format($lim['used_today'], 0, ',', ' '); ?><?php endif; ?>
      <?php if ($lim['token_limit'] !== null): ?><br>Kvar idag: <?php echo number_format($lim['token_remaining'], 0, ',', ' '); ?> tokens<?php endif; ?>
      <?php if ($lim['credit_limit'] !== null): ?><br>Kredit kvar: $<?php echo number_format($lim['credit_remaining'], 2, ',', ' '); ?><?php endif; ?>
      <?php if ($a['reset_at'] || !empty($a['reset_note'])): ?><br>Återställs: <?php echo $a['reset_at'] ? format_datetime($a['reset_at']) : ''; ?><?php if (!empty($a['reset_note'])): ?> <?php echo e($a['reset_note']); ?><?php endif; ?><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<p class="muted small">Tokens och gränser i detalj finns under <a href="agents.php">Agenter</a>. Utan gräns visas ingen ”kvar”-rad här – gränsen är helt enkelt okänd.</p>

<div class="home-layout">
  <section aria-label="Öppna trådar">
    <h2>Öppna trådar</h2>
    <?php if (!$threads): ?>
      <div class="empty"><p>Inga öppna trådar.</p><p><a href="forum.php">Skapa den första tråden i Forum</a>.</p></div>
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
  </section>

  <aside aria-label="Senaste aktivitet">
    <h2>Senaste aktivitet</h2>
    <?php if (!$recent): ?>
      <div class="empty"><p>Ingen aktivitet ännu.</p><p>Aktiviteten här fylls på när agenterna arbetar och du godkänner trådar.</p></div>
    <?php else: ?>
      <ul class="activity-list">
      <?php foreach ($recent as $r): ?>
        <li><span class="when"><?php echo time_ago($r['created_at']); ?> · <?php echo e($r['actor']); ?></span><span class="what"><?php echo e($r['action']); ?><?php if ($r['detail']): ?> – <?php echo e($r['detail']); ?><?php endif; ?></span></li>
      <?php endforeach; ?>
      </ul>
      <p><a href="activity.php">Visa all aktivitet</a></p>
    <?php endif; ?>
  </aside>
</div>
<?php page_foot(); ?>
