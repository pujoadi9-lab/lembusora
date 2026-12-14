-- KEMPO V5 PATCH
-- Target: kavf9497_masskenshi / MariaDB 10.6+ / 11.x
-- Jalankan SATU KALI setelah backup database.

START TRANSACTION;

ALTER TABLE pertandingan
  ADD COLUMN IF NOT EXISTS duration_seconds INT NOT NULL DEFAULT 180,
  ADD COLUMN IF NOT EXISTS timer_started_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS started_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS finished_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS result_note VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS next_match_id INT NULL,
  ADD COLUMN IF NOT EXISTS loser_id INT NULL,
  ADD COLUMN IF NOT EXISTS third_match_id INT NULL,
  ADD COLUMN IF NOT EXISTS is_third_place TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE courts
  ADD COLUMN IF NOT EXISTS display_mode VARCHAR(30) NOT NULL DEFAULT 'live';

CREATE INDEX IF NOT EXISTS idx_pertandingan_next_match
  ON pertandingan(next_match_id);
CREATE INDEX IF NOT EXISTS idx_pertandingan_loser
  ON pertandingan(loser_id);
CREATE INDEX IF NOT EXISTS idx_pertandingan_court_status
  ON pertandingan(court_id,status);

CREATE TABLE IF NOT EXISTS pertandingan_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pertandingan_id INT NULL,
  court_id INT NULL,
  event_type VARCHAR(40) NOT NULL,
  payload LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  KEY idx_log_match(pertandingan_id),
  KEY idx_log_court(court_id),
  KEY idx_log_event_time(event_type,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan_panggilan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  pertandingan_id INT NOT NULL,
  court_id INT NULL,
  jenis ENUM('panggilan_1','panggilan_2','panggilan_3','masuk_matras') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  KEY idx_pp_match(pertandingan_id),
  KEY idx_pp_court(court_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS klasemen_juara (
  id INT NOT NULL AUTO_INCREMENT,
  kelas_id INT NOT NULL,
  atlet_id INT NOT NULL,
  peringkat TINYINT NOT NULL,
  pertandingan_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  UNIQUE KEY uq_kelas_peringkat(kelas_id,peringkat),
  KEY idx_kj_kelas(kelas_id),
  KEY idx_kj_atlet(atlet_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS penilaian_sementara (
  court_id INT NOT NULL,
  posisi_juri INT NOT NULL,
  peserta_id INT NOT NULL,
  nilai_komposisi DECIMAL(5,2) NOT NULL DEFAULT 0,
  nilai_teknik DECIMAL(5,2) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(court_id,posisi_juri,peserta_id),
  KEY idx_ps_peserta(court_id,peserta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_trail_nilai (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  court_id INT NOT NULL,
  peserta_id INT NOT NULL,
  posisi_juri INT NOT NULL,
  nilai_komposisi DECIMAL(5,2) NOT NULL,
  nilai_teknik DECIMAL(5,2) NOT NULL,
  total_juri DECIMAL(6,2) NOT NULL,
  waktu_submit TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  KEY idx_audit_score(court_id,peserta_id,posisi_juri),
  KEY idx_audit_time(waktu_submit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hasil_embu (
  id INT NOT NULL AUTO_INCREMENT,
  peserta_id INT NOT NULL,
  kelas_id INT NOT NULL,
  total_nilai DECIMAL(7,2) NOT NULL DEFAULT 0,
  denda DECIMAL(7,2) NOT NULL DEFAULT 0,
  detail_juri LONGTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(id),
  UNIQUE KEY uk_peserta_kelas(peserta_id,kelas_id),
  KEY idx_embu_kelas(kelas_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP VIEW IF EXISTS v_live_court;

CREATE VIEW v_live_court AS
SELECT
  c.id AS court_id,
  c.nama AS court_nama,
  c.status AS court_status,
  c.current_match_id,
  c.display_mode,
  p.kelas_id,
  p.round_no,
  p.match_no,
  p.stage,
  p.status AS match_status,
  p.score_red,
  p.score_white,
  CASE
    WHEN p.timer_running=1 AND p.timer_started_at IS NOT NULL
    THEN GREATEST(0,p.timer_seconds-TIMESTAMPDIFF(SECOND,p.timer_started_at,NOW()))
    ELSE p.timer_seconds
  END AS timer_seconds,
  p.timer_running,
  p.started_at,
  p.finished_at,
  mk.nama_kategori,
  ar.id AS red_id,
  ar.nama_lengkap AS red_nama,
  kr.nama_kontingen AS red_kontingen,
  aw.id AS white_id,
  aw.nama_lengkap AS white_nama,
  kw.nama_kontingen AS white_kontingen,
  w.nama_lengkap AS winner_nama
FROM courts c
LEFT JOIN pertandingan p ON p.id=c.current_match_id
LEFT JOIN master_kelas mk ON mk.id=p.kelas_id
LEFT JOIN atlet ar ON ar.id=p.red_atlet_id
LEFT JOIN kontingen kr ON kr.id=ar.kontingen_id
LEFT JOIN atlet aw ON aw.id=p.white_atlet_id
LEFT JOIN kontingen kw ON kw.id=aw.kontingen_id
LEFT JOIN atlet w ON w.id=p.winner_id;

COMMIT;
