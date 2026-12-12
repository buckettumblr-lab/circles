-- บัญชีส่วนตัว + คำขอเป็นเพื่อน
SET NAMES utf8mb4;

-- 1 = บัญชีส่วนตัว: ค้นหาเจอ เห็นชื่อและรูป แต่ดูโพสต์และข้อมูลไม่ได้จนกว่าจะเป็นเพื่อน
ALTER TABLE users ADD COLUMN is_private TINYINT(1) NOT NULL DEFAULT 0 AFTER bio;

-- คำขอเป็นเพื่อน: pending = รอตอบ, accepted = เป็นเพื่อนกันแล้ว (นับทั้งสองทาง)
CREATE TABLE friendships (
  requester_id  BIGINT UNSIGNED NOT NULL,
  addressee_id  BIGINT UNSIGNED NOT NULL,
  status        ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at  DATETIME NULL,
  PRIMARY KEY (requester_id, addressee_id),
  KEY ix_fr_addressee (addressee_id, status),
  CONSTRAINT fk_fr_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_fr_addressee FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- แจ้งเตือนชนิดใหม่: มีคนขอเป็นเพื่อน / ตอบรับแล้ว
ALTER TABLE notifications MODIFY type ENUM('comment','like','tag','event','friend_request','friend_accept') NOT NULL;
