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
    return { id, value: '', checked: false, textContent: '', innerHTML: '', hidden: false, tabIndex: 0, attrs: {}, listeners: {}, children: {}, appended: [],
        setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null },
        addEventListener(n, f) { this.listeners[n] = f },
        appendChild(c) { this.appended.push(c) },
        focus() { this.focused = true },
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
    const tabs = []
    const panels = {}
    if (opts.withTabs) {
        const tabSp = makeEl('tab-sprechstunden')
        tabSp.setAttribute('role', 'tab')
        tabSp.setAttribute('aria-controls', 'panel-sprechstunden')
        tabSp.setAttribute('aria-selected', 'true')
        const tabFaelle = makeEl('tab-faelle')
        tabFaelle.setAttribute('role', 'tab')
        tabFaelle.setAttribute('aria-controls', 'panel-faelle')
        tabFaelle.setAttribute('aria-selected', 'false')
        tabFaelle.tabIndex = -1
        tabs.push(tabSp, tabFaelle)
        elements['tab-sprechstunden'] = tabSp
        elements['tab-faelle'] = tabFaelle
        panels['panel-sprechstunden'] = makeEl('panel-sprechstunden')
        panels['panel-faelle'] = makeEl('panel-faelle')
        panels['panel-faelle'].hidden = true
        Object.assign(elements, panels)
    }
    const fallStatusSelects = []
    if (opts.withFallStatus) {
        const sel = makeEl('fall-status-3')
        sel.setAttribute('data-fall-id', '3')
        sel.value = 'in_bearbeitung'
        fallStatusSelects.push(sel)
    }
    const zumFallButtons = []
    if (opts.withZumFall) {
        const btn = makeEl('zum-fall-9')
        btn.setAttribute('data-sp-id', '7')
        btn.setAttribute('data-entry-id', '9')
        zumFallButtons.push(btn)
    }
    let fallSpSelect = null
    let fallEintragSelect = null
    let fallForm = null
    if (opts.withFallForm) {
        fallSpSelect = makeEl('brsprech-fall-sp')
        fallSpSelect.value = '7'
        fallEintragSelect = makeEl('brsprech-fall-eintrag')
        fallForm = makeEl('brsprech-fall-create')
        fallForm.children['[name="notiz"]'] = { value: 'Anruf' }
        fallForm.children['[name="kontakt_name"]'] = { value: 'Erika' }
        fallForm.children['[name="kontakt_tel"]'] = { value: '0123' }
        fallForm.children['[name="kontakt_email"]'] = { value: 'e@example.org' }
        fallForm.children['[name="betriebszugehoerigkeit"]'] = { value: '2019' }
        fallForm.children['[name="einsaetze"]'] = { value: 'Schicht' }
        fallForm.children['[name="buero"]'] = { value: 'A1' }
        fallForm.children['[name="einsatzbegleitung"]'] = { value: 'ja' }
        fallForm.children['[name="thema"]'] = { value: 'Urlaub' }
        fallForm.children['[name="information"]'] = { value: 'Info' }
        fallForm.children['[name="bisherige_massnahmen"]'] = { value: 'keine' }
        fallForm.children['[name="bookmarks"]'] = { value: '' }
        fallForm.children['[name="massnahmen"]'] = { value: ' Gespräch' }
        fallForm.children['[name="weiterleiten_an"]'] = { value: '' }
        fallForm.children['[name="uebergeben_an"]'] = { value: 'Vorsitz' }
        elements['brsprech-fall-sp'] = fallSpSelect
        elements['brsprech-fall-eintrag'] = fallEintragSelect
        elements['brsprech-fall-create'] = fallForm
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
            createElement: tag => makeEl('created-' + tag),
            querySelectorAll: sel => {
                if (sel === '.brsprech-eintrag-form') return entryForms
                if (sel === '#brsprech-tabs [role="tab"]') return tabs
                if (sel === '.brsprech-fall-status') return fallStatusSelects
                if (sel === '.brsprech-zum-fall') return zumFallButtons
                return []
            },
        },
        Intl,
        Date,
        console,
        fetch: async (url, init) => {
            fetches.push({ url, init })
            if (opts.fetchResponse) return opts.fetchResponse
            if (init && init.method === 'POST') return { ok: true, json: async () => ({}) }
            return { ok: true, json: async () => ({ eintraege: [{ id: 9, bereich: 'tel', kurzinhalt: 'Anfrage' }] }) }
        },
    }
    context.window.location = { reload: () => { context.reloaded = true } }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    return { elements, fetches, context, tabs, panels, fallSpSelect, fallEintragSelect, fallForm, fallStatusSelects, zumFallButtons }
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
        document: { documentElement: { dataset: { locale: 'de-DE' }, lang: 'de' }, getElementById: id => elements[id] ?? null, createElement: t2 => makeEl(t2), querySelectorAll: () => [] },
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

