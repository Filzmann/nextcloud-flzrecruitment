import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { fileURLToPath } from 'node:url'

const filename = fileURLToPath(new URL('../js/admin.js', import.meta.url))
const source = readFileSync(filename, 'utf8')

const element = (value = '') => ({
    value, checked: false, disabled: false, textContent: '', dataset: {}, listeners: {}, focused: false,
    addEventListener(type, callback) { this.listeners[type] = callback },
    focus() { this.focused = true },
})
const ids = [
    'recr-admin-inbound-form', 'recr-admin-inbound-submit', 'recr-admin-inbound-status', 'recr-admin-inbound-test',
    'recr-admin-inbound-technical-key', 'recr-admin-inbound-label', 'recr-admin-inbound-address', 'recr-admin-inbound-provider',
    'recr-admin-inbound-host', 'recr-admin-inbound-port', 'recr-admin-inbound-security', 'recr-admin-inbound-username',
    'recr-admin-inbound-password', 'recr-admin-inbound-enabled',
    'recr-admin-inbound-defaults-form', 'recr-admin-inbound-defaults-submit', 'recr-admin-inbound-defaults-status',
    'recr-admin-inbound-kopano-host', 'recr-admin-inbound-list-status',
]
const elements = Object.fromEntries(ids.map((id) => [id, element()]))
elements['recr-admin-inbound-form'].dataset.revision = '5'
elements['recr-admin-inbound-technical-key'].value = 'bewerbung'
elements['recr-admin-inbound-label'].value = 'Website-Bewerbungen'
elements['recr-admin-inbound-address'].value = 'bewerbung@example.org'
elements['recr-admin-inbound-provider'].value = 'kopano'
elements['recr-admin-inbound-host'].value = 'mail.adberlin.org'
elements['recr-admin-inbound-port'].value = '993'
elements['recr-admin-inbound-security'].value = 'ssl'
elements['recr-admin-inbound-username'].value = 'bewerbung@example.org'
elements['recr-admin-inbound-password'].value = 'geheim'
elements['recr-admin-inbound-enabled'].checked = true
elements['recr-admin-inbound-kopano-host'].value = 'mail.adberlin.org'

const buttons = [
    Object.assign(element(), { dataset: { inboundAction: 'fetch', inboundKey: 'bewerbung' } }),
    Object.assign(element(), { dataset: { inboundAction: 'delete', inboundKey: 'bewerbung' } }),
    Object.assign(element(), {
        dataset: {
            inboundAction: 'fill-test', inboundKey: 'bewerbung', provider: 'imap', host: 'imap.example.org',
            port: '143', security: 'starttls', username: 'u@example.org', address: 'zwei@example.org', label: 'Zweites Postfach',
        },
    }),
]

const calls = []
const api = {
    createInboundMailbox: async (data) => { calls.push(['create', data]); return { ...data, revision: 6 } },
    testInboundMailbox: async (data) => { calls.push(['test', data]); return { ok: true } },
    fetchInboundMailbox: async (key) => { calls.push(['fetch', key]); return { imported: 1 } },
    deleteInboundMailbox: async (key, revision) => { calls.push(['delete', key, revision]); return { deleted: key } },
    saveInboundMailboxDefaults: async (data) => { calls.push(['defaults', data]); return data },
}
const reloads = []
runInNewContext(source, {
    window: {
        RecruitmentApi: api,
        location: { reload: () => reloads.push('reload') },
    },
    document: {
        getElementById: (id) => elements[id] || null,
        querySelectorAll: (selector) => (selector === '[data-inbound-action]' ? buttons : []),
    },
}, { filename })

await elements['recr-admin-inbound-form'].listeners.submit({ preventDefault() {} })
const afterCreate = elements['recr-admin-inbound-status'].textContent
await elements['recr-admin-inbound-test'].listeners.click()
await elements['recr-admin-inbound-defaults-form'].listeners.submit({ preventDefault() {} })
await buttons[0].listeners.click()
await buttons[1].listeners.click()
await buttons[2].listeners.click()

const expected = [
    ['create', {
        technicalKey: 'bewerbung', label: 'Website-Bewerbungen', address: 'bewerbung@example.org', provider: 'kopano',
        host: 'mail.adberlin.org', port: 993, security: 'ssl', username: 'bewerbung@example.org', password: 'geheim',
        enabled: true, revision: 5,
    }],
    ['test', {
        technicalKey: 'bewerbung', label: 'Website-Bewerbungen', address: 'bewerbung@example.org', provider: 'kopano',
        host: 'mail.adberlin.org', port: 993, security: 'ssl', username: 'bewerbung@example.org', password: 'geheim', enabled: true,
    }],
    ['defaults', { kopanoDefaultHost: 'mail.adberlin.org' }],
    ['fetch', 'bewerbung'],
    ['delete', 'bewerbung', 5],
]
for (let i = 0; i < expected.length; i++) {
    if (JSON.stringify(calls[i]) !== JSON.stringify(expected[i])) {
        throw new Error(`Aufruf ${i} stimmt nicht: ${JSON.stringify(calls[i])} != ${JSON.stringify(expected[i])}`)
    }
}
if (reloads.length !== 5) throw new Error(`Reload wurde nicht nach jeder Aktion ausgelöst: ${reloads.length}`)
if (elements['recr-admin-inbound-provider'].value !== 'imap'
    || elements['recr-admin-inbound-host'].value !== 'imap.example.org'
    || elements['recr-admin-inbound-technical-key'].value !== 'bewerbung') {
    throw new Error('fill-test befüllt das Formular nicht aus den Zeilenattributen.')
}
if (!elements['recr-admin-inbound-password'].focused) throw new Error('fill-test fokussiert nicht das Passwortfeld.')
if (!afterCreate.includes('gespeichert')) throw new Error('Erfolgsmeldung des Postfachformulars fehlt.')
if (!elements['recr-admin-inbound-list-status'].textContent.includes('gelöscht')) throw new Error('Erfolgsmeldung der Listenaktion fehlt.')

console.log('Filzmann Recruitment admin inbound mailbox tests passed')
