import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

const l10nPath = fileURLToPath(new URL('../js/l10n.js', import.meta.url))
const appPath = fileURLToPath(new URL('../js/app.js', import.meta.url))
const l10nSource = fs.readFileSync(l10nPath, 'utf8')
const appSource = fs.readFileSync(appPath, 'utf8')
const enCatalog = JSON.parse(fs.readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations

const SP7 = { id: 7, member_uid: 'admin', sprechstunde_date: '2026-12-01', anlass: 'regel', start_time: '10:00', end_time: '13:00', vorbereitung: true, nachbereitung: false, bearbeiter: ['bob'], can_edit: true }
const SP8 = { id: 8, member_uid: 'admin', sprechstunde_date: '2026-12-02', anlass: 'sonstiges', start_time: '', end_time: '', vorbereitung: false, nachbereitung: false, bearbeiter: [], can_edit: true }
const ENTRY9 = { id: 9, sprechstunden_id: 7, bereich: 'tel', absender: 'Max, Erika', beteiligte: ['Max', 'Erika'], tags: ['urlaub'], kurzinhalt: 'Anfrage', aktion: 'Beratung', digital: false, wichtig: true, termin_start: '2026-12-01T10:00:00.000Z', termin_ende: '2026-12-01T10:30:00.000Z', anhaenge: [{ id: 5, file_name: 'brief.pdf', size: 2048 }] }
const FALL_FIELD_NAMES = ['notiz', 'kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'einsaetze', 'buero', 'einsatzbegleitung', 'thema', 'information', 'bisherige_massnahmen', 'bookmarks', 'massnahmen', 'weiterleiten_an', 'uebergeben_an']

function makeEl(id) {
    const el = { id, value: '', checked: false, textContent: '', hidden: false, tabIndex: 0, className: '', type: '', attrs: {}, listeners: {}, children: {}, qsa: {}, appended: [], files: null, dataset: {}, style: {}, classList: { add() {}, remove() {}, contains: () => false },
        setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null },
        removeAttribute(n) { delete this.attrs[n] },
        addEventListener(n, f) { this.listeners[n] = f },
        appendChild(c) { this.appended.push(c) },
        after(...els) { this.afterCalled = els },
        remove() { this.removed = true },
        focus() { this.focused = true },
        closest() { return null },
        querySelector(sel) { return this.children[sel] ?? null },
        querySelectorAll(sel) { return this.qsa[sel] ?? [] } }
    let html = ''
    Object.defineProperty(el, 'innerHTML', { get: () => html, set: v => { html = v; if (v === '') el.appended = [] } })
    return el
}

function makeDialog(id) {
    const d = makeEl(id)
    d.showModal = () => { d.modalShown = true }
    d.close = () => { d.closed = true }
    return d
}

function badgeContainer(id) {
    const c = makeEl(id)
    c.children['.brsprech-badges'] = makeEl(id + '-badges')
    c.children['.brsprech-badge-text'] = makeEl(id + '-input')
    c.children['.brsprech-badge-suggest'] = makeEl(id + '-suggest')
    c.children['.brsprech-badge-suggest'].hidden = true
    return c
}

function run(locale, withTranslations, opts = {}) {
    const elements = {
        'brsprechstundenbuch-app': makeEl('brsprechstundenbuch-app'),
        'brsprechstundenbuch-status': makeEl('brsprechstundenbuch-status'),
    }
    const app = elements['brsprechstundenbuch-app']
    app.setAttribute('data-current-uid', 'admin')
    app.setAttribute('data-aktive-bereiche', JSON.stringify(['post', 'tel', 'email']))
    app.setAttribute('data-vorschlaege', JSON.stringify({ beteiligte: ['Max', 'Erika'], tags: ['urlaub', 'dringend'] }))
    if (opts.oeffnenId) app.setAttribute('data-oeffnen-id', String(opts.oeffnenId))

    // Tabs + Panels
    const tabs = []
    const panels = {}
    for (const [tabId, panelId, selected] of [['tab-sprechstunden', 'panel-sprechstunden', true], ['tab-faelle', 'panel-faelle', false], ['tab-einstellungen', 'panel-einstellungen', false]]) {
        const tab = makeEl(tabId)
        tab.setAttribute('role', 'tab')
        tab.setAttribute('aria-controls', panelId)
        tab.setAttribute('aria-selected', selected ? 'true' : 'false')
        tab.tabIndex = selected ? 0 : -1
        tabs.push(tab)
        elements[tabId] = tab
        panels[panelId] = makeEl(panelId)
        panels[panelId].hidden = !selected
    }
    Object.assign(elements, panels)

    elements['brsprech-uebersicht'] = makeEl('brsprech-uebersicht')
    elements['brsprechstundenbuch-jetzt'] = makeEl('brsprechstundenbuch-jetzt')
    elements['brsprech-fall-neu'] = makeEl('brsprech-fall-neu')

    // Detail-Host: Handler-Ziele werden nach dem Rendern via querySelectorAll verdrahtet
    const detailHost = makeEl('brsprech-detail-host')
    detailHost.hidden = true
    elements['brsprech-detail-host'] = detailHost
    const detailEls = {
        zurueck: makeEl('zurueck'),
        bearbeiterPlus: makeEl('bearbeiter-plus'),
        bearbeiterEntfernen: (() => { const b = makeEl('bearb-entf'); b.setAttribute('data-uid', 'bob'); b.textContent = 'Entfernen'; return b })(),
        ereignisPlus: makeEl('ereignis-plus'),
        pen: (() => { const b = makeEl('pen-9'); b.setAttribute('data-entry-id', '9'); return b })(),
        kalender: (() => { const b = makeEl('kal-9'); b.setAttribute('data-entry-id', '9'); return b })(),
        loeschen: (() => { const b = makeEl('loesch-7'); b.textContent = 'Sprechstunde löschen'; return b })(),
    }
    detailHost.qsa['.brsprech-zurueck'] = [detailEls.zurueck]
    detailHost.qsa['.brsprech-bearbeiter-plus'] = [detailEls.bearbeiterPlus]
    detailHost.qsa['.brsprech-bearbeiter-entfernen'] = [detailEls.bearbeiterEntfernen]
    detailHost.qsa['.brsprech-ereignis-plus'] = [detailEls.ereignisPlus]
    detailHost.qsa['.brsprech-eintrag-bearbeiten'] = [detailEls.pen]
    detailHost.qsa['.brsprech-kalender-btn'] = [detailEls.kalender]
    detailHost.qsa['.brsprech-loeschen'] = [detailEls.loeschen]
    // Eintrags-Zeile (Detail): tr[data-entry-id] mit Mock-Edit-Feldern für den Inline-Edit-Modus
    const tr9 = makeEl('tr-9')
    tr9.setAttribute('data-entry-id', '9')
    tr9.children['.brsprech-edit-bereich'] = makeEl('edit-bereich-9')
    tr9.children['.brsprech-edit-kurzinhalt'] = makeEl('edit-kurzinhalt-9')
    tr9.children['.brsprech-edit-aktion'] = makeEl('edit-aktion-9')
    tr9.children['.brsprech-edit-wichtig'] = makeEl('edit-wichtig-9')
    tr9.children['.brsprech-kalender-btn'] = makeEl('kal-btn-9')
    tr9.children['.brsprech-edit-dateien'] = makeEl('edit-dateien-9')
    tr9.children['.brsprech-edit-anhaenge'] = makeEl('edit-anhaenge-9')
    tr9.children['.brsprech-edit-save'] = makeEl('edit-save-9')
    tr9.children['.brsprech-edit-cancel'] = makeEl('edit-cancel-9')
    tr9.children['.brsprech-edit-zu-fallaufnahme'] = makeEl('edit-zu-fall-9')
    tr9.children['#brsprech-edit-beteiligte-9'] = badgeContainer('brsprech-edit-beteiligte-9')
    tr9.children['#brsprech-edit-tags-9'] = badgeContainer('brsprech-edit-tags-9')
    tr9.children['.brsprech-edit-anhaenge'].qsa['.brsprech-edit-anhang-loeschen'] = [(() => { const b = makeEl('edit-anh-loesch-5'); b.setAttribute('data-anhang-id', '5'); return b })()]
    const tr9b = makeEl('neben-9')
    tr9b.setAttribute('data-entry-id', '9')
    tr9.nextElementSibling = tr9b
    detailHost.children['tr[data-entry-id="9"]'] = tr9
    const eintraegeTbody = makeEl('eintraege-tbody')
    detailHost.children['.brsprech-eintraege-table tbody'] = eintraegeTbody

    // Dialog-Host: alle Selektoren, die buildDialogs/wireDialogs abfragt
    const dialogsHost = makeEl('brsprech-dialogs')
    elements['brsprech-dialogs'] = dialogsHost
    const d = {}
    d.ereignisDialog = makeDialog('brsprech-ereignis-dialog')
    d.ereignisForm = makeEl('brsprech-ereignis-form')
    d.terminToggle = makeEl('brsprech-ereignis-termin')
    d.ereignisForm.children['.brsprech-termin-toggle'] = d.terminToggle
    for (const id of ['entry-id', 'title', 'bereich', 'kurzinhalt', 'aktion', 'wichtig', 'digital', 'termin-start', 'termin-ende', 'dateien', 'abbrechen', 'anhaenge']) {
        d[id] = makeEl('brsprech-ereignis-' + id)
    }
    d['digital'].checked = true
    d['bereich'].value = 'post'
    d.anhaenge.qsa['.brsprech-overlay-anhang-loeschen'] = [(() => { const b = makeEl('anh-loesch-5'); b.setAttribute('data-anhang-id', '5'); return b })()]
    d.beteiligte = badgeContainer('brsprech-ereignis-beteiligte')
    d.tags = badgeContainer('brsprech-ereignis-tags')
    d.zuFallaufnahme = makeEl('brsprech-zu-fallaufnahme')
    d.bearbeiterDialog = makeDialog('brsprech-bearbeiter-dialog')
    d.bearbeiterForm = makeEl('brsprech-bearbeiter-form')
    d.bearbeiterForm.children['[name="uid"]'] = { value: 'bob' }
    d.bearbeiterAbbrechen = makeEl('brsprech-bearbeiter-abbrechen')
    d.fallDialog = makeDialog('brsprech-fall-dialog')
    d.fallForm = makeEl('brsprech-fall-create')
    for (const name of FALL_FIELD_NAMES) {
        const f = makeEl('fall-' + name)
        d.fallForm.children['[name="' + name + '"]'] = f
        if (name === 'notiz') dialogsHost.children['[name="notiz"]'] = f
    }
    d.fallForm.children['[name="notiz"]'].value = 'Anruf'
    d.fallForm.children['[name="kontakt_name"]'].value = 'Erika'
    d.fallForm.children['[name="thema"]'].value = 'Urlaub'
    d.fallSp = makeEl('brsprech-fall-sp')
    d.fallEintrag = makeEl('brsprech-fall-eintrag')
    d.fallAbbrechen = makeEl('brsprech-fall-abbrechen')
    d.kalenderDialog = makeDialog('brsprech-kalender-dialog')
    d.kalenderForm = makeEl('brsprech-kalender-form')
    for (const id of ['entry-id', 'summary', 'datum', 'beginn', 'ende', 'ende-datum', 'auswahl', 'description', 'abbrechen']) {
        d['kal-' + id] = makeEl('brsprech-kalender-' + id)
    }
    d['kal-auswahl'].options = []
    d['kal-auswahl'].appendChild = c => { d['kal-auswahl'].options.push(c) }
    Object.defineProperty(d['kal-auswahl'], 'value', { get() { return d['kal-auswahl']._v ?? '' }, set(v) { d['kal-auswahl']._v = v } })
    Object.defineProperty(d['kal-auswahl'], 'selectedOptions', { get() { return d['kal-auswahl'].options.filter(o => o.value === (d['kal-auswahl']._v ?? '')) } })
    d['kal-farbpunkt'] = makeEl('brsprech-kalender-farbpunkt')
    d.loeschDialog = makeDialog('brsprech-bereich-loeschen-dialog')
    d.loeschForm = makeEl('brsprech-bereich-loeschen-form')
    d.loeschKey = makeEl('brsprech-bereich-loeschen-key')
    d.loeschInfo = makeEl('brsprech-bereich-loeschen-info')
    d.loeschZiel = makeEl('brsprech-bereich-loeschen-ziel')
    d.loeschAbbrechen = makeEl('brsprech-bereich-loeschen-abbrechen')
    d.verfahrenBehalten = makeEl('v-behalten'); d.verfahrenBehalten.value = 'behalten'; d.verfahrenBehalten.checked = true
    d.verfahrenZuordnen = makeEl('v-zuordnen'); d.verfahrenZuordnen.value = 'zuordnen'; d.verfahrenZuordnen.checked = false
    dialogsHost.children['input[name="verfahren"][value="zuordnen"]'] = d.verfahrenZuordnen
    dialogsHost.children['input[name="verfahren"][value="behalten"]'] = d.verfahrenBehalten
    const dialogChildren = {
        '#brsprech-bereich-loeschen-dialog': d.loeschDialog,
        '#brsprech-bereich-loeschen-form': d.loeschForm,
        '#brsprech-bereich-loeschen-key': d.loeschKey,
        '#brsprech-bereich-loeschen-info': d.loeschInfo,
        '#brsprech-bereich-loeschen-ziel': d.loeschZiel,
        '#brsprech-bereich-loeschen-abbrechen': d.loeschAbbrechen,
        '#brsprech-ereignis-dialog': d.ereignisDialog,
        '#brsprech-ereignis-form': d.ereignisForm,
        '#brsprech-ereignis-entry-id': d['entry-id'],
        '#brsprech-ereignis-title': d['title'],
        '#brsprech-ereignis-bereich': d['bereich'],
        '#brsprech-ereignis-kurzinhalt': d['kurzinhalt'],
        '#brsprech-ereignis-aktion': d['aktion'],
        '#brsprech-ereignis-wichtig': d['wichtig'],
        '#brsprech-ereignis-digital': d['digital'],
        '#brsprech-ereignis-termin': d.terminToggle,
        '#brsprech-ereignis-termin-start': d['termin-start'],
        '#brsprech-ereignis-termin-ende': d['termin-ende'],
        '#brsprech-ereignis-dateien': d['dateien'],
        '#brsprech-ereignis-abbrechen': d['abbrechen'],
        '#brsprech-ereignis-anhaenge': d['anhaenge'],
        '#brsprech-ereignis-beteiligte': d.beteiligte,
        '#brsprech-ereignis-tags': d.tags,
        '#brsprech-zu-fallaufnahme': d.zuFallaufnahme,
        '#brsprech-bearbeiter-dialog': d.bearbeiterDialog,
        '#brsprech-bearbeiter-form': d.bearbeiterForm,
        '#brsprech-bearbeiter-abbrechen': d.bearbeiterAbbrechen,
        '#brsprech-fall-dialog': d.fallDialog,
        '#brsprech-fall-create': d.fallForm,
        '#brsprech-fall-sp': d.fallSp,
        '#brsprech-fall-eintrag': d.fallEintrag,
        '#brsprech-fall-abbrechen': d.fallAbbrechen,
        '#brsprech-kalender-dialog': d.kalenderDialog,
        '#brsprech-kalender-form': d.kalenderForm,
        '#brsprech-kalender-entry-id': d['kal-entry-id'],
        '#brsprech-kalender-summary': d['kal-summary'],
        '#brsprech-kalender-datum': d['kal-datum'],
        '#brsprech-kalender-beginn': d['kal-beginn'],
        '#brsprech-kalender-ende': d['kal-ende'],
        '#brsprech-kalender-auswahl': d['kal-auswahl'],
        '#brsprech-kalender-farbpunkt': d['kal-farbpunkt'],
        '#brsprech-kalender-ende-datum': d['kal-ende-datum'],
        '#brsprech-kalender-description': d['kal-description'],
        '#brsprech-kalender-abbrechen': d['kal-abbrechen'],
    }
    Object.assign(dialogsHost.children, dialogChildren)

    // Statische document-Elemente
    const oeffnenButtons = [(() => { const b = makeEl('oeffnen-7'); b.setAttribute('data-sp-id', '7'); return b })(), (() => { const b = makeEl('oeffnen-8'); b.setAttribute('data-sp-id', '8'); return b })()]
    const fallStatusSelects = [(() => { const s = makeEl('fall-status-3'); s.setAttribute('data-fall-id', '3'); s.value = 'in_bearbeitung'; return s })()]
    // Bereiche-Tabelle (Einstellungen): tr[data-key] mit Label-Zelle, Anzahl, Aktions-Buttons
    const mkBereichTr = (key, label, anzahl) => {
        const tr = makeEl('tr-' + key)
        tr.setAttribute('data-key', key)
        tr.setAttribute('data-anzahl', String(anzahl))
        const zelle = makeEl('zelle-' + key)
        const labelEl = makeEl('label-' + key); labelEl.textContent = label
        zelle.children['.brsprech-bereich-label'] = labelEl
        tr.children['.brsprech-bereich-zelle'] = zelle
        tr.children['.brsprech-bereich-label'] = labelEl
        const aktionen = makeEl('aktionen-' + key)
        tr.children['.brsprech-bereich-aktionen'] = aktionen
        const mkBtn = (cls, suffix) => {
            const b = makeEl(suffix + '-' + key)
            b.setAttribute('data-key', key)
            b.closest = sel => sel === '.' + cls ? b : (sel === 'tr' ? tr : null)
            return b
        }
        const loesch = mkBtn('brsprech-bereich-loeschen', 'loesch')
        const rename = mkBtn('brsprech-bereich-rename', 'rename')
        return { tr, loesch, rename, zelle, aktionen }
    }
    const bereichPost = mkBereichTr('post', 'Post', 1)
    const bereichTel = mkBereichTr('tel', 'Telefon', 2)
    const bereichEmail = mkBereichTr('email', 'E-Mail', 0)
    const bereicheTabelle = makeEl('brsprech-bereiche-tabelle')
    bereicheTabelle.qsa['tr[data-key]'] = [bereichPost.tr, bereichTel.tr, bereichEmail.tr]
    elements['brsprech-bereiche-tabelle'] = bereicheTabelle
    const anlegenForm = makeEl('brsprech-bereich-anlegen-form')
    elements['brsprech-bereich-anlegen-form'] = anlegenForm
    elements['brsprech-bereich-neu'] = makeEl('brsprech-bereich-neu')
    elements['brsprech-bereiche-status'] = makeEl('brsprech-bereiche-status')

    const window = {
        OC: { generateUrl: p => '/index.php' + p, requestToken: 'token' },
        setTimeout: (fn, ms) => setTimeout(fn, ms),
        clearTimeout: id => clearTimeout(id),
    }
    if (withTranslations) {
        window.t = (appId, key) => (appId === 'brsprechstundenbuch' && enCatalog[key]) ? enCatalog[key] : key
    }
    const fetches = []
    const ok = body => ({ ok: true, status: 200, json: async () => body })
    const context = {
        window,
        document: {
            documentElement: { dataset: { locale }, lang: locale.split(/[-_]/)[0] },
            getElementById: id => elements[id] ?? null,
            createElement: tag => {
                if (tag === 'tr') {
                    const tr = makeEl('created-tr')
                    tr.setAttribute('data-entry-id', 'neu')
                    for (const sel of ['.brsprech-edit-bereich', '.brsprech-edit-kurzinhalt', '.brsprech-edit-aktion', '.brsprech-edit-wichtig', '.brsprech-edit-dateien', '.brsprech-kalender-btn', '.brsprech-edit-anhaenge', '.brsprech-edit-save', '.brsprech-edit-cancel', '.brsprech-edit-zu-fallaufnahme']) {
                        tr.children[sel] = makeEl('neu' + sel)
                    }
                    tr.children['#brsprech-edit-beteiligte-neu'] = badgeContainer('brsprech-edit-beteiligte-neu')
                    tr.children['#brsprech-edit-tags-neu'] = badgeContainer('brsprech-edit-tags-neu')
                    tr.children['.brsprech-edit-anhaenge'].qsa['.brsprech-edit-anhang-loeschen'] = []
                    return tr
                }
                return makeEl('created-' + tag)
            },
            querySelectorAll: sel => {
                if (sel === '#brsprech-tabs [role="tab"]') return tabs
                if (sel === '.brsprech-sp-oeffnen') return oeffnenButtons
                if (sel === '.brsprech-fall-status') return fallStatusSelects
                return []
            },
        },
        Intl,
        Date,
        FormData,
        console,
        fetch: async (url, init) => {
            fetches.push({ url, init })
            const method = init && init.method ? init.method : 'GET'
            if (opts.fetchResponse) return opts.fetchResponse
            if (method === 'GET' && url.includes('/api/sprechstunden/7/eintraege')) return ok({ eintraege: [ENTRY9] })
            if (method === 'GET' && url.includes('/api/sprechstunden/8/eintraege')) return ok({ eintraege: [] })
            if (method === 'GET' && url.endsWith('/api/kalender')) return ok({ kalender: [{ uri: 'personal', display_name: 'Persönlich', shared: false, color: '#0082c9' }, { uri: 'team', display_name: 'Teamkalender', shared: true, color: '#ff8800' }] })
            if (method === 'GET' && /\/api\/sprechstunden$/.test(url)) return ok({ sprechstunden: [SP7, SP8] })
            if (method === 'POST' && url.includes('/api/admin/bereiche')) {
                if (opts.bereicheResponse) return opts.bereicheResponse
                return ok({ aktive_bereiche: ['post', 'tel', 'email'], bereiche: [], archivierte_labels: {}, umgebucht: {} })
            }
            if (opts.failWrite && method !== 'GET') return { ok: false, status: 422, json: async () => ({ error: 'Ein Feld ist ungültig oder zu lang.' }) }
            if (method === 'POST' && url.includes('/anhaenge')) return ok({ anhang: { id: 6 } })
            if (method === 'POST' && url.endsWith('/eintraege')) return ok({ eintrag: { id: 11 } })
            if (method === 'POST' && /\/api\/sprechstunden$/.test(url)) return ok({ sprechstunde: { id: 42 } })
            return ok({})
        },
    }
    context.window.location = { reload: () => { context.reloaded = true }, href: '' }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    return { elements, fetches, context, tabs, panels, detailHost, dialogsHost, d, detailEls, oeffnenButtons, fallStatusSelects, bereicheTabelle, anlegenForm, bereichPost, bereichTel, bereichEmail, tr9, tr9b, eintraegeTbody }
}

const tick = async (n = 3) => { for (let i = 0; i < n; i++) await new Promise(resolve => setTimeout(resolve, 0)) }

// 1. Render: Statustext aus Katalog (en) bzw. deutscher Quelltext (de)
{
    const { elements } = run('en-GB', true)
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('page ready'))
}
{
    const { elements } = run('de-DE', false)
    assert.ok(elements['brsprechstundenbuch-status'].textContent.includes('Seite betriebsbereit'))
}

