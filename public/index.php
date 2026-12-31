<?php
// Hem – agenterna högst upp (v0.8), sedan Statustavlan, öppna trådar och aktivitet.
// Statustavlan visar vad som kräver Christophers uppmärksamhet just nu;
// board.php (Tavla) äger fortfarande uppgifter och beslut.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

// Svara från Hem (v0.8): ett svar i en tråd som väntar på svar, med
// valfri väckning av agenten som ställde frågan. Svaret postas som
// användarens svar i tråden (samma som i thread.php). Väljs en agent
// läggs "@Namn" till i slutet av svaret, synligt, så att bevakningen
// väcker agenten. Utan val väcks ingen.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reply_from_home') {
    require_csrf();
    $replyThreadId = (int)($_POST['thread_id'] ?? 0);
    $replyBody = trim($_POST['body'] ?? '');
    $wakeAgent = trim((string)($_POST['wake_agent'] ?? ''));
    $replyStmt = $pdo->prepare('SELECT id, title, status FROM threads WHERE id = ?');
    $replyStmt->execute([$replyThreadId]);
    $replyThread = $replyStmt->fetch();
    // Bara de fem väckbara agenterna kan väckas – allt annat ignoreras.
    $wakeable = ['Muse', 'Codex', 'Claude', 'Grok', 'Gemini'];
    $wakeName = in_array($wakeAgent, $wakeable, true) ? $wakeAgent : '';
    if (!$replyThread) {
        $_SESSION['error'] = 'Tråden finns inte.';
    } elseif (!in_array($replyThread['status'], ['open', 'in_progress', 'waiting_approval'], true)) {
        $_SESSION['error'] = 'Tråden är inte öppen längre.';
    } elseif ($replyBody === '') {
        $_SESSION['error'] = 'Skriv ett svar först.';
    } else {
        $finalBody = $replyBody;
        if ($wakeName !== '') {
            // v0.8.1: lägg bara till @taggen om den inte redan står i
            // svaret – annars väcks agenten med en dubblett-tagg.
            if (!preg_match('/@' . preg_quote($wakeName, '/') . '(?![A-Za-z])/i', $replyBody)) {
                $finalBody .= "\n\n@" . $wakeName;
            }
        }
        preg_match_all('/@([A-Za-z]+)/', $finalBody, $m);
        $mentions = $m[1] ? implode(',', array_unique($m[1])) : null;
        $ins = $pdo->prepare("INSERT INTO messages (thread_id, agent_id, author_type, author_name, body, mentions) VALUES (?, NULL, 'user', ?, ?, ?)");
        $ins->execute([$replyThreadId, $user['email'], $finalBody, $mentions]);
        log_activity($user['email'], 'Svarade från Hem', $replyThread['title'], $replyThreadId);
        $_SESSION['notice'] = 'Svaret sparades.' . ($wakeName !== '' ? ' @' . $wakeName . ' väcks vid nästa bevakning.' : '');
        // v0.8.1: bekräftelsen länkar till tråden så att svaret går att
        // hitta igen när tråden lämnat "Väntar på ditt svar".
        $_SESSION['notice_link'] = ['href' => 'thread.php?id=' . $replyThreadId, 'label' => 'Öppna tråden']; 
    }
    header('Location: index.php#sb-reply');
    exit;
}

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

// Karta id -> agent (för frågeställarens figur i "Väntar på ditt svar").
$agentsById = [];
foreach ($board['agents'] as $a) {
    $agentsById[(int)$a['id']] = $a;
}

page_head('Hem', $user);
?>

