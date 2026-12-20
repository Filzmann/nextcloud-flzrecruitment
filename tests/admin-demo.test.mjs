import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { fileURLToPath } from 'node:url'

const filename = fileURLToPath(new URL('../js/admin.js', import.meta.url))
const source = readFileSync(filename, 'utf8')
const element = (value = '') => ({
    value, checked: false, disabled: false, textContent: '', hidden: false, className: '', dataset: {}, listeners: {},
    classList: { add() {}, remove() {} },
    addEventListener(type, callback) { this.listeners[type] = callback },
})
const ids = [
    'recr-admin-demo-confirm', 'recr-admin-demo-install', 'recr-admin-demo-cleanup-confirm',
    'recr-admin-demo-cleanup', 'recr-admin-demo-status', 'recr-admin-demo-notice',
]
const elements = Object.fromEntries(ids.map((id) => [id, element()]))
elements['recr-admin-demo-install'].disabled = true
elements['recr-admin-demo-cleanup'].disabled = true

const calls = []
const api = {
    demoPackInstall: async () => { calls.push(['install']); return { result: { jobs: 2, applications: 4, accounts: { createdUsers: 1 } } } },
    demoPackCleanup: async () => { calls.push(['cleanup']); return { result: { jobs: 2, deletedUsers: 1, deletedGroups: 1 } } },
}
runInNewContext(source, {
    window: { RecruitmentApi: api },
    document: { getElementById: (id) => elements[id] || null },
}, { filename })

// Ohne ausdrueckliche Bestaetigung bleiben die Buttons gesperrt.
if (!elements['recr-admin-demo-install'].disabled) throw new Error('Install-Button darf ohne Bestaetigung nicht aktiv sein')
if (!elements['recr-admin-demo-cleanup'].disabled) throw new Error('Cleanup-Button darf ohne Bestaetigung nicht aktiv sein')

// Bestaetigung aktiviert den Button; Klick ruft den Admin-Endpunkt mit confirmed:true auf.
elements['recr-admin-demo-confirm'].checked = true
await elements['recr-admin-demo-confirm'].listeners.change()
if (elements['recr-admin-demo-install'].disabled) throw new Error('Bestaetigte Installation muss den Button aktivieren')
await elements['recr-admin-demo-install'].listeners.click()
if (JSON.stringify(calls) !== JSON.stringify([['install']])) throw new Error(`Install-Aufruf fehlt: ${JSON.stringify(calls)}`)
if (!elements['recr-admin-demo-status'].textContent.includes('aktiv')) throw new Error('Statusanzeige muss nach Installation "aktiv" melden')
if (elements['recr-admin-demo-notice'].hidden) throw new Error('Hinweis muss sichtbar sein (aria-live)')
if (!elements['recr-admin-demo-notice'].textContent.includes('2')) throw new Error('Erfolgsmeldung muss die Demo-Umfangsdaten nennen')

elements['recr-admin-demo-cleanup-confirm'].checked = true
await elements['recr-admin-demo-cleanup-confirm'].listeners.change()
await elements['recr-admin-demo-cleanup'].listeners.click()
if (JSON.stringify(calls) !== JSON.stringify([['install'], ['cleanup']])) throw new Error(`Cleanup-Aufruf fehlt: ${JSON.stringify(calls)}`)
if (!elements['recr-admin-demo-status'].textContent.includes('nicht aktiv')) throw new Error('Statusanzeige muss nach Cleanup "nicht aktiv" melden')

// Erneuter Klick ohne erneute Bestaetigung darf nichts ausloesen.
await elements['recr-admin-demo-install'].listeners.click()
if (calls.length !== 2) throw new Error('Ohne Bestaetigung darf kein weiterer Aufruf erfolgen')

console.log('Filzmann Recruitment admin demo tests passed')
