<?php
defined('BASE') || exit;

// ปุ่มต่าง ๆ ของโพสต์ ความเห็น และวง (รับเฉพาะ POST)
$me = need_login();
if (!is_post()) redirect(url('home'));
check_csrf();

$a = post('a');
$id = (int)($_POST['id'] ?? 0);
$back = safe_back(post('back'), url('home'));
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$uid = (int)$me['id'];

function back_to(string $to, ?string $msg = null, string $kind = 'ok'): never
{
    if ($msg !== null) flash($msg, $kind);
    redirect($to);
}

function own_circle(int $cid, int $uid): ?array
{
    return q('SELECT * FROM circles WHERE id = ? AND owner_id = ?', [$cid, $uid])->fetch() ?: null;
}

switch ($a) {

case 'post_create':
    $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
    $body = mb_substr($body, 0, 5000);
    $files = [];
    if (!empty($_FILES['images']['name']) && is_array($_FILES['images']['name'])) {
        foreach ($_FILES['images']['name'] as $i => $n) {
            $err = $_FILES['images']['error'][$i];
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            if ($err !== UPLOAD_ERR_OK) back_to($back, 'อัปโหลดรูปไม่สำเร็จ (รูปอาจใหญ่เกินที่เซิร์ฟเวอร์รับ)', 'err');
            if ($_FILES['images']['size'][$i] > 10 * 1024 * 1024) back_to($back, 'รูปแต่ละรูปต้องไม่เกิน 10 MB', 'err');
            $files[] = $_FILES['images']['tmp_name'][$i];
        }
    }
    if (count($files) > POST_MAX_IMAGES) back_to($back, 'ใส่รูปได้ไม่เกิน ' . POST_MAX_IMAGES . ' รูปต่อโพสต์', 'err');
    if ($body === '' && !$files) back_to($back, 'พิมพ์ข้อความหรือเลือกรูปก่อนโพสต์', 'err');

    // ระดับการมองเห็น: /orbit ใช้ level 1–5, /circles ใช้ visibility me / circles / public
    if (is_orbit()) {
        $level = max(1, min(5, (int)($_POST['level'] ?? 3)));
    } else {
        $level = post('visibility') === 'public' ? 5 : (post('visibility') === 'me' ? 1 : 3);
    }
    $public = $level === 5;
    $vis = $public ? 'public' : ($level === 4 ? 'friends' : 'circles');
    // Black Hole: ปิด On Timeline = หายเองใน 24 ชั่วโมง (Black Box เก็บถาวรเสมอ)
    $hole = is_orbit() && $level !== 2 && empty($_POST['ontimeline']);
    $circleIds = [];
    if (in_array($level, [2, 3], true)) {
        foreach ((array)($_POST['circles'] ?? []) as $c) {
            if (own_circle((int)$c, $uid)) $circleIds[] = (int)$c;
        }
    }
    if ($level === 2 && !$circleIds) back_to($back, 'Black Box ต้องเลือกวงอย่างน้อย 1 วง', 'err');
    // คนที่ถูกแท็ก (ต้องมีตัวตนและยังใช้งานอยู่)
    $tagged = [];
    foreach (array_slice(mentions($body), 0, 20) as $un) {
        $t = q("SELECT id FROM users WHERE username = ? AND status = 'active'", [$un])->fetch();
        if ($t && (int)$t['id'] !== $uid) $tagged[] = (int)$t['id'];
    }

    db()->beginTransaction();
    q('INSERT INTO posts (author_id, body, visibility, level, expires_at) VALUES (?,?,?,?,' . ($hole ? 'NOW() + INTERVAL 24 HOUR' : 'NULL') . ')',
        [$uid, $body === '' ? null : $body, $vis, $level]);
    $pid = (int)db()->lastInsertId();
    foreach ($circleIds as $c) q('INSERT IGNORE INTO post_audience_circles (post_id, circle_id) VALUES (?,?)', [$pid, $c]);
    foreach ($tagged as $t) {
        q('INSERT IGNORE INTO post_tags (post_id, user_id) VALUES (?,?)', [$pid, $t]);
        if (!$public) q('INSERT IGNORE INTO post_audience_users (post_id, user_id) VALUES (?,?)', [$pid, $t]);
    }
    $dir = dirname(__DIR__) . '/uploads/posts/' . date('Ym');
    foreach ($files as $i => $tmp) {
        $saved = save_image($tmp, $dir, $pid . '-' . bin2hex(random_bytes(6)));
        if (!$saved) {
            db()->rollBack();
            back_to($back, 'บันทึกรูปไม่สำเร็จ ใช้ได้เฉพาะ JPG, PNG, WEBP', 'err');
        }
        [$file, $w, $h, $size] = $saved;
        q('INSERT INTO post_media (post_id, kind, path, width, height, size_bytes, sort_order) VALUES (?,?,?,?,?,?,?)',
            [$pid, 'image', 'uploads/posts/' . date('Ym') . '/' . $file, min($w, 65535), min($h, 65535), $size, $i]);
    }
    db()->commit();
    foreach ($tagged as $t) notify($t, $uid, 'tag', $pid);
    if (is_orbit()) {
        $lv = ORBIT_LEVELS[$level];
        $msg = 'โพสต์แล้ว · ' . $lv[1] . ' ' . $lv[2] . ($hole ? ' · Black Hole หายใน 24 ชั่วโมง' : '');
        if ($level === 2) back_to(url('blackbox'), $msg . ' · เก็บในคลัง Black Box');
        back_to(preg_replace('/#.*$/', '', $back) . '#p' . $pid, $msg);
    }
    $who = $public ? 'ทุกคน' : ($circleIds ? 'คนในวงที่เลือก' : 'เฉพาะคุณ' . ($tagged ? 'และคนที่แท็ก' : ''));
    back_to(preg_replace('/#.*$/', '', $back) . '#p' . $pid, "โพสต์แล้ว · $who เห็นได้");

case 'post_delete':
    $p = q('SELECT * FROM posts WHERE id = ? AND deleted_at IS NULL', [$id])->fetch();
    if (!$p) back_to($back);
    if ((int)$p['author_id'] !== $uid && $me['role'] !== 'admin') back_to($back, 'ลบได้เฉพาะโพสต์ของตัวเอง', 'err');
    q('UPDATE posts SET deleted_at = NOW() WHERE id = ?', [$id]);
    if ((int)$p['author_id'] !== $uid) admin_log($uid, (int)$p['author_id'], 'post_delete', "post #$id");
    back_to(str_contains($back, 'post/' . $id) || str_contains($back, 'p=post') ? url('home') : $back, 'ลบโพสต์แล้ว');

case 'like':
    $p = load_post($uid, $id);
    if (!$p) {
        if ($ajax) { http_response_code(404); exit; }
        back_to($back);
    }
    if ($p['liked']) {
        q('DELETE FROM likes WHERE post_id = ? AND user_id = ?', [$id, $uid]);
    } else {
        q('INSERT IGNORE INTO likes (post_id, user_id) VALUES (?,?)', [$id, $uid]);
        $seen = q("SELECT 1 FROM notifications WHERE user_id = ? AND actor_id = ? AND type = 'like' AND post_id = ?", [$p['author_id'], $uid, $id])->fetch();
        if (!$seen) notify((int)$p['author_id'], $uid, 'like', $id);
    }
    q('UPDATE posts SET like_count = (SELECT COUNT(*) FROM likes WHERE post_id = ?) WHERE id = ?', [$id, $id]);
    if ($ajax) {
        $n = (int)q('SELECT like_count FROM posts WHERE id = ?', [$id])->fetchColumn();
        header('Content-Type: application/json');
        exit(json_encode(['liked' => !$p['liked'], 'count' => $n]));
    }
    back_to(preg_replace('/#.*$/', '', $back) . '#p' . $id);

case 'comment':
    $p = load_post($uid, $id);
    if (!$p) back_to($back, 'ไม่พบโพสต์นี้', 'err');
    $body = trim(mb_substr((string)($_POST['body'] ?? ''), 0, 2000));
    if ($body === '') back_to($back, 'พิมพ์ความเห็นก่อนส่ง', 'err');
    q('INSERT INTO comments (post_id, author_id, body) VALUES (?,?,?)', [$id, $uid, $body]);
    $cid = (int)db()->lastInsertId();
    q('UPDATE posts SET comment_count = comment_count + 1 WHERE id = ?', [$id]);
    notify((int)$p['author_id'], $uid, 'comment', $id, $cid);
    back_to(post_url($id) . '#c' . $cid);

case 'comment_delete':
    $c = q('SELECT c.*, p.author_id AS post_author FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.id = ? AND c.deleted_at IS NULL', [$id])->fetch();
    if (!$c) back_to($back);
    if ((int)$c['author_id'] !== $uid && (int)$c['post_author'] !== $uid && $me['role'] !== 'admin') back_to($back, 'ลบความเห็นนี้ไม่ได้', 'err');
    q('UPDATE comments SET deleted_at = NOW() WHERE id = ?', [$id]);
    q('UPDATE posts SET comment_count = GREATEST(comment_count, 1) - 1 WHERE id = ?', [$c['post_id']]);
    back_to(post_url((int)$c['post_id']) . '#comments', 'ลบความเห็นแล้ว');

case 'circle_create':
    $name = mb_substr(trim(post('name')), 0, 40);
    if ($name === '') back_to($back, 'ตั้งชื่อวงก่อน', 'err');
    if (q('SELECT 1 FROM circles WHERE owner_id = ? AND name = ?', [$uid, $name])->fetch()) back_to($back, 'มีวงชื่อนี้แล้ว', 'err');
    $n = (int)q('SELECT COUNT(*) FROM circles WHERE owner_id = ?', [$uid])->fetchColumn();
    if ($n >= 30) back_to($back, 'สร้างวงได้สูงสุด 30 วง', 'err');
    $color = in_array(post('color'), CIRCLE_COLORS, true) ? post('color') : CIRCLE_COLORS[$n % count(CIRCLE_COLORS)];
    q('INSERT INTO circles (owner_id, name, color, sort_order) VALUES (?,?,?,?)', [$uid, $name, $color, $n]);
    back_to(url('circles') . '#k' . db()->lastInsertId(), "สร้างวง \"$name\" แล้ว");

case 'circle_rename':
    $c = own_circle($id, $uid);
    $name = mb_substr(trim(post('name')), 0, 40);
    if (!$c || $name === '') back_to($back);
    if (q('SELECT 1 FROM circles WHERE owner_id = ? AND name = ? AND id <> ?', [$uid, $name, $id])->fetch()) back_to($back, 'มีวงชื่อนี้แล้ว', 'err');
    q('UPDATE circles SET name = ? WHERE id = ?', [$name, $id]);
    back_to(url('circles') . '#k' . $id, 'เปลี่ยนชื่อวงแล้ว');

case 'circle_delete':
    $c = own_circle($id, $uid);
    if (!$c) back_to($back);
    q('DELETE FROM circles WHERE id = ?', [$id]);
    back_to(url('circles'), 'ลบวง "' . $c['name'] . '" แล้ว (โพสต์เดิมที่ส่งให้วงนี้จะเห็นเฉพาะคุณ)');

case 'member_add':
    $c = own_circle((int)($_POST['circle'] ?? 0), $uid);
    $u = q("SELECT id, display_name FROM users WHERE id = ? AND status = 'active'", [(int)($_POST['user'] ?? 0)])->fetch();
    if (!$c || !$u || (int)$u['id'] === $uid) back_to($back, 'เลือกวงก่อนกดเพิ่ม', 'err');
    q('INSERT IGNORE INTO circle_members (circle_id, member_id) VALUES (?,?)', [$c['id'], $u['id']]);
    back_to($back, 'เพิ่ม ' . $u['display_name'] . ' เข้าวง "' . $c['name'] . '" แล้ว');

case 'member_remove':
    $c = own_circle($id, $uid);
    if (!$c) back_to($back);
    q('DELETE FROM circle_members WHERE circle_id = ? AND member_id = ?', [$id, (int)($_POST['user'] ?? 0)]);
    back_to($back, 'เอาออกจากวง "' . $c['name'] . '" แล้ว');

case 'member_set':
    // จากหน้าโปรไฟล์: ติ๊กวงที่คนนี้อยู่
    $u = q("SELECT id, display_name FROM users WHERE id = ? AND status = 'active'", [(int)($_POST['user'] ?? 0)])->fetch();
    if (!$u || (int)$u['id'] === $uid) back_to($back);
    $want = array_map('intval', (array)($_POST['circles'] ?? []));
    foreach (my_circles($uid) as $c) {
        if (in_array((int)$c['id'], $want, true)) {
            q('INSERT IGNORE INTO circle_members (circle_id, member_id) VALUES (?,?)', [$c['id'], $u['id']]);
        } else {
            q('DELETE FROM circle_members WHERE circle_id = ? AND member_id = ?', [$c['id'], $u['id']]);
        }
    }
    back_to($back, 'บันทึกวงของ ' . $u['display_name'] . ' แล้ว');

case 'friend_request':
    $u = q("SELECT id, display_name FROM users WHERE id = ? AND status = 'active'", [(int)($_POST['user'] ?? 0)])->fetch();
    if (!$u || (int)$u['id'] === $uid) back_to($back);
    $rel = relation($uid, (int)$u['id']);
    if ($rel === 'received') {
        // เขาขอมาก่อนแล้ว: ถือว่าตอบรับเลย
        q("UPDATE friendships SET status = 'accepted', responded_at = NOW() WHERE requester_id = ? AND addressee_id = ?", [$u['id'], $uid]);
        notify((int)$u['id'], $uid, 'friend_accept');
        back_to($back, 'เป็นเพื่อนกับ ' . $u['display_name'] . ' แล้ว');
    }
    if ($rel === 'none') {
        q('INSERT IGNORE INTO friendships (requester_id, addressee_id) VALUES (?,?)', [$uid, $u['id']]);
        notify((int)$u['id'], $uid, 'friend_request');
    }
    back_to($back, 'ส่งคำขอเป็นเพื่อนถึง ' . $u['display_name'] . ' แล้ว รอเขาตอบรับ');

case 'friend_cancel':
    q("DELETE FROM friendships WHERE requester_id = ? AND addressee_id = ? AND status = 'pending'", [$uid, (int)($_POST['user'] ?? 0)]);
    q("DELETE FROM notifications WHERE user_id = ? AND actor_id = ? AND type = 'friend_request'", [(int)($_POST['user'] ?? 0), $uid]);
    back_to($back, 'ยกเลิกคำขอแล้ว');

case 'friend_accept':
    $from = (int)($_POST['user'] ?? 0);
    $n = q("UPDATE friendships SET status = 'accepted', responded_at = NOW() WHERE requester_id = ? AND addressee_id = ? AND status = 'pending'", [$from, $uid])->rowCount();
    if ($n) notify($from, $uid, 'friend_accept');
    back_to($back, $n ? 'ตอบรับเป็นเพื่อนแล้ว' : null);

case 'friend_decline':
    q("DELETE FROM friendships WHERE requester_id = ? AND addressee_id = ? AND status = 'pending'", [(int)($_POST['user'] ?? 0), $uid]);
    back_to($back, 'ปฏิเสธคำขอแล้ว เขาจะไม่ได้รับแจ้ง');

case 'unfriend':
    $o = (int)($_POST['user'] ?? 0);
    q("DELETE FROM friendships WHERE status = 'accepted' AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?))", [$uid, $o, $o, $uid]);
    back_to($back, 'เลิกเป็นเพื่อนแล้ว');

case 'pin':
case 'unpin':
    $own = q('SELECT id FROM posts WHERE id = ? AND author_id = ? AND deleted_at IS NULL', [$id, $uid])->fetch();
    if (!$own) back_to($back);
    q('UPDATE users SET pinned_post_id = ? WHERE id = ?', [$a === 'pin' ? $id : null, $uid]);
    back_to(profile_url($me['username']), $a === 'pin' ? 'ปักหมุดโพสต์ไว้บนสุดของโปรไฟล์แล้ว' : 'เลิกปักหมุดแล้ว');

default:
    back_to($back);
}
