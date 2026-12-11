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
$posts = (int)q('SELECT COUNT(*) FROM posts WHERE author_id = ? AND deleted_at IS NULL', [$u['id']])->fetchColumn();
$circles = (int)q('SELECT COUNT(*) FROM circles WHERE owner_id = ?', [$u['id']])->fetchColumn();

page_start($u['display_name'], $self ? 'profile' : '');
?>
<header class="head"><div><h1><?= e($u['display_name']) ?></h1><small><?= $posts ?> โพสต์</small></div></header>
<section class="profile">
  <div class="cover" style="--c:<?= e(['#157F66', '#1E9E80', '#2FB394', '#178A85', '#3A9E8C', '#0F6E5A', '#26A69A', '#1F8A8A'][(int)$u['id'] % 8]) ?>"></div>
  <div class="pbody">
    <div class="pav"><?= avatar($u, 112) ?></div>
    <div class="pmain">
      <h1><?= e($u['display_name']) ?></h1>
      <div class="muted">@<?= e($u['username']) ?>
        <?php if ($u['role'] === 'admin'): ?><span class="tag st-ans">ผู้ดูแลระบบ</span><?php endif; ?>
        <?php if ($u['status'] !== 'active'): ?><span class="tag st-closed">ถูกระงับ</span><?php endif; ?>
      </div>
      <?php if ($u['bio']): ?><p class="bio"><?= nl2br(e($u['bio'])) ?></p><?php elseif ($self): ?><p class="bio muted">ยังไม่มีคำแนะนำตัว</p><?php endif; ?>
      <div class="stats">
        <span><b><?= $posts ?></b> โพสต์</span>
        <span><b><?= $circles ?></b> วง</span>
        <span>เข้าร่วม <?= e(thai_date($u['created_at'], false)) ?></span>
      </div>
    </div>
    <div class="pact">
      <?php if ($self): ?>
        <a class="btn primary" href="<?= e(url('edit')) ?>">แก้ไขโปรไฟล์</a>
      <?php else: ?>
        <a class="btn primary" href="<?= e(url('messages', ['with' => $u['username']])) ?>">ส่งข้อความ</a>
      <?php endif; ?>
      <?php if ($isAdmin && !$self): ?>
        <a class="btn" href="<?= e(url('admin_user', ['id' => $u['id']])) ?>">จัดการในหลังบ้าน</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="card">
  <h2>โพสต์</h2>
  <p class="muted">ระบบโพสต์จริงยังไม่เปิดใช้ ลองใช้<a href="<?= e(BASE) ?>demo/timeline.html">ต้นแบบไทม์ไลน์</a>ไปก่อน</p>
</section>
<?php page_end();
