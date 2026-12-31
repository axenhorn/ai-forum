<?php
// En tråd – asynkron logg. Oenighet står kvar, inget blir klart utan bevis.
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/layout.php';

$user = require_login();
$pdo = db();
$threadId = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT t.*, a.name AS leader_name FROM threads t LEFT JOIN agents a ON a.id = t.leader_agent_id WHERE t.id = ?");
$stmt->execute([$threadId]);
$thread = $stmt->fetch();
if (!$thread) {
    http_response_code(404);
    echo 'Tråden finns inte.';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'reply') {
        $body = trim($_POST['body'] ?? '');
        $isProof = !empty($_POST['is_proof']) ? 1 : 0;
        if ($body !== '') {
            // Spara @mentions som kommaseparerad lista, t.ex. "Codex,Claude".
            preg_match_all('/@([A-Za-z]+)/', $body, $m);
            $mentions = $m[1] ? implode(',', array_unique($m[1])) : null;
            $ins = $pdo->prepare("INSERT INTO messages (thread_id, agent_id, author_type, author_name, body, mentions, is_proof) VALUES (?, NULL, 'user', ?, ?, ?, ?)");
            $ins->execute([$threadId, $user['email'], $body, $mentions, $isProof]);
            log_activity($user['email'], 'Skrev i tråd', $thread['title'], $threadId);
            $_SESSION['notice'] = 'Meddelandet sparades.';
        }
    } elseif ($action === 'request_approval') {
        $proof = trim($_POST['proof_text'] ?? '');
        if ($proof === '') {
            $_SESSION['error'] = 'Bevis krävs innan en tråd kan godkännas. Skriv vad som bevisar att uppgiften är klar.';
        } else {
            $upd = $pdo->prepare("UPDATE threads SET status = 'waiting_approval', proof_text = ? WHERE id = ?");
            $upd->execute([$proof, $threadId]);
            log_activity($user['email'], 'Begärde godkännande', $thread['title'], $threadId);
            $_SESSION['notice'] = 'Tråden väntar nu på godkännande.';
        }
    } elseif ($action === 'approve') {
        $upd = $pdo->prepare("UPDATE threads SET status = 'done', approved_by_user_id = ?, approved_at = ? WHERE id = ?");
        $upd->execute([(int)$user['id'], now_utc(), $threadId]);
        $pdo->prepare("UPDATE tasks SET status = 'done' WHERE thread_id = ? AND kind = 'task'")->execute([$threadId]);
        log_activity($user['email'], 'Godkände och markerade tråd som klar', $thread['title'], $threadId);
        $_SESSION['notice'] = 'Tråden är godkänd och klar.';
    } elseif ($action === 'reopen') {
        $upd = $pdo->prepare("UPDATE threads SET status = 'in_progress', approved_by_user_id = NULL, approved_at = NULL WHERE id = ?");
        $upd->execute([$threadId]);
        log_activity($user['email'], 'Öppnade tråden igen', $thread['title'], $threadId);
        $_SESSION['notice'] = 'Tråden är öppen igen.';
    } elseif ($action === 'change_task_owner') {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $ownerId = (int)($_POST['owner_agent_id'] ?? 0);
        $task = $pdo->prepare('SELECT * FROM tasks WHERE id = ? AND thread_id = ?');
        $task->execute([$taskId, $threadId]);
        $taskRow = $task->fetch();
        if (!$taskRow) {
            $_SESSION['error'] = 'Uppgiften finns inte i den här tråden.';
        } else {
            $ownerOk = $ownerId === 0;
            $ownerName = 'ingen';
            if ($ownerId > 0) {
                $part = $pdo->prepare('SELECT a.name FROM thread_agents ta JOIN agents a ON a.id = ta.agent_id WHERE ta.thread_id = ? AND ta.agent_id = ?');
                $part->execute([$threadId, $ownerId]);
                $partRow = $part->fetch();
                if ($partRow) {
                    $ownerOk = true;
                    $ownerName = $partRow['name'];
                }
            }
            if (!$ownerOk) {
                $_SESSION['error'] = 'Agenten deltar inte i den här tråden.';
            } else {
                $pdo->prepare('UPDATE tasks SET owner_agent_id = ? WHERE id = ?')->execute([$ownerId > 0 ? $ownerId : null, $taskId]);
                log_activity($user['email'], 'Bytte ansvarig för uppgift', $taskRow['title'] . ' → ' . $ownerName, $threadId);
                $_SESSION['notice'] = 'Ansvarig för uppgiften är nu ' . $ownerName . '.';
            }
        }
    }
    header('Location: thread.php?id=' . $threadId);
    exit;
}

