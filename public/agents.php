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
    } elseif ($action === 'add_role') {
        // Roller (v0.8): slug härleds från namnet, aldrig fri text från formuläret.
        if (!roles_table_exists($pdo)) {
            $_SESSION['error'] = 'Rolltabellen finns inte i databasen ännu. Kör schema-v0.8.sql i phpMyAdmin först (se README.md).';
        } else {
            $roleName = trim((string)($_POST['role_name'] ?? ''));
            $roleDesc = trim((string)($_POST['role_description'] ?? ''));
            $newSlug = role_slugify($roleName);
            if ($roleName === '' || $newSlug === '') {
                $_SESSION['error'] = 'Rollen behöver ett namn som går att göra en slug av.';
            } else {
                $exists = $pdo->prepare('SELECT slug FROM roles WHERE slug = ?');
                $exists->execute([$newSlug]);
                if ($exists->fetch()) {
                    $_SESSION['error'] = 'Rollen finns redan.';
                } else {
                    $maxOrder = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM roles')->fetchColumn();
                    $pdo->prepare('INSERT INTO roles (slug, name, description, sort_order, active) VALUES (?, ?, ?, ?, 1)')
                        ->execute([$newSlug, mb_substr($roleName, 0, 100), $roleDesc !== '' ? mb_substr($roleDesc, 0, 255) : null, $maxOrder + 10]);
                    log_activity($user['email'], 'Lade till roll', $roleName);
                    $_SESSION['notice'] = 'Rollen "' . $roleName . '" lades till.';
                }
            }
        }
    } elseif ($action === 'toggle_role') {
        $roleSlug = trim((string)($_POST['role_slug'] ?? ''));
        if (!roles_table_exists($pdo) || $roleSlug === '') {
            $_SESSION['error'] = 'Rollen finns inte.';
        } else {
            $roleStmt = $pdo->prepare('SELECT slug, name, active FROM roles WHERE slug = ?');
            $roleStmt->execute([$roleSlug]);
            $roleRow = $roleStmt->fetch();
            if (!$roleRow) {
                $_SESSION['error'] = 'Rollen finns inte.';
            } else {
                // Inaktivering döljer rollen i dropdownen. Befintliga trådars
                // roller påverkas inte – role_in_thread är fristående text.
                $newActive = (int)$roleRow['active'] === 1 ? 0 : 1;
                $pdo->prepare('UPDATE roles SET active = ? WHERE slug = ?')->execute([$newActive, $roleSlug]);
                log_activity($user['email'], $newActive === 1 ? 'Aktiverade roll' : 'Inaktiverade roll', (string)$roleRow['name']);
                $_SESSION['notice'] = 'Rollen "' . $roleRow['name'] . '" är nu ' . ($newActive === 1 ? 'aktiv.' : 'inaktiverad.');
            }
        }
    }
    header('Location: agents.php');
    exit;
}

$agents = agents_all($pdo);
$hasLimits = agent_has_limits($pdo);
page_head('Agenter', $user);
?>
<details class="legend"><summary>Om status och paus</summary><p class="lede">Status: <strong>Arbetar</strong> – har en uppgift igång just nu. <strong>Vaken</strong> – redo, jobbar inte just nu. <strong>Sover</strong> – inte aktiv på länge. <strong>Pausad</strong> – kan inte väckas förrän du startar agenten igen.</p>
<p class="muted">Pausad agent får inga nya uppgifter och väcks inte av Muse förrän du startar den igen. Pausen syns i loggen.</p></details>

