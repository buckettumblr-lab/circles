-- โปรไฟล์: ภาพปก, ปักหมุดโพสต์, ข้อมูลเพิ่มเติม (ที่ทำงาน เมือง เว็บไซต์) พร้อมกำหนดคนเห็นแต่ละช่อง
SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN cover_path     VARCHAR(255) NULL AFTER avatar_path,
  ADD COLUMN cover_theme    VARCHAR(16)  NULL AFTER cover_path,
  ADD COLUMN pinned_post_id BIGINT UNSIGNED NULL AFTER cover_theme,
  ADD COLUMN work           VARCHAR(100) NULL AFTER bio,
  ADD COLUMN work_vis       ENUM('public','friends','me') NOT NULL DEFAULT 'public' AFTER work,
  ADD COLUMN city           VARCHAR(80)  NULL AFTER work_vis,
  ADD COLUMN city_vis       ENUM('public','friends','me') NOT NULL DEFAULT 'public' AFTER city,
  ADD COLUMN website        VARCHAR(255) NULL AFTER city_vis,
  ADD COLUMN website_vis    ENUM('public','friends','me') NOT NULL DEFAULT 'public' AFTER website,
  ADD CONSTRAINT fk_users_pinned FOREIGN KEY (pinned_post_id) REFERENCES posts(id) ON DELETE SET NULL;
