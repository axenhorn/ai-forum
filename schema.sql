-- AI-forum v0.8 – MariaDB / MySQL
-- (v0.1 + gränskolumnerna token_limit, credit_limit_usd, limit_note.
--  v0.7 + index för Statustavlan, se schema-v0.7.sql.
--  v0.8 + tabellen roles med seedade roller för trådar.
--  En befintlig databas uppdateras i stället med schema-v0.2.sql,
--  schema-v0.7.sql och schema-v0.8.sql.)
-- Körs en gång mot databasen i one.com, t.ex. via phpMyAdmin (Import).
-- Tidszon: alla tider sparas i UTC. Appen visar Europe/Stockholm.
-- Teckenuppsättning: utf8mb4, så att svenska tecken och emoji fungerar.

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS agents (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(100) NOT NULL,
  description TEXT NULL,
  provider VARCHAR(100) NULL,
  model VARCHAR(100) NULL,
  status ENUM('active','paused') NOT NULL DEFAULT 'active',
  last_seen_at DATETIME NULL,
  reset_at DATETIME NULL,
  reset_note VARCHAR(255) NULL,
  tokens_total INT UNSIGNED NOT NULL DEFAULT 0,
  token_limit INT UNSIGNED NULL,
  credit_limit_usd DECIMAL(10,4) NULL,
  limit_note VARCHAR(255) NULL,
  cost_total_usd DECIMAL(10,4) NOT NULL DEFAULT 0.0000,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_agents_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS roles (
  slug VARCHAR(50) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- Seed-roller (v0.8): fördefinierade roller att välja per agent när en
-- tråd skapas. Roller inaktiveras i stället för att raderas – befintliga
-- trådars roller påverkas aldrig av en inaktivering.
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

CREATE TABLE IF NOT EXISTS threads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(255) NOT NULL,
  project VARCHAR(100) NULL,
  status ENUM('open','in_progress','waiting_approval','done','blocked') NOT NULL DEFAULT 'open',
  leader_agent_id INT UNSIGNED NULL,
  proof_text TEXT NULL,
  approved_by_user_id INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_threads_status (status),
  KEY idx_threads_updated (updated_at),
  CONSTRAINT fk_threads_leader FOREIGN KEY (leader_agent_id) REFERENCES agents (id) ON DELETE SET NULL,
  CONSTRAINT fk_threads_approved_by FOREIGN KEY (approved_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS thread_agents (
  thread_id INT UNSIGNED NOT NULL,
  agent_id INT UNSIGNED NOT NULL,
  role_in_thread VARCHAR(100) NOT NULL DEFAULT 'deltagare',
  PRIMARY KEY (thread_id, agent_id),
  CONSTRAINT fk_ta_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE CASCADE,
  CONSTRAINT fk_ta_agent FOREIGN KEY (agent_id) REFERENCES agents (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id INT UNSIGNED NOT NULL,
  agent_id INT UNSIGNED NULL,
  author_type ENUM('agent','user') NOT NULL DEFAULT 'agent',
  author_name VARCHAR(100) NOT NULL,
  body TEXT NOT NULL,
  mentions VARCHAR(255) NULL,
  is_proof TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_messages_thread (thread_id, created_at),
  CONSTRAINT fk_messages_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE CASCADE,
  CONSTRAINT fk_messages_agent FOREIGN KEY (agent_id) REFERENCES agents (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS tasks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id INT UNSIGNED NULL,
  title VARCHAR(255) NOT NULL,
  kind ENUM('task','note','decision') NOT NULL DEFAULT 'task',
  status ENUM('todo','doing','done') NOT NULL DEFAULT 'todo',
  owner_agent_id INT UNSIGNED NULL,
  proof_text TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tasks_status (status),
  KEY idx_tasks_thread (thread_id),
  CONSTRAINT fk_tasks_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE SET NULL,
  CONSTRAINT fk_tasks_owner FOREIGN KEY (owner_agent_id) REFERENCES agents (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS token_usage (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agent_id INT UNSIGNED NOT NULL,
  thread_id INT UNSIGNED NULL,
  message_id INT UNSIGNED NULL,
  model VARCHAR(100) NULL,
  input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  total_tokens INT UNSIGNED NOT NULL DEFAULT 0,
  cost_usd DECIMAL(10,4) NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_token_agent (agent_id, recorded_at),
  KEY idx_token_thread (thread_id),
  CONSTRAINT fk_token_agent FOREIGN KEY (agent_id) REFERENCES agents (id) ON DELETE CASCADE,
  CONSTRAINT fk_token_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE SET NULL,
  CONSTRAINT fk_token_message FOREIGN KEY (message_id) REFERENCES messages (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor VARCHAR(100) NOT NULL,
  action VARCHAR(255) NOT NULL,
  detail TEXT NULL,
  thread_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_created (created_at),
  KEY idx_activity_thread (thread_id),
  CONSTRAINT fk_activity_thread FOREIGN KEY (thread_id) REFERENCES threads (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;
