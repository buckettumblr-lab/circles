<?php
defined('BASE') || exit;

if (me()) redirect(url('home'));

$noUsers = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
if (!allow_register() && !$noUsers) {
    flash('ตอนนี้ปิดรับสมัครสมาชิก ติดต่อผู้ดูแลระบบเพื่อขอบัญชี', 'warn');
    redirect(url('login'));
}

$err = [];
$v = ['username' => '', 'display_name' => '', 'email' => ''];
if (is_post()) {
    check_csrf();
    $v['username'] = strtolower(post('username'));
    $v['display_name'] = post('display_name');
    $v['email'] = strtolower(post('email'));
    $pw = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password2'] ?? '');

    if (!preg_match('/^[a-z0-9_]{3,30}$/', $v['username'])) $err[] = 'ชื่อผู้ใช้ใช้ได้เฉพาะ a-z, 0-9 และ _ ยาว 3–30 ตัว';
    elseif (!username_ok($v['username'])) $err[] = 'ชื่อผู้ใช้นี้ตรงกับชื่อหน้าของระบบ ลองชื่ออื่น';
    if (mb_strlen($v['display_name']) < 1 || mb_strlen($v['display_name']) > 60) $err[] = 'ใส่ชื่อที่แสดง ไม่เกิน 60 ตัวอักษร';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 190) $err[] = 'ใส่อีเมลที่ใช้งานได้ ระบบจะส่งลิงก์ยืนยันไปที่อีเมลนี้';
    if (strlen($pw) < 8) $err[] = 'รหัสผ่านต้องยาวอย่างน้อย 8 ตัว';
    if ($pw !== $pw2) $err[] = 'รหัสผ่านสองช่องไม่ตรงกัน';
    if (!$err && q('SELECT 1 FROM users WHERE username = ?', [$v['username']])->fetch()) $err[] = 'ชื่อผู้ใช้นี้มีคนใช้แล้ว';
    if (!$err && q('SELECT 1 FROM users WHERE email = ?', [$v['email']])->fetch()) $err[] = 'อีเมลนี้มีบัญชีอยู่แล้ว ลองเข้าสู่ระบบ หรือใช้อีเมลอื่น';

    if (!$err) {
        $first = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
        // บัญชีแรก (ผู้ดูแลระบบ) ยืนยันให้เลย เพราะตอนนั้นยังไม่มีใครตั้งค่าการส่งอีเมล
        q('INSERT INTO users (username, display_name, email, email_verified_at, password_hash, role) VALUES (?,?,?,?,?,?)', [
            $v['username'], $v['display_name'], $v['email'], $first ? date('Y-m-d H:i:s') : null, password_hash($pw, PASSWORD_DEFAULT), $first ? 'admin' : 'user',
        ]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$_SESSION['uid']]);
        if ($first) {
            flash('สมัครเรียบร้อย คุณเป็นผู้ดูแลระบบคนแรก');
            redirect(url('home'));
        }
        $nu = q('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']])->fetch();
        [$ok, $msg] = send_verify_link($nu, $v['email'], 'verify');
        flash($ok ? 'สมัครเรียบร้อย ส่งลิงก์ยืนยันไปที่ ' . $v['email'] . ' แล้ว' : 'สมัครเรียบร้อย แต่' . $msg, $ok ? 'ok' : 'warn');
        redirect(url('verify'));
    }
}

page_start('สมัครสมาชิก');
?>
<section class="auth">
  <div class="auth-art" aria-hidden="true"><?= logo(380) ?></div>
  <div class="auth-card">
    <div class="auth-brand"><?= logo(56) ?><span>CircleS</span></div>
    <h1>เข้าร่วม CircleS</h1>
    <?php if ($noUsers): ?><p class="note">บัญชีแรกจะเป็นผู้ดูแลระบบ</p><?php endif; ?>
    <?php if ($err): ?><ul class="error" role="alert"><?php foreach ($err as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if (google_enabled()): ?><?= google_button('สมัครด้วย Google') ?><div class="or"><span>หรือ</span></div><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label for="username">ชื่อผู้ใช้ <small>a-z, 0-9, _ ใช้ตอนเข้าสู่ระบบ</small></label>
      <input id="username" name="username" value="<?= e($v['username']) ?>" pattern="[a-zA-Z0-9_]{3,30}" autocomplete="username" required>
      <label for="display_name">ชื่อที่แสดง</label>
      <input id="display_name" name="display_name" value="<?= e($v['display_name']) ?>" maxlength="60" required>
      <label for="email">อีเมล <small>ต้องยืนยันก่อนเริ่มใช้งาน</small></label>
      <input id="email" name="email" type="email" value="<?= e($v['email']) ?>" maxlength="190" autocomplete="email" required>
      <label for="password">รหัสผ่าน <small>อย่างน้อย 8 ตัว</small></label>
      <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required>
      <label for="password2">ยืนยันรหัสผ่าน</label>
      <input id="password2" name="password2" type="password" minlength="8" autocomplete="new-password" required>
      <button class="btn primary wide" type="submit">สมัครสมาชิก</button>
    </form>
    <p class="center">มีบัญชีแล้ว <a href="<?= e(url('login')) ?>">เข้าสู่ระบบ</a></p>
  </div>
</section>
<?php page_end();
