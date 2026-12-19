import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import vm from 'node:vm'

// Tab-Verhalten der dynamisch gerenderten Tablists in js/main.js gegen
// shared.ui.Tabs (flz_shared-Browser-Bundle 0.5.0, js/shared/tabs.js) inkl.
// refresh() nach jedem Neu-Render. Layout: Haupt-Tablist (#flzrecruitment-tabs)
// und Einstellungs-Tablist (.flzrecruitment-settings-nav) werden jeweils von
// einer eigenen shared.ui.Tabs-Instanz in main.js getrieben.

const rootPath = fileURLToPath(new URL('..', import.meta.url))
const read = (path) => readFileSync(`${rootPath}/${path}`, 'utf8')
const navSource = read('js/modules/settings-navigation.js')
const tabsSource = read('js/shared/tabs.js')
const source = read('js/main.js')

let keyboardModality = false

class FakeElement {
    constructor(tag = 'div') {
        this.tagName = tag.toUpperCase()
        this.attributes = new Map()
        this.children = []
        this.dataset = {}
        this.listeners = {}
        this.hidden = false
        this.textContent = ''
        this.className = ''
        this.id = ''
        this.name = ''
        this.value = ''
        this.type = ''
        this.required = false
        this.selected = false
        this.checked = false
        this.disabled = false
        this.focused = false
        this.classList = { add: (...classes) => { this.className = [this.className, ...classes].filter(Boolean).join(' ') } }
    }

    get tabIndex() { return Number(this.attributes.get('tabindex') ?? 0) }
    set tabIndex(value) { this.attributes.set('tabindex', String(value)) }
    append(...children) { this.children.push(...children) }
    replaceChildren(...children) { this.children = children }
    setAttribute(name, value) { this.attributes.set(name, String(value)) }
    getAttribute(name) { return this.attributes.has(name) ? this.attributes.get(name) : null }
    hasAttribute(name) { return this.attributes.has(name) }
    removeAttribute(name) { this.attributes.delete(name) }
    addEventListener(name, listener) { (this.listeners[name] ??= []).push(listener) }
    dispatch(name, event = {}) { for (const listener of this.listeners[name] ?? []) listener(event) }
    matches(selector) { return selector === ':focus-visible' ? keyboardModality : false }
    focus() { this.focused = true; document.activeElement = this }
}

function descendants(node) {
    return [node, ...node.children.flatMap((child) => child instanceof FakeElement ? descendants(child) : [])]
}

const content = new FakeElement('section')
content.id = 'flzrecruitment-content'
const tabsNav = new FakeElement('nav')
tabsNav.id = 'flzrecruitment-tabs'
const status = new FakeElement('p')
status.id = 'flzrecruitment-status'
const errorBox = new FakeElement('div')
errorBox.id = 'flzrecruitment-error'
const roots = [content, tabsNav, status, errorBox]

function allElements() {
    return roots.flatMap((root) => descendants(root))
}

function matchesSimple(element, simple) {
    if (simple.startsWith('#')) return element.id === simple.slice(1)
    if (simple.startsWith('.')) return (element.className || '').split(/\s+/).includes(simple.slice(1))
    const attribute = /^\[([^=]+)="([^"]*)"\]$/.exec(simple)
    if (attribute) return element.getAttribute(attribute[1]) === attribute[2]
    return false
}

const document = {
    activeElement: null,
    createElement: (tag) => new FakeElement(tag),
    getElementById: (id) => allElements().find((element) => element.id === id) ?? null,
    querySelectorAll: (selector) => {
        const parts = selector.trim().split(/\s+/)
        if (parts.length !== 2) return []
        const ancestors = allElements().filter((element) => matchesSimple(element, parts[0]))
        return ancestors.flatMap((ancestor) => descendants(ancestor).filter((element) => matchesSimple(element, parts[1])))
    },
    addEventListener() {},
}

class FakeFormData {
    constructor(form) {
        this.values = new Map()
        for (const control of descendants(form)) {
            if (!control.name) continue
            this.values.set(control.name, control.value)
        }
    }
    get(name) { return this.values.get(name) ?? null }
    getAll(name) { return this.values.has(name) ? [this.values.get(name)] : [] }
    has(name) { return this.values.has(name) }
}

const api = {
    bootstrap: async () => ({
        data: { jobs: [], people: [], applications: [], templates: [], applicationStatuses: [] },
        capabilities: { manage_unassigned_inbox: true, manage_candidate_pool: true, manage_delegations: true },
        areas: [],
    }),
    inbox: async () => ({ messages: [] }),
}

