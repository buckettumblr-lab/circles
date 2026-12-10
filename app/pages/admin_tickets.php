<?php
defined('BASE') || exit;

$me = need_admin();
$s = (string)($_GET['s'] ?? 'open');
$cat = (string)($_GET['c'] ?? '');
$where = ['1=1'];
$params = [];
if (isset(TICKET_STATUS[$s])) {
    $where[] = 't.status = ?';
    $params[] = $s;
} else {
    $s = 'all';
}
if (isset(TICKET_CATS[$cat])) {
    $where[] = 't.category = ?';
    $params[] = $cat;
} else {
    $cat = '';
}
$rows = q('SELECT t.*, u.username, u.display_name, u.avatar_path,
           (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id = t.id) AS n
           FROM tickets t JOIN users u ON u.id = t.user_id
           WHERE ' . implode(' AND ', $where) . '
           ORDER BY t.admin_unread DESC, t.updated_at DESC LIMIT 200', $params)->fetchAll();
$counts = q('SELECT status, COUNT(*) c FROM tickets GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);

page_start('เรื่องที่แจ้ง', 'admin', true);
?>
<header class="head"><div><small><a href="<?= e(url('admin')) ?>">← หลังบ้าน</a></small><h1>เรื่องที่ผู้ใช้แจ้ง</h1></div></header>

<section class="card">
  <div class="tabs">
    <?php foreach (['open' => 'รอตอบ', 'answered' => 'ตอบแล้ว', 'closed' => 'ปิดแล้ว', 'all' => 'ทั้งหมด'] as $k => $label): ?>
      <a class="chip<?= $s === $k ? ' on' : '' ?>" href="<?= e(url('admin_tickets', ['s' => $k, 'c' => $cat])) ?>"><?= e($label) ?><?php if ($k !== 'all'): ?> <small><?= (int)($counts[$k] ?? 0) ?></small><?php endif; ?></a>
    <?php endforeach; ?>
  </div>
  <div class="tabs" style="margin-top:8px">
    <a class="chip small<?= $cat === '' ? ' on' : '' ?>" href="<?= e(url('admin_tickets', ['s' => $s])) ?>">ทุกประเภท</a>
    <?php foreach (TICKET_CATS as $k => $label): ?><a class="chip small<?= $cat === $k ? ' on' : '' ?>" href="<?= e(url('admin_tickets', ['s' => $s, 'c' => $k])) ?>"><?= e($label) ?></a><?php endforeach; ?>
  </div>

  <?php if (!$rows): ?><p class="muted pad">ไม่มีเรื่องในหมวดนี้</p><?php endif; ?>
  <ul class="tlist">
    <?php foreach ($rows as $t): ?>
    <li><a href="<?= e(url('ticket', ['id' => $t['id']])) ?>">
      <?= avatar(['id' => $t['user_id'], 'display_name' => $t['display_name'], 'avatar_path' => $t['avatar_path']], 40) ?>
      <span class="t-main"><b><?php if ($t['admin_unread'] && $t['status'] !== 'closed'): ?><i class="dot" title="ยังไม่ได้อ่าน"></i><?php endif; ?><?= e($t['subject']) ?></b>
      <small><?= e($t['display_name']) ?> · #<?= (int)$t['id'] ?> · <?= e(TICKET_CATS[$t['category']] ?? '') ?> · <?= (int)$t['n'] ?> ข้อความ · <?= e(ago($t['updated_at'])) ?></small></span>
      <?= status_tag($t['status']) ?>
    </a></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php page_end();
