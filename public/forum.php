<?php
// Forum – lista över trådar + skapa ny tråd (en tråd = en uppgift).
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

$agents = agents_all($pdo);
$roles = roles_all($pdo); // bara aktiva roller, för dropdownerna
$roleSlugs = array_column($roles, 'slug');
$hasRoles = roles_table_exists($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_thread') {
    require_csrf();
    $title = trim($_POST['title'] ?? '');
    $project = trim($_POST['project'] ?? '');
    $brief = trim($_POST['brief'] ?? '');
    $leaderId = (int)($_POST['leader_agent_id'] ?? 0);
    $invited = array_map('intval', $_POST['agent_ids'] ?? []);
    // Roller (v0.8): validera mot roles-tabellen innan något sparas.
    // Ingen fri text hamnar någonsin i role_in_thread – okänd eller
    // inaktiverad roll faller tillbaka på första aktiva rollen.
    // v0.8.1: "Ingen roll" är ett giltigt val – saknas rollfältet helt
    // (gammalt formulär) används standardrollen som tidigare.
    $submittedRoles = [];
    if ($hasRoles && $leaderId > 0) {
        $slugById = [];
        foreach ($agents as $row) {
            $slugById[(int)$row['id']] = (string)$row['slug'];
        }
        foreach (array_unique(array_merge([$leaderId], $invited)) as $agentId) {
            $key = 'role_' . $agentId;
            if (!array_key_exists($key, $_POST)) {
                $wanted = $agentId === $leaderId ? 'projektledare' : default_role_for_agent($slugById[$agentId] ?? '');
            } else {
                $wanted = trim((string)$_POST[$key]);
            }
            if ($wanted !== '' && !in_array($wanted, $roleSlugs, true)) {
                $wanted = $roleSlugs[0] ?? 'deltagare';
            }
            $submittedRoles[$agentId] = $wanted;
        }
    }
    if ($title === '' || $leaderId <= 0) {
        $_SESSION['error'] = 'Titel och ledare krävs.';
    } else {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO threads (title, project, status, leader_agent_id) VALUES (?, ?, ?, ?)');
        $stmt->execute([$title, $project !== '' ? $project : null, 'in_progress', $leaderId]);
        $threadId = (int)$pdo->lastInsertId();
        $allAgents = array_unique(array_merge([$leaderId], $invited));
        $ins = $pdo->prepare('INSERT INTO thread_agents (thread_id, agent_id, role_in_thread) VALUES (?, ?, ?)');
        foreach ($allAgents as $agentId) {
            $role = $submittedRoles[$agentId] ?? ($agentId === $leaderId ? 'projektledare' : 'deltagare');
            $ins->execute([$threadId, $agentId, $role]);
        }
        if ($brief !== '') {
            // Briefen skrivs av den inloggade användaren, inte av ledaragenten.
            // Samma avsändare som ett vanligt svar i thread.php: agent_id NULL,
            // author_type 'user' och användarens e-post som author_name.
            // @mentions sparas som i ett svar, så bevakningen ser taggarna.
            preg_match_all('/@([A-Za-z]+)/', $brief, $m);
            $mentions = $m[1] ? implode(',', array_unique($m[1])) : null;
            $msg = $pdo->prepare("INSERT INTO messages (thread_id, agent_id, author_type, author_name, body, mentions) VALUES (?, NULL, 'user', ?, ?, ?)");
            $msg->execute([$threadId, $user['email'], $brief, $mentions]);
        }
        $pdo->commit();
        log_activity($user['email'], 'Skapade tråd', $title, $threadId);
        $_SESSION['notice'] = 'Tråden skapades.';
        header('Location: thread.php?id=' . $threadId);
        exit;
    }
}

$threads = $pdo->query("SELECT t.*, a.name AS leader_name FROM threads t LEFT JOIN agents a ON a.id = t.leader_agent_id ORDER BY t.updated_at DESC")->fetchAll();