const window = {
    document,
    addEventListener() {},
    removeEventListener() {},
    RecruitmentApi: api,
    RecruitmentBubbleText: { appendBubbleText: () => '' },
    RecruitmentUiData: { csvList: () => [], desiredHoursLabel: () => '', sourceLabel: (value) => value, statusLabel: (value) => value },
    RecruitmentDialogOverlay: { createController: () => ({ open() {}, close() {} }) },
    RecruitmentApplicationWorkbench: {
        DEFAULT_APPLICATION_VIEW: 'cards',
        canMoveApplication: () => false,
        filterApplications: () => [],
        groupApplicationsByStatus: () => ({}),
        requiresStatusOverride: () => false,
        statusTargets: () => [],
    },
    RecruitmentPdfLightbox: { open: async () => ({ close() {} }) },
}
window.window = window

const context = vm.createContext({ window, document, console, FormData: FakeFormData })
vm.runInContext(navSource, context, { filename: `${rootPath}/js/modules/settings-navigation.js` })
vm.runInContext(tabsSource, context, { filename: `${rootPath}/js/shared/tabs.js` })
vm.runInContext(source, context, { filename: `${rootPath}/js/main.js` })

assert.equal(typeof window.OCA?.FlzRecruitment?.Shared?.ui?.Tabs, 'function', 'shared.ui.Tabs (Browser-Bundle 0.5.0) fehlt.')

async function waitFor(predicate, message) {
    for (let attempt = 0; attempt < 50; attempt++) {
        if (predicate()) return
        await new Promise((resolve) => setImmediate(resolve))
    }
    throw new Error(message)
}

await waitFor(() => status.textContent === 'Bereit', 'Die App wurde nicht bereit.')

const mainTabs = () => tabsNav.children
const tabById = (id) => document.getElementById(id)

// Initialwahl: activeTab 'applications' ist ohne view_dossier nicht verfügbar -> erster Tab 'inbox'.
assert.equal(tabsNav.getAttribute('role'), 'tablist')
assert.deepEqual(mainTabs().map((tab) => tab.id), [
    'flzrecruitment-tab-inbox',
    'flzrecruitment-tab-candidate-pool',
    'flzrecruitment-tab-settings',
])
for (const tab of mainTabs()) {
    assert.equal(tab.getAttribute('role'), 'tab', 'Tab hat keine role="tab".')
    assert.equal(tab.dataset.flzSharedTabsBound, '1', 'Haupt-Tablist wird nicht durch shared.ui.Tabs gebunden (refresh nach renderTabs fehlt?).')
    assert.equal(tab.listeners.click?.length, 1, 'Es darf nur noch der shared.ui.Tabs-Klick-Handler greifen.')
    assert.equal(tab.listeners.keydown?.length, 1, 'Es darf nur noch der shared.ui.Tabs-Keydown-Handler greifen.')
}
assert.equal(mainTabs()[0].getAttribute('aria-selected'), 'true')
assert.equal(mainTabs()[0].tabIndex, 0)
assert.equal(mainTabs()[1].getAttribute('aria-selected'), 'false')
assert.equal(mainTabs()[1].tabIndex, -1)
assert.equal(mainTabs()[2].getAttribute('aria-controls'), 'flzrecruitment-panel-settings')
const inboxPanel = tabById('flzrecruitment-panel-inbox')
assert.ok(inboxPanel, 'Das aktive Panel fehlt.')
assert.equal(inboxPanel.hidden, false, 'Das aktive Panel darf nicht hidden sein.')

// Klick auf Tab 'candidate-pool': showTab wird über shared.ui.Tabs onChange aufgerufen.
mainTabs()[1].dispatch('click')
assert.equal(mainTabs()[1].id, 'flzrecruitment-tab-candidate-pool')
assert.equal(mainTabs()[1].getAttribute('aria-selected'), 'true', 'Klick aktiviert den Tab nicht (aria-selected).')
assert.equal(mainTabs()[0].getAttribute('aria-selected'), 'false')
assert.equal(mainTabs()[1].tabIndex, 0)
assert.equal(mainTabs()[0].tabIndex, -1)
assert.ok(tabById('flzrecruitment-panel-candidate-pool'), 'showTab wurde beim Klick nicht aufgerufen (Panel fehlt).')
assert.equal(tabById('flzrecruitment-panel-inbox'), null, 'Das alte Panel wurde nicht ersetzt.')
assert.equal(mainTabs()[1].dataset.flzSharedTabsBound, '1', 'Nach dem Neu-Render der Tablist muss refresh() die neuen Tabs binden.')
assert.equal(mainTabs()[1].listeners.click?.length, 1)

