<?php
defined('BASE') || exit;

$me = need_admin();

$search = trim((string)($_GET['q'] ?? ''));
$filter = (string)($_GET['f'] ?? 'all');
$page = max(1, (int)($_GET['n'] ?? 1));
$per = 50;

$where = ['1=1'];
$params = [];
if ($search !== '') {
    $where[] = '(username LIKE ? OR display_name LIKE ? OR email LIKE ?)';
    $like = '%' . addcslashes($search, '%_\\') . '%';
    array_push($params, $like, $like, $like);
}
if ($filter === 'admin') $where[] = "role = 'admin'";
if ($filter === 'suspended') $where[] = "status = 'suspended'";
if ($filter === 'new') $where[] = 'created_at > NOW() - INTERVAL 7 DAY';
$w = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM users WHERE $w", $params)->fetchColumn();
$users = q("SELECT * FROM users WHERE $w ORDER BY created_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params)->fetchAll();

$stats = q("SELECT
    (SELECT COUNT(*) FROM users) AS users,
    (SELECT COUNT(*) FROM users WHERE created_at > NOW() - INTERVAL 7 DAY) AS new7,
    (SELECT COUNT(*) FROM users WHERE status = 'suspended') AS suspended,
    (SELECT COUNT(*) FROM tickets WHERE status = 'open') AS open_t,
    (SELECT COUNT(*) FROM tickets WHERE admin_unread = 1 AND status <> 'closed') AS unread_t")->fetch();

$tabs = ['all' => 'ทั้งหมด', 'new' => 'สมัครใน 7 วัน', 'admin' => 'ผู้ดูแลระบบ', 'suspended' => 'ถูกระงับ'];

page_start('หลังบ้าน', 'admin', true);
?>
<header class="head"><div><small>หลังบ้าน</small><h1>จัดการผู้ใช้</h1></div>
  <span class="row-gap" style="margin:0"><a class="btn" href="<?= e(url('admin_settings')) ?>">ตั้งค่าระบบ</a>
  <a class="btn primary" href="<?= e(url('admin_tickets')) ?>">เรื่องที่แจ้ง<?php if ($stats['unread_t']): ?> <b class="badge"><?= (int)$stats['unread_t'] ?></b><?php endif; ?></a></span>
</header>

<div class="kpis">
  <div class="kpi"><b><?= (int)$stats['users'] ?></b><span>ผู้ใช้ทั้งหมด</span></div>
  <div class="kpi"><b><?= (int)$stats['new7'] ?></b><span>สมัครใน 7 วัน</span></div>
  <div class="kpi"><b><?= (int)$stats['suspended'] ?></b><span>ถูกระงับ</span></div>
  <a class="kpi hot" href="<?= e(url('admin_tickets', ['s' => 'open'])) ?>"><b><?= (int)$stats['open_t'] ?></b><span>เรื่องรอตอบ</span></a>
</div>

<section class="card">
  <div class="row-between">
    <div class="tabs" role="tablist">
      <?php foreach ($tabs as $k => $label): ?><a class="chip<?= $filter === $k ? ' on' : '' ?>" href="<?= e(url('admin', ['f' => $k, 'q' => $search])) ?>"><?= e($label) ?></a><?php endforeach; ?>
    </div>
    <form method="get" class="search" role="search">
      <input type="hidden" name="p" value="admin"><input type="hidden" name="f" value="<?= e($filter) ?>">
      <label for="q" class="sr">ค้นหาผู้ใช้</label>
      <input id="q" name="q" value="<?= e($search) ?>" placeholder="ชื่อ ชื่อผู้ใช้ หรืออีเมล">
      <button class="btn" type="submit">ค้นหา</button>
    </form>
  </div>

  <div class="scroll">
  <table class="tbl stack">
    <thead><tr><th>ผู้ใช้</th><th>บทบาท</th><th>สถานะ</th><th>สมัครเมื่อ</th><th>เข้าใช้ล่าสุด</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td data-l="ผู้ใช้"><a class="who" href="<?= e(url('admin_user', ['id' => $u['id']])) ?>"><?= avatar($u, 36) ?><span><b><?= e($u['display_name']) ?></b><small>@<?= e($u['username']) ?></small></span></a></td>
        <td data-l="บทบาท"><?= $u['role'] === 'admin' ? '<span class="tag st-ans">ผู้ดูแลระบบ</span>' : 'ผู้ใช้' ?></td>
        <td data-l="สถานะ"><?= $u['status'] === 'active' ? '<span class="tag st-ok">ใช้งานได้</span>' : '<span class="tag st-closed">ถูกระงับ</span>' ?></td>
        <td data-l="สมัครเมื่อ" class="nw"><?= e(thai_date($u['created_at'], false)) ?></td>
        <td data-l="เข้าใช้ล่าสุด" class="nw"><?= e(ago($u['last_login_at'])) ?></td>
        <td><a class="btn" href="<?= e(url('admin_user', ['id' => $u['id']])) ?>">จัดการ</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$users): ?><tr><td colspan="6" class="muted">ไม่พบผู้ใช้</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <?php if ($total > $per): $pages = (int)ceil($total / $per); ?>
  <nav class="pager" aria-label="หน้า">
    <?php for ($i = 1; $i <= $pages; $i++): ?><a class="chip<?= $i === $page ? ' on' : '' ?>" href="<?= e(url('admin', ['f' => $filter, 'q' => $search, 'n' => $i])) ?>"><?= $i ?></a><?php endfor; ?>
  </nav>
  <?php endif; ?>
</section>
<?php page_end();
