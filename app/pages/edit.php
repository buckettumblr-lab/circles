<?php
defined('BASE') || exit;

$me = need_login();
$err = [];

if (is_post()) {
    check_csrf();
    $action = post('action');

    if ($action === 'profile') {
        $name = post('display_name');
        $bio = post('bio');
        $email = post('email');
        if (mb_strlen($name) < 1 || mb_strlen($name) > 60) $err[] = 'ชื่อที่แสดงต้องมี 1–60 ตัวอักษร';
        if (mb_strlen($bio) > 300) $err[] = 'คำแนะนำตัวยาวได้ไม่เกิน 300 ตัวอักษร';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'รูปแบบอีเมลไม่ถูกต้อง';
        if (!$err && $email !== '' && q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])->fetch()) $err[] = 'อีเมลนี้มีบัญชีอื่นใช้แล้ว';
        if (!$err) {
            $private = isset($_POST['is_private']) ? 1 : 0;
            q('UPDATE users SET display_name = ?, bio = ?, email = ?, is_private = ? WHERE id = ?', [$name, $bio !== '' ? $bio : null, $email !== '' ? $email : null, $private, $me['id']]);
            flash('บันทึกโปรไฟล์แล้ว');
            redirect(url('profile', ['u' => $me['username']]));
        }
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $new2 = (string)($_POST['new2'] ?? '');
        if ($me['password_hash'] && !password_verify($cur, $me['password_hash'])) $err[] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
        if (strlen($new) < 8) $err[] = 'รหัสผ่านใหม่ต้องยาวอย่างน้อย 8 ตัว';
        if ($new !== $new2) $err[] = 'รหัสผ่านใหม่สองช่องไม่ตรงกัน';
        if (!$err) {
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            session_regenerate_id(true);
            flash($me['password_hash'] ? 'เปลี่ยนรหัสผ่านแล้ว' : 'ตั้งรหัสผ่านแล้ว ต่อไปเข้าสู่ระบบด้วยชื่อผู้ใช้และรหัสผ่านได้ด้วย');
            redirect(url('edit'));
        }
    }

    if ($action === 'google_unlink') {
        if (!$me['password_hash']) {
            $err[] = 'ตั้งรหัสผ่านก่อน จึงจะยกเลิกการเชื่อม Google ได้ ไม่อย่างนั้นจะเข้าสู่ระบบไม่ได้';
        } else {
            q('UPDATE users SET google_sub = NULL WHERE id = ?', [$me['id']]);
            flash('ยกเลิกการเชื่อมบัญชี Google แล้ว');
            redirect(url('edit'));
        }
    }

    if ($action === 'avatar' || $action === 'avatar_remove') {
        $old = $me['avatar_path'];
        $newPath = null;
        if ($action === 'avatar') {
            $f = $_FILES['avatar'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
                $err[] = 'อัปโหลดรูปไม่สำเร็จ ลองเลือกรูปใหม่';
            } elseif ($f['size'] > 5 * 1024 * 1024) {
                $err[] = 'รูปใหญ่เกิน 5 MB';
            } else {
                $info = @getimagesize($f['tmp_name']);
                $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
                $ext = $types[$info[2] ?? 0] ?? null;
                if (!$ext) {
                    $err[] = 'ใช้ได้เฉพาะรูป JPG, PNG หรือ WEBP';
                } else {
                    $dir = dirname(__DIR__) . '/uploads/avatars';
                    if (!is_dir($dir)) @mkdir($dir, 02775, true);
                    $name = $me['id'] . '-' . bin2hex(random_bytes(6));
                    $saved = false;
                    if (function_exists('imagecreatefromstring')) {
                        $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
                        if ($src) {
                            $w = imagesx($src);
                            $h = imagesy($src);
                            $s = min($w, $h);
                            $out = imagecreatetruecolor(320, 320);
                            imagecopyresampled($out, $src, 0, 0, (int)(($w - $s) / 2), (int)(($h - $s) / 2), 320, 320, $s, $s);
                            $saved = imagejpeg($out, "$dir/$name.jpg", 86);
                            $ext = 'jpg';
                        }
                    }
                    if (!$saved) $saved = move_uploaded_file($f['tmp_name'], "$dir/$name.$ext");
                    if ($saved) {
                        $newPath = "uploads/avatars/$name.$ext";
                    } else {
                        $err[] = 'บันทึกรูปไม่สำเร็จ โฟลเดอร์ uploads อาจไม่มีสิทธิ์เขียน';
                    }
                }
            }
        }
        if (!$err) {
            q('UPDATE users SET avatar_path = ? WHERE id = ?', [$newPath, $me['id']]);
            if ($old && preg_match('#^uploads/avatars/[0-9]+-[0-9a-f]+\.(jpg|png|webp)$#', $old)) @unlink(dirname(__DIR__) . '/' . $old);
            flash($newPath ? 'เปลี่ยนรูปโปรไฟล์แล้ว' : 'ลบรูปโปรไฟล์แล้ว');
            redirect(url('edit'));
        }
    }
    $me = q('SELECT * FROM users WHERE id = ?', [$me['id']])->fetch();
}