// 2. Tabs: drei Tabs, Klick und Pfeiltasten
{
    const { tabs, panels } = run('de-DE', false)
    assert.equal(tabs.length, 3)
    tabs[1].listeners.click()
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true')
    assert.equal(tabs[0].getAttribute('aria-selected'), 'false')
    assert.equal(panels['panel-faelle'].hidden, false)
    assert.equal(panels['panel-sprechstunden'].hidden, true)
    let prevented = false
    tabs[1].listeners.keydown({ key: 'ArrowRight', preventDefault: () => { prevented = true } })
    assert.ok(prevented)
    assert.equal(tabs[2].getAttribute('aria-selected'), 'true', 'ArrowRight aktiviert Einstellungen')
    tabs[2].listeners.keydown({ key: 'ArrowLeft', preventDefault: () => {} })
    assert.equal(tabs[1].getAttribute('aria-selected'), 'true')
    tabs[1].listeners.keydown({ key: 'End', preventDefault: () => {} })
    assert.equal(tabs[2].getAttribute('aria-selected'), 'true')
    tabs[2].listeners.keydown({ key: 'Home', preventDefault: () => {} })
    assert.equal(tabs[0].getAttribute('aria-selected'), 'true')
}

// 3. Startseite ist minimal: keine Detail-Sektion, keine Dialoge im DOM
{
    const { detailHost, dialogsHost, elements } = run('de-DE', false)
    assert.equal(detailHost.hidden, true)
    assert.equal(detailHost.innerHTML, '', 'kein Sprechstunden-Detail vorgeladen')
    assert.equal(dialogsHost.innerHTML, '', 'kein Formular/Dialog vorgeladen')
    assert.equal(elements['brsprech-uebersicht'].hidden, false)
}

