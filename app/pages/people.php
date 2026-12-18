<?php
defined('BASE') || exit;

// ค้นหาคน และใส่เข้าวงได้ทันที
$me = need_login();
$search = trim((string)($_GET['q'] ?? ''));
$circles = my_circles((int)$me['id']);

$params = [$me['id']];
$where = "status = 'active' AND id <> ?";
if ($search !== '') {
    $where .= ' AND (username LIKE ? OR display_name LIKE ?)';
    $like = '%' . addcslashes(ltrim($search, '@'), '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
}
$people = q("SELECT id, username, display_name, avatar_path, bio, role, is_private FROM users WHERE $where ORDER BY display_name LIMIT 60", $params)->fetchAll();

// แต่ละคนอยู่ในวงไหนของฉันบ้าง
$inCircles = [];
foreach (q('SELECT cm.member_id, c.name FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ?', [$me['id']])->fetchAll() as $r) {
    $inCircles[$r['member_id']][] = $r['name'];
}

page_start('ค้นหาคน', 'people');
?>
<header class="head">
  <div><h1>ค้นหาคน</h1><small><?= count($people) ?> คน</small></div>
</header>
<section class="card">
  <form method="get" action="<?= e(url('people')) ?>" class="search" role="search">
    <?php if (!pretty_urls()): ?><input type="hidden" name="p" value="people"><?php endif; ?>
    <label for="q" class="sr">ค้นหาคน</label>
    <input id="q" name="q" value="<?= e($search) ?>" placeholder="ชื่อ หรือ @ชื่อผู้ใช้">
    <button class="btn" type="submit">ค้นหา</button>
  </form>
</section>
<?php if (!$people): ?>
  <p class="pad muted"><?= $search !== '' ? 'ไม่พบคนที่ชื่อตรงกับ "' . e($search) . '"' : 'ยังไม่มีผู้ใช้คนอื่นในระบบ' ?></p>
<?php else: ?>
<ul class="people list">
  <?php foreach ($people as $p): ?>
  <li>
    <a class="who" href="<?= e(profile_url($p['username'])) ?>"><?= avatar($p, 44) ?><span><b><?= e($p['display_name']) ?><?= $p['is_private'] ? ' ' . lock_icon() : '' ?></b><small>@<?= e($p['username']) ?><?= $p['role'] === 'admin' ? ' · ผู้ดูแลระบบ' : '' ?><?= isset($inCircles[$p['id']]) ? ' · อยู่ในวง ' . e(implode(', ', $inCircles[$p['id']])) : '' ?></small></span></a>
    <div class="row-gap tight">
      <?php if ($circles): ?>
      <?= act_form('member_add', ['user' => $p['id']], '<label class="sr" for="ac' . (int)$p['id'] . '">เลือกวง</label><select id="ac' . (int)$p['id'] . '" name="circle" class="mini-select">'
          . implode('', array_map(fn($c) => '<option value="' . (int)$c['id'] . '">' . e($c['name']) . '</option>', $circles)) . '</select><button class="btn small" type="submit">ใส่วง</button>', 'inline-form') ?>
      <?php endif; ?>
      <?php $rel = relation((int)$me['id'], (int)$p['id']); if (is_orbit() || $p['is_private'] || $rel !== 'none'): ?><?= friend_button($p, $me) ?><?php endif; ?>
      <?php if (!$p['is_private'] || $rel === 'friends'): ?><a class="btn small" href="<?= e(url('messages', ['with' => $p['username']])) ?>">ข้อความ</a><?php endif; ?>
    </div>
  </li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php page_end();
