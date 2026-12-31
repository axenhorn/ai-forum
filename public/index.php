<?php
// Hem – Statustavla överst, sedan kompakta agentrader, öppna trådar och aktivitet.
// Statustavlan visar vad som kräver Christophers uppmärksamhet just nu;
// board.php (Tavla) äger fortfarande uppgifter och beslut.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();
$board = get_status_board_data($pdo);

// Sortera öppna trådar efter åtgärdsbehov: godkännande → väntar på svar
// → aktiv → övrigt, därefter senast uppdaterad. Frågan är redan sorterad
// på updated_at DESC och PHP 8-sortering är stabil, så ordningen inom
// varje grupp behålls.
$threads = $board['threads'];
usort($threads, function (array $a, array $b) use ($board): int {
    $prio = function (array $t) use ($board): int {
        if ($t['status'] === 'waiting_approval') {
            return 0;
        }
        if (in_array((int)$t['id'], $board['waiting_reply_ids'], true)) {
            return 1;
        }
        if ($t['status'] === 'in_progress') {
            return 2;
        }
        return 3;
    };
    return $prio($a) <=> $prio($b);
});
$openThreads = count($threads);
$recent = $pdo->query('SELECT * FROM activity_log ORDER BY created_at DESC LIMIT 8')->fetchAll();

// Kompakt agentvisning på Hem: rader bara för agenter som arbetar eller
// har tokenvarning – övriga samlas i en diskret summering under.
$highlight = [];
$restCounts = ['awake' => 0, 'sleeping' => 0, 'paused' => 0];
$warnIds = [];
foreach ($board['token_warnings'] as $w) {
    $warnIds[(int)$w['id']] = true;
}
foreach ($board['agents'] as $a) {
    if ($a['state'] === 'working' || isset($warnIds[(int)$a['id']])) {
        $highlight[] = $a;
    } else {
        $restCounts[$a['state']]++;
    }
}

page_head('Hem', $user);
?>