// 4. Öffnen rendert die Detailansicht dynamisch (API-Abfragen + Rendering), Zurück kehrt um
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    assert.ok(r.fetches.some(f => /\/api\/sprechstunden$/.test(f.url) && (!f.init || !f.init.method)), 'Liste wird per GET geladen')
    assert.ok(r.fetches.some(f => f.url.includes('/api/sprechstunden/7/eintraege')), 'Einträge werden per GET geladen')
    assert.equal(r.detailHost.id, 'brsprech-sp-7')
    assert.equal(r.detailHost.hidden, false)
    assert.equal(r.elements['brsprech-uebersicht'].hidden, true, 'Übersicht wird ausgeblendet')
    assert.ok(r.detailHost.innerHTML.includes('Sprechstunde 01.12.2026 - admin'), `Header-Format falsch: ${r.detailHost.innerHTML.slice(0, 200)}`)
    assert.ok(r.detailHost.innerHTML.includes('Anfrage') && r.detailHost.innerHTML.includes('brief.pdf') && r.detailHost.innerHTML.includes('Max'), 'Ereignis-Tabelle rendert Inhalt/Beteiligte/Anhang')
    assert.ok(r.detailHost.innerHTML.includes('tr data-entry-id="9" class="brsprech-haupt"'), 'Eintrag hat Hauptzeile')
    assert.ok(r.detailHost.innerHTML.includes('tr data-entry-id="9" class="brsprech-neben"'), 'Eintrag hat Nebenzeile (Termin/Anhänge/Aktionen)')
    assert.ok(/<tr data-entry-id="9" class="brsprech-neben"><td colspan="5"><\/td><td><button type="button" class="brsprech-kalender-btn/.test(r.detailHost.innerHTML), 'Nebenzeile: Termin-Spalte enthält nur den Button, der das Overlay öffnet')
    assert.ok(!/<td>\d{2}\./.test(r.detailHost.innerHTML), 'Kein Termin-Fließtext mehr (nur Button, Zeit im Tooltip)')
    r.detailEls.zurueck.listeners.click()
    assert.equal(r.detailHost.hidden, true)
    assert.equal(r.elements['brsprech-uebersicht'].hidden, false)
}

