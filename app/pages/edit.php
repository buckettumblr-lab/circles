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
        $email = strtolower(post('email'));
        if (mb_strlen($name) < 1 || mb_strlen($name) > 60) $err[] = 'ชื่อที่แสดงต้องมี 1–60 ตัวอักษร';
        if (mb_strlen($bio) > 300) $err[] = 'คำแนะนำตัวยาวได้ไม่เกิน 300 ตัวอักษร';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err[] = 'รูปแบบอีเมลไม่ถูกต้อง';
        if (!$err && $email !== '' && q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])->fetch()) $err[] = 'อีเมลนี้มีบัญชีอื่นใช้แล้ว';
        if (!$err) {
            $private = isset($_POST['is_private']) ? 1 : 0;
            q('UPDATE users SET display_name = ?, bio = ?, is_private = ? WHERE id = ?', [$name, $bio !== '' ? $bio : null, $private, $me['id']]);
            // เปลี่ยนอีเมล: ยังใช้อีเมลเดิมจนกว่าจะกดลิงก์ยืนยันในอีเมลใหม่
            $msg = 'บันทึกโปรไฟล์แล้ว';
            if ($email !== '' && strcasecmp($email, (string)$me['email']) !== 0) {
                q('UPDATE users SET pending_email = ? WHERE id = ?', [$email, $me['id']]);
                [$ok, $m] = send_verify_link($me, $email, 'change');
                $msg .= $ok ? ' · ส่งลิงก์ยืนยันไปที่ ' . $email . ' แล้ว อีเมลจะเปลี่ยนเมื่อกดยืนยัน' : ' · ยังเปลี่ยนอีเมลไม่ได้: ' . $m;
            }
            flash($msg, isset($ok) && !$ok ? 'warn' : 'ok');
            redirect(url('profile', ['u' => $me['username']]));
        }
    }

    if ($action === 'info') {
        // ข้อมูลเพิ่มเติม + ใครเห็นแต่ละช่อง
        $vis = fn(string $k) => in_array(post($k), ['public', 'friends', 'me'], true) ? post($k) : 'public';
        $work = mb_substr(post('work'), 0, 100);
        $city = mb_substr(post('city'), 0, 80);
        $web = trim(post('website'));
        if ($web !== '' && !preg_match('#^https?://#i', $web)) $web = 'https://' . $web;
        if ($web !== '' && (!filter_var($web, FILTER_VALIDATE_URL) || mb_strlen($web) > 255)) $err[] = 'รูปแบบเว็บไซต์ไม่ถูกต้อง';
        if (!$err) {
            q('UPDATE users SET work = ?, work_vis = ?, city = ?, city_vis = ?, website = ?, website_vis = ? WHERE id = ?',
                [$work ?: null, $vis('work_vis'), $city ?: null, $vis('city_vis'), $web ?: null, $vis('website_vis'), $me['id']]);
            flash('บันทึกข้อมูลเพิ่มเติมแล้ว');
            redirect(profile_url($me['username']));
        }
    }

    if ($action === 'cover_theme') {
        $t = post('theme');
        if (isset(COVER_THEMES[$t])) {
            $old = $me['cover_path'];
            q('UPDATE users SET cover_theme = ?, cover_path = NULL WHERE id = ?', [$t, $me['id']]);
            if ($old && preg_match('#^uploads/covers/[0-9]+-[0-9a-f]+\.jpg$#', $old)) @unlink(dirname(__DIR__) . '/' . $old);
            flash('เปลี่ยนภาพปกแล้ว');
            redirect(profile_url($me['username']));
        }
    }

    if ($action === 'cover') {
        $f = $_FILES['cover'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
            $err[] = 'อัปโหลดภาพปกไม่สำเร็จ ลองเลือกรูปใหม่';
        } elseif ($f['size'] > 8 * 1024 * 1024) {
            $err[] = 'ภาพปกใหญ่เกิน 8 MB';
        } elseif (!function_exists('imagecreatefromstring')) {
            $err[] = 'เซิร์ฟเวอร์ยังไม่มี PHP GD จึงตัดภาพปกไม่ได้';
        } else {
            $info = @getimagesize($f['tmp_name']);
            $src = in_array($info[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ? @imagecreatefromstring((string)file_get_contents($f['tmp_name'])) : false;
            if (!$src) {
                $err[] = 'ใช้ได้เฉพาะรูป JPG, PNG หรือ WEBP';
            } else {
                // ตัดเป็นสัดส่วน 3:1 ขนาด 1500x500
                [$w, $h] = [imagesx($src), imagesy($src)];
                $tw = 1500; $th = 500;
                $sw = $w; $sh = (int)round($w / 3);
                if ($sh > $h) { $sh = $h; $sw = $h * 3; }
                $out = imagecreatetruecolor($tw, $th);
                imagecopyresampled($out, $src, 0, 0, (int)(($w - $sw) / 2), (int)(($h - $sh) / 2), $tw, $th, $sw, $sh);
                $dir = dirname(__DIR__) . '/uploads/covers';
                if (!is_dir($dir)) @mkdir($dir, 02775, true);
                $name = $me['id'] . '-' . bin2hex(random_bytes(6)) . '.jpg';
                if (imagejpeg($out, "$dir/$name", 84)) {
                    $old = $me['cover_path'];
                    q('UPDATE users SET cover_path = ? WHERE id = ?', ['uploads/covers/' . $name, $me['id']]);
                    if ($old && preg_match('#^uploads/covers/[0-9]+-[0-9a-f]+\.jpg$#', $old)) @unlink(dirname(__DIR__) . '/' . $old);
                    flash('เปลี่ยนภาพปกแล้ว');
                    redirect(profile_url($me['username']));
                }
                $err[] = 'บันทึกภาพปกไม่สำเร็จ โฟลเดอร์ uploads อาจไม่มีสิทธิ์เขียน';
            }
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
            redirect(safe_back(post('back'), url('edit')));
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
    <label for="email">อีเมล <small>ไม่แสดงให้คนอื่นเห็น เปลี่ยนแล้วต้องยืนยันอีเมลใหม่</small></label>
    <input id="email" name="email" type="email" value="<?= e($me['email']) ?>" autocomplete="email">
    <?php if ($me['email'] && $me['email_verified_at']): ?><small class="muted">✓ ยืนยันแล้ว</small><?php endif; ?>
    <?php if ($me['pending_email']): ?><small class="note">รอยืนยันอีเมลใหม่ <?= e($me['pending_email']) ?> (เช็กกล่องจดหมาย)</small><?php endif; ?>
    <label for="bio">แนะนำตัว <small>ไม่เกิน 300 ตัวอักษร</small></label>
    <textarea id="bio" name="bio" rows="4" maxlength="300"><?= e($me['bio']) ?></textarea>
    <label class="check"><input type="checkbox" name="is_private" value="1"<?= $me['is_private'] ? ' checked' : '' ?>> <span><b>บัญชีส่วนตัว</b><br><small class="muted">คนอื่นค้นหาเจอและเห็นชื่อกับรูป แต่ดูโพสต์ แนะนำตัว และข้อมูลโปรไฟล์ไม่ได้ จนกว่าคุณจะตอบรับเป็นเพื่อน (คนที่คุณใส่ไว้ในวงยังเห็นได้ตามปกติ)</small></span></label>
    <button class="btn primary" type="submit">บันทึก</button>
  </form>
</section>

<section class="card" id="cover">
  <h2>ภาพปก</h2>
  <div class="cover-prev" style="<?= cover_style($me) ?>"></div>
  <form method="post" class="cover-themes">
    <?= csrf_field() ?><input type="hidden" name="action" value="cover_theme">
    <?php foreach (COVER_THEMES as $k => [$label, $css]): ?>
      <button class="cover-swatch<?= !$me['cover_path'] && ($me['cover_theme'] ?: 'nebula') === $k ? ' on' : '' ?>" name="theme" value="<?= e($k) ?>" type="submit" style="background:<?= $css ?>" title="<?= e($label) ?>"><span><?= e($label) ?></span></button>
    <?php endforeach; ?>
  </form>
  <form method="post" enctype="multipart/form-data" class="form row-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="cover">
    <label class="btn" for="cover-file">อัปโหลดรูปของฉัน</label>
    <input id="cover-file" name="cover" type="file" accept="image/jpeg,image/png,image/webp" class="sr" data-autosubmit required>
    <small class="muted">JPG, PNG หรือ WEBP ไม่เกิน 8 MB ระบบตัดเป็นสัดส่วน 3:1 ให้</small>
  </form>
</section>

<section class="card" id="info">
  <h2>ข้อมูลเพิ่มเติม</h2>
  <?php $vsel = function (string $name, string $cur): string { $o = ''; foreach (['public' => 'ทุกคนเห็น', 'friends' => 'เพื่อนเห็น', 'me' => 'เฉพาะฉัน'] as $k => $l) $o .= '<option value="' . $k . '"' . ($cur === $k ? ' selected' : '') . '>' . $l . '</option>'; return '<select name="' . $name . '" class="mini-select" aria-label="ใครเห็น">' . $o . '</select>'; }; ?>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="action" value="info">
    <label for="work">ที่ทำงาน / ตำแหน่ง</label>
    <div class="field-vis"><input id="work" name="work" maxlength="100" value="<?= e($me['work']) ?>" placeholder="เช่น นักออกแบบ ที่ บริษัท ก"><?= $vsel('work_vis', $me['work_vis']) ?></div>
    <label for="city">เมือง</label>
    <div class="field-vis"><input id="city" name="city" maxlength="80" value="<?= e($me['city']) ?>" placeholder="เช่น นครปฐม"><?= $vsel('city_vis', $me['city_vis']) ?></div>
    <label for="website">เว็บไซต์</label>
    <div class="field-vis"><input id="website" name="website" maxlength="255" value="<?= e($me['website']) ?>" placeholder="https://"><?= $vsel('website_vis', $me['website_vis']) ?></div>
    <small class="muted">"เพื่อนเห็น" คือเพื่อนที่ตอบรับแล้ว และคนที่คุณใส่ไว้ในวง</small>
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
