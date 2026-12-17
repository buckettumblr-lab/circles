-- ยืนยันอีเมลตอนสมัคร และตอนเปลี่ยนอีเมล
SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN email_verified_at DATETIME NULL AFTER email,
  ADD COLUMN pending_email     VARCHAR(190) NULL AFTER email_verified_at;

-- ผู้ใช้ที่มีอยู่แล้วก่อนเปิดระบบยืนยันอีเมล ถือว่ายืนยันแล้ว จะได้ไม่ถูกล็อกออก
UPDATE users SET email_verified_at = NOW();

-- ลิงก์ยืนยัน: เก็บเฉพาะค่าแฮชของรหัส ใช้ได้ครั้งเดียว หมดอายุใน 24 ชั่วโมง
CREATE TABLE email_tokens (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  purpose     ENUM('verify','change') NOT NULL,
  email       VARCHAR(190) NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  UNIQUE KEY uq_et_hash (token_hash),
  KEY ix_et_user (user_id, purpose, created_at),
  CONSTRAINT fk_et_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