// 5. ?oeffnen=<id> öffnet die Detailansicht automatisch
{
    const r = run('de-DE', false, { oeffnenId: 7 })
    await tick()
    assert.equal(r.detailHost.id, 'brsprech-sp-7')
    assert.equal(r.detailHost.hidden, false)
}

// 6. Plus-Button: POST ohne Datum, dann Redirect mit ?oeffnen=<id>
{
    const r = run('de-DE', false)
    await r.elements['brsprechstundenbuch-jetzt'].listeners.click()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.ok(post && /\/api\/sprechstunden$/.test(post.url))
    assert.deepEqual(JSON.parse(post.init.body), {})
    assert.ok(r.context.window.location.href.includes('?oeffnen=42'), `href: ${r.context.window.location.href}`)
}

// 7. +Ereignis: fügt direkt eine neue leere Edit-Zeile an (kein Overlay), Speichern ist POST + Anhang-Upload
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tbody = r.eintraegeTbody
    assert.equal(tbody.appended.length, 2, 'neue Edit-Zeile wird 2-zeilig angehängt (haupt + neben)')
    const tr = tbody.appended[0]
    const trNeben = tbody.appended[1]
    assert.equal(tr.getAttribute('data-entry-id'), 'neu')
    assert.equal(trNeben.getAttribute('data-entry-id'), 'neu')
    assert.ok(tr.innerHTML.includes('brsprech-edit-bereich') && tr.innerHTML.includes('colspan="3"'), 'Edit-Hauptzeile: Bereich..Aktion + colspan')
    assert.ok(trNeben.innerHTML.includes('brsprech-kalender-btn') && trNeben.innerHTML.includes('brsprech-edit-save'), 'Edit-Nebenzeile: Kalender-Button + Anhänge + Speichern/Abbrechen')
    assert.equal(tr.children['.brsprech-edit-bereich'].value, 'post', 'Bereich-Default ist erster aktiver Bereich')
    assert.equal(tr.children['.brsprech-edit-kurzinhalt'].value, '')
    tr.children['.brsprech-edit-bereich'].value = 'tel'
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Neu erfasst'
    tr.children['.brsprech-edit-aktion'].value = 'Person informiert'
    tr.children['.brsprech-edit-wichtig'].checked = true
    const betInput = tr.children['#brsprech-edit-beteiligte-neu'].children['.brsprech-badge-text']
    betInput.value = 'Max'
    betInput.listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    const tagInput = tr.children['#brsprech-edit-tags-neu'].children['.brsprech-badge-text']
    tagInput.value = 'dringend'
    tagInput.listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    tr.children['.brsprech-edit-dateien'].files = [{ name: 'a.txt' }]
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.endsWith('/eintraege'))
    assert.ok(post && post.url.includes('/api/sprechstunden/7/eintraege'), `POST-URL: ${post && post.url}`)
    const body = JSON.parse(post.init.body)
    assert.equal(body.bereich, 'tel')
    assert.deepEqual(body.beteiligte, ['Max'])
    assert.deepEqual(body.tags, ['dringend'])
    assert.equal(body.kurzinhalt, 'Neu erfasst')
    assert.equal(body.wichtig, true)
    assert.ok(!('digital' in body), 'Payload enthält kein digital-Feld mehr (Ablage läuft über die Aktion)')
    assert.ok(!r.detailHost.innerHTML.includes('Ablage</th>'), 'Keine Ablage-Spalte mehr in der Tabelle')
    assert.ok(!tr.innerHTML.includes('brsprech-edit-digital'), 'Keine Ablage-Checkbox mehr in der Edit-Zeile')
    assert.equal(body.termin_start, '', 'Neue Zeile ohne Termin-Overlay: termin_start leer')
    const upload = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/eintraege/11/anhaenge'))
    assert.ok(upload && upload.init.body instanceof FormData, 'Anhang wird nach dem POST hochgeladen')
    assert.ok(r.context.window.location.href.includes('?oeffnen=7'), 'Redirect ins Detail')
    assert.ok(!r.dialogsHost.innerHTML.includes('brsprech-ereignis-dialog'), 'kein Ereignis-Overlay mehr')
}

