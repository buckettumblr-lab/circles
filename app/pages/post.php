<?php
defined('BASE') || exit;

// โพสต์เดียว พร้อมความเห็น
$me = need_login();
$uid = (int)$me['id'];
$id = (int)($_GET['id'] ?? 0);
$p = $id ? load_post($uid, $id) : null;
if (!$p) not_found('ไม่พบโพสต์นี้');

$comments = q('SELECT c.*, u.username, u.display_name, u.avatar_path FROM comments c JOIN users u ON u.id = c.author_id
               WHERE c.post_id = ? AND c.deleted_at IS NULL ORDER BY c.id', [$id])->fetchAll();
$title = mb_substr(trim((string)$p['body']), 0, 40) ?: 'โพสต์ของ ' . $p['display_name'];

page_start($title, '');
?>
<header class="head">
  <div><small><a href="<?= e(url('home')) ?>">← หน้าแรก</a></small><h1>โพสต์</h1></div>
</header>
<?= render_post($p, $me, true) ?>

<section class="card" id="comments">
  <h2>ความเห็น <?= count($comments) ? '(' . count($comments) . ')' : '' ?></h2>
  <?php if (!$comments): ?><p class="muted">ยังไม่มีความเห็น เริ่มคนแรกเลย</p><?php endif; ?>
  <ul class="comments">
    <?php foreach ($comments as $c): ?>
    <li id="c<?= (int)$c['id'] ?>">
      <a href="<?= e(profile_url($c['username'])) ?>"><?= avatar(['id' => $c['author_id'], 'display_name' => $c['display_name'], 'avatar_path' => $c['avatar_path']], 36) ?></a>
      <div class="cbody">
        <div class="ctop"><a href="<?= e(profile_url($c['username'])) ?>"><b><?= e($c['display_name']) ?></b></a> <small class="muted"><?= e(ago($c['created_at'])) ?></small>
          <?php if ((int)$c['author_id'] === $uid || (int)$p['author_id'] === $uid || $me['role'] === 'admin'): ?>
            <?= act_form('comment_delete', ['id' => $c['id']], '<button class="link-btn" type="submit">ลบ</button>', 'inline-form', 'data-confirm="ลบความเห็นนี้?"') ?>
          <?php endif; ?>
        </div>
        <div><?= rich_text($c['body']) ?></div>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?= act_form('comment', ['id' => $id], '<div class="comment-form">' . avatar($me, 36) . '<label class="sr" for="cbody">เขียนความเห็น</label><textarea id="cbody" name="body" rows="1" maxlength="2000" placeholder="เขียนความเห็น…" data-enter-submit required></textarea><button class="btn primary" type="submit">ส่ง</button></div>') ?>
</section>
<?php page_end();
