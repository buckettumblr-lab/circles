<?php
defined('BASE') || exit;

// โปรไฟล์: /circles/ชื่อผู้ใช้  แท็บ ?t=posts (ค่าเริ่มต้น) / photos / tagged
$me = need_login();
$uname = strtolower(trim((string)($_GET['u'] ?? $me['username'])));
$u = q('SELECT * FROM users WHERE username = ?', [$uname])->fetch();
$isAdmin = $me['role'] === 'admin';

if (!$u || ($u['status'] !== 'active' && !$isAdmin)) not_found('ไม่พบผู้ใช้นี้');

$uid = (int)$me['id'];
$self = (int)$u['id'] === $uid;
$canView = can_view_profile($u, $me);
$rel = relation($uid, (int)$u['id']);
$tab = in_array($_GET['t'] ?? '', ['photos', 'tagged'], true) ? $_GET['t'] : 'posts';
$before = (int)($_GET['before'] ?? 0);
$limit = 20;

[$vis, $vp] = vis_sql($uid);
$postCount = (int)q("SELECT COUNT(*) FROM posts p JOIN users au ON au.id = p.author_id WHERE $vis AND p.author_id = ? AND p.level <> 2", array_merge($vp, [$u['id']]))->fetchColumn();
$friendCount = (int)q("SELECT COUNT(*) FROM friendships WHERE (requester_id = ? OR addressee_id = ?) AND status = 'accepted'", [$u['id'], $u['id']])->fetchColumn();
$mutual = $self ? ['n' => 0, 'list' => []] : mutual_friends($uid, (int)$u['id']);
$myCircles = $self ? [] : my_circles($uid);
$inMine = [];
if (!$self) {
    foreach (q('SELECT c.id, c.name FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ? AND cm.member_id = ? ORDER BY c.sort_order, c.name', [$uid, $u['id']])->fetchAll() as $r) $inMine[(int)$r['id']] = $r['name'];
}
$theyCircleMe = !$self && in_their_circles((int)$u['id'], $uid);

