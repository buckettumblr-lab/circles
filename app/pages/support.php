<?php
defined('BASE') || exit;

$me = need_login();
$err = [];
$v = ['category' => 'bug', 'subject' => '', 'body' => ''];

if (is_post()) {
    check_csrf();
    $v = ['category' => post('category'), 'subject' => post('subject'), 'body' => post('body')];
    if (!isset(TICKET_CATS[$v['category']])) $err[] = 'เลือกประเภทเรื่อง';
    if (mb_strlen($v['subject']) < 3 || mb_strlen($v['subject']) > 120) $err[] = 'หัวข้อยาว 3–120 ตัวอักษร';
    if (mb_strlen($v['body']) < 5 || mb_strlen($v['body']) > 5000) $err[] = 'รายละเอียดยาว 5–5,000 ตัวอักษร';
    if (!$err) {
        $open = (int)q("SELECT COUNT(*) FROM tickets WHERE user_id = ? AND status <> 'closed' AND created_at > NOW() - INTERVAL 1 HOUR", [$me['id']])->fetchColumn();
        if ($open >= 5) $err[] = 'ส่งเรื่องใหม่ได้ไม่เกิน 5 เรื่องต่อชั่วโมง ลองตอบในเรื่องเดิมแทน';
    }
    if (!$err) {
        db()->beginTransaction();
        q('INSERT INTO tickets (user_id, category, subject) VALUES (?,?,?)', [$me['id'], $v['category'], $v['subject']]);
        $id = (int)db()->lastInsertId();
        q('INSERT INTO ticket_messages (ticket_id, author_id, body) VALUES (?,?,?)', [$id, $me['id'], $v['body']]);
        db()->commit();
        flash('ส่งเรื่องแล้ว แอดมินจะตอบกลับในหน้านี้');
        redirect(url('ticket', ['id' => $id]));
    }
}

$mine = q('SELECT * FROM tickets WHERE user_id = ? ORDER BY updated_at DESC LIMIT 50', [$me['id']])->fetchAll();
$presets = [
    'bug'     => ['หน้าเว็บโหลดไม่ขึ้น', 'กดปุ่มแล้วไม่มีอะไรเกิดขึ้น', 'อัปโหลดรูปไม่ได้'],
    'account' => ['เข้าสู่ระบบไม่ได้', 'ลืมรหัสผ่าน', 'อยากเปลี่ยนชื่อผู้ใช้'],
    'abuse'   => ['มีคนส่งข้อความรบกวน', 'พบโพสต์ไม่เหมาะสม'],
    'idea'    => ['อยากให้เพิ่มฟีเจอร์'],
    'other'   => ['สอบถามการใช้งาน'],
];

page_start('แจ้งปัญหา', 'support');
?>
<header class="head"><div><small>ศูนย์ช่วยเหลือ</small><h1>แจ้งปัญหาการใช้งาน</h1></div></header>

<div class="cols">
<section class="card">
  <h2>แจ้งเรื่องใหม่</h2>
  <?php if ($err): ?><ul class="error" role="alert"><?php foreach ($err as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <fieldset class="choices">
      <legend>เรื่องเกี่ยวกับ</legend>
      <?php foreach (TICKET_CATS as $k => $label): ?>
      <label class="choice"><input type="radio" name="category" value="<?= e($k) ?>" <?= $v['category'] === $k ? 'checked' : '' ?> data-presets='<?= e(json_encode($presets[$k], JSON_UNESCAPED_UNICODE)) ?>'><span><?= e($label) ?></span></label>
      <?php endforeach; ?>
    </fieldset>
    <label for="subject">หัวข้อ <small>คลิกหัวข้อสำเร็จรูป หรือพิมพ์เอง</small></label>
    <div class="quick" id="subject-presets"></div>
    <input id="subject" name="subject" value="<?= e($v['subject']) ?>" maxlength="120" required>
    <label for="body">รายละเอียด <small>เกิดตอนไหน ใช้อุปกรณ์อะไร</small></label>
    <textarea id="body" name="body" rows="5" maxlength="5000" required><?= e($v['body']) ?></textarea>
    <button class="btn primary" type="submit">ส่งเรื่อง</button>
  </form>
</section>

<section class="card">
  <h2>เรื่องที่เคยแจ้ง</h2>
  <?php if (!$mine): ?><p class="muted">ยังไม่เคยแจ้งเรื่อง</p><?php endif; ?>
  <ul class="tlist">
    <?php foreach ($mine as $t): ?>
    <li><a href="<?= e(url('ticket', ['id' => $t['id']])) ?>">
      <span class="t-main"><b><?php if ($t['user_unread']): ?><i class="dot" title="มีคำตอบใหม่"></i><?php endif; ?><?= e($t['subject']) ?></b><small>#<?= (int)$t['id'] ?> · <?= e(TICKET_CATS[$t['category']] ?? '') ?> · <?= e(ago($t['updated_at'])) ?></small></span>
      <?= status_tag($t['status']) ?>
    </a></li>
    <?php endforeach; ?>
  </ul>
</section>
</div>
<?php page_end();
