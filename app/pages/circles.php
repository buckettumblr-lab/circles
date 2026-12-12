<?php
defined('BASE') || exit;

// จัดการวงของฉัน: สร้าง เปลี่ยนชื่อ ลบ ใส่คน เอาคนออก
$me = need_login();
$uid = (int)$me['id'];
$circles = my_circles($uid);

$members = [];
foreach (q('SELECT cm.circle_id, u.id, u.username, u.display_name, u.avatar_path FROM circle_members cm
            JOIN circles c ON c.id = cm.circle_id JOIN users u ON u.id = cm.member_id
            WHERE c.owner_id = ? ORDER BY u.display_name', [$uid])->fetchAll() as $r) {
    $members[$r['circle_id']][] = $r;
}
// คนที่ยังไม่อยู่ในวงไหนของฉันเลย
$outside = q("SELECT id, username, display_name, avatar_path, is_private FROM users
              WHERE status = 'active' AND id <> ? AND id NOT IN (
                SELECT cm.member_id FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ?)
              ORDER BY last_login_at IS NULL, last_login_at DESC LIMIT 30", [$uid, $uid])->fetchAll();

$suggest = ['ครอบครัว', 'เพื่อนสนิท', 'ที่ทำงาน', 'คนรู้จัก'];
$have = array_column($circles, 'name');

page_start('วงของฉัน', 'circles');
?>
<header class="head">
  <div><h1>วงของฉัน</h1><small><?= count($circles) ?> วง · ชื่อวงเห็นเฉพาะคุณ</small></div>
</header>

<section class="card">
  <h2>สร้างวงใหม่</h2>
  <?= act_form('circle_create', [], '<div class="search"><label class="sr" for="cname">ชื่อวง</label><input id="cname" name="name" maxlength="40" placeholder="เช่น เพื่อนร่วมงาน" required><button class="btn primary" type="submit">สร้างวง</button></div>') ?>
  <?php $left = array_diff($suggest, $have); if ($left): ?>
  <div class="row-gap"><span class="muted small">กดสร้างได้เลย:</span>
    <?php foreach ($left as $s): ?><?= act_form('circle_create', ['name' => $s], '<button class="chip" type="submit">+ ' . e($s) . '</button>', 'inline-form') ?><?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

<?php foreach ($circles as $c): $ms = $members[$c['id']] ?? []; ?>
<section class="card circle-card" id="k<?= (int)$c['id'] ?>">
  <div class="row-between">
    <h2><i class="cdot big" style="background:<?= e($c['color']) ?>"></i><?= e($c['name']) ?> <small class="muted"><?= count($ms) ?> คน</small></h2>
    <div class="row-gap tight">
      <a class="btn small" href="<?= e(url('home', ['c' => $c['id']])) ?>">ดูฟีดวงนี้</a>
      <details class="menu"><summary class="btn small">เปลี่ยนชื่อ</summary>
        <?= act_form('circle_rename', ['id' => $c['id']], '<div class="search"><label class="sr" for="rn' . (int)$c['id'] . '">ชื่อใหม่</label><input id="rn' . (int)$c['id'] . '" name="name" maxlength="40" value="' . e($c['name']) . '" required><button class="btn small" type="submit">บันทึก</button></div>') ?>
      </details>
      <?= act_form('circle_delete', ['id' => $c['id']], '<button class="btn small danger" type="submit">ลบวง</button>', 'inline-form', 'data-confirm="ลบวง ' . e($c['name']) . '? คนในวงไม่ถูกลบ"') ?>
    </div>
  </div>
  <?php if (!$ms): ?><p class="muted small">ยังไม่มีใคร ใส่คนจากรายชื่อด้านล่าง หรือจากหน้าโปรไฟล์ของเขา</p><?php endif; ?>
  <ul class="member-chips">
    <?php foreach ($ms as $m): ?>
    <li><a href="<?= e(profile_url($m['username'])) ?>"><?= avatar($m, 28) ?><span><?= e($m['display_name']) ?></span></a>
      <?= act_form('member_remove', ['id' => $c['id'], 'user' => $m['id']], '<button class="x" type="submit" aria-label="เอา ' . e($m['display_name']) . ' ออกจากวง" title="เอาออกจากวง">×</button>', 'inline-form') ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>

<?php if ($circles): ?>
<section class="card">
  <h2>คนที่ยังไม่อยู่ในวงไหน</h2>
  <?php if (!$outside): ?><p class="muted">ทุกคนอยู่ในวงของคุณแล้ว · <a href="<?= e(url('people')) ?>">ค้นหาคน</a></p><?php endif; ?>
  <ul class="people">
    <?php foreach ($outside as $p): ?>
    <li>
      <a class="who" href="<?= e(profile_url($p['username'])) ?>"><?= avatar($p, 40) ?><span><b><?= e($p['display_name']) ?><?= $p['is_private'] ? ' ' . lock_icon() : '' ?></b><small>@<?= e($p['username']) ?></small></span></a>
      <?= act_form('member_add', ['user' => $p['id']], '<label class="sr" for="o' . (int)$p['id'] . '">เลือกวง</label><select id="o' . (int)$p['id'] . '" name="circle" class="mini-select">'
          . implode('', array_map(fn($c) => '<option value="' . (int)$c['id'] . '">' . e($c['name']) . '</option>', $circles)) . '</select><button class="btn small" type="submit">ใส่วง</button>', 'inline-form') ?>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php page_end();