// 7a. +Ereignis in leerer Sprechstunde (0 Einträge): Tabelle muss trotzdem gerendert werden, neue Zeile wird angehängt
{
    const r = run('de-DE', false)
    r.oeffnenButtons[1].listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.includes('Noch keine Einträge'), 'Hinweis bei leerer Sprechstunde')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-eintraege-table'), 'Eintrags-Tabelle wird auch leer gerendert')
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    assert.equal(r.eintraegeTbody.appended.length, 2, 'neue Zeile wird auch ohne vorhandene Einträge 2-zeilig angehängt')
    assert.equal(r.eintraegeTbody.appended[0].getAttribute('data-entry-id'), 'neu')
    assert.equal(r.eintraegeTbody.appended[1].getAttribute('data-entry-id'), 'neu')
}

// 7e. Kalender-Button in der neuen Edit-Zeile: Overlay ohne Server-Id -> Termin lokal, landet im Autosave-Payload
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    const kalBtn = tr.children['.brsprech-kalender-btn']
    assert.ok(kalBtn && kalBtn.listeners.click, 'Edit-Zeile hat Kalender-Button')
    await kalBtn.listeners.click()
    await tick()
    assert.ok(r.d.kalenderDialog.modalShown, 'Overlay öffnet sich auch aus der neuen Zeile')
    assert.equal(r.d['kal-entry-id'].value, '', 'Neue Zeile hat noch keine Server-ID im Overlay')
    r.d['kal-datum'].value = '2026-12-05'
    r.d['kal-beginn'].value = '11:00'
    r.d['kal-ende-datum'].value = ''
    r.d['kal-ende'].value = ''
    await r.d.kalenderForm.listeners.submit({ preventDefault: () => {} })
    await tick()
    assert.ok(!r.fetches.some(f => f.init && (f.init.method === 'POST' || f.init.method === 'PUT') && !f.url.includes('/api/sprechstunden') === false && (f.url.includes('/kalendertermin') || f.url.includes('/api/eintraege/'))), 'Neue Zeile: Overlay macht noch kein PUT/POST gegen die API')
    assert.ok(r.d.kalenderDialog.closed, 'Overlay geschlossen')
    // Termin zählt als Inhalt -> Autosave persistiert ihn
    await new Promise(res => setTimeout(res, 900))
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/sprechstunden/7/eintraege'))
    assert.ok(post, 'Autosave nach Overlay-Termin')
    assert.equal(JSON.parse(post.init.body).termin_start, new Date('2026-12-05T11:00').toISOString(), 'Overlay-Termin landet im POST-Payload')
}