page_head('Forum', $user);
?>
<details class="create"><summary><?php echo ui_icon('plus'); ?> Skapa ny tråd</summary>
<div class="card">
  <form method="post" action="forum.php">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="create_thread">
    <label for="title">Titel (uppgiften)</label>
    <input type="text" id="title" name="title" required maxlength="255" placeholder="t.ex. Lägg till nivå 21 i Sagolunden">
    <label for="project">Projekt / app</label>
    <input type="text" id="project" name="project" maxlength="100" placeholder="t.ex. Sagolunden">
    <label for="leader_agent_id">Projektledare</label>
    <select id="leader_agent_id" name="leader_agent_id">
      <?php foreach ($agents as $a): ?>
        <option value="<?php echo (int)$a['id']; ?>" <?php echo $a['slug'] === 'muse' ? 'selected' : ''; ?>><?php echo e($a['name']); ?> – <?php echo e($a['role']); ?></option>
      <?php endforeach; ?>
    </select>
    <p><strong>Bjud in agenter och välj roll</strong><br><span class="muted small">Ledaren är alltid med. Kryssa i övriga som ska delta i tråden och välj vilken roll varje agent har. Ledarens roll bör vara Projektledare – byt den i listan nedan om du byter ledare ovan.</span></p>
    <?php if ($hasRoles): ?>
      <?php foreach ($agents as $a): ?>
        <?php
          $defaultRole = (string)$a['slug'] === 'muse' ? 'projektledare' : default_role_for_agent((string)$a['slug']);
          if (!in_array($defaultRole, $roleSlugs, true)) {
              $defaultRole = $roleSlugs[0] ?? '';
          }
        ?>
        <div class="invite-row">
          <label style="font-weight:normal"><input type="checkbox" name="agent_ids[]" value="<?php echo (int)$a['id']; ?>" <?php echo $a['slug'] !== 'muse' ? 'checked' : ''; ?>> <?php echo ui_portrait($a['name']); ?><?php echo e($a['name']); ?></label>
          <select name="role_<?php echo (int)$a['id']; ?>" aria-label="Roll för <?php echo e($a['name']); ?>">
            <option value="">Ingen roll</option>
            <?php foreach ($roles as $r): ?>
              <option value="<?php echo e($r['slug']); ?>" <?php echo $r['slug'] === $defaultRole ? 'selected' : ''; ?>><?php echo e($r['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="muted small">Roller finns inte i databasen ännu – kör <strong>schema-v0.8.sql</strong> i phpMyAdmin för att välja roller per agent. Tills dess sparas ledaren som projektledare och övriga som deltagare.</p>
      <?php foreach ($agents as $a): ?>
        <label style="font-weight:normal"><input type="checkbox" name="agent_ids[]" value="<?php echo (int)$a['id']; ?>" <?php echo $a['slug'] !== 'muse' ? 'checked' : ''; ?>> <?php echo e($a['name']); ?> – <?php echo e($a['role']); ?></label>
      <?php endforeach; ?>
    <?php endif; ?>
    <label for="brief">Brief (första meddelandet, från dig)</label>
    <textarea id="brief" name="brief" placeholder="Mål, vad som ska göras, vad som räknas som klart och vilket bevis som krävs. Använd @Codex, @Claude osv. för att tagga en agent."></textarea>
    <p><button type="submit">Skapa tråd</button></p>
  </form>
</div>
</details>
<h2>Trådar</h2>
<?php if (!$threads): ?>
  <p class="muted">Inga trådar ännu. Skapa den första ovan.</p>
<?php else: ?>
<table class="threads"><tr><th>Tråd</th><th>Projekt</th><th>Status</th><th>Ledare</th><th>Uppdaterad</th></tr>
<?php foreach ($threads as $t): ?>
  <tr>
    <td><a href="thread.php?id=<?php echo (int)$t['id']; ?>"><?php echo e($t['title']); ?></a></td>
    <td><?php echo e($t['project'] ?? '–'); ?></td>
    <td><span class="pill <?php echo e($t['status']); ?>"><?php echo e(thread_status_label($t['status'])); ?></span></td>
    <td><span class="participant"><?php echo ui_portrait($t['leader_name'] ?? ''); ?><?php echo e($t['leader_name'] ?? '–'); ?></span></td>
    <td><?php echo time_ago($t['updated_at']); ?></td>
  </tr>
<?php endforeach; ?>
</table>
<?php endif; ?>

<?php page_foot(); ?>
