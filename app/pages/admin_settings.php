<?php
defined('BASE') || exit;

$me = need_admin();

if (is_post() && isset($_POST['pretty_off'])) {
    check_csrf();
    set_setting('pretty_urls', '0');
    flash('กลับไปใช้ลิงก์แบบ ?p= แล้ว ระบบจะเปิดที่อยู่แบบสั้นอีกครั้งเองเมื่อเว็บเซิร์ฟเวอร์ส่งที่อยู่สั้นมาถึงได้');
    redirect(url('admin_settings'));
}

if (is_post()) {
    check_csrf();
    $cid = post('google_client_id');
    $secret = post('google_client_secret');
    $pub = post('public_url');
    $reg = isset($_POST['allow_register']) ? '1' : '0';
    $err = [];
    if ($cid !== '' && !preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $cid)) $err[] = 'Client ID ต้องลงท้ายด้วย .apps.googleusercontent.com';
    if ($pub !== '' && !preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', $pub)) $err[] = 'URL สาธารณะต้องขึ้นต้นด้วย http:// หรือ https://';
    if ($err) {
        flash(implode("\n", $err), 'warn');
    } else {
        set_setting('google_client_id', $cid);
        if ($secret !== '') set_setting('google_client_secret', $secret);
        if (isset($_POST['clear_secret'])) set_setting('google_client_secret', '');
        set_setting('public_url', $pub);
        set_setting('allow_register', $reg);
        admin_log((int)$me['id'], null, 'settings', 'Google ' . ($cid !== '' ? 'ตั้งค่า' : 'ปิด') . ', รับสมัคร ' . ($reg === '1' ? 'เปิด' : 'ปิด'));
        flash('บันทึกการตั้งค่าแล้ว');
    }
    redirect(url('admin_settings'));
}

$cid = setting('google_client_id', '');
$hasSecret = (bool)setting('google_client_secret');
$redirectUri = google_redirect_uri();
$isPrivate = (bool)preg_match('#^https?://(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.|127\.|localhost)#', public_base());

page_start('ตั้งค่าระบบ', 'admin');
?>
<header class="head"><div><small><a href="<?= e(url('admin')) ?>">← หลังบ้าน</a></small><h1>ตั้งค่าระบบ</h1></div></header>

<section class="card">
  <h2>เข้าสู่ระบบด้วย Google <?= google_enabled() ? '<span class="tag st-ok">เปิดใช้งาน</span>' : '<span class="tag st-closed">ยังไม่เปิด</span>' ?></h2>
  <?php if ($isPrivate): ?>
  <p class="note">ตอนนี้ระบบเปิดผ่าน <b><?= e(public_base()) ?></b> ซึ่งเป็นที่อยู่ภายในองค์กร Google ไม่รับ redirect URI ที่เป็นเลข IP ภายใน ต้องเปิดระบบผ่านโดเมน (เช่นผ่าน Cloudflare Tunnel) แล้วใส่ URL นั้นในช่อง "URL สาธารณะ" ก่อน</p>
  <?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label for="public_url">URL สาธารณะของระบบ <small>เว้นว่าง = ใช้ที่อยู่ที่เปิดอยู่ตอนนี้</small></label>
    <input id="public_url" name="public_url" value="<?= e(setting('public_url', '')) ?>" placeholder="https://circles.somelab.win/">

    <label>Redirect URI <small>คัดลอกไปใส่ใน Google Cloud Console</small></label>
    <div class="copyrow"><input id="ruri" value="<?= e($redirectUri) ?>" readonly><button class="btn" type="button" data-copy="#ruri">คัดลอก</button></div>

    <label for="google_client_id">Client ID</label>
    <input id="google_client_id" name="google_client_id" value="<?= e($cid) ?>" placeholder="1234567890-xxxx.apps.googleusercontent.com" autocomplete="off">

    <label for="google_client_secret">Client secret <small><?= $hasSecret ? 'บันทึกไว้แล้ว เว้นว่างถ้าไม่เปลี่ยน' : 'ยังไม่ได้ใส่' ?></small></label>
    <input id="google_client_secret" name="google_client_secret" type="password" autocomplete="new-password">
    <?php if ($hasSecret): ?><label class="check"><input type="checkbox" name="clear_secret"> ลบ Client secret ออก (ปิดการเข้าสู่ระบบด้วย Google)</label><?php endif; ?>

    <h2 style="margin-top:18px">การสมัครสมาชิก</h2>
    <label class="check"><input type="checkbox" name="allow_register" <?= allow_register() ? 'checked' : '' ?>> เปิดให้คนทั่วไปสมัครเอง (รวมถึงสมัครด้วย Google)</label>
    <small class="muted">ถ้าปิด คนที่มีบัญชีอยู่แล้วยังเข้าสู่ระบบด้วย Google ได้ ถ้าอีเมลตรงกับบัญชีเดิม</small>

    <div><button class="btn primary" type="submit">บันทึก</button></div>
  </form>
</section>

<section class="card">
  <h2>ขั้นตอนสร้าง Client ID</h2>
  <ol class="steps">
    <li>เปิด <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud Console › Credentials</a> แล้วเลือกหรือสร้างโปรเจกต์</li>
    <li>ถ้ายังไม่เคยตั้ง ให้ตั้ง <b>OAuth consent screen</b> ก่อน เลือก External (หรือ Internal ถ้าใช้เฉพาะบัญชีในองค์กร)</li>
    <li>กด <b>Create credentials › OAuth client ID</b> เลือก <b>Web application</b></li>
    <li>ในช่อง <b>Authorized redirect URIs</b> วาง Redirect URI ด้านบน</li>
    <li>กด Create แล้วคัดลอก Client ID และ Client secret มาใส่ในหน้านี้</li>
  </ol>
</section>
<section class="card">
  <h2>ที่อยู่หน้าแบบสั้น <?= pretty_urls() ? '<span class="tag st-ok">เปิดใช้งาน</span>' : '<span class="tag st-closed">ยังไม่เปิด</span>' ?></h2>
  <?php if (pretty_urls()): ?>
    <p>โปรไฟล์ใช้ที่อยู่ <code><?= e(public_base() . $me['username']) ?></code></p>
    <form method="post" action="<?= e(url('admin_settings')) ?>"><?= csrf_field() ?><button class="btn small" name="pretty_off" value="1" type="submit">กลับไปใช้ลิงก์แบบ ?p=</button></form>
  <?php else: ?>
    <p class="muted">ตอนนี้ใช้ลิงก์แบบ <code>?p=profile&amp;u=ชื่อผู้ใช้</code> ต้องเพิ่มค่า FallbackResource ของโฟลเดอร์ /var/www/html/circles ในการตั้งค่า Apache ก่อน (ไม่ใช้ .htaccess) ระบบจะเปลี่ยนเป็นแบบสั้นเองอัตโนมัติ</p>
  <?php endif; ?>
</section>
<?php page_end();
