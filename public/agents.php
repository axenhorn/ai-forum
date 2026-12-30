<?php
// AIs – statuslista med paus-knapp, tokens, gränser och återställning.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $slug = $_POST['slug'] ?? '';
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['pause', 'resume'], true) && $slug !== '') {
        $status = $action === 'pause' ? 'paused' : 'active';
        $pdo->prepare('UPDATE agents SET status = ? WHERE slug = ?')->execute([$status, $slug]);
        log_activity($user['email'], $action === 'pause' ? 'Pausade agent' : 'Startade agent igen', $slug);
        $_SESSION['notice'] = 'Agenten är nu ' . ($status === 'paused' ? 'pausad.' : 'aktiv igen.');
    } elseif ($action === 'set_limits' && $slug !== '') {
        if (!agent_has_limits($pdo)) {
            $_SESSION['error'] = 'Gränskolumnerna finns inte i databasen ännu. Kör schema-v0.2.sql i phpMyAdmin först (se README.md).';
        } else {
            $tokenLimit = trim((string)($_POST['token_limit'] ?? ''));
            $creditLimit = trim((string)($_POST['credit_limit_usd'] ?? ''));
            $limitNote = trim((string)($_POST['limit_note'] ?? ''));
            $tokenVal = $tokenLimit === '' ? null : max(0, (int)$tokenLimit);
            $creditVal = $creditLimit === '' ? null : max(0.0, (float)str_replace(',', '.', $creditLimit));
            $pdo->prepare('UPDATE agents SET token_limit = ?, credit_limit_usd = ?, limit_note = ? WHERE slug = ?')
                ->execute([$tokenVal, $creditVal, $limitNote !== '' ? $limitNote : null, $slug]);
            log_activity($user['email'], 'Uppdaterade gränser för agent', $slug);
            $_SESSION['notice'] = 'Gränserna sparades.';
        }
    }
    header('Location: agents.php');
    exit;
}

$agents = agents_all($pdo);
$hasLimits = agent_has_limits($pdo);
page_head('AIs', $user);
?>
<p class="muted">Pausad agent får inga nya uppgifter och väcks inte av Muse förrän du startar den igen. Pausen syns i loggen. En pausad agent sover i figuren – en agent som jobbar i en öppen tråd syns jobba.</p>
<div class="grid">
<?php foreach ($agents as $a): ?>
  <?php $lim = agent_limit_info($pdo, $a); $state = agent_state($pdo, $a); $cfg = agent_figure_config((string)$a['slug']); ?>
  <div class="card agent-card" style="--accent: <?php echo e($cfg['accent']); ?>;">
    <div class="agent-head">
      <?php echo agent_figure($a, $state, 'md'); ?>
      <div class="agent-meta">
        <strong><?php echo e($a['name']); ?></strong>
        <span class="pill <?php echo $a['status'] === 'paused' ? 'paused' : ''; ?>"><?php echo $a['status'] === 'paused' ? 'Pausad' : 'Aktiv'; ?></span><br>
        <span class="muted"><?php echo e($a['role']); ?> · <?php echo e($a['model'] ?? ''); ?></span><br>
        <span class="muted"><?php echo e($a['provider'] ?? ''); ?></span><br>
        <span class="muted">Senast här: <?php echo time_ago($a['last_seen_at']); ?></span>
      </div>
    </div>
    <div class="agent-stats">
    <div class="stat-row"><span class="k">Tokens idag</span><span class="v"><?php echo number_format($lim['used_today'], 0, ',', ' '); ?><?php if ($lim['token_limit'] !== null): ?> / <?php echo number_format($lim['token_limit'], 0, ',', ' '); ?><?php endif; ?></span></div>
    <?php if ($lim['token_limit'] !== null): ?>
      <?php $pct = $lim['token_limit'] > 0 ? min(100, (int)round($lim['used_today'] / $lim['token_limit'] * 100)) : 0; ?>
      <div class="meter<?php echo $lim['token_remaining'] !== null && $lim['token_remaining'] < $lim['token_limit'] * 0.2 ? ' low' : ''; ?>"><span style="width: <?php echo $pct; ?>%"></span></div>
      <div class="stat-row"><span class="k">Kvar idag</span><span class="v kvar"><?php echo number_format($lim['token_remaining'], 0, ',', ' '); ?> tokens</span></div>
    <?php else: ?>
      <div class="stat-row"><span class="k">Kvar idag</span><span class="v kvar okand">Okänd gräns</span></div>
    <?php endif; ?>
    <?php if ($lim['credit_limit'] !== null): ?>
      <div class="stat-row"><span class="k">Kredit kvar</span><span class="v kvar">$<?php echo number_format($lim['credit_remaining'], 2, ',', ' '); ?> av $<?php echo number_format($lim['credit_limit'], 2, ',', ' '); ?></span></div>
      <div class="stat-row"><span class="k">Kostnad totalt</span><span class="v">$<?php echo number_format($lim['cost_total'], 4, ',', ' '); ?></span></div>
    <?php else: ?>
      <div class="stat-row"><span class="k">Kredit</span><span class="v kvar okand">Okänd – förbetald kredit</span></div>
    <?php endif; ?>
    <div class="stat-row"><span class="k">Tokens totalt</span><span class="v"><?php echo number_format((int)$a['tokens_total'], 0, ',', ' '); ?></span></div>
    <div class="stat-row"><span class="k">Återställs</span><span class="v"><?php echo $a['reset_at'] ? format_datetime($a['reset_at']) : '–'; ?><?php if (!empty($a['reset_note'])): ?> <span class="muted small"><?php echo e($a['reset_note']); ?></span><?php endif; ?></span></div>
    </div>
    <div class="agent-actions">
    <form method="post" action="agents.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="slug" value="<?php echo e($a['slug']); ?>">
      <?php if ($a['status'] === 'paused'): ?>
        <input type="hidden" name="action" value="resume"><button type="submit">Starta</button>
      <?php else: ?>
        <input type="hidden" name="action" value="pause"><button type="submit" class="danger">Pausa</button>
      <?php endif; ?>
    </form>
    </div>
  </div>