// Tastatur: ArrowRight von 'candidate-pool' auf 'settings' (mit Fokus).
keyboardModality = true
mainTabs()[1].dispatch('keydown', { key: 'ArrowRight', preventDefault() {} })
assert.equal(mainTabs()[2].getAttribute('aria-selected'), 'true', 'ArrowRight aktiviert nicht den nächsten Tab.')
assert.equal(mainTabs()[1].getAttribute('aria-selected'), 'false')
assert.ok(tabById('flzrecruitment-panel-settings'), 'showTab wurde bei ArrowRight nicht aufgerufen.')
assert.equal(document.activeElement?.id, 'flzrecruitment-tab-settings', 'Der Fokus wird nach dem Neu-Render nicht auf den aktiven Tab gesetzt.')
assert.equal(mainTabs()[2].dataset.flzSharedTabsBound, '1')

// Einstellungs-Tablist: gerendert, gebunden, Initialwahl 'permissions'.
// (Nach jedem Re-Render wird die Nav neu im Baum gesucht, alte Elemente sind detached.)
const settingsNav = () => allElements().find((element) => (element.className || '').split(/\s+/).includes('flzrecruitment-settings-nav'))
assert.ok(settingsNav(), 'Die Einstellungs-Tablist fehlt.')
assert.equal(settingsNav().getAttribute('role'), 'tablist')
assert.ok((settingsNav().className || '').split(/\s+/).includes('flz-tabs'), 'Die Einstellungs-Tablist traegt die flz-tabs-Klasse.')
const settingsTabs = () => settingsNav().children
assert.deepEqual(settingsTabs().map((tab) => tab.id), [
    'flzrecruitment-settings-tab-permissions',
    'flzrecruitment-settings-tab-candidate-pool',
])
for (const tab of settingsTabs()) {
    assert.equal(tab.dataset.flzSharedTabsBound, '1', 'Einstellungs-Tablist wird nicht durch shared.ui.Tabs gebunden (refresh nach renderSettings fehlt?).')
    assert.equal(tab.listeners.click?.length, 1)
    assert.equal(tab.listeners.keydown?.length, 1)
}
assert.equal(settingsTabs()[0].getAttribute('aria-selected'), 'true')
assert.equal(settingsTabs()[0].tabIndex, 0)
assert.equal(settingsTabs()[1].getAttribute('aria-selected'), 'false')
assert.equal(settingsTabs()[1].tabIndex, -1)
assert.ok(tabById('flzrecruitment-settings-panel-permissions'), 'Das aktive Einstellungs-Panel fehlt.')

// Klick auf Einstellungs-Tab 'candidate-pool' (Fokus folgt wie bisher bei Klick+Tastatur).
settingsTabs()[1].dispatch('click')
assert.equal(settingsTabs()[1].getAttribute('aria-selected'), 'true', 'Einstellungs-Tab wird per Klick nicht aktiviert.')
assert.equal(settingsTabs()[0].getAttribute('aria-selected'), 'false')
assert.ok(tabById('flzrecruitment-settings-panel-candidate-pool'), 'showSettingsSection wurde beim Klick nicht aufgerufen.')
assert.equal(document.activeElement?.id, 'flzrecruitment-settings-tab-candidate-pool', 'Der Fokus folgt dem Einstellungs-Tab nicht.')
assert.equal(settingsTabs()[1].dataset.flzSharedTabsBound, '1', 'Nach dem Neu-Render der Einstellungs-Tablist muss refresh() die neuen Tabs binden.')

// Tastatur in der Einstellungs-Tablist: ArrowLeft auf 'permissions'.
settingsTabs()[1].dispatch('keydown', { key: 'ArrowLeft', preventDefault() {} })
assert.equal(settingsTabs()[0].getAttribute('aria-selected'), 'true', 'ArrowLeft aktiviert nicht den vorherigen Einstellungs-Tab.')
assert.ok(tabById('flzrecruitment-settings-panel-permissions'))
assert.equal(document.activeElement?.id, 'flzrecruitment-settings-tab-permissions')

// Home/End in der Haupt-Tablist (Accessibility-Upgrade durch shared.ui.Tabs).
mainTabs()[0].dispatch('keydown', { key: 'Home', preventDefault() {} })
assert.equal(mainTabs()[0].getAttribute('aria-selected'), 'true', 'Home aktiviert nicht den ersten Tab.')
mainTabs()[0].dispatch('keydown', { key: 'End', preventDefault() {} })
assert.equal(mainTabs()[2].getAttribute('aria-selected'), 'true', 'End aktiviert nicht den letzten Tab.')
assert.equal(document.activeElement?.id, 'flzrecruitment-tab-settings')

// ArrowLeft wrap: erster Tab -> letzter Tab.
mainTabs()[0].dispatch('keydown', { key: 'ArrowLeft', preventDefault() {} })
assert.equal(mainTabs()[2].getAttribute('aria-selected'), 'true', 'ArrowLeft wrappt nicht auf den letzten Tab.')
assert.ok(tabById('flzrecruitment-panel-settings'))

console.log('Filzmann Recruitment tabs UI test passed (shared.ui.Tabs + refresh, Browser-Bundle 0.5.0)')
