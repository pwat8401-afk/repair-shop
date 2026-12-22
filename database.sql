-- ระบบบริหารจัดการงานซ่อมร้านคอมพิวเตอร์
-- นำเข้าใน phpMyAdmin: แท็บ Import > เลือกไฟล์นี้ > Go

CREATE DATABASE IF NOT EXISTS repair_shop
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE repair_shop;

-- ผู้ใช้งาน (เจ้าของร้าน / พนักงาน / ผู้ดูแลระบบ)
CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('owner','staff','admin') NOT NULL,
  skills        VARCHAR(255) NULL COMMENT 'ความถนัด เช่น ฮาร์ดแวร์, ซอฟต์แวร์',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ลูกค้า
CREATE TABLE customers (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  phone      VARCHAR(20)  NOT NULL,
  address    TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- งานซ่อม
CREATE TABLE jobs (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  job_no       VARCHAR(20) NOT NULL UNIQUE COMMENT 'เช่น JOB-6911-0001',
  customer_id  INT NOT NULL,
  device_type  VARCHAR(50)  NOT NULL COMMENT 'โน้ตบุ๊ก, PC, ปริ้นเตอร์ ...',
  brand_model  VARCHAR(100) NULL,
  problem      TEXT NOT NULL,
  accessories  VARCHAR(255) NULL COMMENT 'อุปกรณ์ที่ลูกค้าฝากไว้',
  priority     ENUM('normal','urgent') NOT NULL DEFAULT 'normal',
  status       ENUM('waiting','assigned','in_progress','waiting_parts','done','returned','cancelled')
               NOT NULL DEFAULT 'waiting',
  assigned_to  INT NULL,
  price        DECIMAL(10,2) NULL,
  received_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  due_date     DATE NULL,
  finished_at  DATETIME NULL,
  created_by   INT NOT NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (assigned_to) REFERENCES users(id),
  FOREIGN KEY (created_by)  REFERENCES users(id)
) ENGINE=InnoDB;

-- การแจกจ่ายงานผ่านอีเมล (1 งานอาจถูกส่งหลายครั้ง ถ้าพนักงานปฏิเสธ)
CREATE TABLE job_assignments (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  job_id       INT NOT NULL,
  staff_id     INT NOT NULL,
  token        CHAR(64) NOT NULL UNIQUE COMMENT 'รหัสสุ่มสำหรับลิงก์ในอีเมล',
  token_expires DATETIME NOT NULL,
  note         TEXT NULL COMMENT 'หมายเหตุจากเจ้าของร้าน',
  response     ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  sent_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  responded_at DATETIME NULL,
  FOREIGN KEY (job_id)   REFERENCES jobs(id) ON DELETE CASCADE,
  FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- สรุปผลการซ่อมจากพนักงาน
CREATE TABLE job_reports (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  job_id     INT NOT NULL,
  staff_id   INT NOT NULL,
  detail     TEXT NOT NULL,
  parts_used VARCHAR(255) NULL,
  cost       DECIMAL(10,2) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (job_id)   REFERENCES jobs(id) ON DELETE CASCADE,
  FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- รูปถ่าย (ตอนรับเครื่อง / หลังซ่อม)
CREATE TABLE job_photos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  job_id      INT NOT NULL,
  photo_type  ENUM('before','after') NOT NULL,
  file_path   VARCHAR(255) NOT NULL,
  uploaded_by INT NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (job_id)      REFERENCES jobs(id) ON DELETE CASCADE,
  FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- บันทึกการส่งอีเมล
CREATE TABLE email_logs (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  to_email   VARCHAR(150) NOT NULL,
  subject    VARCHAR(255) NOT NULL,
  status     ENUM('sent','failed') NOT NULL,
  error_msg  TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ประวัติการใช้งานระบบ
CREATE TABLE activity_logs (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NULL,
  action     VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ผู้ดูแลระบบคนแรก  อีเมล: admin@example.com  รหัสผ่าน: admin1234
-- (เข้าระบบได้แล้วให้เปลี่ยนรหัสผ่านทันที)
INSERT INTO users (name, email, password_hash, role) VALUES
('ผู้ดูแลระบบ', 'admin@example.com',
 '$2y$10$zVgQYJRM7LYShnqut2ASxeUJGq2bfDw7yOhNHvGK3Kn.9wqMPkVKO', 'admin');