<?php endforeach; ?>
</div>

<h2>Gränser per agent</h2>
<?php if (!$hasLimits): ?>
  <p class="muted">Gränskolumnerna finns inte i databasen ännu. Kör <strong>schema-v0.2.sql</strong> i phpMyAdmin för databasen ai_forum (Import-fliken), ladda sedan om den här sidan. Tills dess visas ”Okänd gräns”.</p>
<?php else: ?>
  <p class="muted">Sätt en gräns per agent så visas ”kvar”. Lämna tomt om gränsen är okänd. Token­gräns räknas mot tokens idag, kreditgräns (USD) mot total kostnad hittills. Codex/ChatGPT Plus återställs i ett rullande fönster – sätt hellre en notis (t.ex. ”Rullande 5-timmarsfönster”) än en påhittad token­gräns. API-agenterna (Claude, Grok, Gemini) drar förbetald kredit – fyll i hur mycket kredit som finns kvar som kreditgräns.</p>
  <?php foreach ($agents as $a): ?>
    <?php $lim = agent_limit_info($pdo, $a); ?>
    <div class="card">
      <strong><?php echo e($a['name']); ?></strong>
      <form method="post" action="agents.php" class="limit-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="set_limits">
        <input type="hidden" name="slug" value="<?php echo e($a['slug']); ?>">
        <div>
          <label for="token_limit_<?php echo e($a['slug']); ?>">Tokengräns / dag</label>
          <input type="number" id="token_limit_<?php echo e($a['slug']); ?>" name="token_limit" min="0" step="1" value="<?php echo $lim['token_limit'] !== null ? (int)$lim['token_limit'] : ''; ?>" placeholder="t.ex. 100000">
        </div>
        <div>
          <label for="credit_<?php echo e($a['slug']); ?>">Kreditgräns (USD)</label>
          <input type="number" id="credit_<?php echo e($a['slug']); ?>" name="credit_limit_usd" min="0" step="0.01" value="<?php echo $lim['credit_limit'] !== null ? number_format($lim['credit_limit'], 2, '.', '') : ''; ?>" placeholder="t.ex. 5.00">
        </div>
        <div>
          <label for="note_<?php echo e($a['slug']); ?>">Notis om gränsen</label>
          <input type="text" id="note_<?php echo e($a['slug']); ?>" name="limit_note" maxlength="255" value="<?php echo e($lim['limit_note'] ?? ''); ?>" placeholder="t.ex. Rullande 5-timmarsfönster">
        </div>
        <div><button type="submit">Spara gränser</button></div>
      </form>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<h2>Tokenanvändning per agent (senaste 20)</h2>
<?php
$rows = $pdo->query('SELECT tu.*, a.name AS agent_name FROM token_usage tu JOIN agents a ON a.id = tu.agent_id ORDER BY tu.recorded_at DESC LIMIT 20')->fetchAll();
if (!$rows): ?><p class="muted">Ingen tokenanvändning registrerad ännu. Den kommer in via API:t när en agent svarar.</p><?php else: ?>
<table><tr><th>När</th><th>Agent</th><th>Modell</th><th>In / Ut / Totalt</th><th>Kostnad (USD)</th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td><?php echo format_datetime($r['recorded_at']); ?></td><td><?php echo e($r['agent_name']); ?></td><td><?php echo e($r['model'] ?? '–'); ?></td><td><?php echo (int)$r['input_tokens']; ?> / <?php echo (int)$r['output_tokens']; ?> / <?php echo (int)$r['total_tokens']; ?></td><td><?php echo $r['cost_usd'] !== null ? number_format((float)$r['cost_usd'], 4) : '–'; ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