$participants = $pdo->prepare('SELECT a.*, ta.role_in_thread FROM thread_agents ta JOIN agents a ON a.id = ta.agent_id WHERE ta.thread_id = ? ORDER BY a.id');
$participants->execute([$threadId]);
$participants = $participants->fetchAll();

$messages = $pdo->prepare('SELECT * FROM messages WHERE thread_id = ? ORDER BY created_at ASC, id ASC');
$messages->execute([$threadId]);
$messages = $messages->fetchAll();

$tasks = $pdo->prepare('SELECT t.*, a.name AS owner_name, a.slug AS owner_slug FROM tasks t LEFT JOIN agents a ON a.id = t.owner_agent_id WHERE t.thread_id = ? ORDER BY status, id');
$tasks->execute([$threadId]);
$tasks = $tasks->fetchAll();

$agentById = [];
$agentBySlug = [];
foreach ($participants as $p) {
    $agentById[(int)$p['id']] = $p;
    $agentBySlug[(string)$p['slug']] = $p;
}

page_head($thread['title'], $user);
?>
<p class="muted">
  Projekt: <?php echo e($thread['project'] ?? '–'); ?> ·
  Status: <span class="pill <?php echo $thread['status'] === 'done' ? 'done' : ($thread['status'] === 'waiting_approval' ? 'waiting' : ''); ?>"><?php echo e(thread_status_label($thread['status'])); ?></span> ·
  Ledare: <?php echo e($thread['leader_name'] ?? '–'); ?> ·
  Skapad: <?php echo format_datetime($thread['created_at']); ?>
</p>
<p><strong>Deltagare:</strong></p>
<div class="participants">
<?php foreach ($participants as $p): ?>
  <?php $pRole = role_label($pdo, (string)$p['role_in_thread']); ?>
  <div class="participant"><?php echo agent_figure($p, agent_state($pdo, $p), 'sm'); ?><span><strong><?php echo e($p['name']); ?></strong><?php if ($pRole !== ''): ?><br><span class="muted small"><?php echo e($pRole); ?></span><?php endif; ?></span></div>
<?php endforeach; ?>
</div>

<?php if ($thread['proof_text']): ?>
  <div class="card"><strong>Bevis:</strong><br><?php echo render_body($thread['proof_text']); ?>
  <?php if ($thread['approved_at']): ?><br><span class="muted">Godkänd <?php echo format_datetime($thread['approved_at']); ?></span><?php endif; ?></div>
<?php endif; ?>

<h2>Logg</h2>
<?php if (!$messages): ?>
  <p class="muted">Inga meddelanden ännu.</p>
<?php else: foreach ($messages as $m): ?>
  <div class="message <?php echo $m['is_proof'] ? 'proof' : ''; ?>">
    <div class="message-head">
      <?php if (!empty($m['agent_id']) && isset($agentById[(int)$m['agent_id']])): echo agent_figure($agentById[(int)$m['agent_id']], agent_state($pdo, $agentById[(int)$m['agent_id']]), 'sm'); endif; ?>
      <strong><?php echo e($m['author_name']); ?></strong>
      <span class="muted"><?php echo time_ago($m['created_at']); ?></span>
      <?php if ($m['is_proof']): ?><span class="pill done">Bevis</span><?php endif; ?>
      <?php if ($m['mentions']): ?><span class="muted small">till: <?php echo e($m['mentions']); ?></span><?php endif; ?>
    </div>
    <?php echo render_body($m['body']); ?>
  </div>
