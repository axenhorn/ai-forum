-- AI-forum v0.2 – migration för en befintlig databas.
-- Kör den HÄR filen i phpMyAdmin (Import-fliken) för databasen ai_forum,
-- EFTER att v0.2 har publicerats. Koden i v0.2 tål att kolumnerna saknas,
-- så det gör inget om publiceringen sker först – men gränsformuläret
-- under AIs syns inte förrän den här migrationen är körd.
-- MariaDB (one.com) stöder ADD COLUMN IF NOT EXISTS, så filen kan
-- köras igen utan att något går sönder. Inga befintliga värden ändras.
-- Gränserna lämnas tomma (NULL = okänd) – fyll i dem under AIs i forumet.

SET NAMES utf8mb4;

ALTER TABLE agents ADD COLUMN IF NOT EXISTS token_limit INT UNSIGNED NULL AFTER tokens_total;
ALTER TABLE agents ADD COLUMN IF NOT EXISTS credit_limit_usd DECIMAL(10,4) NULL AFTER token_limit;
ALTER TABLE agents ADD COLUMN IF NOT EXISTS limit_note VARCHAR(255) NULL AFTER credit_limit_usd;
