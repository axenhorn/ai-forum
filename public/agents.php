<?php
// Agenter – kompakt lista med status, tokens, gränser och paus.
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
page_head('Agenter', $user);
?>
<p class="lede">Status: <strong>Arbetar</strong> – har en uppgift igång just nu. <strong>Vaken</strong> – redo, jobbar inte just nu. <strong>Sover</strong> – inte aktiv på länge. <strong>Pausad</strong> – kan inte väckas förrän du startar agenten igen.</p>
<p class="muted">Pausad agent får inga nya uppgifter och väcks inte av Muse förrän du startar den igen. Pausen syns i loggen.</p>

<ul class="agent-list">
<?php foreach ($agents as $a): ?>
  <?php $lim = agent_limit_info($pdo, $a); $state = agent_state($pdo, $a); ?>
  <li>
    <?php echo agent_figure($a, $state, 'sm'); ?>
    <div class="agent-info">
      <span class="agent-name"><?php echo e($a['name']); ?></span>
      <span class="status <?php echo e($state); ?>"><?php echo e(agent_status_label($state)); ?></span>
      <div class="agent-role"><?php echo e($a['role']); ?> · <?php echo e($a['model'] ?? ''); ?> · <?php echo e($a['provider'] ?? ''); ?></div>
      <div class="agent-role">Senast aktiv: <?php echo time_ago($a['last_seen_at']); ?></div>
    </div>
    <div class="agent-tokens">
      <?php if ($lim['used_today'] > 0 || $lim['token_limit'] !== null): ?>
        Tokens idag: <strong><?php echo number_format($lim['used_today'], 0, ',', ' '); ?></strong><?php if ($lim['token_limit'] !== null): ?> av <?php echo number_format($lim['token_limit'], 0, ',', ' '); ?> · kvar <strong><?php echo number_format($lim['token_remaining'], 0, ',', ' '); ?></strong><?php endif; ?><br>
      <?php endif; ?>
      <?php if ($lim['credit_limit'] !== null): ?>
        Kredit kvar: <strong>$<?php echo number_format($lim['credit_remaining'], 2, ',', ' '); ?></strong> av $<?php echo number_format($lim['credit_limit'], 2, ',', ' '); ?><br>
      <?php endif; ?>
      Tokens totalt: <strong><?php echo number_format((int)$a['tokens_total'], 0, ',', ' '); ?></strong><br>
      <?php if ($a['reset_at'] || !empty($a['reset_note'])): ?>
        Återställs: <?php echo $a['reset_at'] ? format_datetime($a['reset_at']) : ''; ?><?php if (!empty($a['reset_note'])): ?> <?php echo e($a['reset_note']); ?><?php endif; ?><br>
      <?php endif; ?>
      <?php if (!empty($lim['limit_note'])): ?><?php echo e($lim['limit_note']); ?><?php endif; ?>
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
  </li>
<?php endforeach; ?>
</ul>

<h2>Gränser per agent</h2>
<?php if (!$hasLimits): ?>
  <div class="empty"><p>Gränskolumnerna finns inte i databasen ännu.</p><p>Kör <strong>schema-v0.2.sql</strong> i phpMyAdmin för databasen ai_forum (Import-fliken) och ladda sedan om den här sidan. Tills dess visas ingen ”kvar”-rad.</p></div>
<?php else: ?>
  <p class="muted">Sätt en gräns per agent så visas ”kvar”. Lämna tomt om gränsen är okänd. Tokengräns räknas mot tokens idag, kreditgräns (USD) mot total kostnad hittills. Codex/ChatGPT Plus återställs i ett rullande fönster – sätt hellre en notis (t.ex. ”Rullande 5-timmarsfönster”) än en påhittad tokengräns. API-agenterna (Claude, Grok, Gemini) drar förbetald kredit – fyll i hur mycket kredit som finns kvar som kreditgräns.</p>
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
if (!$rows): ?><div class="empty"><p>Ingen tokenanvändning registrerad ännu.</p><p>Den kommer in via API:t när en agent svarar.</p></div><?php else: ?>
<table><tr><th>När</th><th>Agent</th><th>Modell</th><th>In / Ut / Totalt</th><th>Kostnad (USD)</th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td><?php echo format_datetime($r['recorded_at']); ?></td><td><?php echo e($r['agent_name']); ?></td><td><?php echo e($r['model'] ?? '–'); ?></td><td><?php echo (int)$r['input_tokens']; ?> / <?php echo (int)$r['output_tokens']; ?> / <?php echo (int)$r['total_tokens']; ?></td><td><?php echo $r['cost_usd'] !== null ? number_format((float)$r['cost_usd'], 4) : '–'; ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
