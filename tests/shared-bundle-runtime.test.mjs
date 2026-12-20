import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { fileURLToPath } from 'node:url'

const rootPath = fileURLToPath(new URL('..', import.meta.url))
const context = {
    window: {},
    document: {
        documentElement: { dataset: {}, lang: 'de-DE' },
        getElementById(id) {
            if (id === 'smoke-notice') return this._notice ?? null;
            return this.head.children.find((child) => child.id === id) ?? null;
        },
        createElement: () => ({ id: '', textContent: '', children: [], append(child) { this.children.push(child) } }),
        querySelectorAll: () => [],
        addEventListener: () => {},
        head: { children: [], appendChild(child) { this.children.push(child) } },
    },
    OC: { generateUrl: (path) => `/index.php${path}`, requestToken: 'smoke-token' },
    encodeURIComponent, JSON, String, Intl, Date, Number, Promise, Error,
}

for (const file of ['api-client.js', 'app-shell.js', 'l10n.js', 'model.js', 'overlay.js', 'pdfjs-loader.js', 'repository.js', 'tabs.js', 'ui.js']) {
    const path = `${rootPath}/js/shared/${file}`
    runInNewContext(readFileSync(path, 'utf8'), context, { filename: path })
}

const shared = context.window.OCA?.FlzRecruitment?.Shared
const lock = JSON.parse(readFileSync(`${rootPath}/js/shared/flz-shared.lock.json`, 'utf8'))
// Kanonische Quelle fuer Name, Version und Digest des Browser-Pakets ist der gebündelte Vendor-Lock.
const vendorLock = JSON.parse(readFileSync(`${rootPath}/vendor/flz-shared/flz-shared.lock.json`, 'utf8'))
assert.strictEqual(lock.packages.browser.name, '@filzmann/shared-browser')
assert.strictEqual(lock.packages.browser.name, vendorLock.packages.browser.name, 'Browser-Paketname muss mit dem Vendor-Lock uebereinstimmen.')
assert.strictEqual(lock.packages.browser.version, vendorLock.packages.browser.version, 'Browser-Paketversion muss mit dem Vendor-Lock uebereinstimmen.')
assert.strictEqual(lock.packages.browser.sha256, vendorLock.packages.browser.sha256, 'Browser-Quelldigest muss mit dem Vendor-Lock uebereinstimmen.')
assert.ok(shared?.api?.ApiClient, 'ApiClient fehlt im Bundle.')
assert.ok(shared?.models?.Model, 'Model fehlt im Bundle.')
assert.ok(shared?.repositories?.Repository, 'Repository fehlt im Bundle.')
assert.ok(shared?.ui?.Notice, 'Notice fehlt im Bundle.')
assert.ok(shared?.ui?.Tabs, 'Tabs (ARIA-Tablist) fehlt im Bundle.')
assert.ok(shared?.appShell?.css?.includes('.flz-app-shell') && shared.appShell.css.includes('.flz-tabs'), 'appShell-Basis-CSS fehlt im Browser-Bundle.')
shared.appShell.inject()
shared.appShell.inject()
assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-app-shell-styles').length, 1, 'App-Shell-Styles werden genau einmal injiziert.')

// shared.ui.Tabs inklusive refresh() nach Neu-Render (dynamische Tablists in main.js).
const tabPanels = { 'demo-panel-a': { hidden: true }, 'demo-panel-b': { hidden: false } }
const makeTab = (id, panelId, selected) => ({
    id,
    dataset: {},
    attributes: { 'aria-controls': panelId, 'aria-selected': selected ? 'true' : 'false', tabindex: selected ? '0' : '-1' },
    listeners: {},
    addEventListener(name, callback) { this.listeners[name] = callback },
    getAttribute(name) { return this.attributes[name] ?? null },
    setAttribute(name, value) { this.attributes[name] = String(value) },
    focus() { this.focused = true },
})
let currentTabs = [makeTab('demo-tab-a', 'demo-panel-a', false), makeTab('demo-tab-b', 'demo-panel-b', true)]
const tabsRoot = {
    querySelectorAll: (selector) => (selector === '[role="tablist"] [role="tab"]' ? currentTabs : []),
    getElementById: (id) => tabPanels[id] ?? null,
}
const tabChanges = []
const tabsInstance = new shared.ui.Tabs({ root: tabsRoot, onChange: (tab) => tabChanges.push(tab.id) })
assert.equal(currentTabs[0].dataset.flzSharedTabsBound, '1', 'refresh() bindet die Tabs.')
assert.equal(tabChanges.length, 0, 'refresh() darf bei vorhandener Initialwahl (aria-selected="true") nicht selbst aktivieren.')
currentTabs[0].listeners.click()
assert.equal(currentTabs[0].getAttribute('aria-selected'), 'true')
assert.equal(currentTabs[0].getAttribute('tabindex'), '0')
assert.equal(tabPanels['demo-panel-a'].hidden, false)
assert.equal(tabPanels['demo-panel-b'].hidden, true)
assert.deepEqual(tabChanges, ['demo-tab-a'])
currentTabs[0].listeners.keydown({ key: 'ArrowRight', preventDefault() {} })
assert.equal(currentTabs[1].focused, true, 'ArrowRight fokussiert den nächsten Tab.')
assert.deepEqual(tabChanges, ['demo-tab-a', 'demo-tab-b'])
currentTabs[1].listeners.keydown({ key: 'Home', preventDefault() {} })
assert.equal(tabChanges.at(-1), 'demo-tab-a', 'Home aktiviert den ersten Tab.')
currentTabs[0].listeners.keydown({ key: 'End', preventDefault() {} })
assert.equal(tabChanges.at(-1), 'demo-tab-b', 'End aktiviert den letzten Tab.')
currentTabs[1].listeners.keydown({ key: 'ArrowLeft', preventDefault() {} })
assert.equal(tabChanges.at(-1), 'demo-tab-a', 'ArrowLeft aktiviert den vorherigen Tab.')
// Neu-Render der Tablist: refresh() bindet die neuen Tabs, ohne die Initialwahl zu ueberschreiben.
currentTabs = [makeTab('demo-tab-x', 'demo-panel-a', false), makeTab('demo-tab-y', 'demo-panel-b', true)]
tabsInstance.refresh()
assert.equal(currentTabs[0].dataset.flzSharedTabsBound, '1')
assert.equal(currentTabs[1].dataset.flzSharedTabsBound, '1')
assert.equal(currentTabs[1].getAttribute('aria-selected'), 'true', 'refresh() nach Neu-Render respektiert die gesetzte Initialwahl.')
assert.equal(tabChanges.length, 5, 'refresh() nach Neu-Render darf nicht erneut onChange ausloesen.')
currentTabs[0].listeners.click()
assert.equal(tabChanges.at(-1), 'demo-tab-x', 'Neu gebundene Tabs reagieren auf Klick.')