// 7b. +Ereignis: Abbrechen entfernt die neue Zeile ohne POST
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    tr.children['.brsprech-edit-cancel'].listeners.click()
    assert.ok(r.detailHost.innerHTML.includes('brsprech-eintraege-table'), 'Detail wird neu gerendert')
    assert.ok(!r.fetches.some(f => f.init && f.init.method === 'POST' && f.url.endsWith('/eintraege')), 'kein POST beim Abbrechen')
}

// 7c. Autosave: Sobald ein Feld der neuen Zeile Inhalt hat, wird ohne Klick gespeichert (POST, danach PUT); Abbrechen behält den persistierten Eintrag
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    tr.listeners.input()
    await new Promise(res => setTimeout(res, 900))
    assert.ok(!r.fetches.some(f => f.init && f.init.method === 'POST' && f.url.endsWith('/eintraege')), 'leere Zeile wird nicht gespeichert')
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Autosave-Test'
    tr.listeners.input()
    await new Promise(res => setTimeout(res, 900))
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/sprechstunden/7/eintraege'))
    assert.ok(post, 'Autosave speichert die neue Zeile per POST, sobald Inhalt da ist (ohne Klick)')
    assert.equal(JSON.parse(post.init.body).kurzinhalt, 'Autosave-Test')
    assert.equal(tr.getAttribute('data-entry-id'), '11', 'Hauptzeile erhält die serverseitige ID')
    assert.equal(r.eintraegeTbody.appended[1].getAttribute('data-entry-id'), '11', 'Nebenzeile erhält die serverseitige ID')
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Autosave-Test 2'
    tr.listeners.input()
    await new Promise(res => setTimeout(res, 900))
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && f.url.includes('/api/eintraege/11'))
    assert.ok(put, 'Weitere Änderung nach dem Autosave geht per PUT auf die existente ID')
    tr.children['.brsprech-edit-cancel'].listeners.click()
    assert.ok(r.detailHost.innerHTML.includes('Autosave-Test 2'), 'Autosave-Eintrag bleibt nach Abbrechen sichtbar (persistiert)')
}

// 7d. Speichern einer leeren neuen Zeile: kein POST, Status-Hinweis
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    assert.ok(!r.fetches.some(f => f.init && f.init.method === 'POST' && f.url.endsWith('/eintraege')), 'leere Zeile wird nicht per POST gespeichert')
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('leer'), r.elements['brsprechstundenbuch-status'].textContent)
}

// 8. Stift: Zeile wechselt in Inline-Edit-Modus (vorbefüllte Felder, Badges, Anhänge); Speichern ist PUT
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    const tr = r.tr9
    assert.ok(tr.innerHTML.includes('brsprech-edit-bereich'), 'Zeile ist im Edit-Modus')
    assert.ok(r.tr9b.removed === true, 'Anzeige-Nebenzeile wird im Edit-Modus entfernt')
    assert.ok(Array.isArray(r.tr9.afterCalled) && r.tr9.afterCalled.length === 1, 'Edit-Nebenzeile wird nach der Hauptzeile eingefügt')
    assert.equal(tr.children['.brsprech-edit-bereich'].value, 'tel')
    assert.equal(tr.children['.brsprech-edit-kurzinhalt'].value, 'Anfrage')
    assert.equal(tr.children['.brsprech-edit-aktion'].value, 'Beratung')
    assert.equal(tr.children['.brsprech-edit-wichtig'].checked, true)
    assert.ok(!tr.innerHTML.includes('brsprech-edit-termin-datum'), 'Edit-Zeile hat keine sichtbaren Datumsfelder mehr')
    assert.ok(tr.children['.brsprech-kalender-btn'], 'Edit-Zeile hat den Kalender-Button fürs Overlay in der Termin-Zelle')
    assert.equal(tr.children['#brsprech-edit-beteiligte-9'].children['.brsprech-badges'].appended.length, 2, 'Beteiligte-Badges vorbefüllt')
    assert.equal(tr.children['#brsprech-edit-tags-9'].children['.brsprech-badges'].appended.length, 1, 'Tag-Badges vorbefüllt')
    assert.ok(tr.children['.brsprech-edit-anhaenge'].innerHTML.includes('brief.pdf'), 'Anhangliste in der Zeile')
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Anfrage aktualisiert'
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT')
    assert.ok(put && put.url.includes('/api/eintraege/9'), `PUT-URL: ${put && put.url}`)
    const body = JSON.parse(put.init.body)
    assert.equal(body.kurzinhalt, 'Anfrage aktualisiert')
    assert.equal(body.bereich, 'tel')
    assert.deepEqual(body.beteiligte, ['Max', 'Erika'])
    assert.deepEqual(body.tags, ['urlaub'])
    assert.ok(!('digital' in body), 'PUT-Payload ohne digital-Feld; Serverwert bleibt via Merge erhalten')
    assert.equal(body.wichtig, true)
    assert.equal(body.termin_start, '2026-12-01T10:00:00.000Z', 'PUT behält den Eintragstermin (kommt nicht mehr aus Zeilen-Inputs)')
    assert.ok(r.context.window.location.href.includes('?oeffnen=7'))
}

// 9. Anhang in der Inline-Zeile entfernen: DELETE /api/anhaenge/{id}, Liste aktualisiert sich
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await r.tr9.children['.brsprech-edit-anhaenge'].qsa['.brsprech-edit-anhang-loeschen'][0].listeners.click()
    await tick()
    const del = r.fetches.find(f => f.init && f.init.method === 'DELETE')
    assert.ok(del && del.url.includes('/api/anhaenge/5'), `DELETE: ${del && del.url}`)
    assert.ok(r.tr9.children['.brsprech-edit-anhaenge'].innerHTML.includes('Keine Anhänge vorhanden.'), 'Liste zeigt leeren Zustand')
}

// 10. Schreibfehler bei neuer Zeile: Fehlermeldung im Status, kein Redirect
{
    const r = run('en-GB', true, { failWrite: true })
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Fehlerfall'
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('ungültig oder zu lang'), r.elements['brsprechstundenbuch-status'].textContent)
    assert.equal(r.context.window.location.href, '')
}

// 11. "→ Fallaufnahme" in der Inline-Zeile: Fall-Dialog mit vorbelegter Sprechstunde, Eintrag und kopierter Notiz
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    r.tr9.children['.brsprech-edit-kurzinhalt'].value = 'Schichtplan anfragen'
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    assert.ok(r.d.fallDialog.modalShown, 'Fall-Dialog geöffnet')
    assert.equal(r.d.fallSp.appended.length, 2, 'Sprechstunden-Optionen aus API')
    assert.equal(String(r.d.fallSp.value), '7')
    assert.ok(r.fetches.some(f => f.url.includes('/api/sprechstunden/7/eintraege')), 'Einträge nachgeladen')
    assert.equal(r.d.fallEintrag.value, '9')
    assert.equal(r.d.fallForm.children['[name="notiz"]'].value, 'Schichtplan anfragen', 'Inhalt kopiert')
}