<ul class="agent-list">
<?php foreach ($agents as $a): ?>
  <?php $lim = agent_limit_info($pdo, $a); $state = agent_state($pdo, $a); ?>
  <li>
    <?php echo agent_figure($a, $state, 'sm'); ?>
    <div class="agent-info">
      <span class="agent-name"><?php echo e($a['name']); ?></span>
      <span class="status <?php echo e($state); ?>"><?php echo e(agent_status_label($state)); ?></span>
      <div class="agent-role"><?php echo e($a['role']); ?></div>
      <div class="agent-role">Senast aktiv: <?php echo time_ago($a['last_seen_at']); ?></div>
    </div>
    <div class="model"><strong><?php echo e($a['model'] ?? ''); ?></strong><span><?php echo e($a['provider'] ?? ''); ?></span></div>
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
    <details class="limits"><summary><?php echo e($a['name']); ?></summary>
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
    </details>
  <?php endforeach; ?>
<?php endif; ?>

<h2>Roller</h2>
<?php $hasRoles = roles_table_exists($pdo); $allRoles = $hasRoles ? roles_all($pdo, false) : []; ?>
<?php if (!$hasRoles): ?>
  <div class="empty"><p>Rolltabellen finns inte i databasen ännu.</p><p>Kör <strong>schema-v0.8.sql</strong> i phpMyAdmin för databasen ai_forum (Import-fliken) och ladda sedan om den här sidan. Tills dess sparas ledaren som projektledare och övriga som deltagare när en tråd skapas.</p></div>
<?php else: ?>
  <p class="muted">Roller väljs per agent när en tråd skapas. En inaktiverad roll syns inte i dropdownen, men trådar som redan använder den påverkas inte. Roller raderas aldrig här – inaktivera i stället.</p>
  <table class="roles"><tr><th>Roll</th><th>Beskrivning</th><th>Status</th><th></th></tr>
  <?php foreach ($allRoles as $r): ?>
    <tr>
      <td><strong><?php echo e($r['name']); ?></strong><br><span class="muted small"><?php echo e($r['slug']); ?></span></td>
      <td><?php echo e($r['description'] ?? '–'); ?></td>
      <td><?php echo (int)$r['active'] === 1 ? 'Aktiv' : 'Inaktiverad'; ?></td>
      <td>
        <form method="post" action="agents.php" class="inline-form">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="toggle_role">
          <input type="hidden" name="role_slug" value="<?php echo e($r['slug']); ?>">
          <button type="submit" class="secondary"><?php echo (int)$r['active'] === 1 ? 'Inaktivera' : 'Aktivera'; ?></button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </table>
  <div class="card">
    <strong>Lägg till roll</strong>
    <form method="post" action="agents.php" class="limit-form">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="add_role">
      <div>
        <label for="role_name">Namn</label>
        <input type="text" id="role_name" name="role_name" maxlength="100" required placeholder="t.ex. Ljuddesigner">
      </div>
      <div>
        <label for="role_description">Beskrivning</label>
        <input type="text" id="role_description" name="role_description" maxlength="255" placeholder="Kort beskrivning av rollen">
      </div>
      <div><button type="submit">Lägg till roll</button></div>
    </form>
  </div>
<?php endif; ?>

<h2>Tokenanvändning per agent (senaste 20)</h2>
<?php
$rows = $pdo->query('SELECT tu.*, a.name AS agent_name FROM token_usage tu JOIN agents a ON a.id = tu.agent_id ORDER BY tu.recorded_at DESC LIMIT 20')->fetchAll();
if (!$rows): ?><div class="empty"><p>Ingen tokenanvändning registrerad ännu.</p><p>Den kommer in via API:t när en agent svarar.</p></div><?php else: ?>
<table class="usage"><tr><th>När</th><th>Agent</th><th>Modell</th><th>In / Ut / Totalt</th><th>Kostnad (USD)</th></tr>
<?php foreach ($rows as $r): ?>
  <tr><td><?php echo format_datetime($r['recorded_at']); ?></td><td><?php echo e($r['agent_name']); ?></td><td><?php echo e($r['model'] ?? '–'); ?></td><td><?php echo (int)$r['input_tokens']; ?> / <?php echo (int)$r['output_tokens']; ?> / <?php echo (int)$r['total_tokens']; ?></td><td><?php echo $r['cost_usd'] !== null ? number_format((float)$r['cost_usd'], 4) : '–'; ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