page_start('แก้ไขโปรไฟล์', 'profile');
?>
<header class="head"><div><small><a href="<?= e(url('profile', ['u' => $me['username']])) ?>">← โปรไฟล์</a></small><h1>แก้ไขโปรไฟล์</h1></div></header>
<?php if ($err): ?><ul class="error" role="alert"><?php foreach ($err as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>

<div class="cols">
<section class="card">
  <h2>รูปโปรไฟล์</h2>
  <div class="avrow">
    <span id="avprev"><?= avatar($me, 96) ?></span>
    <form method="post" enctype="multipart/form-data" class="form">
      <?= csrf_field() ?><input type="hidden" name="action" value="avatar">
      <label class="btn" for="avatar">เลือกรูป</label>
      <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" class="sr" data-preview="#avprev" required>
      <button class="btn primary" type="submit">บันทึกรูป</button>
      <small class="muted">JPG, PNG หรือ WEBP ไม่เกิน 5 MB ระบบตัดเป็นสี่เหลี่ยมจัตุรัสให้</small>
    </form>
  </div>
  <?php if ($me['avatar_path']): ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="avatar_remove"><button class="btn ghost" type="submit">ลบรูป ใช้ตัวอักษรแทน</button></form>
  <?php endif; ?>
</section>

<section class="card">
  <h2>ข้อมูลส่วนตัว</h2>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <label>ชื่อผู้ใช้</label>
    <input value="@<?= e($me['username']) ?>" disabled>
    <label for="display_name">ชื่อที่แสดง</label>
    <input id="display_name" name="display_name" value="<?= e($me['display_name']) ?>" maxlength="60" required>
    <label for="email">อีเมล <small>ไม่บังคับ ไม่แสดงให้คนอื่นเห็น</small></label>
    <input id="email" name="email" type="email" value="<?= e($me['email']) ?>">
    <label for="bio">แนะนำตัว <small>ไม่เกิน 300 ตัวอักษร</small></label>
    <textarea id="bio" name="bio" rows="4" maxlength="300"><?= e($me['bio']) ?></textarea>
    <label class="check"><input type="checkbox" name="is_private" value="1"<?= $me['is_private'] ? ' checked' : '' ?>> <span><b>บัญชีส่วนตัว</b><br><small class="muted">คนอื่นค้นหาเจอและเห็นชื่อกับรูป แต่ดูโพสต์ แนะนำตัว และข้อมูลโปรไฟล์ไม่ได้ จนกว่าคุณจะตอบรับเป็นเพื่อน (คนที่คุณใส่ไว้ในวงยังเห็นได้ตามปกติ)</small></span></label>
    <button class="btn primary" type="submit">บันทึก</button>
  </form>
</section>

<section class="card">
  <h2>บัญชี Google</h2>
  <?php if ($me['google_sub']): ?>
    <p><span class="tag st-ok">เชื่อมแล้ว</span> เข้าสู่ระบบด้วยปุ่ม Google ได้</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="google_unlink"><button class="btn" type="submit">ยกเลิกการเชื่อม</button></form>
  <?php elseif (google_enabled()): ?>
    <p class="muted">เชื่อมไว้แล้วกดปุ่ม Google เข้าสู่ระบบได้ ไม่ต้องจำรหัสผ่าน</p>
    <a class="btn gbtn" href="<?= e(BASE . 'google.php?link=1') ?>">เชื่อมบัญชี Google</a>
  <?php else: ?>
    <p class="muted">ผู้ดูแลระบบยังไม่ได้เปิดการเข้าสู่ระบบด้วย Google</p>
  <?php endif; ?>
</section>

<section class="card">
  <h2><?= $me['password_hash'] ? 'เปลี่ยนรหัสผ่าน' : 'ตั้งรหัสผ่าน' ?></h2>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <?php if ($me['password_hash']): ?>
    <label for="current">รหัสผ่านปัจจุบัน</label>
    <input id="current" name="current" type="password" autocomplete="current-password" required>
    <?php else: ?>
    <p class="muted">บัญชีนี้สมัครด้วย Google ตั้งรหัสผ่านไว้เพื่อเข้าสู่ระบบด้วยชื่อผู้ใช้ @<?= e($me['username']) ?> ได้ด้วย</p>
    <?php endif; ?>
    <label for="new">รหัสผ่านใหม่ <small>อย่างน้อย 8 ตัว</small></label>
    <input id="new" name="new" type="password" minlength="8" autocomplete="new-password" required>
    <label for="new2">ยืนยันรหัสผ่านใหม่</label>
    <input id="new2" name="new2" type="password" minlength="8" autocomplete="new-password" required>
    <button class="btn primary" type="submit"><?= $me['password_hash'] ? 'เปลี่ยนรหัสผ่าน' : 'ตั้งรหัสผ่าน' ?></button>
  </form>
</section>

<section class="card">
  <h2>ออกจากระบบ</h2>
  <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn" type="submit">ออกจากระบบ</button></form>
</section>
</div>
<?php page_end();