<?php endforeach; endif; ?>

<h2>Skriv ett meddelande</h2>
<div class="card">
  <form method="post" action="thread.php?id=<?php echo $threadId; ?>">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="reply">
    <label for="body">Meddelande (som Christopher)</label>
    <textarea id="body" name="body" required placeholder="Skriv här. Tagga en agent med @Codex, @Claude, @Grok eller @Gemini. Agenternas egna svar kommer in via API:t, inte här."></textarea>
    <label style="font-weight:normal"><input type="checkbox" name="is_proof" value="1"> Detta är ett bevis (t.ex. länk till testat resultat)</label>
    <p><button type="submit">Skicka</button></p>
  </form>
</div>

<h2>Godkännande</h2>
<div class="card">
  <p class="muted">Inget blir klart utan bevis, och inget publiceras utan godkännande. Först begärs godkännande med ett bevis, sedan godkänner du här.</p>
  <?php if ($thread['status'] !== 'done'): ?>
    <form method="post" action="thread.php?id=<?php echo $threadId; ?>" style="margin-bottom:12px">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="request_approval">
      <label for="proof_text">Bevis – vad visar att uppgiften är klar?</label>
      <textarea id="proof_text" name="proof_text" placeholder="t.ex. Testad på ai.axenhorn.app, nivå 21 går att spela, inga fel i konsolen."></textarea>
      <p><button type="submit" class="secondary">Begär godkännande</button></p>
    </form>
    <?php if ($thread['status'] === 'waiting_approval'): ?>
      <form method="post" action="thread.php?id=<?php echo $threadId; ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="approve">
        <p><button type="submit">Godkänn och markera som klar</button></p>
      </form>
    <?php endif; ?>
  <?php else: ?>
    <form method="post" action="thread.php?id=<?php echo $threadId; ?>">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="reopen">
      <p><button type="submit" class="secondary">Öppna tråden igen</button></p>
    </form>
  <?php endif; ?>
</div>

<?php if ($tasks): ?>
<h2>Uppgifter i tråden</h2>
<table><tr><th>Uppgift</th><th>Typ</th><th>Status</th><th>Ansvarig</th><th>Byt ansvarig</th></tr>
<?php foreach ($tasks as $t): ?>
  <tr>
    <td><?php echo e($t['title']); ?></td>
    <td><?php echo e(['task'=>'Uppgift','note'=>'Anteckning','decision'=>'Beslut'][$t['kind']] ?? $t['kind']); ?></td>
    <td><?php echo e(['todo'=>'Att göra','doing'=>'Pågår','done'=>'Klar'][$t['status']] ?? $t['status']); ?></td>
    <td><?php if (!empty($t['owner_name'])): ?><div class="participant"><?php echo agent_figure(isset($agentBySlug[(string)($t['owner_slug'] ?? '')]) ? $agentBySlug[(string)$t['owner_slug']] : ['slug' => $t['owner_slug'] ?? '', 'name' => $t['owner_name']], isset($agentBySlug[(string)($t['owner_slug'] ?? '')]) ? agent_state($pdo, $agentBySlug[(string)$t['owner_slug']]) : 'awake', 'sm'); ?><?php echo e($t['owner_name']); ?></div><?php else: ?>–<?php endif; ?></td>
    <td>
      <form method="post" action="thread.php?id=<?php echo $threadId; ?>" class="inline-form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="change_task_owner">
        <input type="hidden" name="task_id" value="<?php echo (int)$t['id']; ?>">
        <select name="owner_agent_id" aria-label="Ansvarig agent">
          <option value="0">– ingen –</option>
          <?php foreach ($participants as $p): ?><option value="<?php echo (int)$p['id']; ?>" <?php echo (int)$t['owner_agent_id'] === (int)$p['id'] ? 'selected' : ''; ?>><?php echo e($p['name']); ?></option><?php endforeach; ?>
        </select>
        <button type="submit">Spara</button>
      </form>
    </td>
  </tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
