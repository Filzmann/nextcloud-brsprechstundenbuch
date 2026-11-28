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
    return { id, value: '', checked: false, textContent: '', innerHTML: '', attrs: {}, listeners: {}, children: {},
        setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null },
        addEventListener(n, f) { this.listeners[n] = f },
        querySelector(sel) { return this.children[sel] ?? null } }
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
    const entryForms = []
    if (opts.withEntryForm) {
        const form = makeEl('entry-form')
        form.setAttribute('data-sp-id', '7')
        form.children['[name="bereich"]'] = { value: 'tel' }
        form.children['[name="absender"]'] = { value: 'Max' }
        form.children['[name="kurzinhalt"]'] = { value: 'Anfrage' }
        form.children['[name="aktion"]'] = { value: 'Beratung' }
        form.children['[name="digital"]'] = { checked: true }
        form.children['[name="wichtig"]'] = { checked: false }
        entryForms.push(form)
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
            querySelectorAll: sel => sel === '.brsprech-eintrag-form' ? entryForms : [],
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
        document: { documentElement: { dataset: { locale: 'de-DE' }, lang: 'de' }, getElementById: id => elements[id] ?? null, querySelectorAll: () => [] },
        Intl, Date, console,
        fetch: async () => { throw new Error('offline') },
    }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    await elements['brsprechstundenbuch-create'].listeners.submit({ preventDefault: () => {} })
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('konnte nicht angelegt werden'), 'Netzwerkfehler muss den Fallback-Text zeigen')
}

// 5. Eintrag-Formular: POST an die Sprechstunden-ID, Payload vollständig
{
    const { fetches, context } = run('de-DE', false, { withEntryForm: true, fetchResponse: { ok: true, json: async () => ({}) } })
    const forms = context.document.querySelectorAll('.brsprech-eintrag-form')
    assert.equal(forms.length, 1, 'Eintrag-Formular fehlt')
    let prevented = false
    await forms[0].listeners.submit({ preventDefault: () => { prevented = true } })
    assert.ok(prevented)
    assert.equal(fetches.length, 1)
    assert.ok(fetches[0].url.includes('/api/sprechstunden/7/eintraege'), `URL falsch: ${fetches[0].url}`)
    assert.deepEqual(JSON.parse(fetches[0].init.body), { bereich: 'tel', absender: 'Max', kurzinhalt: 'Anfrage', aktion: 'Beratung', digital: true, wichtig: false })
    assert.ok(context.reloaded, 'Nach erfolgreichem Eintrag wird neu geladen')
}

// 6. Eintrag-Formular mit Serverfehler: Fehlermeldung landet im Status
{
    const run2 = run('de-DE', false, { withEntryForm: true, fetchResponse: { ok: false, json: async () => ({ error: 'Ein Feld ist ungültig oder zu lang.' }) } })
    const form = run2.context.document.querySelectorAll('.brsprech-eintrag-form')[0]
    await form.listeners.submit({ preventDefault: () => {} })
    assert.equal(run2.fetches.length, 1)
    assert.ok(run2.elements['brsprechstundenbuch-status'].textContent.includes('ungültig oder zu lang'), 'Fehlermeldung muss im Status landen')
}

console.log('runtime-behavior: OK')
