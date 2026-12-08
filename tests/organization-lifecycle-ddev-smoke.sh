#!/usr/bin/env bash
# RECR-ORGANIZATION-V1-LIFECYCLE (DDEV nextcloud-dev, NC 35): realer Provider-Lifecycle
# des oeffentlichen flz_organization-V1-Vertrags aus Consumersicht.
# Phasen: A flz_organization aktiv (VALID: areas/roles geliefert), B deaktiviert
# (fail-closed: areas/roles leer, App weiter bedienbar), C wieder aktiviert
# (Recovery: areas/roles wieder da). Synthetisch, reversibel; app:remove wird
# vermieden (loescht Bind-Mounts).
set -uo pipefail
export DDEV_NONINTERACTIVE=true
if [[ -d "${FLZREC_SHIM_BIN:-/home/filzmann/br-compat-gate/bin}" ]]; then export PATH="${FLZREC_SHIM_BIN:-/home/filzmann/br-compat-gate/bin}:$PATH"; fi
WS="${FLZREC_WORKSPACE:-/home/filzmann/projects/br-nextcloud-apps}"
DDEV_ROOT="$WS/nextcloud-dev"
BASE_URL="${FLZREC_BASE_URL:-https://nextcloud-dev.ddev.site}"
USER="${FLZREC_USER:-admin}"
PASS="${FLZREC_PASSWORD:-admin}"
EVID="${FLZREC_LIFECYCLE_EVID:-/tmp/flzrec-org-lifecycle-$(date +%Y%m%d-%H%M%S)}"
mkdir -p "$EVID"
LOG="$EVID/lifecycle.log"
: > "$LOG"
log() { echo "$*" | tee -a "$LOG"; }
fail() { log "FAIL: $*"; (cd "$DDEV_ROOT" && ddev exec php html/occ app:enable flz_organization >/dev/null 2>&1); exit 1; }

occ() { (cd "$DDEV_ROOT" && ddev exec php html/occ "$@"); }
bootstrap() {
    curl -sk -u "$USER:$PASS" "$BASE_URL/index.php/apps/flzrecruitment/api/bootstrap"
}
areas_count() { python3 -c "import json,sys; print(len(json.load(sys.stdin).get('areas',[])))"; }
roles_count() { python3 -c "import json,sys; print(len(json.load(sys.stdin).get('organizationRoles',[])))"; }

# NC cacht appconfig pro Prozess (cache_app_config/APCu): occ-CLI invalidiert nur
# seinen eigenen Cache, der Web-FPM-Cache laeuft bis TTL. Daher nach enable/disable
# pollern, bis der Web-Request den Zustand spiegelt (Timeout 120s).
poll_areas() { # $1 = erwartet (>0 oder ==0), $2 = Phase
    local i body a
    for i in $(seq 1 60); do
        body="$(bootstrap)" || fail "$2: bootstrap nicht erreichbar"
        a=$(echo "$body" | areas_count)
        if [ "$1" = "gt0" ] && [ "$a" -gt 0 ]; then log "$2: areas=$a (nach ${i}x2s)"; return 0; fi
        if [ "$1" = "eq0" ] && [ "$a" -eq 0 ]; then log "$2: areas=$a (nach ${i}x2s)"; return 0; fi
        sleep 2
    done
    fail "$2: areas=$a nach 120s Poll nicht im erwarteten Zustand ($1)"
}

log "== Phase A: flz_organization aktiv"
occ app:enable flz_organization >/dev/null 2>&1
poll_areas gt0 "Phase A"
body="$(bootstrap)"; r=$(echo "$body" | roles_count)
log "organizationRoles=$r"
[ "$r" -gt 0 ] || fail "Phase A: org aktiv muss roles liefern (roles=$r)"

log "== Phase B: flz_organization deaktiviert (fail-closed erwartet)"
occ app:disable flz_organization >/dev/null 2>&1 || fail "app:disable fehlgeschlagen"
poll_areas eq0 "Phase B"
body="$(bootstrap)"; r=$(echo "$body" | roles_count)
page=$(curl -sk -o /dev/null -w '%{http_code}' -u "$USER:$PASS" "$BASE_URL/index.php/apps/flzrecruitment/")
log "organizationRoles=$r page=$page"
[ "$r" -eq 0 ] || fail "Phase B: deaktivierter Provider darf keine roles liefern (roles=$r)"
[ "$page" = "200" ] || fail "Phase B: App-Seite muss ohne Provider bedienbar bleiben (HTTP $page)"

log "== Phase C: flz_organization wieder aktiviert (Recovery)"
occ app:enable flz_organization >/dev/null 2>&1 || fail "app:enable fehlgeschlagen"
poll_areas gt0 "Phase C"
body="$(bootstrap)"; r=$(echo "$body" | roles_count)
log "organizationRoles=$r"
[ "$r" -gt 0 ] || fail "Phase C: Recovery muss roles wieder liefern (roles=$r)"

log "OK: RECR-ORGANIZATION-V1-LIFECYCLE (DDEV NC 35) bestanden — VALID -> DISABLED(fail-closed) -> VALID(recovery)"
log "Evidence: $EVID"
