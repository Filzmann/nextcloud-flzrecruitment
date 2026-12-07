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
