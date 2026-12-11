<?php
defined('BASE') || exit;

if (me()) redirect(url('home'));

$err = '';
$username = '';
if (is_post()) {
    check_csrf();
    $username = strtolower(post('username'));
    $pw = (string)($_POST['password'] ?? '');
    $u = q('SELECT * FROM users WHERE username = ?', [$username])->fetch();
    if (!$u || !$u['password_hash'] || !password_verify($pw, $u['password_hash'])) {
        usleep(400000);
        $err = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    } elseif ($u['status'] !== 'active') {
        $err = 'บัญชีนี้ถูกระงับการใช้งาน หากคิดว่าเป็นความผิดพลาด ติดต่อผู้ดูแลระบบ';
    } else {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
        }
        q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
        redirect(url('home'));
    }
}

$noUsers = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
global $CFG;
$canRegister = ($CFG['allow_register'] ?? true) || $noUsers;

page_start('เข้าสู่ระบบ');
?>
<section class="auth">
  <div class="auth-art" aria-hidden="true"><?= logo(380) ?></div>
  <div class="auth-card">
    <div class="auth-brand"><?= logo(56) ?><span>CircleS</span></div>
    <h1>คุยกันในวง<br>ของคุณ</h1>
    <?php if ($noUsers): ?><p class="note">ยังไม่มีบัญชีในระบบ บัญชีแรกที่สมัครจะเป็นผู้ดูแลระบบ</p><?php endif; ?>
    <?php if ($err): ?><p class="error" role="alert"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="form">
      <?= csrf_field() ?>
      <label for="username">ชื่อผู้ใช้</label>
      <input id="username" name="username" autocomplete="username" value="<?= e($username) ?>" required autofocus>
      <label for="password">รหัสผ่าน</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="btn primary wide" type="submit">เข้าสู่ระบบ</button>
    </form>
    <?php if ($canRegister): ?><p class="center">ยังไม่มีบัญชี <a href="<?= e(url('register')) ?>">สมัครสมาชิก</a></p><?php endif; ?>
  </div>
</section>
<?php page_end();