assert.ok(shared?.ui?.Overlay && shared?.ui?.AdminAccessOverlay, 'Overlay-Primitives fehlen im Bundle.')
assert.ok(shared?.l10n?.t, 'l10n-Primitive fehlt im Bundle.')
assert.ok(shared?.pdfjs?.load && shared?.pdfjs?.assetUrl, 'Der pdfjs-Loader fehlt im Bundle.')
assert.ok(!('LocalBase' in context.window), 'Das Bundle erzeugt weiterhin window.LocalBase.')

assert.throws(() => shared.pdfjs.assetUrl('cmaps/'), /Die lokale PDF\.js-Adresse konnte nicht erzeugt werden\./, 'Ohne OC.linkTo muss assetUrl fehlschlagen.')
context.window.OC = { linkTo: (app, path) => `/apps/${app}/${path}` }
assert.strictEqual(shared.pdfjs.assetUrl('pdf.worker.min.mjs'), '/apps/flzrecruitment/js/vendor/pdfjs/pdf.worker.min.mjs')

const requests = []
context.window.fetch = async (url, options = {}) => {
    requests.push([url, options])
    return { ok: true, status: 200, text: async () => JSON.stringify({ ok: true }) }
}
const client = new shared.api.ApiClient({ appId: 'flzrecruitment' })
await client.request('/api/state')
assert.strictEqual(requests[0][0], '/index.php/apps/flzrecruitment/api/state')
assert.strictEqual(requests[0][1].headers.requesttoken, 'smoke-token')

class Entry extends shared.models.Model {
    constructor(data) { super(); this.data = data }
    toArray() { return { ...this.data } }
}
assert.strictEqual(JSON.stringify(Entry.get({ id: 1 }).to_array()), JSON.stringify({ id: 1 }))
assert.strictEqual(Entry.get_all([{ id: 1 }, null, { id: 2 }]).length, 2)
assert.strictEqual(Entry.get(null), null)
assert.throws(() => Entry.get({}).save(), /gespeichert/)

const repoCalls = []
const repo = new shared.repositories.Repository({
    request: async (path, options = {}) => { repoCalls.push([path, options]); return { ok: true } },
})
await repo.request('/api/x')
await repo.post('/api/y', { a: 1 })
assert.strictEqual(repo.encode('a b'), 'a%20b')
assert.strictEqual(JSON.stringify(repoCalls), JSON.stringify([
    ['/api/x', {}],
    ['/api/y', { method: 'POST', body: JSON.stringify({ a: 1 }) }],
]))

const noticeElement = { className: '', hidden: true, textContent: '' }
context.document._notice = noticeElement
const notice = new shared.ui.Notice('smoke-notice', { baseClass: 'smoke-notice', typeClassPrefix: 'smoke-notice--' })
notice.success('Bereit')
assert.strictEqual(noticeElement.textContent, 'Bereit')
assert.strictEqual(noticeElement.hidden, false)
assert.strictEqual(noticeElement.className, 'smoke-notice smoke-notice--success')
notice.clear()
assert.strictEqual(noticeElement.hidden, true)

shared.ui.injectOverlayStyles()
shared.ui.injectOverlayStyles()
assert.strictEqual(context.document.head.children.filter((child) => child.id === 'flz-shared-overlay-styles').length, 1, 'Overlay-Styles werden genau einmal injiziert.')

console.log('Filzmann Recruitment shared bundle runtime test passed')
