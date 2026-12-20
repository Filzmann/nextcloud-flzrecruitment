(function (root) {
    'use strict'
    const translate = typeof t === 'function' ? t : (_app, text, params) => Object.entries(params || {}).reduce((s, [k, v]) => s.split('{' + k + '}').join(String(v)), text)

    const api = root.RecruitmentApi

    function control(id) {
        return document.getElementById(id)
    }

    function bind(formId, submitId, statusId, save) {
        const form = control(formId)
        const submit = control(submitId)
        const status = control(statusId)
        if (!form || !submit || !status || !api) return
        form.addEventListener('submit', async (event) => {
            event.preventDefault()
            submit.disabled = true
            status.textContent = translate('flzrecruitment', 'Einstellung wird gespeichert') + ' ' + '…'
            try {
                const result = await save(Number(form.dataset.revision || 0))
                form.dataset.revision = String(result.revision)
                status.textContent = translate('flzrecruitment', 'Einstellung wurde gespeichert.')
            } catch (error) {
                status.textContent = error?.message || translate('flzrecruitment', 'Die Einstellung konnte nicht gespeichert werden.')
            } finally {
                submit.disabled = false
            }
        })
    }

    bind('recr-admin-mail-form', 'recr-admin-mail-submit', 'recr-admin-mail-status', (revision) => api.saveMailSettings({
        testMode: control('recr-admin-mail-test-mode').checked,
        testRecipient: control('recr-admin-mail-test-recipient').value,
        revision,
    }))
    bind('recr-admin-extraction-form', 'recr-admin-extraction-submit', 'recr-admin-extraction-status', (revision) => api.saveResumeExtractionSettings({
        method: control('recr-admin-extraction-method').value,
        revision,
    }))

    function inboundValue(id) {
        const el = control(id)
        return el ? el.value : ''
    }

    function inboundNotify(status, promise, okText) {
        if (!status) return promise
        status.textContent = translate('flzrecruitment', 'Wird verarbeitet') + ' …'
        return promise.then(() => {
            status.textContent = okText
            if (root.location && typeof root.location.reload === 'function') root.location.reload()
        }).catch((error) => {
            status.textContent = (error && error.message) || translate('flzrecruitment', 'Die Aktion ist fehlgeschlagen.')
            throw error
        })
    }

    function inboundFormPayload() {
        return {
            technicalKey: inboundValue('recr-admin-inbound-technical-key'),
            label: inboundValue('recr-admin-inbound-label'),
            address: inboundValue('recr-admin-inbound-address'),
            provider: inboundValue('recr-admin-inbound-provider'),
            host: inboundValue('recr-admin-inbound-host'),
            port: Number(inboundValue('recr-admin-inbound-port') || 0),
            security: inboundValue('recr-admin-inbound-security'),
            username: inboundValue('recr-admin-inbound-username'),
            password: inboundValue('recr-admin-inbound-password'),
            enabled: control('recr-admin-inbound-enabled') ? control('recr-admin-inbound-enabled').checked : true,
        }
    }

    const inboundForm = control('recr-admin-inbound-form')
    const inboundStatus = control('recr-admin-inbound-status')
    if (inboundForm && api) {
        inboundForm.addEventListener('submit', (event) => {
            event.preventDefault()
            const submit = control('recr-admin-inbound-submit')
            if (submit) submit.disabled = true
            inboundNotify(inboundStatus, api.createInboundMailbox(Object.assign(inboundFormPayload(), {
                revision: Number(inboundForm.dataset.revision || 0),
            })), translate('flzrecruitment', 'Postfach wurde gespeichert.')).catch(() => {}).finally(() => {
                if (submit) submit.disabled = false
            })
        })
        const testButton = control('recr-admin-inbound-test')
        if (testButton) {
            testButton.addEventListener('click', () => {
                inboundNotify(inboundStatus, api.testInboundMailbox(inboundFormPayload()), translate('flzrecruitment', 'Verbindung erfolgreich geprüft.')).catch(() => {})
            })
        }
    }

    const defaultsForm = control('recr-admin-inbound-defaults-form')
    if (defaultsForm && api) {
        defaultsForm.addEventListener('submit', (event) => {
            event.preventDefault()
            const status = control('recr-admin-inbound-defaults-status')
            inboundNotify(status, api.saveInboundMailboxDefaults({
                kopanoDefaultHost: inboundValue('recr-admin-inbound-kopano-host'),
            }), translate('flzrecruitment', 'Vorgabe wurde gespeichert.')).catch(() => {})
        })
    }

    if (typeof document.querySelectorAll === 'function') {
        document.querySelectorAll('[data-inbound-action]').forEach((button) => {
            button.addEventListener('click', () => {
                const key = button.dataset.inboundKey
                const action = button.dataset.inboundAction
                if (!api || !key) return
                const status = control('recr-admin-inbound-list-status')
                if (action === 'fetch') {
                    inboundNotify(status, api.fetchInboundMailbox(key), translate('flzrecruitment', 'Abruf wurde ausgeführt.')).catch(() => {})
                } else if (action === 'delete') {
                    const revision = Number((control('recr-admin-inbound-form') || {}).dataset?.revision || 0)
                    inboundNotify(status, api.deleteInboundMailbox(key, revision), translate('flzrecruitment', 'Postfach wurde gelöscht.')).catch(() => {})
                } else if (action === 'fill-test') {
                    const map = {
                        'recr-admin-inbound-provider': button.dataset.provider,
                        'recr-admin-inbound-host': button.dataset.host,
                        'recr-admin-inbound-port': button.dataset.port,
                        'recr-admin-inbound-security': button.dataset.security,
                        'recr-admin-inbound-username': button.dataset.username,
                        'recr-admin-inbound-address': button.dataset.address,
                        'recr-admin-inbound-label': button.dataset.label,
                        'recr-admin-inbound-technical-key': button.dataset.inboundKey,
                    }
                    Object.entries(map).forEach(([id, value]) => {
                        const el = control(id)
                        if (el && value !== undefined) el.value = value
                    })
                    const password = control('recr-admin-inbound-password')
                    if (password) password.focus()
                }
            })
        })
    }

    function wireDemoPack() {
        const confirmBox = control('recr-admin-demo-confirm')
        const installButton = control('recr-admin-demo-install')
        const cleanupConfirm = control('recr-admin-demo-cleanup-confirm')
        const cleanupButton = control('recr-admin-demo-cleanup')
        const status = control('recr-admin-demo-status')
        const notice = control('recr-admin-demo-notice')
        if (!confirmBox || !installButton || !cleanupConfirm || !cleanupButton || !notice || !api) return
        if (typeof api.demoPackInstall !== 'function' || typeof api.demoPackCleanup !== 'function') return

        function setStatus(text) {
            if (status) status.textContent = text
        }

        function wireAction(confirm, actionButton, call, pendingText, successText, failureText, onSuccess) {
            confirm.addEventListener('change', () => { actionButton.disabled = !confirm.checked })
            actionButton.addEventListener('click', async () => {
                if (!confirm.checked || actionButton.disabled) return
                actionButton.disabled = true
                notice.hidden = false
                notice.className = 'flzrecruitment-admin-status'
                notice.textContent = pendingText
                try {
                    const response = await call()
                    notice.classList.add('is-success')
                    notice.textContent = successText(response)
                    confirm.checked = false
                    actionButton.disabled = true
                    if (onSuccess) onSuccess(response)
                } catch (error) {
                    notice.classList.add('is-error')
                    notice.textContent = (error && error.message) || failureText
                    actionButton.disabled = false
                }
            })
        }

        wireAction(
            confirmBox,
            installButton,
            () => api.demoPackInstall(),
            translate('flzrecruitment', 'Demo-Pack wird installiert …'),
            (response) => `${response.result.jobs} ${translate('flzrecruitment', 'Stellen und')} ${response.result.applications} ${translate('flzrecruitment', 'Bewerbungen wurden als Demo angelegt.')}`,
            translate('flzrecruitment', 'Das Demo-Pack konnte nicht installiert werden.'),
            () => setStatus(translate('flzrecruitment', 'Demo-Pack ist aktiv.'))
        )
        wireAction(
            cleanupConfirm,
            cleanupButton,
            () => api.demoPackCleanup(),
            translate('flzrecruitment', 'Demo-Pack wird entfernt …'),
            (response) => `${response.result.jobs} ${translate('flzrecruitment', 'Stellen und')} ${response.result.applications} ${translate('flzrecruitment', 'Bewerbungen wurden entfernt.')}`,
            translate('flzrecruitment', 'Das Demo-Pack konnte nicht entfernt werden.'),
            () => setStatus(translate('flzrecruitment', 'Demo-Pack ist nicht aktiv.'))
        )
    }

    wireDemoPack()
}(window))
