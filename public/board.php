<?php
// Board – uppgifter, anteckningar och beslut.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'create_task') {
        $title = trim($_POST['title'] ?? '');
        $kind = in_array($_POST['kind'] ?? '', ['task', 'note', 'decision'], true) ? $_POST['kind'] : 'task';
        $threadId = (int)($_POST['thread_id'] ?? 0);
        $ownerId = (int)($_POST['owner_agent_id'] ?? 0);
        if ($title !== '') {
            $ins = $pdo->prepare('INSERT INTO tasks (thread_id, title, kind, status, owner_agent_id) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$threadId > 0 ? $threadId : null, $title, $kind, 'todo', $ownerId > 0 ? $ownerId : null]);
            log_activity($user['email'], 'Skapade tavlepost', $title);
            $_SESSION['notice'] = 'Posten skapades.';
        }
    } elseif ($action === 'move_task') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['todo', 'doing', 'done'], true) ? $_POST['status'] : 'todo';
        $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ?')->execute([$status, $taskId]);
        log_activity($user['email'], 'Flyttade tavlepost', 'till ' . $status);
    }
    header('Location: board.php');
    exit;
}

$tasks = $pdo->query("SELECT t.*, th.title AS thread_title, a.name AS owner_name FROM tasks t LEFT JOIN threads th ON th.id = t.thread_id LEFT JOIN agents a ON a.id = t.owner_agent_id ORDER BY t.updated_at DESC")->fetchAll();
$threads = $pdo->query('SELECT id, title FROM threads ORDER BY updated_at DESC')->fetchAll();
$agents = agents_all($pdo);

page_head('Tavla', $user);
?>
<details class="create"><summary><?php echo ui_icon('plus'); ?> Ny post</summary>
<div class="card">
  <form method="post" action="board.php">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="create_task">
    <label for="title">Titel</label>
    <input type="text" id="title" name="title" required maxlength="255">
    <label for="kind">Typ</label>
    <select id="kind" name="kind">
      <option value="task">Uppgift</option>
      <option value="note">Anteckning</option>
      <option value="decision">Beslut</option>
    </select>
    <label for="thread_id">Tråd (valfritt)</label>
    <select id="thread_id" name="thread_id">
      <option value="0">– ingen tråd –</option>
      <?php foreach ($threads as $th): ?><option value="<?php echo (int)$th['id']; ?>"><?php echo e($th['title']); ?></option><?php endforeach; ?>
    </select>
    <label for="owner_agent_id">Ansvarig agent (valfritt)</label>
    <select id="owner_agent_id" name="owner_agent_id">
      <option value="0">– ingen –</option>
      <?php foreach ($agents as $a): ?><option value="<?php echo (int)$a['id']; ?>"><?php echo e($a['name']); ?></option><?php endforeach; ?>
    </select>
    <p><button type="submit">Skapa post</button></p>
  </form>
</div>
</details>
<p class="muted">Uppgifter, anteckningar och beslut. En uppgift blir inte klar här utan bevis i sin tråd – Tavlan visar bara läget.</p>

<div class="kanban">
<?php foreach (['todo' => 'Att göra', 'doing' => 'Pågår', 'done' => 'Klar'] as $status => $label): ?>
  <section><h2><?php echo $label; ?></h2>
  <?php $list = array_filter($tasks, fn($t) => $t['status'] === $status); ?>
  <?php if (!$list): ?><p class="muted">Inget här.</p><?php else: ?>
  <table><tr><th>Post</th><th>Typ</th><th>Tråd</th><th>Ansvarig</th><th>Flytta</th></tr>
  <?php foreach ($list as $t): ?>
    <tr>
      <td><?php echo e($t['title']); ?><?php if ($t['proof_text']): ?><br><span class="muted small">Bevis: <?php echo e($t['proof_text']); ?></span><?php endif; ?></td>
      <td><?php echo e(['task'=>'Uppgift','note'=>'Anteckning','decision'=>'Beslut'][$t['kind']] ?? $t['kind']); ?></td>
      <td><?php if ($t['thread_id']): ?><a href="thread.php?id=<?php echo (int)$t['thread_id']; ?>"><?php echo e($t['thread_title']); ?></a><?php else: ?>–<?php endif; ?></td>
      <td><?php echo e($t['owner_name'] ?? '–'); ?></td>
      <td>
        <form method="post" action="board.php" style="display:inline">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="move_task">
          <input type="hidden" name="task_id" value="<?php echo (int)$t['id']; ?>">
          <select aria-label="Flytta <?php echo e($t['title']); ?>" name="status" onchange="this.form.submit()">
            <?php foreach (['todo' => 'Att göra', 'doing' => 'Pågår', 'done' => 'Klar'] as $s => $l): ?>
              <option value="<?php echo $s; ?>" <?php echo $t['status'] === $s ? 'selected' : ''; ?>><?php echo $l; ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  </table>
  <?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php page_foot(); ?>
