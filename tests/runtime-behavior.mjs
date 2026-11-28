import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

const l10nPath = fileURLToPath(new URL('../js/l10n.js', import.meta.url))
const appPath = fileURLToPath(new URL('../js/app.js', import.meta.url))
const l10nSource = fs.readFileSync(l10nPath, 'utf8')
const appSource = fs.readFileSync(appPath, 'utf8')
const enCatalog = JSON.parse(fs.readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations

function makeEl(id) {
    return { id, value: '', textContent: '', innerHTML: '', attrs: {}, listeners: {},
        setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null },
        addEventListener(n, f) { this.listeners[n] = f } }
}

function run(locale, withTranslations, opts = {}) {
    const elements = {
        'brsprechstundenbuch-app': makeEl('brsprechstundenbuch-app'),
        'brsprechstundenbuch-status': makeEl('brsprechstundenbuch-status'),
    }
    if (opts.withForm) {
        elements['brsprechstundenbuch-create'] = makeEl('brsprechstundenbuch-create')
        elements['brsprechstundenbuch-date'] = makeEl('brsprechstundenbuch-date')
        elements['brsprechstundenbuch-date'].value = '2026-11-30'
    }
    const window = {
        OC: { generateUrl: p => '/index.php' + p, requestToken: 'token' },
    }
    if (withTranslations) {
        window.t = (app, key) => (app === 'brsprechstundenbuch' && enCatalog[key]) ? enCatalog[key] : key
    }
    const fetches = []
    const context = {
        window,
        document: {
            documentElement: { dataset: { locale }, lang: locale.split(/[-_]/)[0] },
            getElementById: id => elements[id] ?? null,
        },
        Intl,
        Date,
        console,
        fetch: async (url, init) => { fetches.push({ url, init }); return opts.fetchResponse ?? { ok: true, json: async () => ({}) } },
    }
    context.window.location = { reload: () => { context.reloaded = true } }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    return { elements, fetches, context }
}

// 1. Render ohne Form (kein Zugriff): nur Status wird gesetzt
{
    const { elements } = run('en-GB', true)
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('page ready'), 'en-Render muss den en-Katalogtext liefern')
}
{
    const { elements } = run('de-DE', false)
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('Seite betriebsbereit'), 'de-Render muss den deutschen Quelltext liefern')
}

// 2. Formular-Submit erfolgreich: POST mit requesttoken, dann Reload
{
    const { elements, fetches, context } = run('de-DE', false, { withForm: true, fetchResponse: { ok: true, json: async () => ({}) } })
    const form = elements['brsprechstundenbuch-create']
    assert.ok(typeof form.listeners.submit === 'function', 'submit-Listener fehlt')
    let prevented = false
    await form.listeners.submit({ preventDefault: () => { prevented = true } })
    assert.ok(prevented, 'Default-Submit muss verhindert werden')
    assert.equal(fetches.length, 1, 'genau ein POST erwartet')
    assert.equal(fetches[0].init.method, 'POST')
    assert.equal(fetches[0].init.headers.requesttoken, 'token')
    assert.deepEqual(JSON.parse(fetches[0].init.body), { date: '2026-11-30' })
    assert.ok(context.reloaded, 'Nach erfolgreichem Anlegen wird neu geladen')
}

// 3. Formular-Submit mit Serverfehler: Fehlermeldung aus dem Payload im Status
{
    const { elements, fetches } = run('en-GB', true, { withForm: true, fetchResponse: { ok: false, json: async () => ({ error: 'A consultation hour already exists for this date.' }) } })
    await elements['brsprechstundenbuch-create'].listeners.submit({ preventDefault: () => {} })
    assert.equal(fetches.length, 1)
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('already exists'), 'Fehlermeldung muss im Status landen')
}

// 4. Formular-Submit mit Netzwerkfehler: generischer Fallback-Text
{
    const elements = {
        'brsprechstundenbuch-app': makeEl('brsprechstundenbuch-app'),
        'brsprechstundenbuch-status': makeEl('brsprechstundenbuch-status'),
        'brsprechstundenbuch-create': makeEl('brsprechstundenbuch-create'),
        'brsprechstundenbuch-date': makeEl('brsprechstundenbuch-date'),
    }
    elements['brsprechstundenbuch-date'].value = ''
    const window = { OC: { generateUrl: p => p, requestToken: 't' } }
    const context = {
        window,
        document: { documentElement: { dataset: { locale: 'de-DE' }, lang: 'de' }, getElementById: id => elements[id] ?? null },
        Intl, Date, console,
        fetch: async () => { throw new Error('offline') },
    }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    await elements['brsprechstundenbuch-create'].listeners.submit({ preventDefault: () => {} })
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('konnte nicht angelegt werden'), 'Netzwerkfehler muss den Fallback-Text zeigen')
}

console.log('runtime-behavior: OK')
