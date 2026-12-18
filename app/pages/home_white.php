<?php
defined('BASE') || exit;

// หน้าแรกของ /circles (หน้าตาขาว): แถบเมนูลอยด้านบน + ช่องการ์ดหลายขนาด: แถบเมนูลอยด้านบน + ช่องการ์ดหลายขนาด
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

// การ์ดเด่น: โพสต์ล่าสุดที่มีรูป (ถ้าไม่มี ใช้โพสต์ล่าสุด) เฉพาะหน้าแรกของฟีด
$featured = null;
if (!$before && $posts) {
    $fi = 0;
    foreach ($posts as $i => $p) if ($p['media']) { $fi = $i; break; }
    $featured = $posts[$fi];
    array_splice($posts, $fi, 1);
}

// แจ้งเตือนล่าสุด
$unread = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$uid])->fetchColumn();
$notes = q('SELECT n.type, n.created_at, u.display_name FROM notifications n JOIN users u ON u.id = n.actor_id WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 2', [$uid])->fetchAll();
$sugg = $before ? [] : suggest_people($uid, 6);
$noteText = ['like' => 'ถูกใจโพสต์', 'comment' => 'แสดงความเห็น', 'tag' => 'แท็กคุณ', 'event' => 'ชวนไปนัด', 'friend_request' => 'ขอเป็นเพื่อน', 'friend_accept' => 'ตอบรับเป็นเพื่อน'];

// ขนาดการ์ด: แถวละ 12 ช่อง สลับ 7+5 กับ 5+7
function tile_span(int $i): int
{
    return in_array($i % 4, [0, 3], true) ? 7 : 5;
}

function tile(array $p, array $me, int $span, string $extra = ''): string
{
    $quote = !$p['media'] && mb_strlen((string)$p['body']) <= 160;
    return '<div class="tile s' . $span . ($quote ? ' quote' : '') . ($extra ? ' ' . $extra : '') . '">' . render_post($p, $me) . '</div>';
}

page_start('หน้าแรก', 'home', 'bento');
?>
<h1 class="sr">หน้าแรก</h1>
<div class="bento">

<?php if (!$before): ?>
  <?php if ($featured): ?>
    <?= tile($featured, $me, 7, 'featured') ?>
  <?php else: ?>
  <section class="tile s7 hero-empty">
    <?= logo(64) ?>
    <h2><?= $cur ? 'ยังไม่มีโพสต์จากคนในวง ' . e($cur['name']) : ($f === 'public' ? 'ยังไม่มีโพสต์สาธารณะ' : 'ฟีดยังว่าง') ?></h2>
    <p class="muted"><?= $cur ? ((int)$cur['n'] ? 'รอเพื่อนในวงโพสต์ หรือเริ่มโพสต์เองก่อนเลย' : 'วงนี้ยังไม่มีใคร เพิ่มคนเข้าวงก่อน') : 'สร้างวงแล้วใส่เพื่อนเข้าวง โพสต์ของพวกเขาจะขึ้นที่นี่' ?></p>
    <div class="row-gap center-row"><a class="btn primary" href="<?= e(url('circles')) ?>">จัดการวง</a><?php if ($f !== 'public'): ?><a class="btn" href="<?= e(url('home', ['f' => 'public'])) ?>">ดูโพสต์สาธารณะ</a><?php endif; ?></div>
  </section>
  <?php endif; ?>

  <div class="stack s5">
    <section class="tile compose-tile" id="compose">
      <div class="tile-head"><h2>โพสต์ถึงวง</h2><span class="tile-tag"><?= $cur ? e($cur['name']) : 'เลือกคนเห็นได้' ?></span></div>
      <?= compose_form($me, 'home') ?>
    </section>
    <div class="mini-row">
      <a class="tile mini" href="<?= e(url('notifications')) ?>">
        <span class="mini-top"><span class="live<?= $unread ? ' on' : '' ?>" aria-hidden="true"></span><span class="num"><?= $unread ?> ใหม่</span></span>
        <b>แจ้งเตือน</b>
        <?php if ($notes): foreach ($notes as $n): ?>
          <small><?= e($n['display_name']) ?> <?= e($noteText[$n['type']] ?? '') ?></small>
        <?php endforeach; else: ?><small class="muted">ยังไม่มีแจ้งเตือน</small><?php endif; ?>
        <span class="mini-go">เปิดดู →</span>
      </a>
      <section class="tile mini">
        <span class="mini-top"><b>วงของฉัน</b><span class="num"><?= count($circles) ?></span></span>
        <div class="mini-chips">
          <?php foreach (array_slice($circles, 0, 4) as $c): ?>
            <a class="mchip<?= $cid === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('home', ['c' => $c['id']])) ?>"><i class="cdot" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?></a>
          <?php endforeach; ?>
          <?php if (!$circles): ?><span class="muted small">ยังไม่มีวง</span><?php endif; ?>
        </div>
        <a class="mini-go" href="<?= e(url('circles')) ?>"><?= $circles ? 'จัดการวง →' : 'สร้างวงแรก →' ?></a>
      </section>
    </div>
  </div>
