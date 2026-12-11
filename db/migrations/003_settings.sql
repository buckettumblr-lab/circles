-- CircleS : ตารางเก็บค่าตั้งระบบที่แอดมินแก้จากหน้าเว็บได้ (เช่น Google Client ID)
-- เพิ่มตารางใหม่ 1 ตาราง ไม่แก้หรือลบตารางเดิม

SET NAMES utf8mb4;

CREATE TABLE settings (
  k           VARCHAR(64) NOT NULL PRIMARY KEY,
  v           TEXT NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