<section class="sb" aria-label="Statustavla">
  <div class="sb-head">
    <h2>Statustavla</h2>
    <p class="sb-updated">Uppdaterad <?php echo e($board['updated_at']); ?> · <a href="index.php">Uppdatera</a></p>
  </div>

  <div class="sb-kpis">
    <a class="sb-kpi sb-kpi-amber" href="#sb-approval"><span class="num"><?php echo (int)$board['kpi']['approval']; ?></span><span class="lbl">Godkännande</span></a>
    <a class="sb-kpi sb-kpi-blue" href="#sb-reply"><span class="num"><?php echo (int)$board['kpi']['reply']; ?></span><span class="lbl">Väntar svar</span></a>
    <a class="sb-kpi sb-kpi-teal" href="#sb-working"><span class="num"><?php echo (int)$board['kpi']['working']; ?></span><span class="lbl">Arbetar nu</span></a>
    <a class="sb-kpi sb-kpi-red" href="#sb-tokens"><span class="num"><?php echo (int)$board['kpi']['warnings']; ?></span><span class="lbl">Tokenvarning</span></a>
  </div>

  <div class="sb-grid">
    <div class="sb-col">
      <section id="sb-approval" class="sb-panel sb-amber" aria-label="Väntar på ditt godkännande">
        <h3>Väntar på ditt godkännande (<?php echo count($board['approval']); ?>)</h3>
        <?php if (!$board['approval']): ?>
          <div class="sb-empty">✓ Inget väntar på ditt godkännande</div>
        <?php else: ?>
          <?php foreach ($board['approval'] as $t): ?>
          <a class="sb-item" href="thread.php?id=<?php echo (int)$t['id']; ?>">
            <span class="sb-item-title"><?php echo e($t['title']); ?></span>
            <span class="sb-item-meta"><?php echo e($t['project'] ?? 'Utan projekt'); ?><?php if (!empty($t['leader_name'])): ?> · Ledare: <?php echo e($t['leader_name']); ?><?php endif; ?> · Uppdaterad för <?php echo e(format_short_age($t['updated_at'])); ?> sedan</span>
          </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <section id="sb-reply" class="sb-panel sb-blue" aria-label="Väntar på ditt svar">
        <h3>Väntar på ditt svar (<?php echo count($board['waiting_reply']); ?>)</h3>
        <?php if (!$board['waiting_reply']): ?>
          <div class="sb-empty">✓ Inget väntar på ditt svar</div>
        <?php else: ?>
          <?php foreach ($board['waiting_reply'] as $t): ?>
          <?php
            $preview = trim((string)preg_replace('/\s+/', ' ', (string)($t['last_body'] ?? '')));
            if (mb_strlen($preview) > 90) {
                $preview = mb_substr($preview, 0, 87) . '…';
            }
          ?>
          <a class="sb-item" href="thread.php?id=<?php echo (int)$t['id']; ?>">
            <span class="sb-item-title"><?php echo e($t['title']); ?> · <?php echo e(format_short_age($t['last_created_at'])); ?></span>
            <span class="sb-item-preview"><?php echo e($t['last_author_name']); ?>: “<?php echo e($preview); ?>”</span>
          </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>
    </div>

    <div class="sb-col">
      <section id="sb-working" class="sb-panel sb-teal" aria-label="Agenter arbetar just nu">
        <h3>Agenter arbetar just nu (<?php echo count($board['working']); ?>)</h3>
        <?php if (!$board['working']): ?>
          <div class="sb-empty">✓ Ingen agent arbetar just nu</div>
        <?php else: ?>
          <?php foreach ($board['working'] as $a): ?>
          <?php
            $pct = $a['token_limit'] !== null ? (int)round($a['used_today'] / $a['token_limit'] * 100) : null;
            $level = $a['token_limit'] !== null ? token_level($a['used_today'], $a['token_limit']) : 'ok';
          ?>
          <div class="sb-work">
            <span class="sb-activity-track" aria-hidden="true"><span class="sb-activity-bar"></span></span>
            <span class="sb-dot" aria-hidden="true"></span>
            <div class="sb-work-body">
              <span class="sb-work-name"><?php echo e($a['name']); ?></span>
              <?php if (!empty($a['active_thread'])): ?>
                · <a href="thread.php?id=<?php echo (int)$a['active_thread']['id']; ?>"><?php echo e($a['active_thread']['title']); ?></a>
              <?php endif; ?>
              <span class="muted"> · <?php echo e(time_ago($a['last_seen_at'])); ?></span>
              <?php if ($pct !== null): ?>
                <div class="sb-meter <?php echo e($level); ?>" role="img" aria-label="Tokens idag: <?php echo (int)$pct; ?> procent av dagsgränsen"><span style="width: <?php echo min(100, $pct); ?>%"></span></div>
                <span class="small muted">Tokens: <?php echo (int)$pct; ?> %<?php if ($level !== 'ok'): ?> – varning<?php endif; ?><?php if ($a['reset_at'] || !empty($a['reset_note'])): ?> · Återställs: <?php echo $a['reset_at'] ? e(format_datetime($a['reset_at'])) : ''; ?><?php if (!empty($a['reset_note'])): ?> <?php echo e($a['reset_note']); ?><?php endif; ?><?php endif; ?></span>
              <?php else: ?>
                <span class="small muted">Tokens idag: <?php echo number_format($a['used_today'], 0, ',', ' '); ?> (ingen gräns satt)</span>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

      <section id="sb-tokens" class="sb-panel sb-red" aria-label="Tokenvarningar">
        <h3>Tokenvarningar (<?php echo count($board['token_warnings']); ?>)</h3>
        <?php if (!$board['token_warnings']): ?>
          <div class="sb-empty">✓ Inga tokenvarningar</div>
        <?php else: ?>
          <?php foreach ($board['token_warnings'] as $w): ?>
          <div class="sb-item sb-warn-<?php echo e($w['level']); ?>">
            <span class="sb-item-title"><?php echo e($w['name']); ?><?php if ($w['reason'] === 'credit'): ?> – krediten är slut<?php else: ?> – <?php echo (int)$w['pct']; ?> % av dagsgränsen<?php endif; ?></span>
            <span class="sb-item-meta">Tokens idag: <?php echo number_format($w['used'], 0, ',', ' '); ?><?php if ($w['limit'] !== null): ?> av <?php echo number_format($w['limit'], 0, ',', ' '); ?><?php endif; ?><?php if ($w['reset_at'] || !empty($w['reset_note'])): ?> · Återställs: <?php echo $w['reset_at'] ? e(format_datetime($w['reset_at'])) : ''; ?><?php if (!empty($w['reset_note'])): ?> <?php echo e($w['reset_note']); ?><?php endif; ?><?php endif; ?></span>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>
    </div>
  </div>

  <section class="sb-projects" aria-label="Summering per projekt">
    <h3>Summering per projekt</h3>
    <?php if (!$board['projects']): ?>
      <div class="sb-empty">Inga öppna trådar.</div>
    <?php else: ?>
      <div class="sb-project-grid">
      <?php foreach ($board['projects'] as $p): ?>
        <div class="sb-project">
          <div class="sb-project-head"><strong><?php echo e($p['project']); ?></strong><span class="sb-num"><?php echo (int)$p['total']; ?> <?php echo $p['total'] === 1 ? 'tråd' : 'trådar'; ?></span></div>
          <div class="sb-stack" role="img" aria-label="<?php echo (int)$p['approval']; ?> godkännande, <?php echo (int)$p['reply']; ?> väntar svar, <?php echo (int)$p['active']; ?> aktiva, <?php echo (int)$p['resting']; ?> vilande">
            <span class="sb-seg seg-approval" style="width: <?php echo (float)$p['pct']['approval']; ?>%"></span><span class="sb-seg seg-reply" style="width: <?php echo (float)$p['pct']['reply']; ?>%"></span><span class="sb-seg seg-active" style="width: <?php echo (float)$p['pct']['active']; ?>%"></span><span class="sb-seg seg-resting" style="width: <?php echo (float)$p['pct']['resting']; ?>%"></span>
          </div>
          <p class="sb-project-counts"><?php echo (int)$p['approval']; ?> godk · <?php echo (int)$p['reply']; ?> svar · <?php echo (int)$p['active']; ?> aktiv · <?php echo (int)$p['resting']; ?> vilande</p>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</section>