// 12. Fall-Neuer-Button (Tab Einzelfälle) öffnet den Fall-Dialog
{
    const r = run('de-DE', false)
    r.elements['brsprech-fall-neu'].listeners.click()
    await tick()
    assert.ok(r.d.fallDialog.modalShown)
    assert.ok(r.fetches.some(f => /\/api\/sprechstunden$/.test(f.url)), 'Sprechstunden für Select geladen')
}

// 13. Fall speichern: vollständiges Payload an /api/sprechstunden/{id}/faelle
{
    const r = run('de-DE', false)
    r.elements['brsprech-fall-neu'].listeners.click()
    await tick()
    r.d.fallSp.value = '7'
    await r.d.fallSp.listeners.change()
    r.d.fallEintrag.value = '9'
    await r.d.fallForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/faelle'))
    assert.ok(post && post.url.includes('/api/sprechstunden/7/faelle'), `URL: ${post && post.url}`)
    const body = JSON.parse(post.init.body)
    assert.equal(body.eintrag_id, 9)
    assert.equal(body.notiz, 'Anruf')
    assert.equal(body.kontakt_name, 'Erika')
    assert.equal(body.thema, 'Urlaub')
    assert.ok('weiterleiten_an' in body && 'uebergeben_an' in body, 'alle Fall-Felder im Payload')
    assert.ok(r.context.reloaded)
}

// 14. Mitbearbeiter: Plus öffnet Dialog, Submit postet uid
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.bearbeiterPlus.listeners.click()
    assert.ok(r.d.bearbeiterDialog.modalShown)
    assert.equal(r.d.bearbeiterForm.getAttribute('data-sp-id'), '7')
    r.d.bearbeiterForm.children['[name="uid"]'].value = 'bob'
    await r.d.bearbeiterForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/bearbeiter'))
    assert.ok(post && post.url.includes('/api/sprechstunden/7/bearbeiter'))
    assert.deepEqual(JSON.parse(post.init.body), { uid: 'bob' })
    assert.ok(r.context.reloaded)
}

// 15. Bearbeiter entfernen: zweistufig, dann DELETE
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const btn = r.detailEls.bearbeiterEntfernen
    await btn.listeners.click()
    assert.equal(r.fetches.filter(f => f.init && f.init.method === 'DELETE').length, 0)
    assert.equal(btn.dataset.armed, '1')
    await btn.listeners.click()
    const del = r.fetches.find(f => f.init && f.init.method === 'DELETE')
    assert.ok(del && del.url.includes('/api/sprechstunden/7/bearbeiter/bob'))
    assert.ok(r.context.reloaded)
}

// 16. Kalender-Button: Overlay in Kalender-Optik (Datum/Beginn/Ende + Zielkalender aus /api/kalender), Submit postet ISO + calendar_uri
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.kalender.listeners.click()
    await tick()
    assert.ok(r.d.kalenderDialog.modalShown)
    assert.equal(r.d['kal-entry-id'].value, '9')
    assert.equal(r.d['kal-summary'].value, 'Anfrage')
    // Calendar-Editor-Optik: Kopf mit Farbpunkt + Kalender-Dropdown, großes Titel-Feld, Von/Bis-Zeilen
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-kopf'), 'Kopfzeile mit Farbpunkt + Kalender-Auswahl')
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-titel'), 'großes Titel-Feld')
    assert.ok(r.dialogsHost.innerHTML.includes('placeholder="Titel"'), 'Titel-Platzhalter')
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-zeile'), 'Von/Bis-Zeilen')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-kalender-icon'), 'Trigger ist kleines Kalender-Icon (inline SVG)')
    assert.ok(r.detailHost.innerHTML.includes('title="Termin bearbeiten ('), 'Trigger hat Tooltip inkl. Termin-Zeit')
    // Vorbefüllung aus dem Eintragstermin (2026-12-01T10:00:00Z)
    const dt = new Date('2026-12-01T10:00:00.000Z')
    const p = n => String(n).padStart(2, '0')
    assert.equal(r.d['kal-datum'].value, `${dt.getFullYear()}-${p(dt.getMonth() + 1)}-${p(dt.getDate())}`)
    assert.equal(r.d['kal-beginn'].value, `${p(dt.getHours())}:${p(dt.getMinutes())}`)
    // Zielkalender-Auswahl aus GET /api/kalender befüllt, Default 'personal'
    assert.ok(r.fetches.some(f => f.url.endsWith('/api/kalender') && (!f.init || !f.init.method)), 'Kalenderliste wird geladen')
    assert.equal(r.d['kal-auswahl'].options.length, 2, 'persönlich + geteilter Teamkalender')
    assert.equal(r.d['kal-auswahl'].options[1].textContent.includes('(geteilt)'), true, 'geteilter Kalender markiert')
    assert.equal(r.d['kal-auswahl'].value, 'personal')
    assert.equal(r.d['kal-auswahl'].options[0].dataset.color, '#0082c9', 'Farbe hängt an der Option')
    assert.equal(r.d['kal-farbpunkt'].style.backgroundColor, '#0082c9', 'Farbpunkt zeigt Kalenderfarbe des Defaults')
    r.d['kal-auswahl'].value = 'team'
    if (r.d['kal-auswahl'].listeners.change) r.d['kal-auswahl'].listeners.change()
    assert.equal(r.d['kal-farbpunkt'].style.backgroundColor, '#ff8800', 'Farbpunkt wechselt mit der Auswahl')
    r.d['kal-auswahl'].value = 'team'
    r.d['kal-datum'].value = '2026-12-02'
    r.d['kal-beginn'].value = '09:00'
    r.d['kal-ende-datum'].value = '2026-12-03'
    r.d['kal-ende'].value = '08:00'
    r.d['kal-auswahl'].value = 'team'
    r.d['kal-description'].value = 'Protokoll'
    await r.d.kalenderForm.listeners.submit({ preventDefault: () => {} })
    const putTermin = r.fetches.find(f => f.init && f.init.method === 'PUT' && f.url.includes('/api/eintraege/9'))
    assert.ok(putTermin, 'Overlay-Submit speichert den Termin zuerst am Eintrag (PUT)')
    assert.equal(JSON.parse(putTermin.init.body).termin_start, new Date('2026-12-02T09:00').toISOString(), 'PUT-Termin-Start')
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/kalendertermin'))
    assert.ok(post && post.url.includes('/api/eintraege/9/kalendertermin'))
    const body = JSON.parse(post.init.body)
    assert.equal(body.summary, 'Anfrage')
    assert.equal(body.start, new Date('2026-12-02T09:00').toISOString())
    assert.equal(body.ende, new Date('2026-12-03T08:00').toISOString(), 'Bis-Datum ist eigenes Feld')
    assert.equal(body.calendar_uri, 'team')
    assert.ok(r.d.kalenderDialog.closed)
    assert.ok(r.context.reloaded)
}

