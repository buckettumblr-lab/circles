-- CircleS : โครงสร้างฐานข้อมูลเริ่มต้น
-- MySQL 8, utf8mb4, InnoDB
-- รันครั้งเดียวกับฐานข้อมูล circles

SET NAMES utf8mb4;

-- บันทึกว่า migration ไฟล์ไหนรันไปแล้ว (runner ใช้)
CREATE TABLE IF NOT EXISTS schema_migrations (
  filename    VARCHAR(190) NOT NULL PRIMARY KEY,
  applied_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ผู้ใช้
CREATE TABLE users (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username       VARCHAR(30)  NOT NULL,
  display_name   VARCHAR(60)  NOT NULL,
  email          VARCHAR(190) NULL,
  password_hash  VARCHAR(255) NULL,              -- password_hash() ของ PHP, NULL ถ้าเข้าด้วย Google อย่างเดียว
  google_sub     VARCHAR(64)  NULL,              -- รหัสบัญชี Google
  avatar_path    VARCHAR(255) NULL,
  bio            VARCHAR(300) NULL,
  role           ENUM('user','admin')        NOT NULL DEFAULT 'user',
  status         ENUM('active','suspended')  NOT NULL DEFAULT 'active',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_login_at  DATETIME NULL,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_google (google_sub)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- วงของผู้ใช้แต่ละคน (เจ้าของวงเห็นชื่อวงคนเดียว)
CREATE TABLE circles (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id    BIGINT UNSIGNED NOT NULL,
  name        VARCHAR(40) NOT NULL,
  color       CHAR(7)     NOT NULL DEFAULT '#1E9E80',
  sort_order  SMALLINT    NOT NULL DEFAULT 0,      -- ลำดับความใกล้ชิด
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_circles_owner_name (owner_id, name),
  CONSTRAINT fk_circles_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ใครอยู่ในวงไหน (หนึ่งคนอยู่ได้หลายวง)
CREATE TABLE circle_members (
  circle_id  BIGINT UNSIGNED NOT NULL,
  member_id  BIGINT UNSIGNED NOT NULL,
  added_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (circle_id, member_id),
  KEY ix_cm_member (member_id),
  CONSTRAINT fk_cm_circle FOREIGN KEY (circle_id) REFERENCES circles(id) ON DELETE CASCADE,
  CONSTRAINT fk_cm_member FOREIGN KEY (member_id) REFERENCES users(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- โพสต์
CREATE TABLE posts (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  author_id      BIGINT UNSIGNED NOT NULL,
  body           TEXT NULL,
  visibility     ENUM('public','circles') NOT NULL DEFAULT 'circles',
  like_count     INT UNSIGNED NOT NULL DEFAULT 0,
  comment_count  INT UNSIGNED NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at     DATETIME NULL,
  KEY ix_posts_author (author_id, created_at),
  KEY ix_posts_created (created_at),
  CONSTRAINT fk_posts_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- โพสต์นี้ส่งถึงวงไหน (เมื่อ visibility = 'circles')
CREATE TABLE post_audience_circles (
  post_id    BIGINT UNSIGNED NOT NULL,
  circle_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (post_id, circle_id),
  KEY ix_pac_circle (circle_id),
  CONSTRAINT fk_pac_post   FOREIGN KEY (post_id)   REFERENCES posts(id)   ON DELETE CASCADE,
  CONSTRAINT fk_pac_circle FOREIGN KEY (circle_id) REFERENCES circles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- คนที่ให้เห็นเพิ่มเป็นรายคน (เช่น แท็กคนนอกวง แล้วเลือก "ให้เห็นเฉพาะคนนี้")
CREATE TABLE post_audience_users (
  post_id  BIGINT UNSIGNED NOT NULL,
  user_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (post_id, user_id),
  KEY ix_pau_user (user_id),
  CONSTRAINT fk_pau_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_pau_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- รูปและวิดีโอในโพสต์
CREATE TABLE post_media (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  post_id       BIGINT UNSIGNED NOT NULL,
  kind          ENUM('image','video') NOT NULL,
  path          VARCHAR(255) NOT NULL,           -- ใต้โฟลเดอร์ uploads/
  thumb_path    VARCHAR(255) NULL,
  width         SMALLINT UNSIGNED NULL,
  height        SMALLINT UNSIGNED NULL,
  duration_sec  SMALLINT UNSIGNED NULL,          -- วิดีโอเท่านั้น
  size_bytes    INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  KEY ix_media_post (post_id, sort_order),
  CONSTRAINT fk_media_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- คนที่ถูกแท็กในโพสต์
CREATE TABLE post_tags (
  post_id  BIGINT UNSIGNED NOT NULL,
  user_id  BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (post_id, user_id),
  KEY ix_tags_user (user_id),
  CONSTRAINT fk_tags_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_tags_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ความเห็น (เห็นได้เฉพาะคนที่เห็นโพสต์)
CREATE TABLE comments (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  post_id     BIGINT UNSIGNED NOT NULL,
  author_id   BIGINT UNSIGNED NOT NULL,
  body        VARCHAR(2000) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at  DATETIME NULL,
  KEY ix_comments_post (post_id, created_at),
  CONSTRAINT fk_comments_post   FOREIGN KEY (post_id)   REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ถูกใจ
CREATE TABLE likes (
  post_id     BIGINT UNSIGNED NOT NULL,
  user_id     BIGINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (post_id, user_id),
  KEY ix_likes_user (user_id),
  CONSTRAINT fk_likes_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  CONSTRAINT fk_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- อ่านแล้ว (ใช้นับ "เรื่องใหม่")
CREATE TABLE post_reads (
  user_id  BIGINT UNSIGNED NOT NULL,
  post_id  BIGINT UNSIGNED NOT NULL,
  read_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  CONSTRAINT fk_reads_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_reads_post FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- แจ้งเตือน
CREATE TABLE notifications (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,          -- ผู้รับ
  actor_id    BIGINT UNSIGNED NOT NULL,          -- ผู้ทำ
  type        ENUM('comment','like','tag','event') NOT NULL,
  post_id     BIGINT UNSIGNED NULL,
  comment_id  BIGINT UNSIGNED NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at     DATETIME NULL,
  KEY ix_notif_user (user_id, read_at, created_at),
  CONSTRAINT fk_notif_user    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_notif_actor   FOREIGN KEY (actor_id)   REFERENCES users(id)    ON DELETE CASCADE,
  CONSTRAINT fk_notif_post    FOREIGN KEY (post_id)    REFERENCES posts(id)    ON DELETE CASCADE,
  CONSTRAINT fk_notif_comment FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- นัดหมาย ("กำลังจะมาถึง" ในแบบ E)
CREATE TABLE events (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id    BIGINT UNSIGNED NOT NULL,
  circle_id   BIGINT UNSIGNED NULL,              -- วงที่เห็นนัดนี้
  post_id     BIGINT UNSIGNED NULL,              -- โพสต์ที่ชวน (ถ้ามี)
  title       VARCHAR(120) NOT NULL,
  starts_at   DATETIME NOT NULL,
  place       VARCHAR(160) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_events_circle (circle_id, starts_at),
  CONSTRAINT fk_events_owner  FOREIGN KEY (owner_id)  REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_events_circle FOREIGN KEY (circle_id) REFERENCES circles(id) ON DELETE SET NULL,
  CONSTRAINT fk_events_post   FOREIGN KEY (post_id)   REFERENCES posts(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_migrations (filename) VALUES ('001_init.sql');
