<?php
defined('BASE') || exit;

$me = need_login();
$uname = strtolower(trim((string)($_GET['u'] ?? $me['username'])));
$u = q('SELECT * FROM users WHERE username = ?', [$uname])->fetch();
$isAdmin = $me['role'] === 'admin';

if (!$u || ($u['status'] !== 'active' && !$isAdmin)) {
    http_response_code(404);
    page_start('ไม่พบผู้ใช้', 'profile');
    echo '<div class="card"><h1>ไม่พบผู้ใช้นี้</h1><p class="muted">บัญชีอาจถูกลบหรือระงับการใช้งาน</p><a class="btn" href="' . e(url('home')) . '">กลับหน้าแรก</a></div>';
    page_end();
    exit;
}

$self = (int)$u['id'] === (int)$me['id'];
$canView = can_view_profile($u, $me);
$rel = relation((int)$me['id'], (int)$u['id']);
$before = (int)($_GET['before'] ?? 0);
$limit = 20;
$list = load_posts((int)$me['id'], 'p.author_id = ?', [$u['id']], $limit + 1, $before);
$more = count($list) > $limit;
$list = array_slice($list, 0, $limit);
[$vis, $vp] = vis_sql((int)$me['id']);
$posts = (int)q("SELECT COUNT(*) FROM posts p JOIN users au ON au.id = p.author_id WHERE $vis AND p.author_id = ?", array_merge($vp, [$u['id']]))->fetchColumn();
$myCircles = $self ? [] : my_circles((int)$me['id']);
$inMine = $self ? [] : array_map('intval', q('SELECT cm.circle_id FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ? AND cm.member_id = ?', [$me['id'], $u['id']])->fetchAll(PDO::FETCH_COLUMN));
$circles = (int)q('SELECT COUNT(*) FROM circles WHERE owner_id = ?', [$u['id']])->fetchColumn();

page_start($u['display_name'] . ' (@' . $u['username'] . ')', $self ? 'profile' : '');
?>
<header class="head"><div><h1><?= e($u['display_name']) ?><?= $u['is_private'] ? ' ' . lock_icon() : '' ?></h1><small><?= $canView ? $posts . ' โพสต์' : 'บัญชีส่วนตัว' ?></small></div></header>
<section class="profile">
  <div class="cover"></div>
  <div class="pbody">
    <div class="pav"><?= avatar($u, 112) ?></div>
    <div class="pmain">
      <h1><?= e($u['display_name']) ?></h1>
      <div class="muted">@<?= e($u['username']) ?>
        <?php if ($u['role'] === 'admin'): ?><span class="tag st-ans">ผู้ดูแลระบบ</span><?php endif; ?>
        <?php if ($u['status'] !== 'active'): ?><span class="tag st-closed">ถูกระงับ</span><?php endif; ?>
      </div>
      <?php if ($canView): ?>
      <?php if ($u['bio']): ?><p class="bio"><?= nl2br(e($u['bio'])) ?></p><?php elseif ($self): ?><p class="bio muted">ยังไม่มีคำแนะนำตัว</p><?php endif; ?>
      <div class="stats">
        <span><b><?= $posts ?></b> โพสต์</span>
        <span><b><?= $circles ?></b> วง</span>
        <span>เข้าร่วม <?= e(thai_date($u['created_at'], false)) ?></span>
        <?php if ($self && $u['is_private']): ?><span class="muted"><?= lock_icon() ?> บัญชีส่วนตัว</span><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="pact">
      <?php if ($self): ?>
        <a class="btn primary" href="<?= e(url('edit')) ?>">แก้ไขโปรไฟล์</a>
      <?php else: ?>
        <?php if ($u['is_private'] || $rel !== 'none'): ?><?= friend_button($u, $me, false) ?><?php endif; ?>
        <?php if ($canView): ?><a class="btn<?= $u['is_private'] ? '' : ' primary' ?>" href="<?= e(url('messages', ['with' => $u['username']])) ?>">ส่งข้อความ</a><?php endif; ?>
      <?php endif; ?>
      <?php if ($isAdmin && !$self): ?>
        <a class="btn" href="<?= e(url('admin_user', ['id' => $u['id']])) ?>">จัดการในหลังบ้าน</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if (!$canView): ?>
<section class="card private-note">
  <?= lock_icon() ?>
  <div><b>บัญชีนี้เป็นส่วนตัว</b>
  <p class="muted"><?= $rel === 'sent' ? 'ส่งคำขอแล้ว เมื่อ ' . e($u['display_name']) . ' ตอบรับ จะเห็นโพสต์และข้อมูลโปรไฟล์' : ($rel === 'received' ? e($u['display_name']) . ' ขอเป็นเพื่อนกับคุณ ตอบรับแล้วจะเห็นโพสต์ของกันและกัน' : 'ขอเป็นเพื่อนก่อน เมื่อเขาตอบรับจะเห็นโพสต์และข้อมูลโปรไฟล์') ?></p></div>
</section>
<?php endif; ?>

<?php if (!$self && $u['status'] === 'active' && $canView): ?>
<section class="card">
  <h2>ใส่ <?= e($u['display_name']) ?> ไว้ในวงของคุณ</h2>
  <?php if (!$myCircles): ?>
    <p class="muted">ยังไม่มีวง <a href="<?= e(url('circles')) ?>">สร้างวงก่อน</a></p>
  <?php else: ?>
    <?php $boxes = ''; foreach ($myCircles as $c) $boxes .= '<label class="pill"><input type="checkbox" name="circles[]" value="' . (int)$c['id'] . '"' . (in_array((int)$c['id'], $inMine, true) ? ' checked' : '') . '><i class="cdot" style="background:' . e($c['color']) . '"></i><span>' . e($c['name']) . '</span></label>'; ?>
    <?= act_form('member_set', ['user' => $u['id']], '<div class="pills">' . $boxes . '</div><button class="btn primary small" type="submit">บันทึกวง</button>', 'stack-form') ?>
    <p class="muted small">เขาจะไม่รู้ว่าอยู่ในวงชื่ออะไร แต่จะเห็นโพสต์ที่คุณส่งให้วงนั้น</p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($self && !$before): ?><section class="card compose-card"><?= compose_form($me, 'prof') ?></section><?php endif; ?>

<section class="feed" aria-label="โพสต์ของ <?= e($u['display_name']) ?>">
  <?php if (!$list && $canView): ?><div class="empty"><p><b><?= $self ? 'คุณยังไม่ได้โพสต์' : 'ยังไม่มีโพสต์ที่คุณเห็นได้' ?></b></p><?php if (!$self): ?><p class="muted">เขาอาจโพสต์ให้เฉพาะบางวง</p><?php endif; ?></div><?php endif; ?>
  <?php foreach ($list as $p) echo render_post($p, $me); ?>
</section>
<?php if ($more): ?><div class="more"><a class="btn" href="<?= e(url('profile', ['u' => $u['username'], 'before' => end($list)['id']])) ?>">โพสต์ก่อนหน้า</a></div><?php endif; ?>
<?php page_end();