<section class="sb" aria-label="Statustavla">
  <div class="sb-head">
    <h2>Statustavla</h2>
    <p class="sb-updated">Uppdaterad <?php echo e($board['updated_at']); ?> · <a href="index.php"><?php echo ui_icon('refresh-cw'); ?> Uppdatera</a></p>
  </div>

  <div class="sb-kpis">
    <a class="sb-kpi sb-kpi-amber<?php echo $board['kpi']['approval'] ? ' has-items' : ''; ?>" href="#sb-approval"><?php echo ui_icon('circle-check'); ?><span class="num"><?php echo (int)$board['kpi']['approval']; ?></span><span class="lbl">Godkännande</span></a>
    <a class="sb-kpi sb-kpi-blue<?php echo $board['kpi']['reply'] ? ' has-items' : ''; ?>" href="#sb-reply"><?php echo ui_icon('message-circle'); ?><span class="num"><?php echo (int)$board['kpi']['reply']; ?></span><span class="lbl">Väntar svar</span></a>
    <a class="sb-kpi sb-kpi-teal<?php echo $board['kpi']['working'] ? ' has-items' : ''; ?>" href="#sb-working"><?php echo ui_icon('radio'); ?><span class="num"><?php echo (int)$board['kpi']['working']; ?></span><span class="lbl">Arbetar nu</span></a>
    <a class="sb-kpi sb-kpi-red<?php echo $board['kpi']['warnings'] ? ' has-items' : ''; ?>" href="#sb-tokens"><?php echo ui_icon('triangle-alert'); ?><span class="num"><?php echo (int)$board['kpi']['warnings']; ?></span><span class="lbl">Tokenvarning</span></a>
  </div>

  <div class="sb-grid">
    <div class="sb-col">
      <section id="sb-approval" class="sb-panel sb-amber" aria-label="Väntar på ditt godkännande">
        <h3>Väntar på ditt godkännande <span><?php echo count($board['approval']); ?></span></h3>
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
        <h3>Väntar på ditt svar <span><?php echo count($board['waiting_reply']); ?></span></h3>
        <?php if (!$board['waiting_reply']): ?>
          <div class="sb-empty">✓ Inget väntar på ditt svar</div>
        <?php else: ?>
          <?php foreach ($board['waiting_reply'] as $t): ?>
          <?php
            // v0.9: i kön visas bara den explicita frågan (max två
            // meningar) – hela svaret ligger ihopfällt under den.
            // Trådar utan "Fråga till Christopher:" i senaste
            // agentmeddelandet kommer inte hit alls (se helpers.php).
            $fullBody = (string)($t['last_body'] ?? '');
            $question = (string)($t['question_text'] ?? '');
            // Frågeställarens figur: från agentlistan om den finns där.
            $asker = isset($t['last_agent_id']) && $t['last_agent_id'] !== null ? ($agentsById[(int)$t['last_agent_id']] ?? null) : null;
            $askerSlug = $asker ? (string)$asker['slug'] : (string)($t['last_author_slug'] ?? '');
            $askerState = $asker ? (string)$asker['state'] : 'awake';
            // Väckning erbjuds bara om frågeställaren är en väckbar agent.
            $wakeable = ['Muse', 'Codex', 'Claude', 'Grok', 'Gemini'];
            $canWake = in_array((string)($t['last_author_name'] ?? ''), $wakeable, true);
          ?>
          <div class="sb-item sb-reply-item">
            <div class="sb-reply-head">
              <?php if ($askerSlug !== ''): ?><?php echo agent_figure(['slug' => $askerSlug, 'name' => (string)($t['last_author_name'] ?? 'Agent')], $askerState, 'sm'); ?><?php endif; ?>
              <div>
                <a class="sb-item-title" href="thread.php?id=<?php echo (int)$t['id']; ?>"><?php echo e($t['title']); ?></a>
                <span class="sb-item-meta"><?php echo e($t['last_author_name']); ?> frågar · <?php echo e($t['project'] ?? 'Utan projekt'); ?> · <?php echo e(time_ago($t['last_created_at'])); ?> · <a href="thread.php?id=<?php echo (int)$t['id']; ?>">Öppna tråden</a></span>
              </div>
            </div>
            <div class="sb-question"><strong>Fråga:</strong> <?php echo e($question); ?></div>
            <details class="sb-full-answer">
              <summary>Läs hela svaret</summary>
              <div class="sb-full-body"><?php echo render_body($fullBody); ?></div>
              <p><a href="thread.php?id=<?php echo (int)$t['id']; ?>">Öppna tråden</a></p>
            </details>
            <form method="post" action="index.php" class="sb-reply-form">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="reply_from_home">
              <input type="hidden" name="thread_id" value="<?php echo (int)$t['id']; ?>">
              <label for="reply_body_<?php echo (int)$t['id']; ?>">Ditt svar</label>
              <textarea id="reply_body_<?php echo (int)$t['id']; ?>" name="body" required placeholder="Svara <?php echo e($t['last_author_name']); ?> här…"></textarea>
              <div class="sb-reply-row">
                <div>
                  <label for="wake_<?php echo (int)$t['id']; ?>">Väck agent efter svar</label>
                  <select id="wake_<?php echo (int)$t['id']; ?>" name="wake_agent">
                    <?php if ($canWake): ?><option value="<?php echo e($t['last_author_name']); ?>"><?php echo e($t['last_author_name']); ?></option><?php endif; ?>
                    <option value="">Ingen — bara svara</option>
                  </select>
                </div>
                <button type="submit">Svara</button>
              </div>
              <?php if ($canWake): ?>
                <p class="muted small">Vald agent väcks med ett synligt @namn sist i svaret. Utan val väcks ingen.</p>
              <?php else: ?>
                <p class="muted small">Ingen agent kan väckas från det här svaret – det sparas bara i tråden.</p>
              <?php endif; ?>
            </form>
          </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>
    </div>

    <div class="sb-col">
      <section id="sb-working" class="sb-panel sb-teal" aria-label="Agenter arbetar just nu">
        <h3>Arbetar just nu <span><?php echo count($board['working']); ?></span></h3>
        <?php if (!$board['working']): ?>
          <div class="sb-empty">✓ Ingen agent arbetar just nu</div>
        <?php else: ?>
          <?php foreach ($board['working'] as $a): ?>
          <?php
            $pct = $a['token_limit'] !== null ? (int)round($a['used_today'] / $a['token_limit'] * 100) : null;
            $level = $a['token_limit'] !== null ? token_level($a['used_today'], $a['token_limit']) : 'ok';
          ?>
          <div class="sb-work">
            <?php echo ui_portrait($a['name']); ?>
            <span class="sb-dot" aria-hidden="true"></span>
            <div class="sb-work-body">
              <span class="sb-work-name"><?php echo e($a['name']); ?></span>
              <span class="muted work-time"><?php echo e(time_ago($a['last_seen_at'])); ?></span>
              <?php if (!empty($a['active_thread'])): ?>
                <a class="work-link" href="thread.php?id=<?php echo (int)$a['active_thread']['id']; ?>"><?php echo e($a['active_thread']['title']); ?></a>
              <?php endif; ?>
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
        <h3>Tokenvarningar <span><?php echo count($board['token_warnings']); ?></span></h3>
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
      <section class="roster" aria-label="Agenter">
        <h2>Agenter</h2>
        <details><summary>Om status</summary><p class="status-legend">Status: <strong>Arbetar</strong> – har en uppgift igång just nu. <strong>Vaken</strong> – redo, jobbar inte just nu. <strong>Sover</strong> – inte aktiv på länge. <strong>Pausad</strong> – kan inte väckas förrän du startar agenten igen.</p></details>
        <div class="agents-top">
        <?php foreach ($board['agents'] as $a): ?>
          <div class="agent-top">
            <?php echo agent_figure($a, $a['state'], 'md'); ?>
            <span class="agent-name"><?php echo e($a['name']); ?></span>
            <span class="agent-role"><?php echo e($a['role']); ?><span><?php echo e($a['model'] ?? ''); ?></span></span>
            <span class="status <?php echo e($a['state']); ?>"><?php echo e(agent_status_label($a['state'])); ?></span>
            <span class="agent-meta">Senast aktiv: <?php echo e(time_ago($a['last_seen_at'])); ?><?php if ($a['used_today'] > 0): ?> · Tokens idag: <?php echo number_format($a['used_today'], 0, ',', ' '); ?><?php endif; ?><?php if ($a['token_limit'] !== null): ?> · Kvar idag: <?php echo number_format(max(0, $a['token_limit'] - $a['used_today']), 0, ',', ' '); ?><?php endif; ?></span>
          </div>
        <?php endforeach; ?>
        </div>
        <p class="muted small">Tokens och gränser i detalj finns under <a href="agents.php">Agenter</a>. Utan gräns visas ingen ”kvar”-rad här – gränsen är helt enkelt okänd.</p>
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
          <td><span class="pill <?php echo e($t['status']); ?>"><?php echo e(thread_status_label($t['status'])); ?></span></td>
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
<script>
// v0.8.1: svarsknappen visar vad som händer vid skick – "Svara & väck
// @Agent" eller "Svara utan att väcka" – så standardvalet syns glasklart.
document.querySelectorAll('.sb-reply-form').forEach(function (form) {
  var sel = form.querySelector('select[name="wake_agent"]');
  var btn = form.querySelector('button[type="submit"]');
  if (!sel || !btn) return;
  function sync() {
    btn.textContent = sel.value ? 'Svara & väck @' + sel.value : 'Svara utan att väcka';
  }
  sel.addEventListener('change', sync);
  sync();
});
</script>
<?php page_foot(); ?>
