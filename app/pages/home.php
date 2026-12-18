<?php
defined('BASE') || exit;

if (!is_orbit()) {
    require __DIR__ . '/home_white.php';
    return;
}

// หน้าแรก: กล่องโพสต์ + ตัวกรองฟีด + โพสต์เรียงตามเวลา (แถบขวามีสัญญาณและแนะนำให้รู้จัก)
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
// Black Box ไม่ขึ้นฟีด ดูได้ที่หน้า Black Box
$posts = load_posts($uid, "($where) AND p.level <> 2", $params, $limit + 1, $before);
$more = count($posts) > $limit;
$posts = array_slice($posts, 0, $limit);
$oldest = $posts ? (int)end($posts)['id'] : 0;
$qs = $cid ? ['c' => $cid] : ($f === 'public' ? ['f' => 'public'] : []);

page_start('หน้าแรก', 'home');
?>
<h1 class="sr">หน้าแรก</h1>
<?php if (!$before): ?>
<section class="glass composer-card" id="compose" aria-labelledby="compose-t">
  <div class="composer-h">
    <?= avatar($me, 34) ?>
    <div><b id="compose-t">โพสต์ใหม่</b><small class="mono">ส่งถึงวงของคุณ</small></div>
    <span class="mono o-count" data-count-for="home-body">0 / 5000</span>
  </div>
  <?= compose_form($me, 'home') ?>
</section>
<?php endif; ?>

<div class="feed-filter-bar">
  <span class="mono feed-heading"><?= $cur ? 'วง · ' . e($cur['name']) : ($f === 'public' ? 'สาธารณะทั้งหมด' : 'ฟีดเรียงตามเวลา') ?></span>
  <nav class="o-chips" aria-label="เลือกฟีด">
    <a class="filter-chip<?= !$cid && $f !== 'public' ? ' on' : '' ?>" href="<?= e(url('home')) ?>">วงของฉัน</a>
    <?php foreach ($circles as $c): ?>
    <a class="filter-chip<?= $cid === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('home', ['c' => $c['id']])) ?>"><i class="cdot" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?></a>
    <?php endforeach; ?>
    <a class="filter-chip<?= $f === 'public' ? ' on' : '' ?>" href="<?= e(url('home', ['f' => 'public'])) ?>">สาธารณะ</a>
  </nav>
</div>

<section class="feed o-feed" aria-label="โพสต์">
<?php if (!$posts): ?>
  <div class="glass o-empty">
    <span class="mono">ยังไม่มีสัญญาณในวงนี้</span>
    <p><?= $cur ? ((int)$cur['n'] ? 'รอเพื่อนในวงโพสต์ หรือเริ่มโพสต์เองก่อนเลย' : 'วงนี้ยังไม่มีใคร เพิ่มคนเข้าวงก่อน') : 'สร้างวงแล้วใส่เพื่อนเข้าวง โพสต์ของพวกเขาจะขึ้นที่นี่' ?></p>
    <div class="row-gap center-row"><a class="btn primary" href="<?= e(url('circles')) ?>">จัดการวง</a><?php if ($f !== 'public'): ?><a class="btn" href="<?= e(url('home', ['f' => 'public'])) ?>">ดูโพสต์สาธารณะ</a><?php endif; ?></div>
  </div>
<?php endif; ?>
<?php foreach ($posts as $p) echo render_post($p, $me); ?>
</section>

<?php if ($more): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs + ['before' => $oldest])) ?>">โพสต์ก่อนหน้า</a></div>
<?php elseif ($before): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs)) ?>">กลับไปโพสต์ล่าสุด</a></div>
<?php endif; ?>
<?php page_end();
