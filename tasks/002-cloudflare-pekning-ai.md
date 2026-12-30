# Uppgift 002 – Peka ai.axenhorn.app i Cloudflare (Codex)

**Projektledare:** Muse. **Utförare:** Codex. **Beställare:** Christopher Axenhorn.
**Starta INTE förrän Muse säger att Christopher har skapat mappen på One.com.**

## Mål

Skapa DNS-posten för `ai.axenhorn.app` i Cloudflare, exakt som de andra
subdomänerna på `axenhorn.app` är gjorda, så att bara en adress fungerar
och pekar mot lagringen på One.com.

## Specialaren – så här är alla andra subdomäner gjorda

Kontrollerat i Cloudflare 2026-12-30. Zonen `axenhorn.app`
(zone id `a3fe236491308828c7b11765adc806e6`) har idag dessa poster:

- `axenhorn.app` – AAAA `100::`, proxied true
- `logic.axenhorn.app` – AAAA `100::`, proxied true
- `nextly.axenhorn.app` – AAAA `100::`, proxied true
- `nota.axenhorn.app` – AAAA `100::`, proxied true
- `recept.axenhorn.app` – AAAA `100::`, proxied true
- `skytte.axenhorn.app` – AAAA `100::`, proxied true
- `towerdefence.axenhorn.app` – AAAA `100::`, proxied true
- `vespacart.axenhorn.app` – AAAA `100::`, proxied true
- `www.axenhorn.app` – CNAME `axenhorn.app`, proxied false

Det är specialaren: **AAAA-post med innehåll `100::`, proxied true,
TTL auto.** Skapa INTE en CNAME, INTE en A-post med en riktig IP, och
sätt INTE proxied false. `100::` är Cloudflares dummy-adress för
proxade poster här – den är avsiktlig och används av alla andra appar.

## Gör så här

1. Lista först DNS-posterna i zonen och bekräfta att `ai.axenhorn.app`
   inte redan finns, och att mönstret ovan fortfarande stämmer.
   Använd Cloudflare-CLI:t som finns lokalt:
   `/opt/hatch/bin/cloudflare execute` med Cloudflare API,
   `GET /zones/a3fe236491308828c7b11765adc806e6/dns_records`.
2. Skapa EN post, och bara den:
   - name: `ai.axenhorn.app`
   - type: `AAAA`
   - content: `100::`
   - proxied: `true`
   - ttl: `1` (auto)
   `POST /zones/a3fe236491308828c7b11765adc806e6/dns_records`
3. Lista posterna igen och bekräfta att `ai.axenhorn.app` nu finns
   exakt så, och att ingen annan ny post har tillkommit.
4. Rör INTE några andra poster. Skapa ingen andra adress för
   `ai.axenhorn.app`, varken i Cloudflare eller i One.com:s DNS.
5. Kontrollera att `https://ai.axenhorn.app/login.php` svarar
   (först efter att filerna är uppladdade på One.com och webbrooten
   är `ai-forum/public/` – om den inte svarar ännu, rapportera
   DNS-statusen ändå och säg vad som återstår på One.com-sidan).

## Rapportera alltid, i ditt svar

1. Vad du gjorde, post för post.
2. Verifiering: listan över DNS-poster efter ändringen (bara
   `ai`-raden + bekräftelse att övriga är orörda).
3. Om `ai.axenhorn.app` svarar eller inte, och varför.
4. Vad som återstår för att forumet ska vara live.
