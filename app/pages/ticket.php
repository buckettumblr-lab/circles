<?php
defined('BASE') || exit;

$me = need_login();
$id = (int)($_GET['id'] ?? 0);
$t = q('SELECT t.*, u.username, u.display_name, u.avatar_path, u.status AS user_status FROM tickets t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$id])->fetch();
$isAdmin = $me['role'] === 'admin';
$isOwner = $t && (int)$t['user_id'] === (int)$me['id'];

if (!$t || (!$isOwner && !$isAdmin)) {
    http_response_code(404);
    page_start('ไม่พบเรื่อง', 'support');
    echo '<div class="card"><h1>ไม่พบเรื่องนี้</h1><a class="btn" href="' . e(url('support')) . '">กลับ</a></div>';
    page_end();
    exit;
}
$asAdmin = $isAdmin && !$isOwner;

if (is_post()) {
    check_csrf();
    $action = post('action');
    if ($action === 'reply' || $action === 'reply_close') {
        $body = post('body');
        if (mb_strlen($body) < 1 || mb_strlen($body) > 5000) {
            flash('ข้อความต้องมี 1–5,000 ตัวอักษร', 'warn');
        } else {
            q('INSERT INTO ticket_messages (ticket_id, author_id, body) VALUES (?,?,?)', [$t['id'], $me['id'], $body]);
            if ($asAdmin) {
                $st = $action === 'reply_close' ? 'closed' : 'answered';
                q('UPDATE tickets SET status = ?, user_unread = 1, admin_unread = 0 WHERE id = ?', [$st, $t['id']]);
                admin_log((int)$me['id'], (int)$t['user_id'], 'ticket_reply', '#' . $t['id'] . ($st === 'closed' ? ' (ปิดเรื่อง)' : ''));
            } else {
                q("UPDATE tickets SET status = 'open', admin_unread = 1, user_unread = 0 WHERE id = ?", [$t['id']]);
            }
            flash('ส่งข้อความแล้ว');
        }
    }
    if ($isAdmin && ($action === 'close' || $action === 'reopen')) {
        $st = $action === 'close' ? 'closed' : 'open';
        q('UPDATE tickets SET status = ? WHERE id = ?', [$st, $t['id']]);
        admin_log((int)$me['id'], (int)$t['user_id'], 'ticket_' . $action, '#' . $t['id']);
        flash($st === 'closed' ? 'ปิดเรื่องแล้ว' : 'เปิดเรื่องอีกครั้งแล้ว');
    }
    redirect(url('ticket', ['id' => $t['id']]) . '#end');
}

if ($isOwner) q('UPDATE tickets SET user_unread = 0 WHERE id = ?', [$t['id']]);
if ($asAdmin) q('UPDATE tickets SET admin_unread = 0 WHERE id = ?', [$t['id']]);

$msgs = q('SELECT m.*, u.display_name, u.avatar_path, u.role, u.username FROM ticket_messages m JOIN users u ON u.id = m.author_id WHERE m.ticket_id = ? ORDER BY m.id', [$t['id']])->fetchAll();

$canned = $asAdmin ? [
    'ได้รับเรื่องแล้ว กำลังตรวจสอบให้นะครับ',
    'แก้ไขเรียบร้อยแล้ว ลองใช้งานอีกครั้งได้เลยครับ',
    'ขอข้อมูลเพิ่มเติม: ใช้งานผ่านอุปกรณ์อะไร และเกิดขึ้นตอนไหนครับ',
    'ขอบคุณสำหรับข้อเสนอแนะ จะนำไปพิจารณาครับ',
    'รีเซ็ตรหัสผ่านให้แล้ว ส่งรหัสชั่วคราวทางข้อความส่วนตัวครับ',
] : ['ยังใช้งานไม่ได้', 'ใช้ได้แล้ว ขอบคุณครับ', 'แนบข้อมูลเพิ่มเติม:'];

page_start('#' . $t['id'] . ' ' . $t['subject'], $asAdmin ? 'admin' : 'support', $isAdmin);
?>
<header class="head">
  <div>
    <small><a href="<?= e($asAdmin ? url('admin_tickets') : url('support')) ?>">← <?= $asAdmin ? 'เรื่องที่แจ้งทั้งหมด' : 'เรื่องที่แจ้ง' ?></a></small>
    <h1><?= e($t['subject']) ?></h1>
    <div class="muted">#<?= (int)$t['id'] ?> · <?= e(TICKET_CATS[$t['category']] ?? '') ?> · แจ้งเมื่อ <?= e(thai_date($t['created_at'])) ?> <?= status_tag($t['status']) ?></div>
  </div>
  <?php if ($isAdmin): ?>
  <form method="post" class="inline"><?= csrf_field() ?>
    <?php if ($t['status'] === 'closed'): ?>
      <button class="btn" name="action" value="reopen">เปิดเรื่องอีกครั้ง</button>
    <?php else: ?>
      <button class="btn" name="action" value="close">ปิดเรื่อง</button>
    <?php endif; ?>
  </form>
  <?php endif; ?>
</header>

<div class="cols wide-left">
<section class="card">
  <div class="tthread">
    <?php foreach ($msgs as $m): $staff = (int)$m['author_id'] !== (int)$t['user_id']; ?>
    <article class="tmsg<?= $staff ? ' staff' : '' ?>">
      <?= avatar($m, 40) ?>
      <div><div class="tm-head"><b><?= e($m['display_name']) ?></b><?= $staff ? '<span class="tag st-ans">แอดมิน</span>' : '' ?><small><?= e(thai_date($m['created_at'])) ?></small></div>
      <div class="tm-body"><?= nl2br(e($m['body'])) ?></div></div>
    </article>
    <?php endforeach; ?>
    <span id="end"></span>
  </div>

  <form method="post" class="form reply">
    <?= csrf_field() ?>
    <?php if ($t['status'] === 'closed' && !$isAdmin): ?><p class="note">เรื่องนี้ปิดแล้ว ถ้าตอบกลับ เรื่องจะถูกเปิดใหม่</p><?php endif; ?>
    <div class="quick"><?php foreach ($canned as $c): ?><button type="button" class="chip" data-fill="#body" data-text="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?></div>
    <label for="body" class="sr">ตอบกลับ</label>
    <textarea id="body" name="body" rows="4" maxlength="5000" placeholder="เขียนตอบกลับ" required></textarea>
    <div class="row-gap">
      <button class="btn primary" name="action" value="reply">ส่งคำตอบ</button>
      <?php if ($asAdmin): ?><button class="btn" name="action" value="reply_close">ส่งและปิดเรื่อง</button><?php endif; ?>
    </div>
  </form>
</section>

<?php if ($isAdmin): ?>
<aside class="card">
  <h2>ผู้แจ้ง</h2>
  <a class="who" href="<?= e(url('profile', ['u' => $t['username']])) ?>"><?= avatar(['id' => $t['user_id'], 'display_name' => $t['display_name'], 'avatar_path' => $t['avatar_path']], 48) ?><span><b><?= e($t['display_name']) ?></b><small>@<?= e($t['username']) ?></small></span></a>
  <div class="stack">
    <a class="btn" href="<?= e(url('admin_user', ['id' => $t['user_id']])) ?>">จัดการผู้ใช้นี้</a>
    <?php if (!$isOwner): ?><a class="btn" href="<?= e(url('messages', ['with' => $t['username']])) ?>">ส่งข้อความส่วนตัว</a><?php endif; ?>
  </div>
</aside>
<?php endif; ?>
</div>
<?php page_end();