// 7. Tabs: Klick und Pfeiltasten wechseln aria-selected, tabindex und hidden der Panels
{
    const { tabs, panels } = run('de-DE', false, { withTabs: true })
    assert.equal(tabs.length, 2, 'zwei Tabs erwartet')
    assert.equal(tabs[0].getAttribute('aria-selected'), 'true')
    tabs[1].listeners.click()
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true')
    assert.equal(tabs[0].getAttribute('aria-selected'), 'false')
    assert.equal(tabs[1].tabIndex, 0)
    assert.equal(tabs[0].tabIndex, -1)
    assert.equal(panels['panel-faelle'].hidden, false, 'Fälle-Panel muss sichtbar werden')
    assert.equal(panels['panel-sprechstunden'].hidden, true, 'Sprechstunden-Panel muss versteckt werden')
    let prevented = false
    tabs[1].listeners.keydown({ key: 'ArrowRight', preventDefault: () => { prevented = true } })
    assert.ok(prevented, 'Pfeiltaste muss Default verhindern')
    assert.equal(tabs[0].getAttribute('aria-selected'), 'true', 'ArrowRight von letzter Tab springt zum ersten')
    assert.ok(tabs[0].focused, 'Fokus muss auf dem aktivierten Tab liegen')
    tabs[0].listeners.keydown({ key: 'ArrowLeft', preventDefault: () => {} })
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true', 'ArrowLeft vom ersten Tab springt zum letzten')
    tabs[1].listeners.keydown({ key: 'Home', preventDefault: () => {} })
    assert.equal(tabs[0].getAttribute('aria-selected'), 'true', 'Home aktiviert den ersten Tab')
    tabs[0].listeners.keydown({ key: 'End', preventDefault: () => {} })
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true', 'End aktiviert den letzten Tab')
    tabs[1].listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true', 'Unbekannte Taste ändert nichts')
}

// 8. Fall-Formular: GET der Einträge beim Laden, dann POST mit vollständigem Payload und Reload
{
    const r = run('de-DE', false, { withFallForm: true })
    await new Promise(resolve => setTimeout(resolve, 0))
    assert.ok(r.fetches.some(f => !f.init.method && f.url.includes('/api/sprechstunden/7/eintraege')), 'Einträge der Sprechstunde müssen geladen werden')
    assert.ok(r.fallEintragSelect.appended.length >= 2, 'Select muss leere Option + geladene Einträge enthalten')
    assert.equal(r.fallEintragSelect.appended[0].value, '', 'erste Option ist "Kein Eintrag"')
    assert.equal(r.fallEintragSelect.appended[1].value, 9)
    r.fallEintragSelect.value = '9'
    let prevented = false
    await r.fallForm.listeners.submit({ preventDefault: () => { prevented = true } })
    assert.ok(prevented)
    const post = r.fetches.find(f => f.init.method === 'POST')
    assert.ok(post, 'POST an Fall-Endpoint erwartet')
    assert.ok(post.url.includes('/api/sprechstunden/7/faelle'), `URL falsch: ${post.url}`)
    const body = JSON.parse(post.init.body)
    assert.equal(body.eintrag_id, 9)
    assert.equal(body.kontakt_name, 'Erika')
    assert.equal(body.thema, 'Urlaub')
    assert.equal(body.uebergeben_an, 'Vorsitz')
    assert.equal(body.weiterleiten_an, '')
    assert.ok(r.context.reloaded, 'Nach erfolgreichem Fall wird neu geladen')
}

// 9. Fall-Formular ohne verknüpften Eintrag: eintrag_id null; Serverfehler landet im Status
{
    const r = run('en-GB', true, { withFallForm: true, fetchResponse: { ok: false, json: async () => ({ error: 'This case does not belong to your own consultation hour.' }) } })
    await r.fallForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.ok(post)
    assert.equal(JSON.parse(post.init.body).eintrag_id, null, 'leere Auswahl muss null senden')
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('does not belong'), 'Serverfehler muss im Status landen')
}

// 10. Fall-Status ändern: POST an /api/faelle/{id}/status
{
    const r = run('de-DE', false, { withFallStatus: true })
    assert.equal(r.fallStatusSelects.length, 1)
    await r.fallStatusSelects[0].listeners.change()
    assert.equal(r.fetches.length, 1)
    assert.ok(r.fetches[0].url.includes('/api/faelle/3/status'), `URL falsch: ${r.fetches[0].url}`)
    assert.deepEqual(JSON.parse(r.fetches[0].init.body), { status: 'in_bearbeitung' })
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('Status aktualisiert'), 'Erfolgsmeldung erwartet')
}

// 11. Fall-Status mit Serverfehler: Fehlermeldung im Status
{
    const r = run('de-DE', false, { withFallStatus: true, fetchResponse: { ok: false, json: async () => ({ error: 'Dieser Status ist von "erledigt" aus nicht erlaubt.' }) } })
    await r.fallStatusSelects[0].listeners.change()
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('nicht erlaubt'), 'Fehlermeldung muss im Status landen')
}

// 12. "Zum Einzelfall": aktiviert den Fälle-Tab, lädt Einträge der Sprechstunde und wählt den Eintrag vor
{
    const r = run('de-DE', false, { withTabs: true, withZumFall: true, withFallForm: true })
    await r.zumFallButtons[0].listeners.click()
    assert.equal(r.tabs[1].getAttribute('aria-selected'), 'true', 'Fälle-Tab muss aktiviert werden')
    assert.equal(r.fallSpSelect.value, '7', 'Sprechstunde muss vorbelegt sein')
    assert.ok(r.fetches.some(f => f.url.includes('/api/sprechstunden/7/eintraege')), 'Einträge müssen nachgeladen werden')
    assert.equal(r.fallEintragSelect.value, '9', 'Eintrag muss ausgewählt sein')
}

console.log('runtime-behavior: OK')