<?php endif; ?>

<?php if ($sugg): ?>
  <section class="tile s12 sugg" aria-labelledby="sugg-t">
    <div class="tile-head"><h2 id="sugg-t">แนะนำให้รู้จัก</h2><a class="tile-tag" href="<?= e(url('people')) ?>">ค้นหาคนทั้งหมด →</a></div>
    <ul class="sugg-list">
      <?php foreach ($sugg as $s): ?>
      <li class="sugg-card">
        <a class="sugg-who" href="<?= e(profile_url($s['username'])) ?>"><?= avatar($s, 56) ?><b><?= e($s['display_name']) ?><?= $s['is_private'] ? ' ' . lock_icon() : '' ?></b><small>@<?= e($s['username']) ?></small></a>
        <small class="sugg-why"><?= (int)$s['mutual'] ? 'คนรู้จักร่วม ' . (int)$s['mutual'] . ' คน' : ($s['is_private'] ? 'บัญชีส่วนตัว' : 'สมาชิกในระบบ') ?></small>
        <?php if ($s['is_private']): ?>
          <?= friend_button($s, $me) ?>
        <?php elseif ($circles): ?>
          <?= act_form('member_add', ['user' => $s['id']], '<label class="sr" for="sg' . (int)$s['id'] . '">เลือกวง</label><select id="sg' . (int)$s['id'] . '" name="circle" class="mini-select">'
              . implode('', array_map(fn($c) => '<option value="' . (int)$c['id'] . '">' . e($c['name']) . '</option>', $circles)) . '</select><button class="btn small primary" type="submit">ใส่วง</button>', 'sugg-form') ?>
        <?php else: ?>
          <a class="btn small" href="<?= e(url('circles')) ?>">สร้างวงก่อน</a>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

  <nav class="tile s12 feed-bar" aria-label="เลือกฟีด">
    <span class="fb-title"><?= $cur ? 'วง ' . e($cur['name']) : ($f === 'public' ? 'สาธารณะทั้งหมด' : 'จากวงของคุณ') ?></span>
    <div class="chips">
      <a class="chip<?= !$cid && $f !== 'public' ? ' on' : '' ?>" href="<?= e(url('home')) ?>">วงของฉัน</a>
      <?php foreach ($circles as $c): ?>
      <a class="chip<?= $cid === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('home', ['c' => $c['id']])) ?>"><i class="cdot" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?></a>
      <?php endforeach; ?>
      <a class="chip<?= $f === 'public' ? ' on' : '' ?>" href="<?= e(url('home', ['f' => 'public'])) ?>">สาธารณะ</a>
    </div>
  </nav>

  <?php foreach (array_values($posts) as $i => $p) echo tile($p, $me, tile_span($i)); ?>
  <?php if (count($posts) % 2 === 1): ?><div class="tile s<?= tile_span(count($posts)) ?> filler" aria-hidden="true"><?= logo(40) ?></div><?php endif; ?>

  <?php if (!$posts && $featured): ?><p class="s12 muted center-text">มีแค่โพสต์นี้ในฟีดตอนนี้</p><?php endif; ?>
</div>

<?php if ($more): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs + ['before' => $oldest])) ?>">โพสต์ก่อนหน้า</a></div>
<?php elseif ($before): ?>
<div class="more"><a class="btn" href="<?= e(url('home', $qs)) ?>">กลับไปโพสต์ล่าสุด</a></div>
<?php endif; ?>
<?php page_end();
