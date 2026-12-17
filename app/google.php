<?php
declare(strict_types=1);
// เข้าสู่ระบบ / เชื่อมบัญชีด้วย Google (OAuth 2.0 authorization code)
require __DIR__ . '/lib.php';

function google_fail(string $msg): never
{
    flash($msg, 'warn');
    redirect(!empty($_SESSION['g_link']) && me() ? url('edit') : url('login'));
}

if (!google_enabled()) google_fail('ยังไม่ได้ตั้งค่าการเข้าสู่ระบบด้วย Google');

// ---------- ขั้นที่ 1: ส่งผู้ใช้ไปหน้า Google ----------
if (!isset($_GET['code']) && !isset($_GET['error'])) {
    $_SESSION['g_state'] = bin2hex(random_bytes(16));
    $_SESSION['g_link'] = isset($_GET['link']) && me() ? 1 : 0;
    $q = [
        'client_id'     => setting('google_client_id'),
        'redirect_uri'  => google_redirect_uri(),
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $_SESSION['g_state'],
        'prompt'        => 'select_account',
    ];
    redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($q));
}

// ---------- ขั้นที่ 2: Google ส่งกลับมา ----------
if (isset($_GET['error'])) google_fail('ยกเลิกการเข้าสู่ระบบด้วย Google');
$state = (string)($_GET['state'] ?? '');
if (empty($_SESSION['g_state']) || !hash_equals($_SESSION['g_state'], $state)) google_fail('คำขอหมดอายุ ลองกดเข้าสู่ระบบด้วย Google อีกครั้ง');
unset($_SESSION['g_state']);
$link = !empty($_SESSION['g_link']);
unset($_SESSION['g_link']);

$tok = http_json('https://oauth2.googleapis.com/token', [
    'code'          => (string)$_GET['code'],
    'client_id'     => setting('google_client_id'),
    'client_secret' => setting('google_client_secret'),
    'redirect_uri'  => google_redirect_uri(),
    'grant_type'    => 'authorization_code',
]);
if (!$tok || empty($tok['id_token'])) google_fail('ติดต่อ Google ไม่สำเร็จ' . (!empty($tok['error']) ? ' (' . $tok['error'] . ')' : ''));

// ให้ Google ตรวจลายเซ็นของ id_token ให้
$info = http_json('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($tok['id_token']));
if (!$info || ($info['aud'] ?? '') !== setting('google_client_id')
    || !in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
    || (int)($info['exp'] ?? 0) < time()) {
    google_fail('ตรวจสอบบัญชี Google ไม่ผ่าน');
}
$sub = (string)$info['sub'];
$email = strtolower((string)($info['email'] ?? ''));
$verified = ($info['email_verified'] ?? '') === 'true' || ($info['email_verified'] ?? null) === true;
$name = trim((string)($info['name'] ?? '')) ?: ($email !== '' ? explode('@', $email)[0] : 'ผู้ใช้ Google');

// ---------- เชื่อมกับบัญชีที่เข้าสู่ระบบอยู่ ----------
if ($link) {
    $me = me();
    if (!$me) google_fail('กรุณาเข้าสู่ระบบก่อน');
    $other = q('SELECT id FROM users WHERE google_sub = ? AND id <> ?', [$sub, $me['id']])->fetch();
    if ($other) google_fail('บัญชี Google นี้เชื่อมกับผู้ใช้อื่นอยู่แล้ว');
    q('UPDATE users SET google_sub = ? WHERE id = ?', [$sub, $me['id']]);
    if ($verified && !$me['email'] && !q('SELECT 1 FROM users WHERE email = ?', [$email])->fetch()) {
        q('UPDATE users SET email = ? WHERE id = ?', [$email, $me['id']]);
    }
    if ($verified && strcasecmp((string)$me['email'], $email) === 0) q('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [$me['id']]);
    flash('เชื่อมบัญชี Google แล้ว ต่อไปกด "เข้าสู่ระบบด้วย Google" ได้เลย');
    redirect(url('edit'));
}

// ---------- เข้าสู่ระบบ ----------
$u = q('SELECT * FROM users WHERE google_sub = ?', [$sub])->fetch();
if (!$u && $verified && $email !== '') {
    $u = q('SELECT * FROM users WHERE email = ?', [$email])->fetch();
    // Google ยืนยันแล้วว่าอีเมลนี้เป็นของเขา จึงนับว่ายืนยันอีเมลด้วย
    if ($u && $u['status'] === 'active') q('UPDATE users SET google_sub = ?, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?', [$sub, $u['id']]);
}
if ($u) {
    if ($u['status'] !== 'active') google_fail('บัญชีนี้ถูกระงับการใช้งาน ติดต่อผู้ดูแลระบบ');
    login_as($u);
    redirect(url('home'));
}

// ---------- สมัครใหม่ ----------
$noUsers = (int)q('SELECT COUNT(*) FROM users')->fetchColumn() === 0;
if (!allow_register() && !$noUsers) google_fail('ยังไม่มีบัญชีที่ใช้อีเมลนี้ และตอนนี้ปิดรับสมัคร ติดต่อผู้ดูแลระบบ');
if (!$verified) google_fail('อีเมลของบัญชี Google นี้ยังไม่ได้ยืนยัน');

$base = preg_replace('/[^a-z0-9_]/', '_', strtolower(explode('@', $email)[0]));
$base = substr(trim((string)$base, '_'), 0, 24) ?: 'user';
if (strlen($base) < 3) $base .= '_cs';
$username = $base;
for ($i = 0; !username_ok($username) || q('SELECT 1 FROM users WHERE username = ?', [$username])->fetch(); $i++) {
    $username = $base . random_int(10, 9999);
    if ($i > 20) google_fail('สร้างชื่อผู้ใช้ไม่สำเร็จ ลองสมัครแบบปกติ');
}
q('INSERT INTO users (username, display_name, email, email_verified_at, google_sub, role) VALUES (?,?,?,NOW(),?,?)', [
    $username, mb_substr($name, 0, 60), $email, $sub, $noUsers ? 'admin' : 'user',
]);
$u = q('SELECT * FROM users WHERE id = ?', [(int)db()->lastInsertId()])->fetch();
login_as($u);
flash(($noUsers ? 'สมัครด้วย Google แล้ว คุณเป็นผู้ดูแลระบบคนแรก' : 'สมัครด้วย Google แล้ว') . "\nชื่อผู้ใช้ของคุณคือ @$username ตั้งรหัสผ่านเพิ่มได้ในหน้าแก้ไขโปรไฟล์");
redirect(url('home'));
