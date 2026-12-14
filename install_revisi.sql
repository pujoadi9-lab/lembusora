-- Tambahan schema Sistem Pertandingan Kempo v2
CREATE TABLE IF NOT EXISTS courts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(50) NOT NULL,
  status ENUM('idle','ready','running','maintenance') NOT NULL DEFAULT 'idle',
  current_match_id INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kelas_id INT NOT NULL,
  round_no INT NOT NULL DEFAULT 1,
  match_no INT NOT NULL,
  stage VARCHAR(50) NOT NULL DEFAULT 'ROUND_1',
  red_atlet_id INT NULL,
  white_atlet_id INT NULL,
  source_red_match_id INT NULL,
  source_white_match_id INT NULL,
  winner_id INT NULL,
  score_red INT NOT NULL DEFAULT 0,
  score_white INT NOT NULL DEFAULT 0,
  status ENUM('queued','called','running','completed','bye','cancelled') NOT NULL DEFAULT 'queued',
  court_id INT NULL,
  scheduled_at DATETIME NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_match_round_no (kelas_id, round_no, match_no),
  KEY idx_match_status (status),
  KEY idx_match_court (court_id),
  KEY idx_match_red (red_atlet_id),
  KEY idx_match_white (white_atlet_id),
  CONSTRAINT fk_pertandingan_kelas FOREIGN KEY (kelas_id) REFERENCES master_kelas(id) ON DELETE CASCADE,
  CONSTRAINT fk_pertandingan_red FOREIGN KEY (red_atlet_id) REFERENCES atlet(id) ON DELETE SET NULL,
  CONSTRAINT fk_pertandingan_white FOREIGN KEY (white_atlet_id) REFERENCES atlet(id) ON DELETE SET NULL,
  CONSTRAINT fk_pertandingan_court FOREIGN KEY (court_id) REFERENCES courts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  pertandingan_id INT NULL,
  court_id INT NULL,
  event_type VARCHAR(50) NOT NULL,
  payload LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_log_match (pertandingan_id),
  KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO courts (id, nama, status) VALUES (1,'COURT 1','idle'),(2,'COURT 2','idle')
ON DUPLICATE KEY UPDATE nama=VALUES(nama);

