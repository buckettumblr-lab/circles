<?php
defined('BASE') || exit;

$me = need_login();
$b = badges($me);
$search = trim((string)($_GET['q'] ?? ''));

$params = [$me['id']];
$where = "status = 'active' AND id <> ?";
if ($search !== '') {
    $where .= ' AND (username LIKE ? OR display_name LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $params[] = $like;
    $params[] = $like;
}
$people = q("SELECT id, username, display_name, avatar_path, bio, role FROM users WHERE $where ORDER BY display_name LIMIT 60", $params)->fetchAll();

page_start('หน้าแรก', 'home');
?>
<header class="head">
  <div><h1>หน้าแรก</h1><small>สวัสดี <?= e($me['display_name']) ?></small></div>
</header>

<div class="tiles">
  <a class="tile" href="<?= e(url('messages')) ?>"><?= icon('chat') ?><b><?= $b['messages'] ? (int)$b['messages'] . ' ข้อความใหม่' : 'ข้อความ' ?></b><span>คุยส่วนตัวกับเพื่อน</span></a>
  <a class="tile" href="<?= e(url('support')) ?>"><?= icon('help') ?><b><?= $b['support'] ? 'แอดมินตอบ ' . (int)$b['support'] . ' เรื่อง' : 'แจ้งปัญหา' ?></b><span>ใช้งานติดขัดหรือมีข้อเสนอแนะ</span></a>
  <a class="tile" href="<?= e(url('profile', ['u' => $me['username']])) ?>"><?= icon('user') ?><b>โปรไฟล์ของฉัน</b><span>แก้รูป ชื่อ และคำแนะนำตัว</span></a>
  <a class="tile" href="<?= e(BASE) ?>demo/timeline.html"><?= icon('circles') ?><b>ต้นแบบไทม์ไลน์</b><span>ทดลองโพสต์แบบ E (ข้อมูลตัวอย่าง)</span></a>
  <?php if ($me['role'] === 'admin'): ?>
  <a class="tile dark" href="<?= e(url('admin')) ?>"><?= icon('shield') ?><b><?= $b['admin'] ? $b['admin'] . ' เรื่องรอตอบ' : 'หลังบ้าน' ?></b><span>จัดการผู้ใช้และเรื่องที่แจ้ง</span></a>
  <?php endif; ?>
</div>

<section class="card">
  <div class="row-between"><h2>คนในระบบ</h2>
    <form method="get" class="search" role="search">
      <input type="hidden" name="p" value="home">
      <label for="q" class="sr">ค้นหาคน</label>
      <input id="q" name="q" value="<?= e($search) ?>" placeholder="ค้นหาชื่อ">
      <button class="btn" type="submit">ค้นหา</button>
    </form>
  </div>
  <?php if (!$people): ?>
    <p class="muted"><?= $search !== '' ? 'ไม่พบคนที่ชื่อตรงกับ "' . e($search) . '"' : 'ยังไม่มีผู้ใช้คนอื่นในระบบ' ?></p>
  <?php else: ?>
  <ul class="people">
    <?php foreach ($people as $p): ?>
    <li>
      <a class="who" href="<?= e(url('profile', ['u' => $p['username']])) ?>"><?= avatar($p, 44) ?><span><b><?= e($p['display_name']) ?></b><small>@<?= e($p['username']) ?><?= $p['role'] === 'admin' ? ' · ผู้ดูแลระบบ' : '' ?></small></span></a>
      <a class="btn" href="<?= e(url('messages', ['with' => $p['username']])) ?>">ส่งข้อความ</a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php page_end();
