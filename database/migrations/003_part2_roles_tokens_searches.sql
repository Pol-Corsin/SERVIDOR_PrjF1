-- ============================================================
-- Migració 003 — part 2: rols, avatar, "recorda'm", cerques i scores sense propietari
-- Projecte: osu! Scores (PT05)
--
-- QUAN S'USA: si JA tens la base de dades pt05_pol_corsin amb l'estructura de la part 1
-- (taules users i scores) i vols passar-la a la part 2 SENSE perdre usuaris ni scores.
-- (Per partir d'una còpia de la base de la part 1: exporta-la, canvia-hi el nom a pt05_pol_corsin
-- i importa-la; després executa aquesta migració.)
--
-- COM EXECUTAR-LA A phpMyAdmin:
--   1. Obre http://localhost/phpmyadmin.
--   2. Pestanya "Importa" -> "Tria un fitxer" -> aquest fitxer -> "Importa".
--
-- QUÈ FA:
--   - users: afegeix les columnes role ('user'/'admin') i avatar.
--   - scores: user_id passa a admetre NULL i la clau forana canvia de CASCADE a SET NULL
--     (en esborrar un usuari, les seves scores es queden sense propietari).
--   - crea les taules remember_tokens i searches.
--   - crea l'usuari administrador d'exemple (admin / Admin!2026Osu) si no existeix.
--
-- No esborra cap dada. Es pot executar més d'una vegada (IF NOT EXISTS / IF EXISTS).
-- Si has importat el fitxer principal pt05_pol_corsin.sql, NO cal aquesta migració.
-- Requereix MariaDB 10.2+ (XAMPP l'inclou).
-- ============================================================

USE `pt05_pol_corsin`;

-- 1) users: rol i avatar
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS role   ENUM('user','admin') NOT NULL DEFAULT 'user' AFTER password_hash,
  ADD COLUMN IF NOT EXISTS avatar VARCHAR(255) NULL DEFAULT NULL AFTER role;

-- 2) scores: user_id pot ser NULL i la clau forana passa a SET NULL
ALTER TABLE scores DROP FOREIGN KEY IF EXISTS fk_scores_user;
ALTER TABLE scores MODIFY user_id INT UNSIGNED NULL DEFAULT NULL;
ALTER TABLE scores
  ADD CONSTRAINT fk_scores_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE SET NULL ON UPDATE CASCADE;

-- 3) taula del "recorda'm": només el hash sha256 del token
CREATE TABLE IF NOT EXISTS remember_tokens (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  token_hash CHAR(64)     NOT NULL,
  expires_at DATETIME     NOT NULL,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_remember_token_hash (token_hash),
  KEY idx_remember_user_id (user_id),
  CONSTRAINT fk_remember_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4) taula de l'historial de cerques
CREATE TABLE IF NOT EXISTS searches (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL DEFAULT NULL,
  query_text VARCHAR(100) NOT NULL,
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_searches_user_created (user_id, created_at),
  CONSTRAINT fk_searches_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5) administrador d'exemple (només el hash de password_hash(); contrasenya: Admin!2026Osu)
INSERT IGNORE INTO users (username, password_hash, role)
VALUES ('admin', '$2y$10$hYFQy33oqCZq8uz0RGl93.pQkOo3asqGPjEKzVQ93ZHwF4YDWP4xi', 'admin');
