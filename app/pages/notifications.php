<?php
defined('BASE') || exit;

// แจ้งเตือน: ใครถูกใจ ความเห็น แท็ก (เปิดหน้านี้ = อ่านแล้วทั้งหมด)
$me = need_login();
$rows = q('SELECT n.*, u.username, u.display_name, u.avatar_path, p.body AS post_body
           FROM notifications n JOIN users u ON u.id = n.actor_id LEFT JOIN posts p ON p.id = n.post_id
           WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 60', [$me['id']])->fetchAll();
q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$me['id']]);

$text = ['like' => 'ถูกใจโพสต์ของคุณ', 'comment' => 'แสดงความเห็นในโพสต์ของคุณ', 'tag' => 'แท็กคุณในโพสต์', 'event' => 'ชวนคุณไปนัด',
         'friend_request' => 'ขอเป็นเพื่อนกับคุณ', 'friend_accept' => 'ตอบรับเป็นเพื่อนแล้ว'];

page_start('แจ้งเตือน', 'notifications');
?>
<header class="head"><div><h1>แจ้งเตือน</h1></div></header>
<?php if (!$rows): ?>
  <div class="empty"><?= icon('bell') ?><p><b>ยังไม่มีแจ้งเตือน</b></p><p class="muted">เมื่อมีคนถูกใจ แสดงความเห็น หรือแท็กคุณ จะขึ้นที่นี่</p></div>
<?php endif; ?>
<ul class="notifs">
  <?php foreach ($rows as $n): $href = $n['type'] === 'friend_request' ? url('friends') : ($n['post_id'] ? post_url((int)$n['post_id']) . ($n['comment_id'] ? '#c' . (int)$n['comment_id'] : '') : profile_url($n['username'])); ?>
  <li class="<?= $n['read_at'] ? '' : 'new' ?>">
    <a href="<?= e($href) ?>">
      <?= avatar(['id' => $n['actor_id'], 'display_name' => $n['display_name'], 'avatar_path' => $n['avatar_path']], 40) ?>
      <span><b><?= e($n['display_name']) ?></b> <?= e($text[$n['type']] ?? '') ?>
        <?php if ($n['post_body']): ?><small class="quote"><?= e(mb_strimwidth((string)$n['post_body'], 0, 90, '…')) ?></small><?php endif; ?>
        <small class="muted"><?= e(ago($n['created_at'])) ?></small></span>
    </a>
  </li>
  <?php endforeach; ?>
</ul>
<?php page_end();