// 16b. Kalender-Overlay: Ende leer -> Beginn + 1h; leerer Kalender-Default
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.kalender.listeners.click()
    await tick()
    r.d['kal-datum'].value = '2026-12-02'
    r.d['kal-beginn'].value = '09:00'
    r.d['kal-ende-datum'].value = ''
    r.d['kal-ende'].value = ''
    r.d['kal-auswahl'].value = ''
    await r.d.kalenderForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/kalendertermin'))
    const body = JSON.parse(post.init.body)
    assert.equal(body.ende, new Date(new Date('2026-12-02T09:00').getTime() + 3600000).toISOString(), 'Ende defaultet auf Beginn + 1h')
    assert.equal(body.calendar_uri, '', 'leere Auswahl wird als leerer String gesendet (Default serverseitig)')
}

// 17. Löschen: zweistufig, dann DELETE und Redirect auf die Übersicht
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const btn = r.detailEls.loeschen
    await btn.listeners.click()
    assert.equal(r.fetches.filter(f => f.init && f.init.method === 'DELETE').length, 0)
    await btn.listeners.click()
    const del = r.fetches.find(f => f.init && f.init.method === 'DELETE')
    assert.ok(del && /\/api\/sprechstunden\/7$/.test(del.url))
    assert.ok(!r.context.window.location.href.includes('oeffnen'), 'Redirect ohne oeffnen')
}

// 18. Fall-Status ändern
{
    const r = run('de-DE', false)
    await r.fallStatusSelects[0].listeners.change()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.ok(post.url.includes('/api/faelle/3/status'))
    assert.deepEqual(JSON.parse(post.init.body), { status: 'in_bearbeitung' })
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('Status aktualisiert'))
}

// 19. Einstellungen: Bereich anlegen postet die Liste inkl. neuem Bereich und lädt neu
{
    const r = run('de-DE', false)
    r.elements['brsprech-bereich-neu'].value = 'Rundgang'
    await r.anlegenForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.ok(post.url.includes('/api/admin/bereiche'))
    assert.deepEqual(JSON.parse(post.init.body), {
        bereiche: [{ key: 'post', label: 'Post' }, { key: 'tel', label: 'Telefon' }, { key: 'email', label: 'E-Mail' }, { key: 'rundgang', label: 'Rundgang' }],
        loeschungen: {},
    })
    assert.ok(r.context.window.location.href.includes('/apps/brsprechstundenbuch/'))
}

// 20. Einstellungen: Bereich ohne Einträge wird direkt gelöscht (kein Dialog)
{
    const r = run('de-DE', false)
    await r.bereicheTabelle.listeners.click({ target: r.bereichEmail.loesch })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.ok(post.url.includes('/api/admin/bereiche'))
    assert.deepEqual(JSON.parse(post.init.body), {
        bereiche: [{ key: 'post', label: 'Post' }, { key: 'tel', label: 'Telefon' }],
        loeschungen: {},
    })
    assert.ok(!r.d.loeschDialog.modalShown)
}

// 21. Einstellungen: Bereich MIT Einträgen öffnet den Lösch-Dialog; Zuordnen postet Verfahren + Ziel
{
    const r = run('de-DE', false)
    await r.bereicheTabelle.listeners.click({ target: r.bereichTel.loesch })
    assert.ok(r.d.loeschDialog.modalShown, 'Lösch-Dialog muss bei Alteinträgen öffnen')
    assert.ok(r.d.loeschInfo.textContent.includes('2'))
    assert.ok(r.d.loeschKey.value === 'tel')
    r.d.verfahrenZuordnen.checked = true
    r.dialogsHost.children['input[name="verfahren"]:checked'] = r.d.verfahrenZuordnen
    r.d.loeschZiel.value = 'post'
    await r.d.loeschForm.listeners.submit({ preventDefault: () => {} })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    assert.deepEqual(JSON.parse(post.init.body), {
        bereiche: [{ key: 'post', label: 'Post' }, { key: 'email', label: 'E-Mail' }],
        loeschungen: { tel: { verfahren: 'zuordnen', ziel: 'post' } },
    })
}

// 22. Einstellungen: 422 mit anzahl_eintraege (z. B. Race) zeigt Fehler statt Reload
{
    const r = run('de-DE', false, { bereicheResponse: { ok: false, status: 422, json: async () => ({ error: 'Der Bereich „Telefon“ hat noch 2 Einträge. Bitte Verfahren wählen (behalten oder zuordnen).', key: 'tel', label: 'Telefon', anzahl_eintraege: 2 }) } })
    await r.bereicheTabelle.listeners.click({ target: r.bereichTel.loesch })
    await r.d.loeschForm.listeners.submit({ preventDefault: () => {} })
    assert.ok(r.elements['brsprech-bereiche-status'].textContent.includes('2 Einträge'))
    assert.ok(!r.context.window.location.href.includes('oeffnen'))
}

// 23. Einstellungen: Inline-Rename — Stift öffnet Eingabe, Speichern postet neues Label mit gleichem Key
{
    const r = run('de-DE', false)
    await r.bereicheTabelle.listeners.click({ target: r.bereichPost.rename })
    // Mock: Rename-Eingabe + Speichern-Button (werden im echten DOM via innerHTML gebaut)
    const input = makeEl('rename-input-post'); input.value = 'Post & Posteingang'
    r.bereichPost.tr.children['.brsprech-bereich-rename-input'] = input
    const saveBtn = makeEl('rename-save-post')
    saveBtn.setAttribute('data-key', 'post')
    saveBtn.closest = sel => sel === '.brsprech-bereich-rename-save' ? saveBtn : (sel === 'tr' ? r.bereichPost.tr : null)
    await r.bereicheTabelle.listeners.click({ target: saveBtn })
    const post = r.fetches.find(f => f.init && f.init.method === 'POST')
    const body = JSON.parse(post.init.body)
    const postEntry = body.bereiche.find(b => b.key === 'post')
    assert.equal(postEntry.label, 'Post & Posteingang')
    assert.equal(body.bereiche.length, 3)
    assert.deepEqual(body.loeschungen, {})
}

// 24. Inline-Edit abbrechen: Detail wird read-only neu gerendert, kein PUT
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    assert.ok(r.tr9.innerHTML.includes('brsprech-edit-bereich'), 'Zeile im Edit-Modus')
    r.tr9.children['.brsprech-edit-cancel'].listeners.click()
    assert.ok(r.detailHost.innerHTML.includes('brsprech-eintraege-table'), 'Detail read-only neu gerendert')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-eintrag-bearbeiten'), 'Stift-Button wieder da')
    assert.ok(!r.fetches.some(f => f.init && f.init.method === 'PUT'), 'kein PUT beim Abbrechen')
}

console.log('runtime-behavior: OK')
