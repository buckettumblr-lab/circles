<?php
defined('BASE') || exit;

$me = need_admin();
$id = (int)($_GET['id'] ?? 0);
$u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
if (!$u) {
    http_response_code(404);
    page_start('ไม่พบผู้ใช้', 'admin');
    echo '<div class="card"><h1>ไม่พบผู้ใช้</h1><a class="btn" href="' . e(url('admin')) . '">กลับ</a></div>';
    page_end();
    exit;
}
$self = (int)$u['id'] === (int)$me['id'];

function other_active_admins(int $exceptId): int
{
    return (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND id <> ?", [$exceptId])->fetchColumn();
}

if (is_post()) {
    check_csrf();
    $action = post('action');
    $back = url('admin_user', ['id' => $u['id']]);

    if (in_array($action, ['make_admin', 'make_user', 'suspend', 'activate'], true) && $self) {
        flash('เปลี่ยนบทบาทหรือระงับบัญชีของตัวเองไม่ได้', 'warn');
        redirect($back);
    }
    if (($action === 'make_user' || $action === 'suspend') && $u['role'] === 'admin' && other_active_admins((int)$u['id']) === 0) {
        flash('ต้องมีผู้ดูแลระบบที่ใช้งานได้อย่างน้อย 1 คน', 'warn');
        redirect($back);
    }

    switch ($action) {
        case 'make_admin':
            q("UPDATE users SET role = 'admin' WHERE id = ?", [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'role', 'ตั้งเป็นผู้ดูแลระบบ');
            flash('ตั้ง ' . $u['display_name'] . ' เป็นผู้ดูแลระบบแล้ว');
            break;
        case 'make_user':
            q("UPDATE users SET role = 'user' WHERE id = ?", [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'role', 'ลดเป็นผู้ใช้ทั่วไป');
            flash('ลด ' . $u['display_name'] . ' เป็นผู้ใช้ทั่วไปแล้ว');
            break;
        case 'suspend':
            $reason = mb_substr(post('reason'), 0, 200);
            q("UPDATE users SET status = 'suspended' WHERE id = ?", [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'suspend', $reason !== '' ? $reason : null);
            flash('ระงับบัญชี ' . $u['display_name'] . ' แล้ว ผู้ใช้จะถูกออกจากระบบทันที');
            break;
        case 'activate':
            q("UPDATE users SET status = 'active' WHERE id = ?", [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'activate');
            flash('เปิดใช้งานบัญชี ' . $u['display_name'] . ' แล้ว');
            break;
        case 'reset_password':
            $temp = 'Cs' . substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ'), 0, 2) . random_int(1000, 9999) . substr(bin2hex(random_bytes(3)), 0, 4);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($temp, PASSWORD_DEFAULT), $u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'reset_password');
            flash("รหัสผ่านชั่วคราวของ @{$u['username']} คือ\n$temp\nรหัสนี้แสดงครั้งเดียว ส่งให้ผู้ใช้แล้วให้เขาเปลี่ยนเองในหน้าแก้ไขโปรไฟล์", 'warn');
            break;
        case 'rename':
            $name = post('display_name');
            if (mb_strlen($name) >= 1 && mb_strlen($name) <= 60) {
                q('UPDATE users SET display_name = ? WHERE id = ?', [$name, $u['id']]);
                admin_log((int)$me['id'], (int)$u['id'], 'rename', $u['display_name'] . ' → ' . $name);
                flash('เปลี่ยนชื่อที่แสดงแล้ว');
            } else {
                flash('ชื่อที่แสดงต้องมี 1–60 ตัวอักษร', 'warn');
            }
            break;
        case 'verify_email':
            q('UPDATE users SET email_verified_at = NOW() WHERE id = ? AND email IS NOT NULL', [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'verify_email', (string)$u['email']);
            flash('ยืนยันอีเมลให้แล้ว');
            break;
        case 'resend_verify':
            [$ok, $msg] = send_verify_link($u, (string)$u['email'], 'verify');
            flash($ok ? 'ส่งลิงก์ยืนยันไปที่ ' . $u['email'] . ' แล้ว' : $msg, $ok ? 'ok' : 'warn');
            break;
        case 'remove_bio':
            q('UPDATE users SET bio = NULL WHERE id = ?', [$u['id']]);
            admin_log((int)$me['id'], (int)$u['id'], 'remove_bio');
            flash('ลบคำแนะนำตัวแล้ว');
            break;
    }
    redirect($back);
}

$tickets = q('SELECT * FROM tickets WHERE user_id = ? ORDER BY updated_at DESC LIMIT 20', [$u['id']])->fetchAll();
$logs = q('SELECT l.*, a.display_name AS admin_name FROM admin_logs l JOIN users a ON a.id = l.admin_id WHERE l.target_user_id = ? ORDER BY l.id DESC LIMIT 20', [$u['id']])->fetchAll();
$counts = q('SELECT
    (SELECT COUNT(*) FROM posts WHERE author_id = ? AND deleted_at IS NULL) AS posts,
    (SELECT COUNT(*) FROM messages WHERE sender_id = ?) AS sent,
    (SELECT COUNT(*) FROM circles WHERE owner_id = ?) AS circles', [$u['id'], $u['id'], $u['id']])->fetch();

$actNames = [
    'role' => 'เปลี่ยนบทบาท', 'suspend' => 'ระงับบัญชี', 'activate' => 'เปิดใช้งานบัญชี', 'reset_password' => 'รีเซ็ตรหัสผ่าน',
    'rename' => 'เปลี่ยนชื่อที่แสดง', 'remove_bio' => 'ลบคำแนะนำตัว', 'ticket_reply' => 'ตอบเรื่องที่แจ้ง',
    'ticket_close' => 'ปิดเรื่อง', 'ticket_reopen' => 'เปิดเรื่องอีกครั้ง', 'settings' => 'ตั้งค่าระบบ', 'verify_email' => 'ยืนยันอีเมลให้',
];
$reasons = ['ส่งข้อความรบกวนผู้อื่น', 'โพสต์เนื้อหาไม่เหมาะสม', 'บัญชีปลอมหรือสแปม', 'เจ้าของบัญชีขอปิดชั่วคราว'];

page_start('จัดการ ' . $u['display_name'], 'admin', true);
?>
<header class="head"><div><small><a href="<?= e(url('admin')) ?>">← จัดการผู้ใช้</a></small><h1>จัดการผู้ใช้</h1></div></header>

<div class="cols wide-left">
<div class="stackv">
  <section class="card">
    <div class="who big"><?= avatar($u, 72) ?><span><b><?= e($u['display_name']) ?></b><small>@<?= e($u['username']) ?><?= $u['email'] ? ' · ' . e($u['email']) : '' ?></small></span></div>
    <dl class="facts">
      <div><dt>บทบาท</dt><dd><?= $u['role'] === 'admin' ? '<span class="tag st-ans">ผู้ดูแลระบบ</span>' : 'ผู้ใช้' ?></dd></div>
      <div><dt>สถานะ</dt><dd><?= $u['status'] === 'active' ? '<span class="tag st-ok">ใช้งานได้</span>' : '<span class="tag st-closed">ถูกระงับ</span>' ?></dd></div>
      <div><dt>อีเมล</dt><dd><?= $u['email'] ? e($u['email']) . ' ' . ($u['email_verified_at'] ? '<span class="tag st-ok">ยืนยันแล้ว</span>' : '<span class="tag st-closed">ยังไม่ยืนยัน</span>') : '<span class="muted">ไม่มี</span>' ?></dd></div>
      <div><dt>สมัครเมื่อ</dt><dd><?= e(thai_date($u['created_at'])) ?></dd></div>
      <div><dt>เข้าใช้ล่าสุด</dt><dd><?= e($u['last_login_at'] ? thai_date($u['last_login_at']) : 'ยังไม่เคย') ?></dd></div>
      <div><dt>โพสต์ / วง / ข้อความที่ส่ง</dt><dd><?= (int)$counts['posts'] ?> / <?= (int)$counts['circles'] ?> / <?= (int)$counts['sent'] ?></dd></div>
    </dl>
    <?php if ($u['bio']): ?><p class="bio"><?= nl2br(e($u['bio'])) ?></p><?php endif; ?>
    <div class="row-gap">
      <a class="btn" href="<?= e(url('profile', ['u' => $u['username']])) ?>">ดูโปรไฟล์</a>
      <?php if (!$self): ?><a class="btn" href="<?= e(url('messages', ['with' => $u['username']])) ?>">ส่งข้อความส่วนตัว</a><?php endif; ?>
    </div>
  </section>

  <section class="card">
    <h2>เรื่องที่ผู้ใช้นี้แจ้ง</h2>
    <?php if (!$tickets): ?><p class="muted">ไม่มี</p><?php endif; ?>
    <ul class="tlist">
      <?php foreach ($tickets as $t): ?>
      <li><a href="<?= e(url('ticket', ['id' => $t['id']])) ?>"><span class="t-main"><b><?= e($t['subject']) ?></b><small>#<?= (int)$t['id'] ?> · <?= e(ago($t['updated_at'])) ?></small></span><?= status_tag($t['status']) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="card">
    <h2>ประวัติการจัดการ</h2>
    <?php if (!$logs): ?><p class="muted">ยังไม่มี</p><?php endif; ?>
    <ul class="log">
      <?php foreach ($logs as $l): ?>
      <li><span><?= e($actNames[$l['action']] ?? $l['action']) ?><?= $l['detail'] ? ': ' . e($l['detail']) : '' ?></span><small><?= e($l['admin_name']) ?> · <?= e(thai_date($l['created_at'])) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<aside class="stackv">
  <section class="card">
    <h2>บทบาทและสถานะ</h2>
    <?php if ($self): ?><p class="muted">นี่คือบัญชีของคุณ เปลี่ยนบทบาทหรือระงับตัวเองไม่ได้</p><?php else: ?>
    <form method="post" class="stack"><?= csrf_field() ?>
      <?php if ($u['role'] === 'admin'): ?>
        <button class="btn" name="action" value="make_user">ลดเป็นผู้ใช้ทั่วไป</button>
      <?php else: ?>
        <button class="btn" name="action" value="make_admin">ตั้งเป็นผู้ดูแลระบบ</button>
      <?php endif; ?>
    </form>
    <?php if ($u['status'] === 'active'): ?>
    <form method="post" class="form"><?= csrf_field() ?>
      <label for="reason">เหตุผลที่ระงับ <small>คลิกเลือก หรือพิมพ์เอง</small></label>
      <div class="quick"><?php foreach ($reasons as $r): ?><button type="button" class="chip" data-fill="#reason" data-text="<?= e($r) ?>" data-replace><?= e($r) ?></button><?php endforeach; ?></div>
      <input id="reason" name="reason" maxlength="200">
      <button class="btn danger" name="action" value="suspend">ระงับบัญชี</button>
    </form>
    <?php else: ?>
    <form method="post"><?= csrf_field() ?><button class="btn primary" name="action" value="activate">เปิดใช้งานบัญชีอีกครั้ง</button></form>
    <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>ช่วยเหลือบัญชี</h2>
    <form method="post" class="stack"><?= csrf_field() ?>
      <button class="btn" name="action" value="reset_password">รีเซ็ตรหัสผ่าน สร้างรหัสชั่วคราว</button>
      <?php if ($u['email'] && !$u['email_verified_at']): ?>
        <button class="btn" name="action" value="resend_verify">ส่งลิงก์ยืนยันอีเมลอีกครั้ง</button>
        <button class="btn" name="action" value="verify_email">ยืนยันอีเมลให้ (ตรวจสอบแล้วว่าเป็นเจ้าของจริง)</button>
      <?php endif; ?>
      <?php if ($u['bio']): ?><button class="btn" name="action" value="remove_bio">ลบคำแนะนำตัวที่ไม่เหมาะสม</button><?php endif; ?>
    </form>
    <form method="post" class="form"><?= csrf_field() ?>
      <label for="display_name">เปลี่ยนชื่อที่แสดง</label>
      <input id="display_name" name="display_name" value="<?= e($u['display_name']) ?>" maxlength="60" required>
      <button class="btn" name="action" value="rename">บันทึกชื่อ</button>
    </form>
  </section>
</aside>
</div>
<?php page_end();
