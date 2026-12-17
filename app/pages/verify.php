<?php
defined('BASE') || exit;

// ยืนยันอีเมล
//   ?t=รหัส  มาจากลิงก์ในอีเมล (ไม่ต้องเข้าสู่ระบบก่อน)
//   ไม่มี t  หน้ารอยืนยัน: ส่งอีเมลใหม่ / แก้อีเมลที่พิมพ์ผิด / ออกจากระบบ

if (isset($_GET['t'])) {
    [$ok, $msg, $u] = consume_verify_token((string)$_GET['t']);
    flash($msg, $ok ? 'ok' : 'warn');
    if (me()) redirect($ok ? url('home') : url('verify'));
    redirect(url('login'));
}

$me = need_login();
if (!empty($me['email_verified_at'])) redirect(url('home'));

if (is_post()) {
    check_csrf();
    if (post('action') === 'resend') {
        [$ok, $msg] = send_verify_link($me, (string)$me['email'], 'verify');
        flash($ok ? 'ส่งอีเมลยืนยันไปที่ ' . $me['email'] . ' แล้ว' : $msg, $ok ? 'ok' : 'warn');
    }
    if (post('action') === 'change') {
        $email = strtolower(post('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            flash('รูปแบบอีเมลไม่ถูกต้อง', 'warn');
        } elseif (q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])->fetch()) {
            flash('อีเมลนี้มีบัญชีอื่นใช้แล้ว', 'warn');
        } else {
            q('UPDATE users SET email = ? WHERE id = ?', [$email, $me['id']]);
            $me['email'] = $email;
            [$ok, $msg] = send_verify_link($me, $email, 'verify');
            flash($ok ? 'เปลี่ยนเป็น ' . $email . ' และส่งอีเมลยืนยันแล้ว' : 'เปลี่ยนอีเมลแล้ว แต่' . $msg, $ok ? 'ok' : 'warn');
        }
    }
    redirect(url('verify'));
}

page_start('ยืนยันอีเมล', '', true);
?>
<header class="head"><div><h1>ยืนยันอีเมลก่อนเริ่มใช้งาน</h1></div></header>
<section class="card verify-card">
  <div class="verify-ic" aria-hidden="true"><?= post_icon('mail') ?></div>
  <p>เราส่งลิงก์ยืนยันไปที่ <b><?= e($me['email']) ?></b> แล้ว เปิดอีเมลแล้วกดปุ่ม "ยืนยันอีเมล" ลิงก์ใช้ได้ภายใน 24 ชั่วโมง</p>
  <p class="muted small">ไม่เจออีเมล ลองดูในโฟลเดอร์จดหมายขยะ (Spam) หรือกดส่งใหม่</p>
  <?php if (!mail_enabled()): ?>
    <p class="note">ตอนนี้ระบบยังไม่ได้ตั้งค่าการส่งอีเมล ติดต่อผู้ดูแลระบบให้ยืนยันบัญชีให้ หรือรอผู้ดูแลตั้งค่าแล้วค่อยกดส่งใหม่</p>
  <?php endif; ?>
  <div class="row-gap">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><button class="btn primary" type="submit">ส่งอีเมลยืนยันอีกครั้ง</button></form>
    <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn" type="submit">ออกจากระบบ</button></form>
  </div>
</section>
<section class="card">
  <h2>พิมพ์อีเมลผิด?</h2>
  <form method="post" class="form row-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="change">
    <label class="sr" for="vemail">อีเมลที่ถูกต้อง</label>
    <input id="vemail" name="email" type="email" value="<?= e($me['email']) ?>" required autocomplete="email">
    <button class="btn" type="submit">แก้อีเมลแล้วส่งใหม่</button>
  </form>
</section>
<?php page_end();
