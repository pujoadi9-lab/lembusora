-- MassKenshi: Panitera Tatami Assignment V5.2
-- Password login: tatami1 -> Court A, tatami2 -> Court B, dst.
-- Court ditentukan otomatis dari password; tidak ada pilihan Court di login.

CREATE TABLE IF NOT EXISTS panitera_court_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  court_id INT NOT NULL UNIQUE,
  court_code VARCHAR(10) NOT NULL,
  nama_penugasan VARCHAR(100) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO panitera_court_accounts (court_id,court_code,nama_penugasan,password_hash,is_active) VALUES
(1,'A','Panitera Court A','$2y$12$bDpeXiTigyyNIXi8h/OIj.Dlk8rJiw.f4K.RD9..VkEI3/zTJUg26',1),
(2,'B','Panitera Court B','$2y$12$X6fduhwGv2aguoaGpKW0HusCtWOoIJ0xAi3kR735PRy0otpa7g3Ea',1),
(3,'C','Panitera Court C','$2y$12$FNEO5/72KQKe2ZMU3ZvfPO4KE79IYeWqO6I/Be5WpKgj6GlHgVbn.',1),
(4,'D','Panitera Court D','$2y$12$vXsUqw5N80an2Xccm2j58Oso3EpFuTat5D.oYvcXjH9Xq52Y7M8Te',1)
ON DUPLICATE KEY UPDATE
  court_code=VALUES(court_code), nama_penugasan=VALUES(nama_penugasan), password_hash=VALUES(password_hash), is_active=VALUES(is_active);

CREATE TABLE IF NOT EXISTS panitera_assignment_state (
  id INT AUTO_INCREMENT PRIMARY KEY,
  court_id INT NOT NULL,
  rundown_id INT NOT NULL,
  status ENUM('queued','active','done','skipped') NOT NULL DEFAULT 'queued',
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_court_rundown (court_id,rundown_id),
  KEY idx_court_status (court_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
