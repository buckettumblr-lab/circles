<?php
declare(strict_types=1);
defined('BASE') || exit;

// ---------- ส่งอีเมล (SMTP) และยืนยันอีเมล ----------
// ตั้งค่า SMTP ที่ หลังบ้าน › ตั้งค่าระบบ (เก็บในตาราง settings)

require_once __DIR__ . '/vendor/phpmailer/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/SMTP.php';

function mail_enabled(): bool
{
    return (string)setting('smtp_host', '') !== '' && (string)setting('mail_from', '') !== '';
}

// ที่อยู่เต็ม (มีโดเมน) ของหน้าในระบบ ใช้ในอีเมล
function abs_url(string $page, array $params = []): string
{
    return public_base() . substr(url($page, $params), strlen(BASE));
}

// ส่งอีเมล คืนค่า [สำเร็จไหม, ข้อความผิดพลาด]
function send_mail(string $to, string $toName, string $subject, string $html, string $text): array
{
    if (!mail_enabled()) return [false, 'ยังไม่ได้ตั้งค่าเซิร์ฟเวอร์อีเมล (SMTP)'];
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host = (string)setting('smtp_host');
        $m->Port = (int)(setting('smtp_port', '587') ?: 587);
        $sec = (string)setting('smtp_secure', 'tls');
        $m->SMTPSecure = $sec === 'ssl' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : ($sec === 'tls' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
        $m->SMTPAutoTLS = $sec !== 'none';
        $user = (string)setting('smtp_user', '');
        if ($user !== '') {
            $m->SMTPAuth = true;
            $m->Username = $user;
            $m->Password = (string)setting('smtp_pass', '');
        }
        $m->Timeout = 15;
        $m->CharSet = 'UTF-8';
        $m->setFrom((string)setting('mail_from'), (string)setting('mail_from_name', 'CircleS'));
        $m->addAddress($to, $toName);
        $m->Subject = $subject;
        $m->isHTML(true);
        $m->Body = $html;
        $m->AltBody = $text;
        $m->send();
        return [true, ''];
    } catch (Throwable $e) {
        error_log('CircleS mail: ' . $m->ErrorInfo);
        return [false, 'ส่งอีเมลไม่สำเร็จ: ' . ($m->ErrorInfo ?: $e->getMessage())];
    }
}

function mail_layout(string $title, string $bodyHtml): string
{
    return '<!doctype html><html lang="th"><body style="margin:0;background:#05070e;font-family:Sarabun,Tahoma,sans-serif;color:#f1f5f9">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 12px">'
        . '<table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px;background:#0e1426;border:1px solid #1f2a44;border-radius:18px">'
        . '<tr><td style="padding:28px 28px 8px;font-size:20px;font-weight:700;color:#2dd4bf">CircleS</td></tr>'
        . '<tr><td style="padding:0 28px 8px;font-size:18px;font-weight:700">' . e($title) . '</td></tr>'
        . '<tr><td style="padding:0 28px 28px;font-size:15px;line-height:1.6;color:#cbd5e1">' . $bodyHtml . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

// ส่งลิงก์ยืนยัน (สมัครใหม่ = verify, เปลี่ยนอีเมล = change)
function send_verify_link(array $u, string $email, string $purpose): array
{
    $last = q('SELECT created_at FROM email_tokens WHERE user_id = ? AND purpose = ? AND created_at > NOW() - INTERVAL 60 SECOND ORDER BY id DESC LIMIT 1', [$u['id'], $purpose])->fetch();
    if ($last) return [false, 'เพิ่งส่งอีเมลไปเมื่อสักครู่ รอ 1 นาทีแล้วค่อยกดส่งใหม่'];

    $token = bin2hex(random_bytes(32));
    q('UPDATE email_tokens SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL', [$u['id'], $purpose]);
    q('INSERT INTO email_tokens (user_id, purpose, email, token_hash, expires_at) VALUES (?,?,?,?, NOW() + INTERVAL 24 HOUR)',
        [$u['id'], $purpose, $email, hash('sha256', $token)]);

    $tid = (int)db()->lastInsertId();
    $link = abs_url('verify', ['t' => $token]);
    $title = $purpose === 'verify' ? 'ยืนยันอีเมลของคุณ' : 'ยืนยันอีเมลใหม่';
    $intro = $purpose === 'verify'
        ? 'สวัสดี ' . e($u['display_name']) . ' ขอบคุณที่สมัคร CircleS กดปุ่มด้านล่างเพื่อยืนยันว่าอีเมลนี้เป็นของคุณ'
        : 'สวัสดี ' . e($u['display_name']) . ' มีการขอเปลี่ยนอีเมลของบัญชี @' . e($u['username']) . ' มาเป็นอีเมลนี้ กดปุ่มด้านล่างเพื่อยืนยัน';
    $html = mail_layout($title, '<p>' . $intro . '</p>'
        . '<p style="margin:24px 0"><a href="' . e($link) . '" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0f9f87;color:#ffffff;font-weight:700;text-decoration:none">ยืนยันอีเมล</a></p>'
        . '<p style="font-size:13px;color:#94a3b8">ลิงก์ใช้ได้ครั้งเดียวภายใน 24 ชั่วโมง ถ้าคุณไม่ได้ทำรายการนี้ ไม่ต้องทำอะไร</p>'
        . '<p style="font-size:12px;color:#64748b;word-break:break-all">' . e($link) . '</p>');
    $text = "$title\n\n" . strip_tags($intro) . "\n\nเปิดลิงก์นี้เพื่อยืนยัน (ใช้ได้ภายใน 24 ชั่วโมง):\n$link\n";
    $res = send_mail($email, (string)$u['display_name'], $title . ' · CircleS', $html, $text);
    // ส่งไม่สำเร็จ: ลบรหัสทิ้ง จะได้กดส่งใหม่ได้ทันทีโดยไม่ติดรอ 1 นาที
    if (!$res[0]) q('DELETE FROM email_tokens WHERE id = ?', [$tid]);
    return $res;
}

// ใช้รหัสจากลิงก์: คืนค่า [ผลลัพธ์, ข้อความ, ผู้ใช้]
function consume_verify_token(string $token): array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) return [false, 'ลิงก์ไม่ถูกต้อง', null];
    $t = q('SELECT * FROM email_tokens WHERE token_hash = ?', [hash('sha256', $token)])->fetch();
    if (!$t || $t['used_at']) return [false, 'ลิงก์นี้ใช้ไปแล้วหรือถูกแทนที่ด้วยลิงก์ใหม่', null];
    if (strtotime((string)$t['expires_at']) < time()) return [false, 'ลิงก์หมดอายุแล้ว กดส่งอีเมลยืนยันใหม่ได้', null];
    $u = q('SELECT * FROM users WHERE id = ?', [$t['user_id']])->fetch();
    if (!$u) return [false, 'ไม่พบบัญชีนี้', null];
    if (q('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$t['email'], $u['id']])->fetch()) {
        q('UPDATE email_tokens SET used_at = NOW() WHERE id = ?', [$t['id']]);
        return [false, 'อีเมลนี้มีบัญชีอื่นใช้แล้ว', $u];
    }
    q('UPDATE email_tokens SET used_at = NOW() WHERE id = ?', [$t['id']]);
    q('UPDATE users SET email = ?, email_verified_at = NOW(), pending_email = NULL WHERE id = ?', [$t['email'], $u['id']]);
    return [true, $t['purpose'] === 'verify' ? 'ยืนยันอีเมลแล้ว ยินดีต้อนรับสู่ CircleS' : 'ยืนยันอีเมลใหม่แล้ว', $u];
}