// โพสต์ตามแท็บ
$pinned = null;
$list = [];
$photos = [];
$more = false;
if ($canView || $tab !== 'photos') {
    if ($tab === 'posts') {
        if (!$before && $u['pinned_post_id']) {
            $pinned = load_post($uid, (int)$u['pinned_post_id']);
            if ($pinned && (int)$pinned['author_id'] !== (int)$u['id']) $pinned = null;
        }
        $list = load_posts($uid, 'p.author_id = ? AND p.level <> 2' . ($pinned ? ' AND p.id <> ?' : ''), $pinned ? [$u['id'], $pinned['id']] : [$u['id']], $limit + 1, $before);
    } elseif ($tab === 'tagged') {
        $list = load_posts($uid, 'p.level <> 2 AND EXISTS (SELECT 1 FROM post_tags pt WHERE pt.post_id = p.id AND pt.user_id = ?)', [$u['id']], $limit + 1, $before);
    }
    $more = count($list) > $limit;
    $list = array_slice($list, 0, $limit);
}
if ($tab === 'photos' && $canView) {
    $photos = q("SELECT m.path, m.post_id FROM post_media m JOIN posts p ON p.id = m.post_id JOIN users au ON au.id = p.author_id
                 WHERE $vis AND p.author_id = ? AND p.level <> 2 AND m.kind = 'image' ORDER BY p.id DESC, m.sort_order LIMIT 60", array_merge($vp, [$u['id']]))->fetchAll();
}

$profileLink = public_base() . (pretty_urls() ? rawurlencode($u['username']) : '?p=profile&u=' . rawurlencode($u['username']));
$visLabel = ['public' => 'ทุกคน', 'friends' => 'เพื่อน', 'me' => 'เฉพาะฉัน'];

page_start($u['display_name'] . ' (@' . $u['username'] . ')', $self ? 'profile' : '');
?>
<section class="profile">
  <div class="cover" style="<?= cover_style($u) ?>">
    <?php if ($self): ?><a class="cover-edit" href="<?= e(url('edit')) ?>#cover"><?= post_icon('camera') ?><span>เปลี่ยนภาพปก</span></a><?php endif; ?>
  </div>
  <div class="pbody">
    <div class="ptop">
      <div class="pav">
        <?php if ($self): ?>
          <form method="post" action="<?= e(url('edit')) ?>" enctype="multipart/form-data" class="av-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="avatar"><input type="hidden" name="back" value="<?= e(profile_url($u['username'])) ?>">
            <label class="av-change" title="เปลี่ยนรูปโปรไฟล์"><?= avatar($u, 112) ?><span class="av-cam"><?= post_icon('camera') ?></span>
              <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-autosubmit><span class="sr">เปลี่ยนรูปโปรไฟล์</span></label>
            <noscript><button class="btn small" type="submit">อัปโหลด</button></noscript>
          </form>
        <?php else: ?>
          <?= avatar($u, 112) ?>
        <?php endif; ?>
      </div>
      <div class="pact">
        <?php if ($self): ?>
          <a class="btn" href="<?= e(url('edit')) ?>">แก้ไขโปรไฟล์</a>
        <?php else: ?>
          <?php if ($rel !== 'friends' && (is_orbit() || $u['is_private'] || $rel !== 'none')): ?><?= friend_button($u, $me, false) ?><?php endif; ?>
          <?php if ($canView && $u['status'] === 'active'): ?>
            <details class="o-pop">
              <summary class="btn"><?= $inMine ? 'ในวง: ' . e(implode(', ', $inMine)) : '+ ใส่วง' ?> ▾</summary>
              <div class="o-pop-body">
                <?php if (!$myCircles): ?>
                  <p class="muted small">ยังไม่มีวง <a href="<?= e(url('circles')) ?>">สร้างวงก่อน</a></p>
                <?php else: ?>
                  <?php $boxes = ''; foreach ($myCircles as $c) $boxes .= '<label class="pill"><input type="checkbox" name="circles[]" value="' . (int)$c['id'] . '"' . (isset($inMine[(int)$c['id']]) ? ' checked' : '') . '><i class="cdot" style="background:' . e($c['color']) . '"></i><span>' . e($c['name']) . '</span></label>'; ?>
                  <?= act_form('member_set', ['user' => $u['id']], '<div class="pills">' . $boxes . '</div><button class="btn primary small" type="submit">บันทึกวง</button>', 'stack-form') ?>
                  <p class="muted small">เขาไม่รู้ชื่อวง แต่จะเห็นโพสต์ที่คุณส่งให้วงนั้น</p>
                <?php endif; ?>
              </div>
            </details>
            <a class="btn primary" href="<?= e(url('messages', ['with' => $u['username']])) ?>">ส่งข้อความ</a>
          <?php endif; ?>
        <?php endif; ?>
        <button class="btn icon-only" type="button" data-share="<?= e($profileLink) ?>" aria-label="แชร์โปรไฟล์" title="แชร์โปรไฟล์ (ลิงก์ / QR)"><?= post_icon('qr') ?></button>
        <?php if ($isAdmin && !$self): ?><a class="btn" href="<?= e(url('admin_user', ['id' => $u['id']])) ?>">หลังบ้าน</a><?php endif; ?>
      </div>
    </div>

    <div class="pmain">
      <h1><?= e($u['display_name']) ?><?= $u['is_private'] ? ' ' . lock_icon() : '' ?></h1>
      <div class="handle mono">@<?= e($u['username']) ?>
        <?php if ($u['role'] === 'admin'): ?><span class="tag st-ans">ผู้ดูแลระบบ</span><?php endif; ?>
        <?php if ($u['status'] !== 'active'): ?><span class="tag st-closed">ถูกระงับ</span><?php endif; ?>
        <?php if ($self && $u['is_private']): ?><span class="tag"><?= lock_icon() ?> บัญชีส่วนตัว</span><?php endif; ?>
      </div>
      <?php if (!$self): ?>
      <div class="rel-tags">
        <?php if ($rel === 'friends'): ?><span class="rel friends">เพื่อน</span><?php endif; ?>
        <?php if ($rel === 'received'): ?><span class="rel">ขอเป็นเพื่อนกับคุณ</span><?php endif; ?>
        <?php if ($inMine): ?><span class="rel circ">อยู่ในวง <?= e(implode(', ', $inMine)) ?></span><?php endif; ?>
        <?php if ($theyCircleMe): ?><span class="rel">มีคุณอยู่ในวงของเขา</span><?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($canView): ?>
        <?php if ($u['bio']): ?><p class="bio"><?= nl2br(e($u['bio'])) ?></p><?php elseif ($self): ?><p class="bio muted">ยังไม่มีคำแนะนำตัว · <a href="<?= e(url('edit')) ?>">เพิ่ม</a></p><?php endif; ?>
        <ul class="pinfo">
          <?php if (field_visible($u, 'work', $me)): ?><li><?= post_icon('work') ?><span><?= e($u['work']) ?></span><?php if ($self && $u['work_vis'] !== 'public'): ?><small class="muted">· <?= $visLabel[$u['work_vis']] ?></small><?php endif; ?></li><?php endif; ?>
          <?php if (field_visible($u, 'city', $me)): ?><li><?= post_icon('place') ?><span><?= e($u['city']) ?></span><?php if ($self && $u['city_vis'] !== 'public'): ?><small class="muted">· <?= $visLabel[$u['city_vis']] ?></small><?php endif; ?></li><?php endif; ?>
          <?php if (field_visible($u, 'website', $me)): ?><li><?= post_icon('link') ?><a href="<?= e($u['website']) ?>" target="_blank" rel="noopener nofollow ugc"><?= e(preg_replace('#^https?://(www\.)?#', '', rtrim($u['website'], '/'))) ?></a><?php if ($self && $u['website_vis'] !== 'public'): ?><small class="muted">· <?= $visLabel[$u['website_vis']] ?></small><?php endif; ?></li><?php endif; ?>
          <li class="muted"><span>เข้าร่วม <?= e(thai_date($u['created_at'], false)) ?></span></li>
        </ul>
        <div class="stats">
          <span><b class="mono"><?= $postCount ?></b> โพสต์</span>
          <?php if ($self): ?><a href="<?= e(url('friends')) ?>"><b class="mono"><?= $friendCount ?></b> เพื่อน</a><?php else: ?><span><b class="mono"><?= $friendCount ?></b> เพื่อน</span><?php endif; ?>
          <?php if ($mutual['n']): ?>
          <span class="mutual" title="<?= e(implode(', ', array_column($mutual['list'], 'display_name'))) ?>">
            <span class="av-stack"><?php foreach ($mutual['list'] as $m) echo avatar($m, 22); ?></span>
            <b class="mono"><?= $mutual['n'] ?></b> เพื่อนร่วม
          </span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if (!$canView): ?>
<section class="card private-note">
  <?= lock_icon() ?>
  <div><b>บัญชีนี้เป็นส่วนตัว</b>
  <p class="muted"><?= $rel === 'sent' ? 'ส่งคำขอแล้ว เมื่อ ' . e($u['display_name']) . ' ตอบรับ จะเห็นโพสต์และข้อมูลโปรไฟล์' : ($rel === 'received' ? e($u['display_name']) . ' ขอเป็นเพื่อนกับคุณ ตอบรับแล้วจะเห็นโพสต์ของกันและกัน' : 'ขอเป็นเพื่อนก่อน เมื่อเขาตอบรับจะเห็นโพสต์และข้อมูลโปรไฟล์') ?></p></div>
</section>
<?php endif; ?>

<?php if ($canView): ?>
<nav class="ptabs" aria-label="หมวดโปรไฟล์">
  <?php foreach (['posts' => 'โพสต์', 'photos' => 'รูปภาพ', 'tagged' => 'ที่ถูกแท็ก'] as $k => $l): ?>
  <a class="ptab<?= $tab === $k ? ' on' : '' ?>" href="<?= e(url('profile', $k === 'posts' ? ['u' => $u['username']] : ['u' => $u['username'], 't' => $k])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= $l ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($self && $tab === 'posts' && !$before): ?>
<a class="quick-compose" href="<?= e(url('home')) ?>#compose" data-open="#compose-dlg" aria-haspopup="dialog"><?= avatar($me, 36) ?><span>มีอะไรอยากเล่าให้วงฟัง?</span><span class="btn primary small">โพสต์</span></a>
<?php endif; ?>

<?php if ($tab === 'photos' && $canView): ?>
  <?php if (!$photos): ?><div class="empty"><p><b>ยังไม่มีรูปที่คุณเห็นได้</b></p></div><?php else: ?>
  <div class="pgrid">
    <?php foreach ($photos as $ph): ?><a href="<?= e(post_url((int)$ph['post_id'])) ?>"><img src="<?= e(BASE . $ph['path']) ?>" alt="" loading="lazy"></a><?php endforeach; ?>
  </div>
  <?php endif; ?>
<?php else: ?>
<section class="feed" aria-label="โพสต์ของ <?= e($u['display_name']) ?>">
  <?php if ($pinned): $pinned['_pinned'] = true; $pinned['_canpin'] = $self; echo render_post($pinned, $me); endif; ?>
  <?php if (!$list && !$pinned && ($canView || $tab === 'tagged')): ?>
    <div class="empty"><p><b><?= $tab === 'tagged' ? 'ยังไม่มีโพสต์ที่แท็ก ' . e($u['display_name']) : ($self ? 'คุณยังไม่ได้โพสต์' : 'ยังไม่มีโพสต์ที่คุณเห็นได้') ?></b></p><?php if (!$self && $tab === 'posts'): ?><p class="muted">เขาอาจโพสต์ให้เฉพาะบางวง</p><?php endif; ?></div>
  <?php endif; ?>
  <?php foreach ($list as $p) { $p['_canpin'] = $self && $tab === 'posts'; echo render_post($p, $me); } ?>
</section>
<?php if ($more): ?><div class="more"><a class="btn" href="<?= e(url('profile', ['u' => $u['username'], 'before' => end($list)['id']] + ($tab !== 'posts' ? ['t' => $tab] : []))) ?>">โพสต์ก่อนหน้า</a></div><?php endif; ?>
<?php endif; ?>

<dialog id="share-dlg" class="dlg glass share-dlg" aria-labelledby="share-t">
  <div class="dlg-head"><h2 id="share-t">แชร์โปรไฟล์</h2><button class="icon-btn" type="button" data-close aria-label="ปิด"><?= icon('x') ?></button></div>
  <div class="share-body">
    <div class="qr" data-qr aria-label="QR code ลิงก์โปรไฟล์" role="img"></div>
    <p class="muted small">สแกนเพื่อเปิดโปรไฟล์ <?= e($u['display_name']) ?></p>
    <div class="copyrow"><input id="share-link" value="<?= e($profileLink) ?>" readonly><button class="btn" type="button" data-copy="#share-link"><?= post_icon('copy') ?> คัดลอก</button></div>
  </div>
</dialog>
<script src="<?= e(BASE) ?>assets/vendor/qrcode.js" defer></script>
<?php page_end();
