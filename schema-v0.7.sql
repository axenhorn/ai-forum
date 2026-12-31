-- AI-forum v0.7 – index för Statustavlan (valfritt steg).
-- Koden fungerar utan dem, men frågorna i get_status_board_data()
-- (öppna trådar sorterade på updated_at, senaste meddelande per tråd
-- via MAX(id)) blir snabbare med dem. Körs en gång i phpMyAdmin
-- (Import). Inga kolumner eller data ändras. Befintliga index:
-- messages har redan (thread_id, created_at), threads har (status)
-- och (updated_at) var för sig – de nya är sammansatta varianter.
-- Skulle importen klaga på IF NOT EXISTS, ta bort de orden och kör
-- igen – indexen är valfria.

ALTER TABLE messages ADD INDEX IF NOT EXISTS idx_messages_thread_id (thread_id, id);
ALTER TABLE threads ADD INDEX IF NOT EXISTS idx_threads_status_updated (status, updated_at);
