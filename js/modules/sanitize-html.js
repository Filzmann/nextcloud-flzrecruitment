(function (root) {
    'use strict'

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[char]))

    // Serverseitig sanitiztes Mail-HTML wird hier ein zweites Mal clientseitig
    // bereinigt (Defense in Depth). Ohne DOMPurify fail-closed: HTML wird als
    // Text escaped und nie roh injiziert.
    const PURIFY_CONFIG = {
        FORBID_TAGS: ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'link', 'meta', 'base'],
        FORBID_ATTR: ['srcdoc'],
        ALLOWED_URI_REGEXP: /^(?:(?:https?|mailto):|[^:]*$)/i,
    }

    function sanitizeHtml(html) {
        const value = String(html ?? '')
        const purify = root.DOMPurify
        if (purify && typeof purify.sanitize === 'function') {
            return purify.sanitize(value, PURIFY_CONFIG)
        }
        return esc(value)
    }

    root.RecruitmentSanitizeHtml = { sanitizeHtml, esc }
}(window))
