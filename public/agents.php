<?php
// AIs – statuslista med paus-knapp, tokens och återställning.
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
    }
    header('Location: agents.php');
    exit;
}

$agents = agents_all($pdo);
page_head('AIs', $user);
?>
<p class="muted">Pausad agent får inga nya uppgifter och väcks inte av Muse förrän du startar den igen. Pausen syns i loggen.</p>
<table><tr><th>Agent</th><th>Roll</th><th>Modell</th><th>Status</th><th>Senast här</th><th>Tokens idag / totalt</th><th>Återställs</th><th></th></tr>
<?php foreach ($agents as $a): ?>
  <tr>
    <td><strong><?php echo e($a['name']); ?></strong><br><span class="muted small"><?php echo e($a['provider'] ?? ''); ?></span></td>
    <td><?php echo e($a['role']); ?></td>
    <td><?php echo e($a['model'] ?? '–'); ?></td>
    <td><?php echo $a['status'] === 'paused' ? 'Pausad' : 'Aktiv'; ?></td>
    <td><?php echo time_ago($a['last_seen_at']); ?></td>
    <td><?php echo number_format(tokens_today($pdo, (int)$a['id']), 0, ',', ' '); ?> / <?php echo number_format((int)$a['tokens_total'], 0, ',', ' '); ?></td>
    <td><?php echo $a['reset_at'] ? format_datetime($a['reset_at']) : '–'; ?><?php if (!empty($a['reset_note'])): ?><br><span class="muted small"><?php echo e($a['reset_note']); ?></span><?php endif; ?></td>
    <td>
      <form method="post" action="agents.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="slug" value="<?php echo e($a['slug']); ?>">
        <?php if ($a['status'] === 'paused'): ?>
          <input type="hidden" name="action" value="resume"><button type="submit">Starta</button>
        <?php else: ?>
          <input type="hidden" name="action" value="pause"><button type="submit" class="danger">Pausa</button>
        <?php endif; ?>
      </form>
    </td>
  </tr>
<?php endforeach; ?>
</table>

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
