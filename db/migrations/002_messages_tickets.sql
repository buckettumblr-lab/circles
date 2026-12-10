-- CircleS : ข้อความส่วนตัว, ระบบแจ้งปัญหา และบันทึกการทำงานของแอดมิน
-- เพิ่มตารางใหม่ 4 ตาราง ไม่แก้หรือลบตารางเดิม

SET NAMES utf8mb4;

-- ข้อความส่วนตัวระหว่างผู้ใช้สองคน
CREATE TABLE messages (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sender_id     BIGINT UNSIGNED NOT NULL,
  recipient_id  BIGINT UNSIGNED NOT NULL,
  body          VARCHAR(2000) NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at       DATETIME NULL,
  KEY ix_msg_pair (sender_id, recipient_id, id),
  KEY ix_msg_inbox (recipient_id, read_at),
  CONSTRAINT fk_msg_sender    FOREIGN KEY (sender_id)    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- เรื่องที่ผู้ใช้แจ้งปัญหา
CREATE TABLE tickets (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NOT NULL,
  category      ENUM('bug','account','abuse','idea','other') NOT NULL DEFAULT 'other',
  subject       VARCHAR(120) NOT NULL,
  status        ENUM('open','answered','closed') NOT NULL DEFAULT 'open',  -- open = รอแอดมิน, answered = แอดมินตอบแล้ว
  user_unread   TINYINT(1) NOT NULL DEFAULT 0,   -- มีคำตอบจากแอดมินที่ผู้ใช้ยังไม่ได้อ่าน
  admin_unread  TINYINT(1) NOT NULL DEFAULT 1,   -- มีข้อความจากผู้ใช้ที่แอดมินยังไม่ได้อ่าน
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_tickets_status (status, updated_at),
  KEY ix_tickets_user (user_id, updated_at),
  CONSTRAINT fk_tickets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ข้อความในเรื่องที่แจ้ง (ทั้งของผู้ใช้และแอดมิน)
CREATE TABLE ticket_messages (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ticket_id   BIGINT UNSIGNED NOT NULL,
  author_id   BIGINT UNSIGNED NOT NULL,
  body        TEXT NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_tm_ticket (ticket_id, id),
  CONSTRAINT fk_tm_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tm_author FOREIGN KEY (author_id) REFERENCES users(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- บันทึกว่าแอดมินคนไหนทำอะไรกับผู้ใช้คนไหน
CREATE TABLE admin_logs (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id        BIGINT UNSIGNED NOT NULL,
  target_user_id  BIGINT UNSIGNED NULL,
  action          VARCHAR(40)  NOT NULL,
  detail          VARCHAR(255) NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_logs_target (target_user_id, created_at),
  CONSTRAINT fk_logs_admin  FOREIGN KEY (admin_id)       REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_logs_target FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
