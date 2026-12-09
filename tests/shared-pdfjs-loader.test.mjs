import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import vm from 'node:vm'

// Prüft den gebündelten Kategorie-A-Loader js/shared/pdfjs-loader.js
// (window.OCA.FlzRecruitment.Shared.pdfjs) gegen die app-lokale pdfjs-Kopie.
const loaderUrl = new URL('../js/shared/pdfjs-loader.js', import.meta.url)
const source = readFileSync(loaderUrl, 'utf8')
assert.ok(source.includes("linkTo('flzrecruitment'"), 'Der Loader muss die App-ID flzrecruitment verwenden.')
assert.ok(!source.includes('__APP_ID__') && !source.includes('__APP_NAMESPACE__'), 'Die Bundle-Platzhalter müssen ersetzt sein.')

function createHarness({ withLinkTo = true } = {}) {
    const window = { window: null }
    window.window = window
    window.OC = withLinkTo ? { linkTo: (app, path) => `/apps/${app}/${path}` } : {}
    const imported = []
    const fakePdfjs = { GlobalWorkerOptions: {} }
    const context = vm.createContext({ window, console })
    const importModuleDynamically = async (specifier) => {
        imported.push(specifier)
        const module = new vm.SyntheticModule(['GlobalWorkerOptions'], function () {
            this.setExport('GlobalWorkerOptions', fakePdfjs.GlobalWorkerOptions)
        }, { context })
        await module.link(() => { throw new Error('Der Loader darf keine Modul-Links auflösen.') })
        await module.evaluate()
        return module.namespace
    }
    vm.runInContext(source, context, { filename: fileURLToPath(loaderUrl), importModuleDynamically })
    return { window, fakePdfjs, imported, pdfjs: window.OCA.FlzRecruitment.Shared.pdfjs }
}

const { window, fakePdfjs, imported, pdfjs } = createHarness()
assert.ok(pdfjs, 'window.OCA.FlzRecruitment.Shared.pdfjs fehlt im Bundle.')
assert.equal(typeof pdfjs.assetUrl, 'function')
assert.equal(typeof pdfjs.load, 'function')

assert.equal(pdfjs.assetUrl('cmaps/'), '/apps/flzrecruitment/js/vendor/pdfjs/cmaps/')
assert.equal(pdfjs.assetUrl('pdf.worker.min.mjs'), '/apps/flzrecruitment/js/vendor/pdfjs/pdf.worker.min.mjs')

const module = await pdfjs.load()
assert.equal(imported.length, 1, 'Der Loader muss genau einmal pdf.min.mjs importieren.')
assert.equal(imported[0], '/apps/flzrecruitment/js/vendor/pdfjs/pdf.min.mjs')
assert.equal(fakePdfjs.GlobalWorkerOptions.workerSrc, '/apps/flzrecruitment/js/vendor/pdfjs/pdf.worker.min.mjs')
assert.equal(fakePdfjs.GlobalWorkerOptions.standardFontDataUrl, '/apps/flzrecruitment/js/vendor/pdfjs/standard_fonts/')
assert.equal(fakePdfjs.GlobalWorkerOptions.cMapUrl, '/apps/flzrecruitment/js/vendor/pdfjs/cmaps/')
assert.equal(fakePdfjs.GlobalWorkerOptions.cMapPacked, true)
assert.equal(await pdfjs.load(), module, 'load() muss das Modul lazy cachen.')
assert.equal(imported.length, 1, 'Ein zweites load() darf nicht erneut importieren.')
await pdfjs.load({ fresh: true })
assert.equal(imported.length, 2, 'load({ fresh: true }) muss erneut importieren.')

const withoutLinkTo = createHarness({ withLinkTo: false })
assert.throws(
    () => withoutLinkTo.pdfjs.assetUrl('cmaps/'),
    /Die lokale PDF\.js-Adresse konnte nicht erzeugt werden\./,
)
assert.throws(
    () => withoutLinkTo.pdfjs.load(),
    /Die lokale PDF\.js-Adresse konnte nicht erzeugt werden\./,
)
assert.equal(withoutLinkTo.imported.length, 0, 'Ohne OC.linkTo darf nichts importiert werden.')

console.log('Filzmann Recruitment shared pdfjs-loader test passed')
