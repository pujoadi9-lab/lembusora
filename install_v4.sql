-- KEMPO V4: professional match control / timer / podium / live display
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS duration_seconds INT NOT NULL DEFAULT 180;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS timer_seconds INT NOT NULL DEFAULT 180;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS timer_running TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS result_note VARCHAR(255) NULL;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS winner_color ENUM('red','white','draw','none') NULL;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS next_match_id INT NULL;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS is_third_place TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE courts ADD COLUMN IF NOT EXISTS display_mode VARCHAR(30) NOT NULL DEFAULT 'live';

CREATE TABLE IF NOT EXISTS klasemen_juara (
 id INT AUTO_INCREMENT PRIMARY KEY,
 kelas_id INT NOT NULL,
 atlet_id INT NOT NULL,
 peringkat TINYINT NOT NULL,
 pertandingan_id INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_kelas_peringkat(kelas_id,peringkat),
 KEY idx_kelas(kelas_id),
 CONSTRAINT fk_kj_kelas FOREIGN KEY(kelas_id) REFERENCES master_kelas(id) ON DELETE CASCADE,
 CONSTRAINT fk_kj_atlet FOREIGN KEY(atlet_id) REFERENCES atlet(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pertandingan_panggilan (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 pertandingan_id INT NOT NULL,
 court_id INT NULL,
 jenis ENUM('panggilan_1','panggilan_2','panggilan_3','masuk_matras') NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY idx_pp_match(pertandingan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP VIEW IF EXISTS v_live_court;
CREATE VIEW v_live_court AS
SELECT c.id court_id,c.nama court_nama,c.status court_status,c.current_match_id,c.display_mode,
 p.kelas_id,p.round_no,p.match_no,p.stage,p.status match_status,p.score_red,p.score_white,p.timer_seconds,p.timer_running,p.started_at,
 mk.nama_kategori, ar.id red_id,ar.nama_lengkap red_nama,kr.nama_kontingen red_kontingen, aw.id white_id,aw.nama_lengkap white_nama,kw.nama_kontingen white_kontingen,
 w.nama_lengkap winner_nama
FROM courts c LEFT JOIN pertandingan p ON p.id=c.current_match_id LEFT JOIN master_kelas mk ON mk.id=p.kelas_id
LEFT JOIN atlet ar ON ar.id=p.red_atlet_id LEFT JOIN kontingen kr ON kr.id=ar.kontingen_id
LEFT JOIN atlet aw ON aw.id=p.white_atlet_id LEFT JOIN kontingen kw ON kw.id=aw.kontingen_id
LEFT JOIN atlet w ON w.id=p.winner_id;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS timer_started_at DATETIME NULL;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS loser_id INT NULL;
ALTER TABLE pertandingan ADD COLUMN IF NOT EXISTS third_match_id INT NULL;
