-- ระดับการมองเห็น 5 ขั้น (ใช้ในเว็บ /orbit) และโพสต์ Black Hole ที่หายเองใน 24 ชั่วโมง
--   level: 1 Only Me, 2 Black Box, 3 Planet, 4 Galaxy, 5 Space
--   visibility 'friends' = Galaxy: เพื่อนที่ตอบรับแล้ว และทุกคนที่เจ้าของใส่ไว้ในวง
--   expires_at: ค่าว่าง = โพสต์ถาวร, มีค่า = Black Hole หายหลังเวลานี้
SET NAMES utf8mb4;

ALTER TABLE posts
  MODIFY visibility ENUM('public','circles','friends') NOT NULL DEFAULT 'circles',
  ADD COLUMN level TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER visibility,
  ADD COLUMN expires_at DATETIME NULL AFTER level,
  ADD KEY ix_posts_level (level),
  ADD KEY ix_posts_expires (expires_at);

-- โพสต์เดิม: สาธารณะ = Space, ส่งถึงวง = Planet, ไม่ได้ส่งถึงใคร = Only Me
UPDATE posts p SET p.level = CASE
  WHEN p.visibility = 'public' THEN 5
  WHEN EXISTS (SELECT 1 FROM post_audience_circles pac WHERE pac.post_id = p.id) THEN 3
  ELSE 1 END;
