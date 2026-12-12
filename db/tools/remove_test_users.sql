-- ลบผู้ใช้ทดสอบ test01–test10 และทุกอย่างของพวกเขา (โพสต์ วง ความเห็น ถูกใจ ข้อความ) ด้วย ON DELETE CASCADE
-- ไฟล์นี้ไม่รันเองตอน deploy ต้องสั่งรันเอง
SET NAMES utf8mb4;
DELETE FROM notifications WHERE actor_id IN (SELECT id FROM (SELECT id FROM users WHERE email LIKE '%@test.circles.local') t);
DELETE FROM users WHERE email LIKE '%@test.circles.local';
UPDATE posts p SET like_count = (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id), comment_count = (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id AND c.deleted_at IS NULL);
