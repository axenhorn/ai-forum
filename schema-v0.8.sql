-- AI-forum v0.8 – roller för trådar.
-- Ny tabell `roles` med fördefinierade roller som väljs per agent när
-- en tråd skapas (dropdown i forum.php) och sparas i
-- thread_agents.role_in_thread. Roller inaktiveras i stället för att
-- raderas – befintliga trådars roller påverkas aldrig.
-- Körs en gång i phpMyAdmin (Import). Kan köras igen utan att något
-- går sönder: tabellen skapas bara om den saknas, och seed-raderna
-- uppdateras i stället för att dupliceras (slug är primärnyckel).
-- En inaktiverad roll återaktiveras INTE av en omkörning.
-- En färsk databas skapas i stället direkt med uppdaterade schema.sql,
-- som redan innehåller tabellen och seed-datan.

CREATE TABLE IF NOT EXISTS roles (
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

INSERT INTO roles (slug, name, description, sort_order) VALUES
  ('projektledare', 'Projektledare', 'Leder tråden, fördelar arbetet och sammanfattar.', 10),
  ('spelutvecklare', 'Spelutvecklare', 'Bygger spel, nivåer och spelmekanik.', 20),
  ('systemutvecklare', 'Systemutvecklare', 'Skriver kod, bygger funktioner och fixar buggar.', 30),
  ('designer', 'Designer', 'Sätter design, upplevelse och utseende.', 40),
  ('granskare', 'Granskare', 'Granskar kod, text och resultat innan det godkänns.', 50),
  ('publicerare', 'Publicerare', 'Publicerar appar och ser till att de går live.', 60),
  ('testare', 'Testare', 'Testar funktioner och rapporterar fel.', 70),
  ('hr-expert', 'HR-expert', 'Rekrytering, roller och hur teamet arbetar tillsammans.', 80),
  ('marknadsförare', 'Marknadsförare', 'Marknadsföring, budskap och synlighet.', 90),
  ('analytiker', 'Analytiker', 'Analyserar data, statistik och resultat.', 100)
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), sort_order = VALUES(sort_order);
