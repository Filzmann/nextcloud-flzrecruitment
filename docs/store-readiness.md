# Store Readiness – flzrecruitment (Bewerbermanagement)

Stand: 2026-12-07, Version 0.11.0-rc.20, Branch `fix/browser-smoke-navigate-to`.

## Erledigt

- [x] Store-Kandidat gebaut aus aktuellem HEAD `5e533e9`:
  `dist/flzrecruitment-store-nc35-rc20261205-01.tar.gz`, Gate grün, SHA-256 `9759610dd59cba4008b962c46356d33af712dacc63c6a2c0defdef5e88dc41c0`, Evidence `dist/flzrecruitment-store-nc35-rc20261205-01.evidence.json`
- [x] Store-Kandidat neu gebaut aus aktuellem HEAD `64fe543` (07.12.2026, Arbeitsbaum clean):
  `scripts/build-app-store-candidate.sh --app flzrecruitment --label nc35-rc20261207-01` Gate exit 0 →
  `dist/flzrecruitment-store-nc35-rc20261207-01.tar.gz`, SHA-256 `7b88d6bcceec5939ea5081bebe864cb1f73762d0c3fda8317c8697fdbc602fb8`, Evidence `dist/flzrecruitment-store-nc35-rc20261207-01.evidence.json` — signierfertig.
- [x] Zertifikats-Key/CSR lokal generiert 2026-12-06: `~/.nextcloud/certificates/flzrecruitment.{key,csr}` (CN=flzrecruitment, RSA 2048, Pubkey-Match verifiziert)
- [x] Zertifikats-PR: nextcloud/app-certificate-requests#1552 (Branch `cert-flzrecruitment`, DCO sign-off). **Stand 07.12.2026:** CHANGES_REQUESTED von @mgallien (AI-Offenlegung im PR-Template) adressiert — Template-Abschnitt unverändert inkl. DCO-Box und AI-Section übernommen, DCO-Check grün (Sign-off an Commit-Autor angepasst), Antwort-Comment gepostet; wartet auf Re-Review/Merge durch das Nextcloud-Team

## Offen (externe/manuelle Schritte)

1. **Zertifikat abholen**, sobald PR #1552 gemerged ist:
   `gh api repos/nextcloud/app-certificate-requests/contents/flzrecruitment/flzrecruitment.crt -H 'Accept: application/vnd.github.raw' -o ~/.nextcloud/certificates/flzrecruitment.crt`
2. **App registrieren** (manuell durch Simon): https://apps.nextcloud.com/developer/apps/new — App-ID `flzrecruitment`, Zertifikat + ID-Signatur:
   `echo -n "flzrecruitment" | openssl dgst -sha512 -sign ~/.nextcloud/certificates/flzrecruitment.key | openssl base64 -A`
3. **Signieren + Releasen** (nach Schritt 1): Kandidat entpacken, `occ integrity:sign-app` mit key/crt (im nextcloud-dev-Container), `integrity:check-app`, repack als `dist/flzrecruitment-store-<label>-signed.tar.gz`, Release-Signatur sha512, GitHub-Release, Store-Upload (`POST /api/v1/apps/releases`).
4. Release-Version in `info.xml`/`CHANGELOG.md` setzen; ab erstem Store-Release gilt ADR 0005 (Production).

## Stand 2026-12-08 (Signierung nc35-rc20261208-01)

- Zertifikats-PR nextcloud/app-certificate-requests#1552 **gemerged** 2026-12-08T13:29:56Z. `flzrecruitment.crt` aus upstream master geholt und gegen die lokale Kopie verifiziert (identisch, SHA-256 `b487d31e6190606f212ef53531c216176c8f830a0b4a01c6e0abbece28c9d715`; CN=flzrecruitment, Issuer NC Code Signing Intermediate, gültig bis 2037-03-15; key↔cert-Pubkey-Match bestanden).
- Store-Kandidat frisch gebaut aus HEAD `83034f6` (Arbeitsbaum clean): `dist/flzrecruitment-store-nc35-rc20261208-01.tar.gz`, SHA-256 `6717907df3cbe8923e4561b2613bdee1adaab6974d2f3ae9f0b58053a8526e10`, Evidence `dist/flzrecruitment-store-nc35-rc20261208-01.evidence.json`.
- Signierung in DDEV (NC 35.0.3.2) mit `occ integrity:sign-app` (key+crt): signiertes Archiv `dist/flzrecruitment-store-nc35-rc20261208-01-signed.tar.gz`, SHA-256 `b8bb496f2b93f4c41d471ca9f0420839af007738731c8223117155fa7f8fae14`, 424 Dateien, Evidence `dist/flzrecruitment-store-nc35-rc20261208-01-signed.tar.gz.evidence.json`, signiert 2026-12-08T13:51:47Z (reproduzierbar, SOURCE_DATE_EPOCH=1796663412 = Commit-Epoche).
- Verifikation: alle 377 Hashes aus `appinfo/signature.json` sha512-match (mismatches=0); Negativtest (Tamper an `appinfo/info.xml`) erkannt (mismatches=1), nach Restore wieder 0. Log: `/home/filzmann/br-compat-gate/work/sign-20261208.log`.
- Verbleibend (manuell, Simon): App-Registrierung auf apps.nextcloud.com (crt + ID-Signatur aus key), Release-Version setzen, Store-Upload (`POST /api/v1/apps/releases`), Store-Seite + GitHub-Release prüfen. Ab erstem Store-Release: ADR 0005 (Production).

## Stand 2026-12-08 (Registrierung + Store-Release 0.11.0-rc.20 — LIVE)

- Registrierung `POST /api/v1/apps` (`id` + `certificate` PEM + `signature` = ID-Signatur aus `flzrecruitment.key`): **HTTP 201** am 2026-12-08.
- Release-POST `POST /api/v1/apps/releases`: **HTTP 201** am 2026-12-08.
- Download: `https://github.com/Filzmann/nextcloud-flzrecruitment/releases/download/v0.11.0-rc.20/flzrecruitment-store-nc35-rc20261208-01-signed.tar.gz`, SHA-256 `b8bb496f2b93f4c41d471ca9f0420839af007738731c8223117155fa7f8fae14`.
- Store-Seite `https://apps.nextcloud.com/apps/flzrecruitment` listet **0.11.0-rc.20** (geprüft 2026-12-08).
- Ab diesem Release: ADR 0005 Production.
