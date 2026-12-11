<?php
defined('BASE') || exit;

// หน้าแรก: ฟีดโพสต์
//   ค่าเริ่มต้น = โพสต์ของฉัน + คนในวงของฉัน + โพสต์ที่ส่งถึงฉันโดยตรง
//   ?c=วง    = เฉพาะคนในวงนั้น
//   ?f=public = โพสต์สาธารณะทั้งระบบ
$me = need_login();
$uid = (int)$me['id'];
$circles = my_circles($uid);
$cid = (int)($_GET['c'] ?? 0);
$f = (string)($_GET['f'] ?? '');
$before = (int)($_GET['before'] ?? 0);

$cur = null;
if ($cid) {
    foreach ($circles as $c) if ((int)$c['id'] === $cid) $cur = $c;
    if (!$cur) redirect(url('home'));
    $where = 'p.author_id IN (SELECT member_id FROM circle_members WHERE circle_id = ?)';
    $params = [$cid];
} elseif ($f === 'public') {
    $where = "p.visibility = 'public'";
    $params = [];
} else {
    $where = 'p.author_id = ? OR p.author_id IN (SELECT cm.member_id FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ?)
              OR EXISTS (SELECT 1 FROM post_audience_circles pac JOIN circle_members cm2 ON cm2.circle_id = pac.circle_id WHERE pac.post_id = p.id AND cm2.member_id = ?)
              OR EXISTS (SELECT 1 FROM post_audience_users pau WHERE pau.post_id = p.id AND pau.user_id = ?)';
    $params = [$uid, $uid, $uid, $uid];
}
$limit = 20;
$posts = load_posts($uid, $where, $params, $limit + 1, $before);
$more = count($posts) > $limit;
$posts = array_slice($posts, 0, $limit);

$qs = $cid ? ['c' => $cid] : ($f === 'public' ? ['f' => 'public'] : []);

page_start('หน้าแรก', 'home');
?>
<header class="head">
  <div><h1>หน้าแรก</h1><small><?= $cur ? 'เฉพาะวง ' . e($cur['name']) : ($f === 'public' ? 'โพสต์สาธารณะทั้งหมด' : 'โพสต์จากวงของคุณ') ?></small></div>
</header>

<nav class="chips feed-tabs" aria-label="เลือกฟีด">
  <a class="chip<?= !$cid && $f !== 'public' ? ' on' : '' ?>" href="<?= e(url('home')) ?>">วงของฉัน</a>
  <?php foreach ($circles as $c): ?>
  <a class="chip<?= $cid === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('home', ['c' => $c['id']])) ?>"><i class="cdot" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?></a>
  <?php endforeach; ?>
  <a class="chip<?= $f === 'public' ? ' on' : '' ?>" href="<?= e(url('home', ['f' => 'public'])) ?>">สาธารณะ</a>
  <a class="chip add" href="<?= e(url('circles')) ?>">+ จัดการวง</a>
</nav>

<?php if (!$before): ?><section class="card compose-card" id="compose"><?= compose_form($me, 'home') ?></section><?php endif; ?>

<section class="feed" aria-label="โพสต์">
<?php if (!$posts): ?>
  <div class="empty">
    <?= logo(56) ?>
    <?php if ($cur): ?>
      <p><b>ยังไม่มีโพสต์จากคนในวง <?= e($cur['name']) ?></b></p>
      <p class="muted"><?= (int)$cur['n'] ? 'รอเพื่อนในวงโพสต์ หรือเริ่มโพสต์เองก่อนเลย' : 'วงนี้ยังไม่มีใคร เพิ่มคนเข้าวงก่อน' ?></p>
      <a class="btn" href="<?= e(url('circles')) ?>">จัดการวง</a>
    <?php elseif ($f === 'public'): ?>
      <p><b>ยังไม่มีโพสต์สาธารณะ</b></p><p class="muted">โพสต์แรกของระบบเป็นของคุณได้เลย</p>
    <?php else: ?>
      <p><b>ฟีดยังว่าง</b></p>
      <p class="muted">สร้างวงแล้วใส่เพื่อนเข้าวง โพสต์ของพวกเขาจะขึ้นที่นี่</p>
      <div class="row-gap center-row"><a class="btn primary" href="<?= e(url('circles')) ?>">สร้างวง</a><a class="btn" href="<?= e(url('home', ['f' => 'public'])) ?>">ดูโพสต์สาธารณะ</a></div>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php foreach ($posts as $p) echo render_post($p, $me); ?>
</section>
<?php if ($more): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs + ['before' => end($posts)['id']])) ?>">โพสต์ก่อนหน้า</a></div>
<?php elseif ($before): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs)) ?>">กลับไปโพสต์ล่าสุด</a></div>
<?php endif; ?>
<?php page_end();