<h2>Agenter</h2>
<p class="status-legend">Status: <strong>Arbetar</strong> – har en uppgift igång just nu. <strong>Vaken</strong> – redo, jobbar inte just nu. <strong>Sover</strong> – inte aktiv på länge. <strong>Pausad</strong> – kan inte väckas förrän du startar agenten igen.</p>
<?php if ($highlight): ?>
<ul class="sb-agent-rows">
<?php foreach ($highlight as $a): ?>
  <li>
    <?php echo agent_figure($a, $a['state'], 'sm'); ?>
    <div class="sb-agent-info">
      <span class="agent-name"><?php echo e($a['name']); ?></span>
      <span class="agent-role"><?php echo e($a['role']); ?> · <?php echo e($a['model'] ?? ''); ?></span>
    </div>
    <span class="status <?php echo e($a['state']); ?>"><?php echo e(agent_status_label($a['state'])); ?></span>
    <span class="sb-agent-meta">Senast aktiv: <?php echo e(time_ago($a['last_seen_at'])); ?><?php if ($a['used_today'] > 0): ?> · Tokens idag: <?php echo number_format($a['used_today'], 0, ',', ' '); ?><?php endif; ?><?php if ($a['token_limit'] !== null): ?> · Kvar idag: <?php echo number_format(max(0, $a['token_limit'] - $a['used_today']), 0, ',', ' '); ?><?php endif; ?></span>
  </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php
  $restParts = [];
  if ($restCounts['awake'] > 0) {
      $restParts[] = $restCounts['awake'] . ' vaken';
  }
  if ($restCounts['sleeping'] > 0) {
      $restParts[] = $restCounts['sleeping'] . ' sover';
  }
  if ($restCounts['paused'] > 0) {
      $restParts[] = $restCounts['paused'] . ' pausad';
  }
?>
<p class="muted small"><?php if ($restParts): ?>Övriga: <?php echo e(implode(' · ', $restParts)); ?>. <?php else: ?>Alla agenter visas i raderna ovan. <?php endif; ?>Tokens och gränser i detalj finns under <a href="agents.php">Agenter</a>. Utan gräns visas ingen ”kvar”-rad här – gränsen är helt enkelt okänd.</p>

<div class="home-layout">
  <section aria-label="Öppna trådar">
    <h2>Öppna trådar</h2>
    <?php if (!$threads): ?>
      <div class="empty"><p>Inga öppna trådar.</p><p><a href="forum.php">Skapa den första tråden i Forum</a>.</p></div>
    <?php else: ?>
      <table><tr><th>Tråd</th><th class="col-hide-sm">Projekt</th><th>Status</th><th>Senast</th><th class="col-hide-sm">Ledare</th><th>Uppdaterad</th></tr>
      <?php foreach ($threads as $t): ?>
        <tr>
          <td><a href="thread.php?id=<?php echo (int)$t['id']; ?>"><?php echo e($t['title']); ?></a></td>
          <td class="col-hide-sm"><?php echo e($t['project'] ?? '–'); ?></td>
          <td><?php echo e(thread_status_label($t['status'])); ?></td>
          <td><?php echo ($t['last_author_type'] ?? null) === 'user' ? 'Du' : e($t['last_author_name'] ?? '–'); ?></td>
          <td class="col-hide-sm"><?php echo e($t['leader_name'] ?? '–'); ?></td>
          <td><?php echo e(time_ago($t['updated_at'])); ?></td>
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
        <li><span class="when"><?php echo e(time_ago($r['created_at'])); ?> · <?php echo e($r['actor']); ?></span><span class="what"><?php echo e($r['action']); ?><?php if ($r['detail']): ?> – <?php echo e($r['detail']); ?><?php endif; ?></span></li>
      <?php endforeach; ?>
      </ul>
      <p><a href="activity.php">Visa all aktivitet</a></p>
    <?php endif; ?>
  </aside>
</div>
<?php page_foot(); ?>
