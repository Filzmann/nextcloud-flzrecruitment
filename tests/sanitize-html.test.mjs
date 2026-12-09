import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import vm from 'node:vm'
import { fileURLToPath } from 'node:url'

const sanitizeFile = fileURLToPath(new URL('../js/modules/sanitize-html.js', import.meta.url))
const editorFile = fileURLToPath(new URL('../js/modules/rich-text-editor.js', import.meta.url))

class FakeElement {
    constructor(tag) {
        this.tagName = tag
        this.children = []
        this.listeners = {}
        this.attributes = new Map()
        this.innerHTML = ''
        this.textContent = ''
        this.className = ''
    }
    append(...children) { this.children.push(...children) }
    addEventListener(type, listener) { this.listeners[type] = listener }
    setAttribute(name, value) { this.attributes.set(name, String(value)) }
    focus() {}
}
const makeWindow = (domPurify) => {
    const document = { createElement: (tag) => new FakeElement(tag), execCommand: () => true }
    const window = { document, prompt: () => 'https://example.invalid' }
    if (domPurify) window.DOMPurify = domPurify
    window.window = window
    return window
}

// 1) Ohne DOMPurify fail-closed: HTML wird als Text escaped, nie roh injiziert
{
    const window = makeWindow(null)
    vm.runInContext(readFileSync(sanitizeFile, 'utf8'), vm.createContext({ window }), { filename: sanitizeFile })
    const out = window.RecruitmentSanitizeHtml.sanitizeHtml('<script>alert(1)</script><p onclick="x()">Hi</p>')
    assert.ok(!out.includes('<') && !out.includes('>'), 'Ohne DOMPurify darf kein rohes Tag-Zeichen durchgehen: ' + out)
    assert.ok(out.includes('&lt;script&gt;'), 'Ohne DOMPurify muss escapen: ' + out)
}

// 2) Mit DOMPurify: Delegation mit strenger Konfiguration
{
    const window = makeWindow({ sanitize: (value, config) => {
        assert.ok(Array.isArray(config.FORBID_TAGS) && config.FORBID_TAGS.includes('script'), 'script muss verboten sein')
        assert.ok(config.ALLOWED_URI_REGEXP.test('https://example.invalid/x'), 'https muss erlaubt bleiben')
        assert.ok(!config.ALLOWED_URI_REGEXP.test('javascript:alert(1)'), 'javascript: muss verboten sein')
        return 'CLEAN:' + value
    } })
    vm.runInContext(readFileSync(sanitizeFile, 'utf8'), vm.createContext({ window }), { filename: sanitizeFile })
    assert.equal(window.RecruitmentSanitizeHtml.sanitizeHtml('<p>x</p>'), 'CLEAN:<p>x</p>')
}

// 3) Rich-Text-Editor sanitizt create() und setValue() (ohne DOMPurify fail-closed)
{
    const window = makeWindow(null)
    vm.runInContext(readFileSync(sanitizeFile, 'utf8'), vm.createContext({ window }), { filename: sanitizeFile })
    vm.runInContext(readFileSync(editorFile, 'utf8'), vm.createContext({ window, document: window.document }), { filename: editorFile })
    const editor = window.RecruitmentRichTextEditor.create({ name: 'body', html: '<img src=x onerror=alert(1)><script>alert(1)</script>' })
    const editable = editor.element.children[1]
    assert.ok(!editable.innerHTML.includes('<') && !editable.innerHTML.includes('>'), 'Editor darf ohne DOMPurify keine rohen Tags einfügen: ' + editable.innerHTML)
    editor.setValue('<b onclick="alert(1)">fett</b>')
    assert.ok(!editable.innerHTML.includes('<') && !editable.innerHTML.includes('>'), 'setValue muss ohne DOMPurify escapen: ' + editable.innerHTML)
}

// 4) Mit DOMPurify im Editor: sanitizierter Wert landet im Editor
{
    const window = makeWindow({ sanitize: (value) => value.replace(/<script>.*?<\/script>/g, '') })
    vm.runInContext(readFileSync(sanitizeFile, 'utf8'), vm.createContext({ window }), { filename: sanitizeFile })
    vm.runInContext(readFileSync(editorFile, 'utf8'), vm.createContext({ window, document: window.document }), { filename: editorFile })
    const editor = window.RecruitmentRichTextEditor.create({ name: 'body', html: '<p>ok</p><script>alert(1)</script>' })
    assert.equal(editor.element.children[1].innerHTML, '<p>ok</p>')
}

// 5) main.js routet HTML-Mailkörper über den Sanitizer (Quellvertrag)
{
    const mainSource = readFileSync(fileURLToPath(new URL('../js/main.js', import.meta.url)), 'utf8')
    const mailBody = mainSource.match(/function mailBodyHtml[\s\S]*?\n    \}/)
    assert.ok(mailBody, 'mailBodyHtml muss existieren')
    assert.ok(/format === 'html'[\s\S]*sanitizeHtml/.test(mailBody[0]), 'HTML-Mailkörper muss über sanitizeHtml laufen: ' + mailBody[0])
}

console.log('flzrecruitment sanitize-html tests passed')
