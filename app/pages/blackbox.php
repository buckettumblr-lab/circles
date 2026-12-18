<?php
defined('BASE') || exit;

// Black Box: คลังโพสต์ถาวรของวง ไม่ขึ้นฟีด (เฉพาะเว็บ /orbit)
//   ?c=วงของฉัน  = กล่องของวงนั้น
//   ?o=ผู้ใช้     = กล่องที่คนนั้นแชร์ให้ฉัน (ไม่เปิดเผยชื่อวงของเขา)
$me = need_login();
if (!is_orbit()) not_found();
$uid = (int)$me['id'];
$cid = (int)($_GET['c'] ?? 0);
$oid = (int)($_GET['o'] ?? 0);
$before = (int)($_GET['before'] ?? 0);

$mine = my_circles($uid);
$boxCount = [];
foreach (q('SELECT pac.circle_id, COUNT(*) n FROM posts p JOIN post_audience_circles pac ON pac.post_id = p.id
            WHERE p.author_id = ? AND p.level = 2 AND p.deleted_at IS NULL GROUP BY pac.circle_id', [$uid])->fetchAll() as $r) $boxCount[(int)$r['circle_id']] = (int)$r['n'];
// คนที่แชร์ Black Box ให้ฉัน
[$vis, $vp] = vis_sql($uid);
$owners = q("SELECT au.id, au.username, au.display_name, au.avatar_path, COUNT(*) n FROM posts p JOIN users au ON au.id = p.author_id
             WHERE $vis AND p.level = 2 AND p.author_id <> ? GROUP BY au.id ORDER BY MAX(p.id) DESC", array_merge($vp, [$uid]))->fetchAll();

$where = 'p.level = 2';
$params = [];
$title = 'Black Box ทั้งหมด';
if ($cid) {
    $c = null;
    foreach ($mine as $x) if ((int)$x['id'] === $cid) $c = $x;
    if (!$c) redirect(url('blackbox'));
    $where .= ' AND p.author_id = ? AND EXISTS (SELECT 1 FROM post_audience_circles x WHERE x.post_id = p.id AND x.circle_id = ?)';
    $params = [$uid, $cid];
    $title = 'Black Box · ' . $c['name'];
} elseif ($oid) {
    $where .= ' AND p.author_id = ?';
    $params = [$oid];
    $o = null;
    foreach ($owners as $x) if ((int)$x['id'] === $oid) $o = $x;
    $title = 'Black Box จาก ' . ($o['display_name'] ?? 'ผู้ใช้');
}
$limit = 20;
$posts = load_posts($uid, $where, $params, $limit + 1, $before);
$more = count($posts) > $limit;
$posts = array_slice($posts, 0, $limit);
$qs = $cid ? ['c' => $cid] : ($oid ? ['o' => $oid] : []);

page_start('Black Box', 'blackbox');
?>
<header class="head"><div><h1>📦 Black Box</h1><small>คลังเก็บถาวรของวง ไม่ขึ้นฟีด เปิดดูย้อนหลังได้ที่นี่</small></div></header>

<section class="card">
  <div class="o-chips">
    <a class="filter-chip<?= !$cid && !$oid ? ' on' : '' ?>" href="<?= e(url('blackbox')) ?>">ทั้งหมด</a>
    <?php foreach ($mine as $c): ?>
      <a class="filter-chip<?= $cid === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('blackbox', ['c' => $c['id']])) ?>"><i class="cdot" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?> <span class="mono">(<?= $boxCount[(int)$c['id']] ?? 0 ?>)</span></a>
    <?php endforeach; ?>
    <?php foreach ($owners as $o): ?>
      <a class="filter-chip<?= $oid === (int)$o['id'] ? ' on' : '' ?>" href="<?= e(url('blackbox', ['o' => $o['id']])) ?>">จาก <?= e($o['display_name']) ?> <span class="mono">(<?= (int)$o['n'] ?>)</span></a>
    <?php endforeach; ?>
  </div>
  <p class="muted small" style="margin:10px 0 0">โพสต์ระดับ 📦 Black Box จากกล่องโพสต์จะมาอยู่ที่นี่ คนในวงที่เลือกเปิดดูได้เสมอ</p>
</section>

<h2 class="sr"><?= e($title) ?></h2>
<section class="feed" aria-label="<?= e($title) ?>">
  <?php if (!$posts): ?>
    <div class="empty"><p><b>กล่องนี้ยังว่าง</b></p><p class="muted">เลื่อนระยะการมองเห็นเป็น 📦 Black Box ตอนโพสต์ แล้วเลือกวงที่จะเก็บ</p>
      <a class="btn primary" href="<?= e(url('home')) ?>#compose" data-open="#compose-dlg">โพสต์ลง Black Box</a></div>
  <?php endif; ?>
  <?php foreach ($posts as $p) echo render_post($p, $me); ?>
</section>
<?php if ($more): ?><div class="more"><a class="btn" href="<?= e(url('blackbox', $qs + ['before' => end($posts)['id']])) ?>">โพสต์ก่อนหน้า</a></div><?php endif; ?>
<?php page_end();
