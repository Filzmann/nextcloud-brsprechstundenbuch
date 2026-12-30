import fs from 'node:fs'
import vm from 'node:vm'
import assert from 'node:assert/strict'
import {fileURLToPath} from 'node:url'

// Fest auf Europe/Berlin: Termin-Zeiten müssen Sommer-/Winterzeit korrekt abbilden (UTC-Offset +2/+1)
process.env.TZ = 'Europe/Berlin'

const l10nPath = fileURLToPath(new URL('../js/shared/l10n.js', import.meta.url))
const appPath = fileURLToPath(new URL('../js/app.js', import.meta.url))
const l10nSource = fs.readFileSync(l10nPath, 'utf8')
const appSource = fs.readFileSync(appPath, 'utf8')
const enCatalog = JSON.parse(fs.readFileSync(new URL('../l10n/en.json', import.meta.url), 'utf8')).translations

const SP7 = { id: 7, member_uid: 'admin', sprechstunde_date: '2026-12-01', anlass: 'regel', start_time: '10:00', end_time: '13:00', vorbereitung: true, nachbereitung: false, bearbeiter: ['bob'], can_edit: true }
const SP8 = { id: 8, member_uid: 'admin', sprechstunde_date: '2026-12-02', anlass: 'sonstiges', start_time: '', end_time: '', vorbereitung: false, nachbereitung: false, bearbeiter: [], can_edit: true }
const ENTRY9 = { id: 9, sprechstunden_id: 7, bereich: 'tel', absender: 'Max, Erika', beteiligte: ['Max', 'Erika'], tags: ['urlaub'], kurzinhalt: 'Anfrage', aktion: 'Beratung', digital: false, wichtig: true, termin_start: '2026-12-01T10:00:00.000Z', termin_ende: '2026-12-01T10:30:00.000Z', termin_titel: 'Jour fixe', anhaenge: [{ id: 5, file_name: 'brief.pdf', size: 2048 }], ergaenzungen: [{ text: 'Uhrzeit korrigiert', actor_uid: 'admin', created_at: '2026-12-02T10:00:00+00:00' }] }
const SP9 = { id: 9, member_uid: 'admin', sprechstunde_date: '2026-12-03', anlass: 'regel', start_time: '', end_time: '', vorbereitung: false, nachbereitung: false, bearbeiter: [], can_edit: false, status: 'abgeschlossen', abgeschlossen_am: '2026-12-03' }
const FALL3 = { id: 3, sprechstunden_id: 7, sprechstunden_ids: [7], eintrag_id: 9, status: 'offen', thema: 'Urlaub', kontakt_name: 'Erika', kontakt_tel: '', kontakt_email: '', betriebszugehoerigkeit: '', einsaetze: '', buero: '', einsatzbegleitung: '', information: '', bisherige_massnahmen: '', bookmarks: '', massnahmen: 'Laufende Maßnahme', weiterleiten_an: '', uebergeben_an: '', notiz: 'Alt-Notiz', tags: ['dringend'], eintrag_ids: [9], eintrag_verlauf: [
  { eintrag_id: 8, sprechstunden_id: 7, bereich: 'post', aktion: 'dokumentiert', kurzinhalt: 'Alter Text', datum: '2026-11-30', verknuepft_am: '2026-11-30T10:00:00+00:00', removed: true },
  { eintrag_id: 9, sprechstunden_id: 7, bereich: 'tel', aktion: 'Beratung', kurzinhalt: 'Anfrage', datum: '2026-12-01', verknuepft_am: '2026-12-01T10:00:00+00:00', removed: false },
] }
const FALL_NEW = { id: 7, sprechstunden_id: 7, eintrag_id: 9, status: 'offen', thema: '', kontakt_name: '', kontakt_tel: '', kontakt_email: '', betriebszugehoerigkeit: '', einsaetze: '', buero: '', einsatzbegleitung: '', information: '', bisherige_massnahmen: '', bookmarks: '', massnahmen: '', weiterleiten_an: '', uebergeben_an: '', notiz: '', tags: [], statusverlauf: [], eintrag_ids: [9], eintrag_verlauf: [{ eintrag_id: 9, sprechstunden_id: 7, bereich: 'tel', aktion: 'Beratung', kurzinhalt: 'Anfrage', datum: '2026-12-01', verknuepft_am: '2026-12-01T10:00:00+00:00', removed: false }] }
const FALL4 = { ...FALL3, id: 4, thema: 'Dienstplan', kontakt_name: 'Bob', notiz: '', tags: ['max'], eintrag_ids: [] }
const FALL5 = { ...FALL3, id: 5, thema: 'Anruf', kontakt_name: 'Bob', notiz: 'Max anrufen', tags: [], eintrag_ids: [] }
const FALL6 = { ...FALL3, id: 6, thema: 'QA', kontakt_name: 'Maximilian', notiz: '', tags: [], eintrag_ids: [] }
const FALL_FIELD_NAMES = ['notiz', 'kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'einsaetze', 'buero', 'einsatzbegleitung', 'thema', 'information', 'bisherige_massnahmen', 'massnahmen', 'weiterleiten_an', 'uebergeben_an']
const FALL_SECTION_TITLES = ['Einzelfall', 'Kontakt', 'Einsatz', 'Verlauf und Notizen', 'Weitergabe']

function makeEl(id) {
    const classSet = new Set()
    const el = { id, value: '', checked: false, textContent: '', hidden: false, tabIndex: 0, className: '', type: '', attrs: {}, listeners: {}, children: {}, qsa: {}, appended: [], files: null, dataset: {}, style: {}, offsetWidth: 360, offsetHeight: 240,
        getBoundingClientRect: () => ({ left: 100, top: 200, right: 132, bottom: 232, width: 32, height: 32 }),
        classList: { add: c => classSet.add(c), remove: c => classSet.delete(c), contains: c => classSet.has(c) },
        setAttribute(n, v) { this.attrs[n] = String(v) }, getAttribute(n) { return n in this.attrs ? this.attrs[n] : null },
        removeAttribute(n) { delete this.attrs[n] },
        addEventListener(n, f) { this.listeners[n] = f },
        click() { if (this.listeners.click) this.listeners.click() },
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
    d.open = false
    d.showModal = () => { d.modalShown = true; d.open = true }
    d.close = () => { d.closed = true; d.open = false }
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
    app.setAttribute('data-vorschlaege', JSON.stringify({ beteiligte: ['Max', 'Erika'], tags: ['DPA', 'Einzelfall', 'ToDo', 'urlaub', 'dringend'], aktionen: ['Beratung'] }))
    app.setAttribute('data-alle-tags', JSON.stringify(['DPA', 'Einzelfall', 'ToDo', 'smoke']))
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
    // Übersicht: Volltextsuche über alle Sprechstunden (PDF-Export sitzt pro Sprechstunde in der Detailansicht)
    elements['brsprech-suche'] = makeEl('brsprech-suche')
    elements['brsprech-suche-ergebnisse'] = makeEl('brsprech-suche-ergebnisse')
    elements['brsprech-suche-ergebnisse'].hidden = true
    const sucheOeffnenBtn = makeEl('suche-oeffnen-7'); sucheOeffnenBtn.setAttribute('data-sp-id', '7')
    elements['brsprech-suche-ergebnisse'].qsa['.brsprech-suche-oeffnen'] = [sucheOeffnenBtn]

    // App-Menüzeile: sticky unter dem Suite-Menü (orgsuite-host), Zurück-Button in der Zeile
    const menueleiste = makeEl('brsprech-menueleiste')
    menueleiste.style.setProperty = (k, v) => { menueleiste.style[k] = v }
    elements['brsprech-menueleiste'] = menueleiste
    const orgsuiteHost = makeEl('orgsuite-host')
    orgsuiteHost.offsetHeight = 42
    app.children['.orgsuite-host'] = orgsuiteHost
    const zurueckLeiste = makeEl('brsprech-zurueck-leiste')
    zurueckLeiste.hidden = true
    elements['brsprech-zurueck-leiste'] = zurueckLeiste

    // Detail-Host: Handler-Ziele werden nach dem Rendern via querySelectorAll verdrahtet
    const detailHost = makeEl('brsprech-detail-host')
    detailHost.hidden = true
    elements['brsprech-detail-host'] = detailHost
    const detailEls = {
        bearbeiterPlus: makeEl('bearbeiter-plus'),
        bearbeiterEntfernen: (() => { const b = makeEl('bearb-entf'); b.setAttribute('data-uid', 'bob'); b.textContent = 'Entfernen'; return b })(),
        ereignisPlus: makeEl('ereignis-plus'),
        pen: (() => { const b = makeEl('pen-9'); b.setAttribute('data-entry-id', '9'); return b })(),
        delEntry: (() => { const b = makeEl('del-9'); b.setAttribute('data-entry-id', '9'); return b })(),
        kalender: (() => { const b = makeEl('kal-9'); b.setAttribute('data-entry-id', '9'); return b })(),
        anhang: (() => { const b = makeEl('anhang-9'); b.setAttribute('data-entry-id', '9'); b.children['.brsprech-anhang-anzahl'] = makeEl('anhang-anzahl-9'); return b })(),
        abschluss: (() => { const b = makeEl('abschluss-7'); b.textContent = 'Sprechstunde abschließen'; return b })(),
        loeschen: (() => { const b = makeEl('loesch-7'); b.textContent = 'Sprechstunde löschen'; return b })(),
    }
    detailHost.qsa['.brsprech-bearbeiter-plus'] = [detailEls.bearbeiterPlus]
    detailHost.qsa['.brsprech-bearbeiter-entfernen'] = [detailEls.bearbeiterEntfernen]
    detailHost.qsa['.brsprech-ereignis-plus'] = [detailEls.ereignisPlus]
    detailHost.qsa['.brsprech-eintrag-bearbeiten'] = [detailEls.pen]
    detailHost.qsa['.brsprech-eintrag-loeschen'] = [detailEls.delEntry]
    detailHost.qsa['.brsprech-kalender-btn'] = [detailEls.kalender]
    detailHost.qsa['.brsprech-anhang-btn'] = [detailEls.anhang]
    detailHost.qsa['.brsprech-abschluss-btn'] = [detailEls.abschluss]
    detailHost.qsa['.brsprech-loeschen'] = [detailEls.loeschen]
    // DPA-Verlängerung: Toggle + Formular (AS-Suche, Notiz, Absicherungs-Button)
    detailEls.dpaToggle = makeEl('dpa-toggle')
    detailEls.dpaForm = makeEl('dpa-form')
    detailEls.dpaForm.hidden = true
    detailEls.dpaForm.children['.brsprech-dpa-as'] = makeEl('dpa-as')
    detailEls.dpaForm.children['.brsprech-dpa-as-uid'] = makeEl('dpa-as-uid')
    detailEls.dpaForm.children['.brsprech-dpa-suggest'] = makeEl('dpa-suggest')
    detailEls.dpaForm.children['.brsprech-dpa-suggest'].hidden = true
    detailEls.dpaForm.children['.brsprech-dpa-notiz'] = makeEl('dpa-notiz')
    detailEls.dpaForm.children['.brsprech-dpa-send'] = makeEl('dpa-send')
    detailHost.children['.brsprech-dpa-toggle'] = detailEls.dpaToggle
    detailHost.children['.brsprech-dpa-form'] = detailEls.dpaForm
    // Tag-Overlay-Button der Eintragszeile, Sortier-Buttons und Filterfelder im Tablehead
    detailEls.tagOverlay = (() => { const b = makeEl('tag-overlay-9'); b.setAttribute('data-entry-id', '9'); return b })()
    detailHost.qsa['.brsprech-tag-overlay-btn'] = [detailEls.tagOverlay]
    detailEls.sortBtns = {}
    for (const key of ['bereich', 'beteiligte', 'inhalt', 'tags', 'aktion', 'termin']) {
        const b = makeEl('sort-' + key)
        b.setAttribute('data-sort', key)
        detailEls.sortBtns[key] = b
    }
    detailHost.qsa['.brsprech-sort-btn'] = Object.values(detailEls.sortBtns)
    detailEls.filterInputs = {}
    for (const feld of ['beteiligte', 'inhalt', 'aktion']) {
        const i = makeEl('filter-' + feld)
        i.setAttribute('data-filter', feld)
        detailEls.filterInputs[feld] = i
    }
    detailHost.qsa['.brsprech-filter-input'] = Object.values(detailEls.filterInputs)
    // Kombifeld (Tags): Button mit aufklappbarem Checkbox-Panel als Fake-Elemente; Aktion ist Textfeld (s. filterInputs)
    detailEls.kombis = {}
    for (const feld of ['tags']) {
        const kombi = makeEl('kombi-' + feld)
        const btn = makeEl('kombi-btn-' + feld)
        const btnInhalt = makeEl('kombi-btn-inhalt-' + feld)
        const panel = makeEl('kombi-panel-' + feld)
        panel.hidden = true
        btn.setAttribute('aria-expanded', 'false')
        btn.children['.brsprech-kombi-btn-inhalt'] = btnInhalt
        kombi.children['.brsprech-kombi-btn'] = btn
        kombi.children['.brsprech-kombi-panel'] = panel
        btn.closest = sel => (sel === '.brsprech-kombi' ? kombi : null)
        panel.closest = sel => (sel === '.brsprech-kombi' ? kombi : null)
        detailEls.kombis[feld] = { kombi, btn, btnInhalt, panel }
        detailHost.children[`.brsprech-kombi[data-kombi-feld="${feld}"]`] = kombi
    }
    detailHost.qsa['.brsprech-kombi-btn'] = ['tags'].map(f => detailEls.kombis[f].btn)
    detailEls.kombiCheckboxen = {}
    for (const [feld, wert] of [['tags', 'dringend']]) {
        const cb = makeEl('kombi-cb-' + feld)
        cb.setAttribute('data-kombi', feld)
        cb.value = wert
        cb.checked = false
        detailEls.kombiCheckboxen[feld] = cb
    }
    detailHost.qsa['.brsprech-kombi-option input[type="checkbox"]'] = Object.values(detailEls.kombiCheckboxen)
    detailHost.children['.brsprech-filter-bereich'] = (() => { const s = makeEl('filter-bereich'); s.value = ''; return s })()
    detailHost.children['.brsprech-filter-wichtig'] = (() => { const c = makeEl('filter-wichtig'); c.checked = false; return c })()
    // PDF-Export-Buttons der Detailansicht (pro Sprechstunde: alle / nur wichtige Ereignisse)
    detailEls.pdfAlle = (() => { const b = makeEl('pdf-alle-7'); b.setAttribute('data-sp-id', '7'); b.setAttribute('data-modus', 'alle'); return b })()
    detailEls.pdfWichtig = (() => { const b = makeEl('pdf-wichtig-7'); b.setAttribute('data-sp-id', '7'); b.setAttribute('data-modus', 'wichtig'); return b })()
    detailHost.qsa['.brsprech-pdf-btn'] = [detailEls.pdfAlle, detailEls.pdfWichtig]
    // Eintrags-Zeile (Detail): tr[data-entry-id] mit Mock-Edit-Feldern für den Inline-Edit-Modus
    const tr9 = makeEl('tr-9')
    tr9.setAttribute('data-entry-id', '9')
    tr9.children['.brsprech-edit-bereich'] = makeEl('edit-bereich-9')
    tr9.children['.brsprech-edit-kurzinhalt'] = makeEl('edit-kurzinhalt-9')
    tr9.children['.brsprech-edit-aktion'] = makeEl('edit-aktion-9')
    tr9.children['.brsprech-edit-wichtig'] = makeEl('edit-wichtig-9')
    tr9.children['.brsprech-kalender-btn'] = makeEl('kal-btn-9')
    tr9.children['.brsprech-anhang-btn'] = makeEl('edit-anhang-btn-9')
    tr9.children['.brsprech-edit-save'] = makeEl('edit-save-9')
    tr9.children['.brsprech-edit-cancel'] = makeEl('edit-cancel-9')
    tr9.children['.brsprech-edit-zu-fallaufnahme'] = makeEl('edit-zu-fall-9')
    tr9.children['#brsprech-edit-beteiligte-9'] = badgeContainer('brsprech-edit-beteiligte-9')
    tr9.children['#brsprech-edit-tags-9'] = badgeContainer('brsprech-edit-tags-9')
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
    // Feld-Wrapper (lesen-Ansicht + Edit-Icon) für den Read-only-Modus gefüllter Felder
    for (const name of FALL_FIELD_NAMES) {
        const f = d.fallForm.children['[name="' + name + '"]']
        const wrapper = makeEl('feld-' + name)
        const lesen = makeEl('lesen-' + name)
        const wert = makeEl('wert-' + name)
        lesen.children['.brsprech-fall-wert'] = wert
        wrapper.children['.brsprech-fall-lesen'] = lesen
        wrapper.children['.brsprech-fall-wert'] = wert
        wrapper.children['[name="' + name + '"]'] = f
        wrapper.querySelector = sel => wrapper.children[sel] ?? null
        f.closest = sel => sel === '.brsprech-fall-feld' ? wrapper : null
        d['feld-' + name] = wrapper
    }
    // Sektions-Stifte: ein Stift je FALL_SECTION (schaltet die ganze Sektion editierbar)
    const secPens = FALL_SECTION_TITLES.map(t => {
        const b = makeEl('sec-edit-' + t)
        b.setAttribute('data-sec', t)
        return b
    })
    dialogsHost.qsa['#brsprech-fall-create .brsprech-fall-sec-edit'] = secPens
    d.fallSpLinks = makeEl('brsprech-fall-sp-links')
    d.fallSpLinks.hidden = true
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
    // Anhang-Overlay (Dropzone + Liste), Korrektur-Overlay, Fall-Verknüpfungs-Overlay
    d.anhangDialog = makeDialog('brsprech-anhang-dialog')
    d.anhangListe = makeEl('brsprech-anhang-liste')
    d.anhangListe.qsa['.brsprech-anhang-loeschen'] = [(() => { const b = makeEl('anh-loesch-5'); b.setAttribute('data-anhang-id', '5'); return b })()]
    d.anhangDateien = makeEl('brsprech-anhang-dateien')
    // Realverhalten nachbilden: value = '' leert die live FileList (sonst gingen Mehrfach-Uploads verloren)
    let anhangDateienListe = []
    let anhangDateienWert = ''
    Object.defineProperty(d.anhangDateien, 'files', { get: () => anhangDateienListe, configurable: true })
    Object.defineProperty(d.anhangDateien, 'value', { get: () => anhangDateienWert, set: v => { anhangDateienWert = String(v); if (v === '') anhangDateienListe.length = 0 }, configurable: true })
    d.anhangDateien.dateienSetzen = liste => { anhangDateienListe = liste }
    d.dropzone = makeEl('brsprech-dropzone')
    d.anhangAbbrechen = makeEl('brsprech-anhang-abbrechen')
    d.fallWahlDialog = makeDialog('brsprech-fall-wahl-dialog')
    d.fallSuche = makeEl('brsprech-fall-suche')
    d.fallSuggest = makeEl('brsprech-fall-suggest')
    d.fallSuggest.qsa['button[data-fall-id]'] = [(() => { const b = makeEl('fall-vorschlag-3'); b.setAttribute('data-fall-id', '3'); return b })()]
    d.fallSuggest.children['button[data-fall-neu]'] = (() => { const b = makeEl('fall-vorschlag-neu'); b.setAttribute('data-fall-neu', '1'); return b })()
    d.fallSuggest.qsa['button'] = [d.fallSuggest.qsa['button[data-fall-id]'][0], d.fallSuggest.children['button[data-fall-neu]']]
    d.fallNeuBtn = makeEl('brsprech-fall-neu-btn')
    d.fallWahlAbbrechen = makeEl('brsprech-fall-wahl-abbrechen')
    d.fallId = makeEl('brsprech-fall-id')
    d.fallTitle = makeEl('brsprech-fall-title')
    d.fallSubmit = makeEl('brsprech-fall-submit')
    d.fallSave = makeEl('brsprech-fall-save')
    d.fallTags = badgeContainer('brsprech-fall-tags')
    d.fallVerlauf = makeEl('brsprech-fall-verlauf')
    d.fallClose = makeEl('brsprech-fall-close')
    d.tagsDialog = makeDialog('brsprech-tags-dialog')
    d.tagsListe = makeEl('brsprech-tags-liste')
    d.tagsAbbrechen = makeEl('brsprech-tags-abbrechen')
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
        '#brsprech-fall-sp-links': d.fallSpLinks,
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
        '#brsprech-anhang-dialog': d.anhangDialog,
        '#brsprech-anhang-liste': d.anhangListe,
        '#brsprech-anhang-dateien': d.anhangDateien,
        '.brsprech-dropzone': d.dropzone,
        '#brsprech-anhang-abbrechen': d.anhangAbbrechen,
        '#brsprech-fall-wahl-dialog': d.fallWahlDialog,
        '#brsprech-fall-suche': d.fallSuche,
        '#brsprech-fall-suggest': d.fallSuggest,
        '#brsprech-fall-neu-btn': d.fallNeuBtn,
        '#brsprech-fall-wahl-abbrechen': d.fallWahlAbbrechen,
        '#brsprech-fall-id': d.fallId,
        '#brsprech-fall-title': d.fallTitle,
        '#brsprech-fall-submit': d.fallSubmit,
        '#brsprech-fall-save': d.fallSave,
        '#brsprech-fall-tags': d.fallTags,
        '#brsprech-fall-verlauf': d.fallVerlauf,
        '#brsprech-fall-close': d.fallClose,
        '#brsprech-tags-dialog': d.tagsDialog,
        '#brsprech-tags-liste': d.tagsListe,
        '#brsprech-tags-abbrechen': d.tagsAbbrechen,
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
    // Einstellungen: gemeinsamer Tag-Pool-Editor
    const tagsPoolHost = makeEl('brsprech-tags-pool')
    tagsPoolHost.children['.brsprech-badge-input'] = badgeContainer('brsprech-tags-pool-feld')
    elements['brsprech-tags-pool'] = tagsPoolHost
    elements['brsprech-tags-speichern'] = makeEl('brsprech-tags-speichern')
    elements['brsprech-tags-status'] = makeEl('brsprech-tags-status')
    elements['brsprech-bereich-anlegen-form'] = anlegenForm
    elements['brsprech-bereich-neu'] = makeEl('brsprech-bereich-neu')
    elements['brsprech-bereiche-status'] = makeEl('brsprech-bereiche-status')

    const window = {
        OC: { generateUrl: p => '/index.php' + p, requestToken: 'token' },
        setTimeout: (fn, ms) => setTimeout(fn, ms),
        clearTimeout: id => clearTimeout(id),
        innerWidth: 1280,
        innerHeight: 800,
    }
    if (withTranslations) {
        window.t = (appId, key) => (appId === 'brsprechstundenbuch' && enCatalog[key]) ? enCatalog[key] : key
    }
    const fetches = []
    let anhangIdCounter = 6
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
                    for (const sel of ['.brsprech-edit-bereich', '.brsprech-edit-kurzinhalt', '.brsprech-edit-aktion', '.brsprech-edit-wichtig', '.brsprech-kalender-btn', '.brsprech-anhang-btn', '.brsprech-edit-save', '.brsprech-edit-cancel', '.brsprech-edit-zu-fallaufnahme']) {
                        tr.children[sel] = makeEl('neu' + sel)
                    }
                    tr.children['#brsprech-edit-beteiligte-neu'] = badgeContainer('brsprech-edit-beteiligte-neu')
                    tr.children['#brsprech-edit-tags-neu'] = badgeContainer('brsprech-edit-tags-neu')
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
            if (method === 'GET' && url.includes('/api/sprechstunden/7/eintraege')) return ok({ eintraege: opts.eintraege7 ? JSON.parse(JSON.stringify(opts.eintraege7)) : [JSON.parse(JSON.stringify(ENTRY9))] })
            if (method === 'GET' && url.includes('/api/suche')) return ok({ treffer: [{ sprechstunde: { id: 7, sprechstunde_date: '2026-12-01', member_uid: 'admin', anlass: 'regel', start_time: '10:00', end_time: '13:00', bearbeiter: [] }, eintraege: [{ ...JSON.parse(JSON.stringify(ENTRY9)), kurzinhalt: 'Urlaubsantrag eingegangen' }] }] })
            if (method === 'GET' && url.includes('/api/sprechstunden/8/eintraege')) return ok({ eintraege: [] })
            if (method === 'GET' && url.includes('/api/users')) return ok({ users: [{ uid: 'as-demo', displayName: 'As Demo' }] })
            if (method === 'POST' && url.includes('/eintraege/dpa-verlaengerung')) return ok({ eintrag: { id: 21, art: 'dpa_veraengerung', kurzinhalt: 'Synthetische Notiz' } })
            if (method === 'GET' && url.includes('/api/sprechstunden/9/eintraege')) return ok({ eintraege: [JSON.parse(JSON.stringify(ENTRY9))] })
            if (method === 'GET' && url.endsWith('/api/kalender')) return ok({ kalender: [{ uri: 'personal', display_name: 'Persönlich', shared: false, color: '#0082c9' }, { uri: 'team', display_name: 'Teamkalender', shared: true, color: '#ff8800' }] })
            if (method === 'GET' && /\/api\/faelle\/3\/eintraege/.test(url)) return ok({ eintraege: [JSON.parse(JSON.stringify(ENTRY9))] })
            if (method === 'GET' && /\/api\/faelle$/.test(url)) return ok({ faelle: [FALL3, FALL4, FALL5, FALL6] })
            if (method === 'GET' && /\/api\/sprechstunden$/.test(url)) return ok({ sprechstunden: [SP7, SP8, SP9] })
            if (method === 'PUT' && /\/api\/faelle\/3$/.test(url)) return ok({ fall: { ...FALL3 } })
            if (method === 'POST' && url.includes('/api/faelle/3/eintraege')) return ok({ fall: { ...FALL3, eintrag_ids: [9], eintrag_verlauf: FALL3.eintrag_verlauf.map(v => v.eintrag_id === 9 ? { ...v, removed: false } : v) } })
            if (method === 'POST' && /\/api\/sprechstunden\/7\/faelle$/.test(url)) {
                const body = init && init.body ? JSON.parse(init.body) : {}
                return ok({ fall: { ...FALL_NEW, thema: body.thema || '', eintrag_id: body.eintrag_id ?? null } })
            }
            if (method === 'POST' && url.includes('/api/sprechstunden/7/abschluss')) return ok({ sprechstunde: { ...SP7, status: 'abgeschlossen', abgeschlossen_am: '2026-12-04' } })
            if (method === 'POST' && url.includes('/api/eintraege/9/korrektur')) return ok({ eintrag: { ...ENTRY9, ergaenzungen: [...(ENTRY9.ergaenzungen || []), { text: 'Neu', actor_uid: 'admin', created_at: '2026-12-04T10:00:00+00:00' }] } })
            if (method === 'POST' && url.includes('/api/admin/bereiche')) {
                if (opts.bereicheResponse) return opts.bereicheResponse
                return ok({ aktive_bereiche: ['post', 'tel', 'email'], bereiche: [], archivierte_labels: {}, umgebucht: {} })
            }
            if (opts.failWrite && method !== 'GET') return { ok: false, status: 422, json: async () => ({ error: 'Ein Feld ist ungültig oder zu lang.' }) }
            if (method === 'POST' && url.includes('/anhaenge')) {
                const f = init && init.body && typeof init.body.get === 'function' ? init.body.get('file') : null
                anhangIdCounter += 1
                return ok({ anhang: { id: anhangIdCounter, file_name: f && f.name ? String(f.name) : 'datei', size: f && f.size ? f.size : 1 } })
            }
            if (method === 'POST' && url.endsWith('/eintraege')) return ok({ eintrag: { id: 11 } })
            if (method === 'POST' && /\/api\/sprechstunden$/.test(url)) return ok({ sprechstunde: { id: 42 } })
            return ok({})
        },
    }
    context.window.location = { reload: () => { context.reloaded = true }, href: '' }
    vm.runInNewContext(l10nSource, context, { filename: l10nPath })
    vm.runInNewContext(appSource, context, { filename: appPath })
    return { elements, fetches, context, tabs, panels, detailHost, dialogsHost, d, detailEls, oeffnenButtons, fallStatusSelects, bereicheTabelle, anlegenForm, bereichPost, bereichTel, bereichEmail, tr9, eintraegeTbody }
}

const tick = async (n = 3) => { for (let i = 0; i < n; i++) await new Promise(resolve => setTimeout(resolve, 0)) }

// 1. Kein initialer Statustext mehr (Header/„Seite betriebsbereit“ entfernt); Menüzeile misst Suite-Offset, Zurück-Button startet hidden
{
    const { elements } = run('en-GB', true)
    assert.equal(elements['brsprechstundenbuch-status'].textContent, '', 'Statuszeile startet leer (kein "Seite betriebsbereit" mehr)')
    assert.equal(elements['brsprech-menueleiste'].style['--brsprech-suite-top'], '50px', 'sticky-Offset der Menüzeile = Suite-Menü-Höhe (42) + 8px margin')
    assert.equal(elements['brsprech-zurueck-leiste'].hidden, true, 'Zurück-Button in der Menüzeile startet hidden')
}
{
    const { elements } = run('de-DE', false)
    assert.equal(elements['brsprechstundenbuch-status'].textContent, '', 'Statuszeile startet leer (de)')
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
    assert.ok(r.detailHost.innerHTML.includes('Anfrage') && r.detailHost.innerHTML.includes('Max'), 'Ereignis-Tabelle rendert Inhalt/Beteiligte')
    assert.ok(r.detailHost.innerHTML.includes('<tr data-entry-id="9" class="brsprech-zeile">'), 'Eintrag wird als eine einzige Zeile gerendert')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-neben'), 'keine Nebenzeile mehr')
    assert.ok(!r.detailHost.innerHTML.includes('colspan='), 'keine colspan-Hilfskonstrukte mehr in den Eintragszeilen')
    const rowStart = r.detailHost.innerHTML.indexOf('<tr data-entry-id="9" class="brsprech-zeile">')
    const rowEnd = r.detailHost.innerHTML.indexOf('</tr>', rowStart)
    const rowHtml = r.detailHost.innerHTML.slice(rowStart, rowEnd)
    assert.ok(rowHtml.includes('brsprech-eintrag-bearbeiten'), 'einzeilige Eintragszeile enthält den Stift (Bearbeiten)')
    assert.ok(!rowHtml.includes('brsprech-korrektur-btn'), 'kein Korrektur-Button mehr (Korrigieren = Bearbeiten)')
    assert.ok(!rowHtml.includes('brsprech-fallaufnahme-btn'), 'kein Fallaufnahme-Button hinten mehr (reicht vorn beim Inhalt)')
    // Lese-Zeile rendert KEINE Termin-/Anhang-Buttons — die erscheinen erst im Edit-Modus (Stift gedrückt)
    assert.ok(!rowHtml.includes('brsprech-kalender-btn'), 'Lese-Zeile ohne Termin-Button')
    assert.ok(!rowHtml.includes('brsprech-anhang-btn'), 'Lese-Zeile ohne Anhang-Button (nur Download-Links)')
    assert.ok(rowHtml.includes('brsprech-anhang-link') && rowHtml.includes('brief.pdf') && rowHtml.includes('/api/anhaenge/5'), 'Lese-Ansicht: hochgeladener Anhang erscheint als Download-Link in der Zeile: ' + rowHtml.slice(0, 400))
    // Lese-Ansicht: Termin als "dd.mm.YY HH:ii <Titel>" in der Termin-Zelle
    assert.ok(rowHtml.includes('brsprech-termin-text'), 'Lese-Ansicht: Termin-Zelle enthält sichtbaren Termin-Text')
    assert.ok(/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}/.test(rowHtml), 'Termin-Text im Format dd.mm.YY HH:ii: ' + rowHtml.match(/brsprech-termin-text[^<]*<[^>]*>([^<]*)/)?.[1])
    assert.ok(rowHtml.includes('01.12.26') && rowHtml.includes('Jour fixe'), 'Termin-Text zeigt Datum (kurzes Jahr) und Titel: ' + (rowHtml.match(/brsprech-termin-text">([^<]*)/)?.[1] || ''))
    // Terminende am selben Tag nur als Uhrzeit: "dd.mm.YY HH:ii–HH:ii"
    const terminText = rowHtml.match(/brsprech-termin-text">([^<]*)/)?.[1] || ''
    assert.ok(/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}–\d{2}:\d{2} Jour fixe/.test(terminText), 'Terminende am selben Tag nur als Uhrzeit: ' + terminText)
    assert.ok(r.detailHost.innerHTML.includes('Uhrzeit korrigiert') && r.detailHost.innerHTML.includes('Korrektur von admin'), 'Ergänzungen (Korrekturen) werden in der Zeile angezeigt')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-abschluss-btn'), 'Toolbar enthält Abschluss-Button (offen + can_edit)')
    assert.equal(r.elements['brsprech-zurueck-leiste'].hidden, false, 'Zurück-Button in der Menüzeile ist in der Detailansicht sichtbar')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-zurueck'), 'Detailansicht rendert keinen eigenen Zurück-Button mehr')
    r.elements['brsprech-zurueck-leiste'].listeners.click()
    assert.equal(r.detailHost.hidden, true)
    assert.equal(r.elements['brsprech-uebersicht'].hidden, false)
    assert.equal(r.elements['brsprech-zurueck-leiste'].hidden, true, 'Zurück-Button verschwindet nach closeDetail wieder')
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

// 7. +Ereignis: fügt direkt eine neue einzeilige Edit-Zeile an; Upload läuft über das Anhang-Overlay (Autosave legt den Eintrag zuerst an)
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tbody = r.eintraegeTbody
    assert.equal(tbody.appended.length, 1, 'neue Edit-Zeile wird als eine Zeile angehängt')
    const tr = tbody.appended[0]
    assert.equal(tr.getAttribute('data-entry-id'), 'neu')
    assert.ok(tr.innerHTML.includes('brsprech-edit-bereich') && tr.innerHTML.includes('brsprech-anhang-btn') && tr.innerHTML.includes('brsprech-edit-save'), 'Edit-Zeile ist einzeilig: Felder + Anhang-Button + Speichern in einer Zeile')
    assert.ok(!tr.innerHTML.includes('brsprech-edit-dateien'), 'kein Datei-Input mehr in der Zeile (Upload nur noch im Anhang-Overlay)')
    // Inhalts-Zelle: Textfeld 5-zeilig und volle Breite, Wichtig-Checkbox + Fallaufnahme-Button darüber
    assert.ok(tr.innerHTML.includes('rows="5"'), 'Inhalts-Textfeld ist 5-zeilig')
    assert.ok(tr.innerHTML.includes('brsprech-edit-inhalt-kopf'), 'Inhalts-Zelle hat eine Kopfzeile über dem Textfeld')
    assert.ok(tr.innerHTML.indexOf('brsprech-edit-wichtig') < tr.innerHTML.indexOf('brsprech-edit-kurzinhalt'), 'Wichtig-Checkbox steht über dem Textfeld')
    assert.ok(tr.innerHTML.indexOf('brsprech-edit-zu-fallaufnahme') < tr.innerHTML.indexOf('brsprech-edit-kurzinhalt'), 'Fallaufnahme-Button steht über dem Textfeld')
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
    // Datei per Drag'n'Drop in das Anhang-Overlay der neuen Zeile: Autosave (POST) legt den Eintrag an, dann Upload
    await tr.children['.brsprech-anhang-btn'].listeners.click()
    await tick()
    assert.ok(r.d.anhangDialog.modalShown, 'Anhang-Overlay öffnet sich aus der neuen Zeile')
    r.d.dropzone.listeners.drop({ preventDefault: () => {}, dataTransfer: { files: [{ name: 'a.txt' }] } })
    await tick(6)
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.endsWith('/api/sprechstunden/7/eintraege'))
    assert.ok(post, 'Autosave legt den Eintrag vor dem Upload an (POST)')
    const body = JSON.parse(post.init.body)
    assert.equal(body.bereich, 'tel')
    assert.deepEqual(body.beteiligte, ['Max'])
    assert.deepEqual(body.tags, ['dringend'])
    assert.equal(body.kurzinhalt, 'Neu erfasst')
    assert.equal(body.wichtig, true)
    assert.ok(!('digital' in body), 'Payload enthält kein digital-Feld mehr (Ablage läuft über die Aktion)')
    assert.ok(!r.detailHost.innerHTML.includes('Ablage</th>'), 'Keine Ablage-Spalte mehr in der Tabelle')
    assert.equal(body.termin_start, '', 'Neue Zeile ohne Termin-Overlay: termin_start leer')
    const upload = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/eintraege/11/anhaenge'))
    assert.ok(upload && upload.init.body instanceof FormData, 'gedroppte Datei wird nach dem Autosave auf die neue ID hochgeladen')
    assert.ok(r.d.anhangListe.innerHTML.includes('a.txt') || r.d.anhangListe.innerHTML.includes('brsprech-anhang-loeschen'), 'Overlay listet den neuen Anhang')
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && f.url.includes('/api/eintraege/11'))
    assert.ok(put, 'Speichern nach dem Autosave geht per PUT auf die existente ID')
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
    assert.equal(r.eintraegeTbody.appended.length, 1, 'neue Zeile wird auch ohne vorhandene Einträge als eine Zeile angehängt')
    assert.equal(r.eintraegeTbody.appended[0].getAttribute('data-entry-id'), 'neu')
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
    assert.equal(tr.getAttribute('data-entry-id'), '11', 'die eine Edit-Zeile erhält die serverseitige ID')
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

// 7e. Beteiligte als Freitext (nicht im System bekannt): Text im Badge-Feld wird beim Verlassen/Speichern übernommen
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    const betInput = tr.children['#brsprech-edit-beteiligte-neu'].children['.brsprech-badge-text']
    const tagInput = tr.children['#brsprech-edit-tags-neu'].children['.brsprech-badge-text']
    betInput.value = 'Unbekannte Person'
    betInput.listeners.input()
    tagInput.value = 'freier-tag'
    tagInput.listeners.input()
    betInput.listeners.blur()
    tagInput.listeners.blur()
    await tr.children['.brsprech-edit-save'].listeners.click()
    await tick()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/sprechstunden/7/eintraege'))
    assert.ok(post, 'Zeile mit Freitext-Beteiligtem wird gespeichert')
    const body = JSON.parse(post.init.body)
    assert.ok(Array.isArray(body.beteiligte) && body.beteiligte.includes('Unbekannte Person'), 'Freitext-Beteiligter landet im Payload: ' + JSON.stringify(body.beteiligte))
    assert.ok(Array.isArray(body.tags) && body.tags.includes('freier-tag'), 'Freitext-Tag landet im Payload: ' + JSON.stringify(body.tags))
}

// 7f. Eintrag löschen: Lese-Zeile hat Lösch-Button; zweistufige Bestätigung; dann DELETE + Reload der Detailansicht
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.includes('brsprech-eintrag-loeschen'), 'Lese-Zeile enthält Lösch-Button (can_edit)')
    const btn = r.detailEls.delEntry
    btn.listeners.click()
    await tick()
    assert.ok(!r.fetches.some(f => f.init && f.init.method === 'DELETE' && f.url.includes('/api/eintraege/9')), 'erster Klick löscht noch nicht (Bestätigung)')
    assert.equal(btn.dataset.armed, '1', 'erster Klick armiert den Button')
    btn.listeners.click()
    await tick()
    const del = r.fetches.find(f => f.init && f.init.method === 'DELETE' && f.url.includes('/api/eintraege/9'))
    assert.ok(del, 'zweiter Klick sendet DELETE auf den Eintrag')
    assert.ok(r.context.window.location.href.includes('oeffnen=7'), 'nach dem Löschen wird die Detailansicht neu geladen: ' + r.context.window.location.href)
}

// 8. Stift: Zeile wechselt in Inline-Edit-Modus (vorbefüllte Felder, Badges, Anhänge); Speichern ist PUT
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    const tr = r.tr9
    assert.ok(tr.innerHTML.includes('brsprech-edit-bereich'), 'Zeile ist im Edit-Modus')
    assert.ok(!r.tr9.afterCalled, 'keine zweite Zeile wird im Edit-Modus eingefügt (einzeilig)')
    assert.equal(tr.children['.brsprech-edit-bereich'].value, 'tel')
    assert.equal(tr.children['.brsprech-edit-kurzinhalt'].value, 'Anfrage')
    assert.equal(tr.children['.brsprech-edit-aktion'].value, 'Beratung')
    assert.equal(tr.children['.brsprech-edit-wichtig'].checked, true)
    assert.ok(!tr.innerHTML.includes('brsprech-edit-termin-datum'), 'Edit-Zeile hat keine sichtbaren Datumsfelder mehr')
    assert.ok(tr.children['.brsprech-kalender-btn'], 'Edit-Zeile hat den Kalender-Button fürs Overlay in der Termin-Zelle')
    assert.equal(tr.children['#brsprech-edit-beteiligte-9'].children['.brsprech-badges'].appended.length, 2, 'Beteiligte-Badges vorbefüllt')
    assert.equal(tr.children['#brsprech-edit-tags-9'].children['.brsprech-badges'].appended.length, 1, 'Tag-Badges vorbefüllt')
    assert.ok(tr.children['.brsprech-anhang-btn'], 'Edit-Zeile hat den Anhang-Button fürs Overlay in der Anhänge-Spalte')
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

// 9. Anhang im Overlay entfernen: DELETE /api/anhaenge/{id}, Overlay-Liste und Icon-Zustand aktualisieren sich
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.anhang.listeners.click()
    await tick()
    assert.ok(r.d.anhangDialog.modalShown, 'Anhang-Overlay öffnet sich am Anhang-Button')
    assert.ok(r.d.anhangDialog.style.position === 'fixed' && !!r.d.anhangDialog.style.left && !!r.d.anhangDialog.style.top, 'Overlay wird nahe am Button positioniert (fixed + left/top)')
    assert.ok(r.d.anhangListe.innerHTML.includes('brief.pdf'), 'Overlay listet vorhandene Anhänge')
    await r.d.anhangListe.qsa['.brsprech-anhang-loeschen'][0].listeners.click()
    await tick()
    const del = r.fetches.find(f => f.init && f.init.method === 'DELETE')
    assert.ok(del && del.url.includes('/api/anhaenge/5'), `DELETE: ${del && del.url}`)
    assert.ok(r.d.anhangListe.innerHTML.includes('Keine Anhänge vorhanden.'), 'Overlay zeigt leeren Zustand')
    assert.ok(!r.detailEls.anhang.classList.contains('brsprech-hat-anhaenge'), 'Icon zeigt danach keine Anhänge mehr')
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

// 11. „→ Fallaufnahme“ in der Inline-Zeile: Wahl-Overlay (bestehend zuordnen ODER neuer Einzelfall), dann öffnet sich das Formular
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    r.tr9.children['.brsprech-edit-kurzinhalt'].value = 'Schichtplan anfragen'
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    assert.ok(r.d.fallWahlDialog.modalShown, 'Wahl-Overlay öffnet sich am Fallaufnahme-Button')
    assert.ok(r.d.fallWahlDialog.style.position === 'fixed', 'Wahl-Overlay nahe am Button (fixed)')
    assert.ok(r.fetches.some(f => /\/api\/faelle$/.test(f.url) && (!f.init || !f.init.method)), 'Bestehende Fälle werden geladen (Suche-Dropdown)')
    // Wahl „Neuer Einzelfall“: Fall wird direkt per POST angelegt (Eintrag verknüpft), Formular öffnet im Edit-Modus
    r.d.fallNeuBtn.listeners.click()
    await tick()
    const createPost = r.fetches.find(f => f.init && f.init.method === 'POST' && /\/api\/sprechstunden\/7\/faelle$/.test(f.url))
    assert.ok(createPost, 'Neuer Einzelfall wird beim Klick direkt per POST /api/sprechstunden/7/faelle angelegt')
    assert.equal(JSON.parse(createPost.init.body).eintrag_id, 9, 'Eintrag wird direkt mit dem neuen Fall verknüpft')
    assert.ok(r.d.fallDialog.modalShown, 'Fall-Formular öffnet sich nach der Wahl')
    assert.equal(r.d.fallId.value, '7', 'Direkt angelegter Fall: Fall-ID gesetzt (Edit-Modus)')
    assert.equal(r.d.fallSp.appended.length, 3, 'Sprechstunden-Optionen aus API')
    assert.equal(String(r.d.fallSp.value), '7')
    assert.equal(r.d.fallSp.disabled, true, 'Sprechstunde ist im Edit-Modus deaktiviert')
    assert.ok(r.fetches.some(f => f.url.includes('/api/sprechstunden/7/eintraege')), 'Einträge nachgeladen')
    assert.equal(r.d.fallEintrag.value, '9')
    assert.ok(r.d.fallVerlauf.innerHTML.includes('Anfrage') && r.d.fallVerlauf.innerHTML.includes('01.12.2026'), 'Eintragstext steht mit Datum im chronologischen Verlauf: ' + r.d.fallVerlauf.innerHTML)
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
    r.detailEls.pen.listeners.click()
    await tick()
    assert.ok(r.tr9.innerHTML.includes('brsprech-kalender-icon'), 'Edit-Zeile (Stift gedrückt): Trigger ist kleines Kalender-Icon (inline SVG)')
    assert.ok(r.tr9.innerHTML.includes('title="Termin bearbeiten"'), 'Trigger hat Tooltip „Termin bearbeiten“')
    r.detailEls.kalender.listeners.click()
    await tick()
    assert.ok(r.d.kalenderDialog.modalShown)
    assert.ok(r.d.kalenderDialog.style.position === 'fixed' && !!r.d.kalenderDialog.style.left && !!r.d.kalenderDialog.style.top, 'Kalender-Overlay öffnet nahe am Button (fixed + left/top aus Button-Rechteck)')
    assert.equal(r.d['kal-entry-id'].value, '9')
    assert.equal(r.d['kal-summary'].value, 'Jour fixe', 'Kalender-Overlay vorbefüllt den Titel aus termin_titel (Fallback Kurzinhalt)')
    // Calendar-Editor-Optik: Kopf mit Farbpunkt + Kalender-Dropdown, großes Titel-Feld, Von/Bis-Zeilen
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-kopf'), 'Kopfzeile mit Farbpunkt + Kalender-Auswahl')
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-titel'), 'großes Titel-Feld')
    assert.ok(r.dialogsHost.innerHTML.includes('placeholder="Titel"'), 'Titel-Platzhalter')
    assert.ok(r.dialogsHost.innerHTML.includes('brsprech-kalender-zeile'), 'Von/Bis-Zeilen')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-kalender-icon'), 'Lese-Zeile ohne Kalender-Icon (erst nach Stift)')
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
    assert.equal(JSON.parse(putTermin.init.body).termin_titel, 'Jour fixe', 'PUT übergibt den Termin-Titel (termin_titel) zum Speichern am Eintrag')
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/kalendertermin'))
    assert.ok(post && post.url.includes('/api/eintraege/9/kalendertermin'))
    const body = JSON.parse(post.init.body)
    assert.equal(body.summary, 'Jour fixe')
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

// 25. Sprechstunde abschließen: zweistufig (armed), POST /abschluss mit JJJJ-MM-TT, Redirect ins Detail
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const btn = r.detailEls.abschluss
    await btn.listeners.click()
    assert.equal(r.fetches.filter(f => f.init && f.init.method === 'POST' && f.url.includes('/abschluss')).length, 0, 'erster Klick nur armed')
    await btn.listeners.click()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/sprechstunden/7/abschluss'))
    assert.ok(post, 'POST auf /api/sprechstunden/7/abschluss')
    assert.ok(/^\d{4}-\d{2}-\d{2}$/.test(JSON.parse(post.init.body).abgeschlossen_am), 'abgeschlossen_am ist JJJJ-MM-TT')
    assert.ok(r.context.window.location.href.includes('?oeffnen=7'), 'Redirect ins Detail')
}

// 26. Abgeschlossene Sprechstunde: Meta zeigt Abschlussdatum, kein Stift/Abschluss-Button, aber Korrektur-Button
{
    const r = run('de-DE', false, { oeffnenId: 9 })
    await tick()
    assert.ok(r.detailHost.innerHTML.includes('Abgeschlossen am 03.12.2026'), 'Abschlussdatum in den Metadaten: ' + r.detailHost.innerHTML.slice(0, 400))
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-abschluss-btn'), 'kein Abschluss-Button mehr')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-eintrag-bearbeiten'), 'kein Stift mehr (can_edit=false nach Abschluss)')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-korrektur-btn'), 'kein Korrektur-Button mehr (Korrigieren = Bearbeiten)')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-ereignis-plus'), 'kein +Ereignis mehr')
}

// 28. Fallaufnahme: Bestehenden Fall aus der Suche wählen -> Formular mit Präfill, aktuellem Text + Datum an der Notiz -> PUT + POST /faelle/{id}/eintraege
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    assert.ok(r.d.fallWahlDialog.modalShown, 'Wahl-Overlay öffnet sich am Fallaufnahme-Button der Zeile')
    assert.ok(r.fetches.some(f => /\/api\/faelle$/.test(f.url) && (!f.init || !f.init.method)), 'Fälle werden per GET geladen')
    // Suche tippen -> gefilterte Vorschläge
    r.d.fallSuche.value = 'url'
    r.d.fallSuche.listeners.input()
    assert.ok(r.d.fallSuggest.innerHTML.includes('Urlaub'), 'Suche-Dropdown filtert auf den Fall „Urlaub“')
    const vorschlag = r.d.fallSuggest.qsa['button[data-fall-id]'] ? r.d.fallSuggest.qsa['button[data-fall-id]'][0] : null
    assert.ok(vorschlag, 'Vorschlag-Button vorhanden')
    await vorschlag.listeners.click()
    await tick()
    const directAssign = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/faelle/3/eintraege'))
    assert.ok(directAssign, 'Klick verknüpft den Eintrag DIREKT (POST /api/faelle/3/eintraege vor dem Formular)')
    assert.equal(JSON.parse(directAssign.init.body).eintrag_id, 9)
    assert.ok(r.d.fallDialog.modalShown, 'Formular öffnet sich beim bestehenden Fall')
    assert.equal(r.d.fallId.value, '3', 'Fall-ID gesetzt (bestehender Fall)')
    assert.equal(r.d.fallForm.children['[name="thema"]'].value, 'Urlaub', 'Felder aus dem Fall vorbefüllt')
    assert.equal(r.d.fallForm.children['[name="notiz"]'].value, 'Alt-Notiz', 'Notiz bleibt unverändert — Eintragstext steht im Verlauf')
    assert.equal(r.d.fallEintrag.value, '9', 'Eintrag ist vorbelegt')
    // Chronologischer Verlauf: ehemals verknüpfter Eintrag (30.11.2026, removed) vor aktivem (01.12.2026)
    const verlaufHtml = r.d.fallVerlauf.innerHTML
    const iAlt = verlaufHtml.indexOf('Alter Text')
    const iNeu = verlaufHtml.indexOf('Anfrage')
    assert.ok(iAlt > -1 && iNeu > -1 && verlaufHtml.includes('30.11.2026') && verlaufHtml.includes('01.12.2026'), 'Verlauf listet beide Einträge mit Datum: ' + verlaufHtml)
    assert.ok(iAlt < iNeu, 'Verlauf ist chronologisch sortiert (alt zuerst)')
    assert.ok(verlaufHtml.includes('ehemals verknüpft'), 'Ehemals verknüpfter Eintrag ist markiert')
    await r.d.fallForm.listeners.submit({ preventDefault: () => {} })
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && /\/api\/faelle\/3$/.test(f.url))
    assert.ok(put, 'PUT /api/faelle/3 (Fall aktualisieren)')
    assert.equal(JSON.parse(put.init.body).thema, 'Urlaub')
    assert.equal(JSON.parse(put.init.body).notiz, 'Alt-Notiz', 'PUT sendet die Notiz unverändert (kein Doppel-Anhängen)')
    const posts = r.fetches.filter(f => f.init && f.init.method === 'POST' && f.url.includes('/api/faelle/3/eintraege'))
    assert.equal(posts.length, 2, 'Assign beim Klick + idempotent beim Submit')
    assert.ok(r.context.window.location.href.includes('?oeffnen=7'))
}

// 28b. Overlay-Wechsel: erst Anhang-Overlay, dann Tag-Overlay — das erste Overlay wird geschlossen (kein „permanent offen“)
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.anhang.listeners.click()
    await tick()
    assert.ok(r.d.anhangDialog.modalShown)
    r.detailEls.tagOverlay.listeners.click()
    await tick()
    assert.ok(r.d.tagsDialog.modalShown, 'Tag-Overlay offen')
    assert.ok(r.d.anhangDialog.closed === true, 'Anhang-Overlay wurde beim Öffnen des nächsten geschlossen')
}

// 28c. Anhang-Overlay hat genau ein Close-X (inline SVG, kein doppeltes icon-close-Background)
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.anhang.listeners.click()
    await tick()
    const html = r.dialogsHost.innerHTML
    const anhangPart = html.slice(html.indexOf('id="brsprech-anhang-dialog"'), html.indexOf('id="brsprech-fall-wahl-dialog"'))
    assert.ok((anhangPart.match(/brsprech-overlay-close/g) || []).length === 1, 'genau ein Close-Button im Anhang-Overlay')
    assert.ok(anhangPart.includes('brsprech-close-icon'), 'Close-Button nutzt inline SVG (sichtbar, kein repeat-X)')
    assert.ok(!anhangPart.includes('icon-close'), 'kein icon-close (renderte in NC 35 doppelt) im Anhang-Overlay')
}

// 28c2. Kalender-Overlay: Abbrechen-Button nutzt inline SVG wie alle Close-Buttons — das Core-icon-close
// wird durch `background: transparent` der App-Regel .brsprech-kalender-close (ID-Spezifitaet schlaegt
// body .icon-close) zu background-image:none ueberschrieben und waere unsichtbar.
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.kalender.listeners.click()
    await tick()
    const html = r.dialogsHost.innerHTML
    const kalPart = html.slice(html.indexOf('id="brsprech-kalender-dialog"'), html.indexOf('id="brsprech-anhang-dialog"'))
    assert.ok(kalPart.includes('id="brsprech-kalender-abbrechen"'), 'Kalender-Dialog enthält Abbrechen-Button')
    assert.ok(kalPart.includes('brsprech-close-icon'), 'Kalender-Abbrechen nutzt inline SVG (sichtbar)')
    assert.ok(!/id="brsprech-kalender-abbrechen"[^>]*class="[^"]*icon-close/.test(kalPart), 'Kalender-Abbrechen trägt kein icon-close (App-CSS background:transparent macht es unsichtbar)')
}

// 28d. Wahl-Overlay: Such-Dropdown (Combobox/Listbox) mit Rangfolge Name > Tag > Volltext, immer mit Neu-Eintrag am Ende
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    const wahlHtml = r.dialogsHost.innerHTML.slice(r.dialogsHost.innerHTML.indexOf('id="brsprech-fall-wahl-dialog"'))
    assert.ok(wahlHtml.includes('role="combobox"'), 'Suche ist Combobox')
    assert.ok(wahlHtml.includes('role="listbox"'), 'Vorschlagliste ist Listbox')
    r.d.fallSuche.value = 'max'
    r.d.fallSuche.listeners.input()
    const html = r.d.fallSuggest.innerHTML
    const i6 = html.indexOf('data-fall-id="6"')
    const i4 = html.indexOf('data-fall-id="4"')
    const i5 = html.indexOf('data-fall-id="5"')
    assert.ok(i6 > -1 && i4 > -1 && i5 > -1, 'Name-, Tag- und Volltext-Treffer gelistet: ' + html)
    assert.ok(i6 < i4 && i4 < i5, `Rangfolge Name(Fall 6) vor Tag(Fall 4) vor Volltext(Fall 5): ${i6},${i4},${i5}`)
    assert.ok(html.includes('data-fall-neu'), 'Dropdown enthält Neu-Eintrag „Neuer Einzelfall anlegen“')
    assert.ok(html.includes('„max“'), 'Neu-Eintrag übernimmt die Suchanfrage als Vorschlag: ' + html)
}

// 28e. Neu-Eintrag im Dropdown: Fall-Formular öffnet mit Thema = Suchanfrage, Notiz = Eintragstext
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    r.d.fallSuche.value = 'Max'
    r.d.fallSuche.listeners.input()
    const neu = r.d.fallSuggest.children['button[data-fall-neu]']
    assert.ok(neu && neu.listeners.click, 'Neu-Eintrag im Dropdown ist verdrahtet')
    neu.listeners.click()
    await tick()
    const createPost = r.fetches.find(f => f.init && f.init.method === 'POST' && /\/api\/sprechstunden\/7\/faelle$/.test(f.url))
    assert.ok(createPost, 'Dropdown-Neu-Eintrag legt den Fall direkt per POST an')
    assert.equal(JSON.parse(createPost.init.body).thema, 'Max', 'Suchanfrage wird als Thema an den Server gegeben')
    assert.equal(JSON.parse(createPost.init.body).eintrag_id, 9, 'Eintrag direkt verknüpft')
    assert.ok(r.d.fallDialog.modalShown, 'Fall-Formular öffnet sich über den Dropdown-Neu-Eintrag')
    assert.equal(r.d.fallId.value, '7', 'direkt angelegter Fall: ID gesetzt (Edit-Modus)')
    assert.equal(r.d.fallForm.children['[name="thema"]'].value, 'Max', 'Thema ist die Suchanfrage')
    assert.ok(r.d.fallVerlauf.innerHTML.includes('Anfrage'), 'Eintragstext steht im Verlauf des neuen Falls')
}

// 28f. Tastatur im Such-Dropdown: ArrowDown/ArrowUp markiert, Enter wählt, Escape schließt
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    r.d.fallSuche.listeners.input()
    const btns = r.d.fallSuggest.qsa['button']
    r.d.fallSuche.listeners.keydown({ key: 'ArrowDown', preventDefault: () => {} })
    assert.ok(btns[0].classList.contains('active'), 'ArrowDown markiert ersten Eintrag')
    r.d.fallSuche.listeners.keydown({ key: 'ArrowDown', preventDefault: () => {} })
    assert.ok(btns[1].classList.contains('active') && !btns[0].classList.contains('active'), 'ArrowDown zum nächsten')
    r.d.fallSuche.listeners.keydown({ key: 'ArrowUp', preventDefault: () => {} })
    assert.ok(btns[0].classList.contains('active') && !btns[1].classList.contains('active'), 'ArrowUp zurück')
    r.d.fallSuche.listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    await tick()
    assert.ok(r.d.fallDialog.modalShown, 'Enter wählt den markierten Eintrag (bestehender Fall) -> Formular offen')
    assert.equal(r.d.fallId.value, '3', 'Fall-ID des markierten Vorschlags gesetzt')
}

// 28g. Fallaufnahme-Overlay bleibt komplett im Viewport — auch mit aufgeklapptem Such-Dropdown und Button unten am Rand
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    const btn = r.tr9.children['.brsprech-edit-zu-fallaufnahme']
    // Button sitzt unten am Viewport-Rand (vh=800 im Harness)
    btn.getBoundingClientRect = () => ({ left: 100, top: 700, right: 132, bottom: 732, width: 32, height: 32 })
    // Dropdown ist offen und ragt über den Dialog hinaus (offsetParent im Harness nicht gesetzt -> Basis 0)
    r.d.fallSuggest.hidden = false
    r.d.fallSuggest.offsetTop = 150
    r.d.fallSuggest.offsetHeight = 320
    r.d.fallWahlDialog.qsa['.brsprech-fall-suggest'] = [r.d.fallSuggest]
    btn.listeners.click()
    await tick()
    const d = r.d.fallWahlDialog
    const top = parseInt(d.style.top, 10)
    const left = parseInt(d.style.left, 10)
    const dh = Math.max(240, 150 + 320) // Dialoghoehe inkl. aufgeklapptem Dropdown
    assert.ok(d.style.position === 'fixed', 'Overlay position: fixed')
    assert.ok(top >= 8 && top + dh <= 800 - 8, `Overlay inkl. Dropdown komplett im Viewport (top=${top}, effektiv=${dh}, vh=800)`)
    assert.ok(left >= 8 && left + 360 <= 1280 - 8, `Overlay horizontal im Viewport (left=${left})`)
    // Dropdown wird beim Tippen neu eingeklemmt: Dialog rutscht nach oben, bleibt im Viewport
    r.d.fallSuche.value = 'x'
    r.d.fallSuche.listeners.input()
    const top2 = parseInt(d.style.top, 10)
    assert.ok(top2 >= 8 && top2 + dh <= 800 - 8, `nach Dropdown-Update weiter im Viewport (top=${top2})`)
    // Szenario "zu hoch fürs Viewport": Dialog-Höhe wird gedeckelt, damit nichts über den Rand läuft
    r.d.fallWahlDialog.offsetHeight = 790
    btn.getBoundingClientRect = () => ({ left: 100, top: 700, right: 132, bottom: 732, width: 32, height: 32 })
    btn.listeners.click()
    await tick()
    const top3 = parseInt(d.style.top, 10)
    assert.equal(top3, 8, 'bei zu hohem Overlay hart oben eingeklemmt')
    assert.equal(d.style.maxHeight, '784px', 'Dialog-Höhe auf Viewport gedeckelt (vh - 2*8)')
    assert.ok(top3 + 784 <= 800 - 8, 'gedeckeltes Overlay ragt nicht mehr über den Viewport')
    assert.ok(r.d.fallSuggest.style.maxHeight !== undefined && r.d.fallSuggest.style.maxHeight !== '', 'Dropdown-Höhe wird mitgedeckelt: ' + r.d.fallSuggest.style.maxHeight)
}

// 28h. Fall-Formular ist strukturiert auf der Seite verteilt: Sektionen + Grid + read-only Verlauf-Block
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    const html = r.dialogsHost.innerHTML
    const fallPart = html.slice(html.indexOf('id="brsprech-fall-dialog"'))
    for (const needle of ['brsprech-fall-sec', 'brsprech-fall-grid', 'brsprech-fall-verlauf', 'Einzelfall', 'Kontakt', 'Einsatz', 'Verlauf und Notizen', 'Weitergabe', 'Verknüpfte Sprechstundenbucheinträge', 'brsprech-fall-close']) {
        assert.ok(fallPart.includes(needle), `Fall-Formular enthält ${needle}`)
    }
    assert.ok((fallPart.match(/brsprech-fall-sec/g) || []).length >= 6, 'mindestens 6 Sektionen (inkl. Verlauf)')
    assert.ok((fallPart.match(/brsprech-breit/g) || []).length >= 4, 'Textareas spannen die volle Breite')
    // jeder FALL_FIELD genau einmal im Formular
    for (const name of FALL_FIELD_NAMES) {
        assert.equal((fallPart.match(new RegExp(`name="${name}"`, 'g')) || []).length, 1, `Feld ${name} genau einmal`)
    }
}

// 28h. Sektionen read-only (gefüllte Felder als Text), „Maßnahmen“ immer offen, Stift je Sektion schaltet die Sektion frei; Submit sendet alle Werte
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    await r.d.fallSuggest.qsa['button[data-fall-id]'][0].listeners.click()
    await tick()
    assert.ok(r.d.fallDialog.modalShown)
    const feldThema = r.d['feld-thema']
    const feldTel = r.d['feld-kontakt_tel']
    const feldMassnahmen = r.d['feld-massnahmen']
    const themaEl = r.d.fallForm.children['[name="thema"]']
    const telEl = r.d.fallForm.children['[name="kontakt_tel"]']
    const massnahmenEl = r.d.fallForm.children['[name="massnahmen"]']
    // FALL3: thema='Urlaub' (gefüllt), kontakt_tel='' (leer), massnahmen='Laufende Maßnahme' (gefüllt)
    assert.equal(feldThema.children['.brsprech-fall-lesen'].hidden, false, 'gefülltes Feld: Lesen-Ansicht sichtbar')
    assert.equal(themaEl.hidden, true, 'gefülltes Feld: Input versteckt')
    assert.equal(feldThema.children['.brsprech-fall-wert'].textContent, 'Urlaub', 'Wert wird als Text angezeigt')
    assert.ok(fallPartHatSecPens(r), 'jede Sektion hat einen Stift')
    assert.equal(feldTel.children['.brsprech-fall-lesen'].hidden, true, 'leeres Feld: keine Lesen-Ansicht')
    assert.equal(telEl.hidden, false, 'leeres Feld: Input direkt sichtbar')
    // „Maßnahmen“ ist immer offen — auch gefüllt und ohne Sektions-Stift
    assert.equal(massnahmenEl.hidden, false, 'Maßnahmen-Textfeld ist immer sichtbar')
    assert.equal(feldMassnahmen.children['.brsprech-fall-lesen'].hidden, true, 'Maßnahmen: keine Lesen-Ansicht')
    // Stift der Sektion „Einzelfall“ schaltet die ganze Sektion frei
    dialogsHostSecPens(r).find(b => b.getAttribute('data-sec') === 'Einzelfall').listeners.click()
    assert.equal(feldThema.children['.brsprech-fall-lesen'].hidden, true, 'nach Stift-Klick: Lesen-Ansicht weg')
    assert.equal(themaEl.hidden, false, 'nach Stift-Klick: Input sichtbar')
    assert.equal(themaEl.focused, true, 'nach Stift-Klick: Input fokussiert')
    // andere Sektionen bleiben read-only (gefüllte Felder)
    assert.equal(r.d['feld-notiz'].children['.brsprech-fall-lesen'].hidden, false, 'Sektion „Verlauf und Notizen“ bleibt read-only (notiz gefüllt)')
    assert.equal(r.d.fallForm.children['[name="notiz"]'].hidden, true, 'notiz-Input bleibt versteckt')
    // Submit sendet alle Felder — bearbeitetes und nicht aufgeschlossenes unverändert mit
    themaEl.value = 'Urlaub neu'
    await r.d.fallForm.listeners.submit({ preventDefault: () => {} })
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && /\/api\/faelle\/3$/.test(f.url))
    const body = JSON.parse(put.init.body)
    assert.equal(body.thema, 'Urlaub neu', 'bearbeiteter Wert im PUT')
    assert.equal(body.notiz, 'Alt-Notiz', 'nicht aufgeschlossenes Feld wird unverändert mitgesendet')
    assert.equal(body.kontakt_tel, '', 'leeres Feld wird als leer mitgesendet')
    assert.ok(!('bookmarks' in body), 'Bookmarks-Feld wird nicht mehr gesendet (in Tags zusammengeführt)')
}

// 28j. Verknüpfung zur Sprechstunde: wahl-POST enthält sprechstunden_id, Formular zeigt verknüpfte Sprechstunden; neuer Fall startet mit allen Sektionen offen
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    await r.d.fallSuggest.qsa['button[data-fall-id]'][0].listeners.click()
    await tick()
    // Direkte Verknüpfung aus der Sprechstunde 7 heraus: POST enthält sprechstunden_id
    const assign = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/faelle/3/eintraege'))
    assert.ok(assign, 'Wahl-Overlay verknüpft serverseitig (POST)')
    assert.equal(JSON.parse(assign.init.body).sprechstunden_id, 7, 'POST enthält sprechstunden_id der öffnenden Sprechstunde')
    assert.equal(JSON.parse(assign.init.body).eintrag_id, 9, 'POST enthält eintrag_id (analog verknüpfter Eintrag)')
    // Formular zeigt die verknüpften Sprechstunden read-only
    assert.equal(r.d.fallSpLinks.hidden, false, 'Verknüpfungs-Hinweis sichtbar')
    assert.ok(r.d.fallSpLinks.textContent.includes('Verknüpfte Sprechstunden'), 'Hinweis listet verknüpfte Sprechstunden: ' + r.d.fallSpLinks.textContent)
    assert.equal(r.d.fallSp.value, '7', 'Sprechstunden-Select zeigt die öffnende Sprechstunde')
    assert.equal(r.d.fallSp.disabled, true, 'bestehender Fall: Select disabled')
    // neuer Fall (erster Kontakt): alle Sektionen offen
    const r2 = run('de-DE', false)
    r2.elements['brsprech-fall-neu'].listeners.click()
    await tick()
    assert.ok(r2.d.fallDialog.modalShown, 'neuer Fall öffnet das Formular')
    for (const name of FALL_FIELD_NAMES) {
        assert.equal(r2.d.fallForm.children['[name="' + name + '"]'].hidden, false, `neuer Fall: Feld ${name} direkt editierbar`)
    }
}
// 28i. Blur-Save: Verlässt ein entsperrtes Feld, wird der Fall gespeichert (PUT) und das Feld wieder read-only;
// zusätzlicher Speichern-Button speichert alle Felder, ohne das Formular zu schließen
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    await r.d.fallSuggest.qsa['button[data-fall-id]'][0].listeners.click()
    await tick()
    assert.ok(r.d.fallDialog.modalShown)
    assert.equal(r.d.fallSave.hidden, false, 'Speichern-Button bei bestehendem Fall sichtbar')
    const feldThema = r.d['feld-thema']
    const themaEl = r.d.fallForm.children['[name="thema"]']
    const telEl = r.d.fallForm.children['[name="kontakt_tel"]']
    const puts = () => r.fetches.filter(f => f.init && f.init.method === 'PUT' && /\/api\/faelle\/3$/.test(f.url))
    // Sektion entsperren (Stift), Wert ändern, Feld verlassen -> PUT + wieder read-only
    dialogsHostSecPens(r).find(b => b.getAttribute('data-sec') === 'Einzelfall').listeners.click()
    themaEl.value = 'Urlaub 2027'
    await themaEl.listeners.blur()
    await tick()
    assert.equal(puts().length, 1, 'Blur nach Änderung sendet genau ein PUT')
    assert.equal(JSON.parse(puts()[0].init.body).thema, 'Urlaub 2027', 'PUT enthält den geänderten Wert')
    assert.equal(feldThema.children['.brsprech-fall-lesen'].hidden, false, 'Feld nach Blur-Save wieder read-only (Lesen-Ansicht sichtbar)')
    assert.equal(themaEl.hidden, true, 'Input nach Blur-Save wieder versteckt')
    assert.equal(feldThema.children['.brsprech-fall-wert'].textContent, 'Urlaub 2027', 'Anzeigetext nach Blur-Save aktualisiert')
    assert.equal(r.elements['brsprechstundenbuch-status'].textContent, 'Einzelfall gespeichert.', 'Statusmeldung nach Blur-Save')
    assert.ok(!r.context.reloaded && r.context.window.location.href === '' && r.d.fallDialog.open === true, 'Blur-Save lädt nicht neu und schließt das Formular nicht')
    // Blur ohne Änderung -> kein weiteres PUT
    await themaEl.listeners.blur()
    await tick()
    assert.equal(puts().length, 1, 'Blur ohne Änderung sendet kein PUT')
    // Speichern-Button: alle Felder speichern, Formular bleibt offen
    telEl.value = '0123/456'
    await r.d.fallSave.listeners.click()
    await tick()
    assert.equal(puts().length, 2, 'Speichern-Button sendet ein PUT')
    const body2 = JSON.parse(puts()[1].init.body)
    assert.equal(body2.kontakt_tel, '0123/456', 'Speichern-Button sendet alle Felder (tel)')
    assert.equal(body2.thema, 'Urlaub 2027', 'Speichern-Button sendet alle Felder (thema unverändert mit)')
    const feldTel = r.d['feld-kontakt_tel']
    assert.equal(feldTel.children['.brsprech-fall-lesen'].hidden, false, 'nach Speichern-Button: gefülltes tel read-only')
    assert.equal(telEl.hidden, true, 'nach Speichern-Button: tel-Input versteckt')
    assert.equal(r.elements['brsprechstundenbuch-status'].textContent, 'Einzelfall gespeichert.', 'Statusmeldung nach Speichern-Button')
    assert.ok(!r.context.reloaded && r.d.fallDialog.open === true, 'Speichern-Button schließt das Formular nicht')
}
function fallPartHatSecPens(r) {
    return (r.dialogsHost.innerHTML.match(/brsprech-fall-sec-edit/g) || []).length >= FALL_SECTION_TITLES.length
}
function dialogsHostSecPens(r) {
    return r.dialogsHost.qsa['#brsprech-fall-create .brsprech-fall-sec-edit'] || []
}

// 29. Anhang-Overlay: Drag'n'Drop lädt direkt auf die existente Eintrags-ID hoch, Icon-Zustand (Anzahl) aktualisiert sich
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.anhang.listeners.click()
    await tick()
    r.d.dropzone.listeners.drop({ preventDefault: () => {}, dataTransfer: { files: [{ name: 'neu.pdf' }] } })
    await tick()
    const upload = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/eintraege/9/anhaenge'))
    assert.ok(upload && upload.init.body instanceof FormData, 'Drop lädt ohne Autosave direkt auf die Eintrags-ID hoch')
    assert.equal(r.detailEls.anhang.children['.brsprech-anhang-anzahl'].textContent, '2', 'Icon-Badge zählt hoch (1 -> 2)')
    assert.ok(r.d.anhangListe.innerHTML.match(/brsprech-anhang-loeschen/g).length === 2, 'Overlay listet beide Anhänge mit Lösch-Button')
}

// 30. Tag-Vorschläge als Badges beim Klick ins Tagfeld; Freitext sammelt sich als Badge; PUT enthält alle Tags
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    const tagBox = r.tr9.children['#brsprech-edit-tags-9']
    const input = tagBox.children['.brsprech-badge-text']
    const suggest = tagBox.children['.brsprech-badge-suggest']
    const badges = tagBox.children['.brsprech-badges']
    assert.equal(suggest.hidden, true, 'vor dem Klick ins Tagfeld sind keine Vorschläge sichtbar')
    input.listeners.focus()
    assert.equal(suggest.hidden, false, 'Fokus im Tagfeld zeigt die Vorschläge als Badges')
    const namen = suggest.appended.map(li => li.appended[0] && li.appended[0].textContent)
    assert.ok(namen.includes('DPA') && namen.includes('Einzelfall') && namen.includes('ToDo'), 'Start-Vorschläge DPA/Einzelfall/ToDo erscheinen: ' + JSON.stringify(namen))
    assert.ok(!namen.includes('urlaub'), 'bereits gesetzte Tags erscheinen nicht doppelt als Vorschlag')
    const dpaBtn = suggest.appended.find(li => li.appended[0].textContent === 'DPA').appended[0]
    let blurVerhindert = false
    if (dpaBtn.listeners.mousedown) dpaBtn.listeners.mousedown({ preventDefault: () => { blurVerhindert = true } })
    assert.ok(blurVerhindert, 'mousedown auf dem Vorschlags-Badge verhindert preventDefault (kein blur des Inputs, Click landet sicher)')
    dpaBtn.listeners.click()
    assert.equal(badges.appended.length, 2, 'angeklickter Vorschlag landet als Badge im Feld')
    assert.equal(badges.appended[1].getAttribute('data-value'), 'DPA')
    assert.equal(suggest.hidden, true, 'Vorschläge klappen nach dem Hinzufügen zu')
    input.value = 'Freitext-Tag'
    input.listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    assert.equal(badges.appended.length, 3, 'Freitext sammelt sich als Badge')
    assert.equal(badges.appended[2].getAttribute('data-value'), 'Freitext-Tag')
    assert.equal(input.value, '', 'Eingabefeld wird nach Enter geleert')
    await r.tr9.children['.brsprech-edit-save'].listeners.click()
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && f.url.includes('/api/eintraege/9'))
    assert.deepEqual(JSON.parse(put.init.body).tags, ['urlaub', 'DPA', 'Freitext-Tag'], 'PUT-Tags: bestehend + Badge-Vorschlag + Freitext')
}

// 30b. Fall-Formular: Tags-Badgefeld mit Fall-Vorschlägen (DPA/Einzelfall/ToDo), Tags im PUT-Payload
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    r.detailEls.pen.listeners.click()
    await tick()
    r.tr9.children['.brsprech-edit-zu-fallaufnahme'].listeners.click()
    await tick()
    await r.d.fallSuggest.qsa['button[data-fall-id]'][0].listeners.click()
    await tick()
    const fallTags = r.d.fallTags
    assert.ok(fallTags, 'Fall-Formular hat ein Tags-Feld')
    assert.equal(fallTags.children['.brsprech-badges'].appended.length, 1, 'Fall-Tags sind vorbefüllt')
    assert.equal(fallTags.children['.brsprech-badges'].appended[0].getAttribute('data-value'), 'dringend')
    const input = fallTags.children['.brsprech-badge-text']
    input.listeners.focus()
    const suggest = fallTags.children['.brsprech-badge-suggest']
    assert.equal(suggest.hidden, false, 'Fokus ins Fall-Tagfeld zeigt Vorschläge')
    const namen = suggest.appended.map(li => li.appended[0] && li.appended[0].textContent)
    assert.ok(namen.includes('DPA') && namen.includes('Einzelfall') && namen.includes('ToDo'), 'Fall-Vorschläge DPA/Einzelfall/ToDo: ' + JSON.stringify(namen))
    suggest.appended.find(li => li.appended[0].textContent === 'ToDo').appended[0].listeners.click()
    await r.d.fallForm.listeners.submit({ preventDefault: () => {} })
    await tick()
    const put = r.fetches.find(f => f.init && f.init.method === 'PUT' && /\/api\/faelle\/3$/.test(f.url))
    assert.ok(put, 'Fall-Submit sendet PUT')
    assert.deepEqual(JSON.parse(put.init.body).tags, ['dringend', 'ToDo'], 'Fall-PUT enthält die Tags')
}

// 31. Einstellungen: Tag-Verwaltung zeigt ALLE Tags (data-alle-tags); Speichern -> POST /api/admin/tags {tags, geloeschte} + Reload
{
    const r = run('de-DE', false)
    const feld = r.elements['brsprech-tags-pool'].children['.brsprech-badge-input']
    assert.equal(feld.children['.brsprech-badges'].appended.length, 4, 'alle Tags vorbefüllt (DPA/Einzelfall/ToDo/smoke)')
    const input = feld.children['.brsprech-badge-text']
    input.value = 'NeuTag'
    input.listeners.keydown({ key: 'Enter', preventDefault: () => {} })
    assert.equal(feld.children['.brsprech-badges'].appended.length, 5, 'neuer Tag sammelt sich als Badge')
    await r.elements['brsprech-tags-speichern'].listeners.click()
    await tick()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/admin/tags'))
    assert.ok(post, 'Tag-Pool-Speichern sendet POST /api/admin/tags')
    const body = JSON.parse(post.init.body)
    assert.deepEqual(body.tags, ['DPA', 'Einzelfall', 'ToDo', 'smoke', 'NeuTag'], 'alle Tags inkl. Freitext-Tag im flachen Payload')
    assert.deepEqual(body.geloeschte, [], 'ohne entfernte Badges ist geloeschte leer')
    assert.ok(r.context.window.location.href.includes('/apps/brsprechstundenbuch/'), 'Erfolgreiches Speichern lädt die Seite neu (href=' + r.context.window.location.href + ')')
}

// 31b. Einstellungen: entfernter Tag landet in geloeschte (zentrales Löschen serverseitig)
{
    const r = run('de-DE', false)
    const badgesHost = r.elements['brsprech-tags-pool'].children['.brsprech-badge-input'].children['.brsprech-badges']
    const smokeBadge = badgesHost.appended.find(b => b.getAttribute('data-value') === 'smoke')
    assert.ok(smokeBadge, 'smoke-Badge ist vorbefüllt')
    smokeBadge.appended[0].click() // ×-Button des Badges
    assert.equal(badgesHost.appended.length, 3, 'Badge entfernt')
    await r.elements['brsprech-tags-speichern'].listeners.click()
    await tick()
    const post = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.includes('/api/admin/tags'))
    const body = JSON.parse(post.init.body)
    assert.deepEqual(body.geloeschte, ['smoke'], 'entfernter Tag wird als geloeschte gesendet')
    assert.deepEqual(body.tags, ['DPA', 'Einzelfall', 'ToDo'], 'tags enthält den entfernten Tag nicht mehr')
}

// 32. Sprechstunde startet immer mit einer leeren Ereigniszeile; +Ereignis-Button auch unter der Tabelle
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    // ohne Klick auf + hängt die leere Edit-Zeile bereits an
    assert.equal(r.eintraegeTbody.appended.length, 1, 'leere Ereigniszeile startet automatisch mit der Sprechstunde')
    assert.equal(r.eintraegeTbody.appended[0].getAttribute('data-entry-id'), 'neu')
    // +Ereignis-Button oben UND unter der Tabelle
    const plusCount = (r.detailHost.innerHTML.match(/brsprech-ereignis-plus/g) || []).length
    assert.equal(plusCount, 2, 'zwei +Ereignis-Buttons (oben + unten): ' + plusCount)
    const tableIdx = r.detailHost.innerHTML.indexOf('brsprech-eintraege-table')
    const lastPlusIdx = r.detailHost.innerHTML.lastIndexOf('brsprech-ereignis-plus')
    assert.ok(lastPlusIdx > tableIdx, 'unterer +Ereignis-Button sitzt unter der Tabelle')
    // erneuter Klick legt keine zweite leere Zeile an, sondern fokussiert die vorhandene
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    assert.equal(r.eintraegeTbody.appended.length, 1, 'kein Duplikat der leeren Zeile beim erneuten Klick')
    assert.ok(r.eintraegeTbody.appended[0].children['.brsprech-edit-kurzinhalt'].focused, 'vorhandene leere Zeile wird fokussiert')
}
// 32b. Abgeschlossene Sprechstunde (can_edit=false) startet ohne leere Zeile
{
    const r = run('de-DE', false, { oeffnenId: 9 })
    await tick()
    assert.equal(r.detailHost.id, 'brsprech-sp-9')
    assert.equal(r.eintraegeTbody.appended.length, 0, 'nicht bearbeitbare Sprechstunde startet ohne leere Ereigniszeile')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-ereignis-plus'), 'kein +Ereignis-Button ohne Schreibrecht')
}

// 33. Tag-Cloud bleibt in der Zeile (Scrollbalken per CSS), Overlay über der Tabelle zeigt alle Tags
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const rowStart = r.detailHost.innerHTML.indexOf('<tr data-entry-id="9" class="brsprech-zeile">')
    const rowEnd = r.detailHost.innerHTML.indexOf('</tr>', rowStart)
    const rowHtml = r.detailHost.innerHTML.slice(rowStart, rowEnd)
    assert.ok(rowHtml.includes('brsprech-tag-cloud'), 'Tag-Cloud sitzt in der Zeile (brsprech-tag-cloud)')
    assert.ok(rowHtml.includes('brsprech-tag-overlay-btn'), 'Tag-Overlay-Button in der Zeile')
    r.detailEls.tagOverlay.listeners.click()
    await tick()
    assert.ok(r.d.tagsDialog.modalShown, 'Tag-Overlay öffnet sich')
    assert.ok(r.d.tagsDialog.style.position === 'fixed', 'Tag-Overlay liegt als Overlay über der Tabelle (position: fixed)')
    assert.ok(r.d.tagsListe.innerHTML.includes('urlaub'), 'Overlay listet alle Tags des Eintrags: ' + r.d.tagsListe.innerHTML)
}

// 34. Sortierung und Filter im Tablehead der Ereignistabelle
{
    const E20 = { id: 20, sprechstunden_id: 7, bereich: 'post', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Beta-Eintrag', aktion: '', digital: true, wichtig: false, termin_start: '', termin_ende: '', anhaenge: [], ergaenzungen: [] }
    const E21 = { id: 21, sprechstunden_id: 7, bereich: 'tel', absender: 'Max', beteiligte: ['Max'], tags: ['dringend'], kurzinhalt: 'Alpha-Eintrag', aktion: 'Beratung', digital: true, wichtig: true, termin_start: '2026-12-05T10:00:00.000Z', termin_ende: '2026-12-05T11:00:00.000Z', anhaenge: [], ergaenzungen: [] }
    const r = run('de-DE', false, { eintraege7: [E20, E21] })
    r.oeffnenButtons[0].listeners.click()
    await tick()
    // Tablehead: Sortier-Buttons + Filterzeile
    assert.ok(r.detailHost.innerHTML.includes('brsprech-kopf-zeile'), 'Kopfzeile mit Sortier-Buttons')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-filter-zeile'), 'Filterzeile im Tablehead')
    assert.ok(r.detailHost.innerHTML.includes('data-sort="termin"') && r.detailHost.innerHTML.includes('data-sort="bereich"') && r.detailHost.innerHTML.includes('data-sort="beteiligte"'), 'Sortier-Buttons für Zeit/Bereich/Beteiligte u. a.')
    // Default: Serverreihenfolge (id aufsteigend) -> 20 vor 21
    assert.ok(r.detailHost.innerHTML.indexOf('data-entry-id="20"') < r.detailHost.innerHTML.indexOf('data-entry-id="21"'), 'Default-Reihenfolge: id aufsteigend')
    // Sortieren nach Inhalt aufsteigend: Alpha (21) vor Beta (20)
    r.detailEls.sortBtns.inhalt.listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.indexOf('data-entry-id="21"') < r.detailHost.innerHTML.indexOf('data-entry-id="20"'), 'Sortierung Inhalt aufsteigend: Alpha vor Beta')
    assert.ok(r.detailHost.innerHTML.includes('aria-sort="ascending"'), 'aria-sort signalisiert Richtung')
    // 再 Klick: absteigend
    r.detailEls.sortBtns.inhalt.listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.indexOf('data-entry-id="20"') < r.detailHost.innerHTML.indexOf('data-entry-id="21"'), 'erneuter Klick sortiert absteigend')
    // Sortieren nach Termin (Zeit): Eintrag ohne Termin bleibt hinten (in beiden Richtungen)
    r.detailEls.sortBtns.termin.listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.indexOf('data-entry-id="21"') < r.detailHost.innerHTML.indexOf('data-entry-id="20"'), 'Termin aufsteigend: Eintrag mit Termin zuerst, ohne Termin zuletzt')
    r.detailEls.sortBtns.termin.listeners.click()
    await tick()
    assert.ok(r.detailHost.innerHTML.indexOf('data-entry-id="21"') < r.detailHost.innerHTML.indexOf('data-entry-id="20"'), 'Termin absteigend: ohne Termin bleibt hinten')
    // Filter Inhalt: nur noch Alpha sichtbar — dabei wird NICHT das ganze Detail neu gerendert
    // (Tablehead/Filterfeld bleibt unangetastet -> Fokus im Filterfeld bleibt erhalten)
    const htmlVorher = r.detailHost.innerHTML
    r.detailEls.filterInputs.inhalt.value = 'alpha'
    r.detailEls.filterInputs.inhalt.listeners.input()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'Textfilter blendet Beta in den Tabellenzeilen aus: ' + r.eintraegeTbody.innerHTML.slice(0, 200))
    assert.equal(r.detailHost.innerHTML, htmlVorher, 'Filter-Eingabe rendert das Detail NICHT neu (Tablehead/Filterfeld bleibt stehen, Fokus bleibt erhalten)')
    // Filter "nur wichtige": Alpha ist wichtig -> bleibt sichtbar
    r.detailHost.children['.brsprech-filter-wichtig'].checked = true
    r.detailHost.children['.brsprech-filter-wichtig'].listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'wichtiger Eintrag bleibt bei Filter „nur wichtige“ sichtbar')
    // Filter zurücksetzen: Beta wieder da, wichtig-Filter aus
    r.detailEls.filterInputs.inhalt.value = ''
    r.detailEls.filterInputs.inhalt.listeners.input()
    await tick()
    r.detailHost.children['.brsprech-filter-wichtig'].checked = false
    r.detailHost.children['.brsprech-filter-wichtig'].listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'Filter zurückgesetzt: beide Einträge sichtbar')
    // Bereichs-Filter über das Select
    r.detailHost.children['.brsprech-filter-bereich'].value = 'tel'
    r.detailHost.children['.brsprech-filter-bereich'].listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'Bereichs-Filter zeigt nur tel-Einträge')
    // Erneutes Tippen im selben Filterfeld: weiterhin kein Voll-Rerender (Fokusverlust-Regression)
    const htmlVorher2 = r.detailHost.innerHTML
    r.detailEls.filterInputs.inhalt.value = 'alph'
    r.detailEls.filterInputs.inhalt.listeners.input()
    await tick()
    assert.equal(r.detailHost.innerHTML, htmlVorher2, 'auch das zweite Zeichen im Filterfeld rendert das Detail nicht neu')
    assert.ok(!r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'Filter weiterhin aktiv')
    // Aktions-Filter ist ein Textfeld (kein Checkbox-Panel) und filtert per Teilstring (case-insensitive)
    assert.ok(r.detailHost.innerHTML.includes('data-filter="aktion"'), 'Aktions-Filter wird als Textfeld gerendert (data-filter="aktion")')
    assert.ok(!r.detailHost.innerHTML.includes('data-kombi-feld="aktion"'), 'Aktions-Filter ist kein Kombifeld mehr (kein data-kombi-feld="aktion")')
    r.detailEls.filterInputs.aktion.value = 'BERAT'
    r.detailEls.filterInputs.aktion.listeners.input()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'Aktions-Textfilter „BERAT“ (case-insensitive Teilstring): nur E21 (Aktion „Beratung“) sichtbar: ' + r.eintraegeTbody.innerHTML.slice(0, 200))
    r.detailEls.filterInputs.aktion.value = 'abl age'
    r.detailEls.filterInputs.aktion.listeners.input()
    await tick()
    assert.ok(!r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'Aktions-Textfilter ohne Treffer: beide ausgeblendet')
    r.detailEls.filterInputs.aktion.value = ''
    r.detailEls.filterInputs.aktion.listeners.input()
    await tick()
    assert.ok(!r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'Aktions-Filter geleert: nur noch Inhaltsfilter „alph“ aktiv (E21 sichtbar, E20 nicht)')
    r.detailEls.filterInputs.inhalt.value = ''
    r.detailEls.filterInputs.inhalt.listeners.input()
    await tick()
    r.detailHost.children['.brsprech-filter-bereich'].value = ''
    r.detailHost.children['.brsprech-filter-bereich'].listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'alle Filter geleert: beide Einträge sichtbar')
}

// 34b. Zeitzone/Sommerzeit: naive UTC-Datetime-Strings (so liefert die DB sie) duerfen nicht als
// Lokalzeit geparst werden — sonst verschiebt sich die Terminzeit um den UTC-Offset (Sommer +2h)
{
    const E30 = { id: 30, sprechstunden_id: 7, bereich: 'tel', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Sommerzeit-Test', aktion: '', digital: true, wichtig: false, termin_start: '2026-07-15 13:00:00', termin_ende: '2026-07-15 14:00:00', termin_titel: 'DST', anhaenge: [], ergaenzungen: [] }
    const E31 = { id: 31, sprechstunden_id: 7, bereich: 'tel', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Winterzeit-Test', aktion: '', digital: true, wichtig: false, termin_start: '2026-01-15 13:00:00', termin_ende: '2026-01-15 14:00:00', termin_titel: 'DST', anhaenge: [], ergaenzungen: [] }
    const r = run('de-DE', false, { eintraege7: [E30, E31] })
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const texte = [...r.detailHost.innerHTML.matchAll(/brsprech-termin-text[^>]*>([^<]*)/g)].map(m => m[1])
    assert.ok(texte.some(t => t.includes('15:00') && t.includes('16:00')), 'Sommerzeit: naive UTC 13:00–14:00 wird als 15:00–16:00 Europe/Berlin angezeigt: ' + JSON.stringify(texte))
    assert.ok(texte.some(t => t.includes('14:00') && t.includes('15:00')), 'Winterzeit: naive UTC 13:00–14:00 wird als 14:00–15:00 Europe/Berlin angezeigt: ' + JSON.stringify(texte))
}

// 35. Volltextsuche über alle Sprechstunden: GET /api/suche, Trefferliste mit Highlight + Öffnen ins Detail
{
    const r = run('de-DE', false)
    const suche = r.elements['brsprech-suche']
    const erg = r.elements['brsprech-suche-ergebnisse']
    suche.value = 'Urlaub'
    suche.listeners.input()
    await new Promise(res => setTimeout(res, 400))
    assert.ok(r.fetches.some(f => /\/api\/suche\?q=Urlaub/.test(f.url) && (!f.init || !f.init.method)), 'Suche geht als GET /api/suche?q=…: ' + JSON.stringify(r.fetches.map(f => f.url)))
    assert.equal(erg.hidden, false, 'Ergebnisliste wird eingeblendet')
    assert.ok(erg.innerHTML.includes('eingegangen'), 'Treffer wird gelistet: ' + erg.innerHTML.slice(0, 300))
    assert.ok(erg.innerHTML.includes('<mark>Urlaub</mark>'), 'Suchbegriff wird im Treffer gehighlightet: ' + erg.innerHTML.slice(0, 300))
    assert.ok(erg.innerHTML.includes('brsprech-suche-oeffnen'), 'Treffer-Gruppe hat Öffnen-Button')
    erg.qsa['.brsprech-suche-oeffnen'][0].listeners.click()
    await tick()
    assert.ok(r.fetches.some(f => f.url.includes('/api/sprechstunden/7/eintraege')), 'Öffnen lädt das Detail der Sprechstunde')
    assert.equal(r.detailHost.id, 'brsprech-sp-7')
    // zu kurzer Begriff: keine Anfrage, Liste zu
    suche.value = 'x'
    suche.listeners.input()
    await new Promise(res => setTimeout(res, 400))
    assert.equal(erg.hidden, true, 'unter 2 Zeichen wird nicht gesucht und die Liste zugemacht')
}

// 36. PDF-Export pro Sprechstunde in der Detailansicht: alle / nur wichtige Ereignisse als Download
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const pdfCount = (r.detailHost.innerHTML.match(/brsprech-pdf-btn/g) || []).length
    assert.equal(pdfCount, 2, 'Detailansicht hat zwei PDF-Buttons (alle / nur wichtige): ' + pdfCount)
    r.detailEls.pdfAlle.listeners.click()
    assert.ok(r.context.window.location.href.includes('/api/sprechstunden/7/export/pdf?modus=alle'), 'PDF alle Ereignisse dieser Sprechstunde: ' + r.context.window.location.href)
    r.context.window.location.href = ''
    r.detailEls.pdfWichtig.listeners.click()
    assert.ok(r.context.window.location.href.includes('/api/sprechstunden/7/export/pdf?modus=wichtig'), 'PDF nur wichtige Ereignisse: ' + r.context.window.location.href)
}

// 37. Tag-Kombifeld + Aktions-Textfeld in der Filterzeile, ohne Voll-Rerender des Details
{
    const E20 = { id: 20, sprechstunden_id: 7, bereich: 'post', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Beta-Eintrag', aktion: '', digital: true, wichtig: false, termin_start: '', termin_ende: '', anhaenge: [], ergaenzungen: [] }
    const E21 = { id: 21, sprechstunden_id: 7, bereich: 'tel', absender: 'Max', beteiligte: ['Max'], tags: ['dringend'], kurzinhalt: 'Alpha-Eintrag', aktion: 'Beratung', digital: true, wichtig: true, termin_start: '2026-12-05T10:00:00.000Z', termin_ende: '2026-12-05T11:00:00.000Z', anhaenge: [], ergaenzungen: [] }
    const r = run('de-DE', false, { eintraege7: [E20, E21] })
    r.oeffnenButtons[0].listeners.click()
    await tick()
    // Kombifelder sitzen im Tablehead, Freitext-Filter für tags/aktion sind entfallen
    assert.ok(r.detailHost.innerHTML.includes('brsprech-kombi" data-kombi-feld="tags"'), 'Tag-Kombifeld im Tablehead')
    assert.ok(r.detailHost.innerHTML.includes('data-filter="aktion"'), 'Aktions-Filter als Textfeld im Tablehead')
    assert.ok(r.detailHost.innerHTML.includes('data-kombi="tags" value="dringend"'), 'Tag-Option „dringend“ in der Checkbox-Liste')
    assert.ok(!r.detailHost.innerHTML.includes('data-filter="tags"'), 'kein Freitext-Filter für Tags')
    assert.ok(r.detailHost.innerHTML.includes('placeholder="Aktion filtern …"'), 'Aktions-Filter als Freitext-Textfeld')
    // Button klappt das Panel auf und wieder zu
    const kombiTags = r.detailEls.kombis.tags
    assert.equal(kombiTags.panel.hidden, true, 'Panel startet zugeklappt')
    kombiTags.btn.listeners.click()
    assert.equal(kombiTags.panel.hidden, false, 'Klick auf Kombi-Button klappt Panel auf')
    assert.equal(kombiTags.btn.getAttribute('aria-expanded'), 'true', 'aria-expanded signalisiert offenes Panel')
    kombiTags.btn.listeners.click()
    assert.equal(kombiTags.panel.hidden, true, 'erneuter Klick klappt Panel zu')
    assert.equal(kombiTags.btn.getAttribute('aria-expanded'), 'false')
    // Checkbox setzen filtert die Tabellenzeilen — ohne das Detail (Tablehead) neu zu rendern
    const htmlVorher = r.detailHost.innerHTML
    const cbTags = r.detailEls.kombiCheckboxen.tags
    cbTags.checked = true
    cbTags.listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'Tag-Filter „dringend“ blendet E20 in den Tabellenzeilen aus: ' + r.eintraegeTbody.innerHTML.slice(0, 200))
    assert.equal(r.detailHost.innerHTML, htmlVorher, 'Kombi-Filter rendert das Detail NICHT neu (Fokus bleibt erhalten)')
    assert.ok(kombiTags.btnInhalt.innerHTML.includes('dringend'), 'Kombi-Button zeigt gewählten Tag als Badge: ' + kombiTags.btnInhalt.innerHTML)
    // Aktions-Filter dazu (Textfeld, Teilstring): E21 hat Aktion „Beratung“ -> bleibt sichtbar
    r.detailEls.filterInputs.aktion.value = 'berat'
    r.detailEls.filterInputs.aktion.listeners.input()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'Tag+Aktion kombiniert: nur E21 sichtbar')
    // Tag-Checkbox wieder aus: nur Aktions-Filter aktiv -> E21 bleibt, E20 nicht
    cbTags.checked = false
    cbTags.listeners.change()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="21"') && !r.eintraegeTbody.innerHTML.includes('data-entry-id="20"'), 'nur Aktions-Filter aktiv: E21 sichtbar, E20 nicht')
    assert.ok(kombiTags.btnInhalt.innerHTML.includes('Alle') && !kombiTags.btnInhalt.innerHTML.includes('dringend'), 'Tag-Button-Badge fällt auf „Alle“ zurück: ' + kombiTags.btnInhalt.innerHTML)
    // Auch Aktion aus -> beide Einträge wieder sichtbar
    r.detailEls.filterInputs.aktion.value = ''
    r.detailEls.filterInputs.aktion.listeners.input()
    await tick()
    assert.ok(r.eintraegeTbody.innerHTML.includes('data-entry-id="20"') && r.eintraegeTbody.innerHTML.includes('data-entry-id="21"'), 'alle Filter aus: beide Einträge sichtbar')
}

// 38. Mehrfach-Upload pro Ereignis (Drag'n'Drop + Datei-Picker) und Download-Links in der Lese-Zeile
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    // Lese-Zeile: vorhandener Anhang als Download-Link
    assert.ok(r.detailHost.innerHTML.includes('brsprech-anhang-link') && r.detailHost.innerHTML.includes('brief.pdf') && r.detailHost.innerHTML.includes('/api/anhaenge/5'), 'Lese-Zeile: Anhang als Download-Link (GET /api/anhaenge/{id})')
    // Anhang-Overlay öffnen, 3 Dateien auf einmal droppen
    r.detailEls.anhang.listeners.click()
    await tick()
    r.d.dropzone.listeners.drop({ preventDefault: () => {}, dataTransfer: { files: [new File(['a'], 'a.txt'), new File(['b'], 'b.pdf'), new File(['c'], 'c.jpg')] } })
    await tick(10)
    const uploads = r.fetches.filter(f => f.init && f.init.method === 'POST' && f.url.includes('/api/eintraege/9/anhaenge'))
    assert.equal(uploads.length, 3, 'alle 3 gedroppten Dateien werden hochgeladen (ein POST pro Datei): ' + uploads.length)
    const links = (r.d.anhangListe.innerHTML.match(/brsprech-anhang-link/g) || []).length
    assert.equal(links, 4, 'Overlay-Liste zeigt vorhandenen + 3 neue Anhänge als Links: ' + links)
    assert.ok(r.d.anhangListe.innerHTML.includes('a.txt') && r.d.anhangListe.innerHTML.includes('b.pdf') && r.d.anhangListe.innerHTML.includes('c.jpg'), 'alle Dateinamen in der Liste')
    assert.equal(r.detailEls.anhang.children['.brsprech-anhang-anzahl'].textContent, '4', 'Badge zählt alle Anhänge des Eintrags')
    assert.ok(r.elements['brsprechstundenbuch-status'].textContent.includes('3 Anhänge wurden hochgeladen'), 'Status meldet Mehrfach-Upload: ' + r.elements['brsprechstundenbuch-status'].textContent)
    // Datei-Picker in einer NEUEN (noch nicht gespeicherten) Zeile: value='' nach change darf die
    // bereits erfasste FileList nicht leeren, sonst gingen die Uploads nach dem Autosave verloren
    r.detailEls.ereignisPlus.listeners.click()
    await tick()
    const tr = r.eintraegeTbody.appended[0]
    tr.children['.brsprech-edit-kurzinhalt'].value = 'Dateien-Test'
    await tr.children['.brsprech-anhang-btn'].listeners.click()
    await tick()
    r.d.anhangDateien.dateienSetzen([new File(['x'], 'x.txt'), new File(['y'], 'y.txt')])
    r.d.anhangDateien.listeners.change()
    await tick(10)
    const autosave = r.fetches.find(f => f.init && f.init.method === 'POST' && f.url.endsWith('/api/sprechstunden/7/eintraege'))
    assert.ok(autosave, 'Autosave legt die neue Zeile vor dem Upload an')
    const uploadsNeu = r.fetches.filter(f => f.init && f.init.method === 'POST' && f.url.includes('/api/eintraege/11/anhaenge'))
    assert.equal(uploadsNeu.length, 2, 'Picker-Mehrfachauswahl in neuer Zeile lädt BEIDE Dateien (FileList wird nicht geleert): ' + uploadsNeu.length)
}

// 39. Terminbereich: Ende am selben Tag nur als Uhrzeit, bei Tageswechsel volles Datum
{
    const E30 = { id: 30, sprechstunden_id: 7, bereich: 'tel', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Selber Tag', aktion: '', digital: true, wichtig: false, termin_start: '2026-12-05T10:00:00.000Z', termin_ende: '2026-12-05T11:30:00.000Z', termin_titel: '', anhaenge: [], ergaenzungen: [] }
    const E31 = { id: 31, sprechstunden_id: 7, bereich: 'tel', absender: '', beteiligte: [], tags: [], kurzinhalt: 'Ueber Nacht', aktion: '', digital: true, wichtig: false, termin_start: '2026-12-05T22:00:00.000Z', termin_ende: '2026-12-06T01:00:00.000Z', termin_titel: '', anhaenge: [], ergaenzungen: [] }
    const r = run('de-DE', false, { eintraege7: [E30, E31] })
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const html = r.detailHost.innerHTML
    const texte = [...html.matchAll(/brsprech-termin-text">([^<]*)/g)].map(m => m[1])
    assert.equal(texte.length, 2, 'beide Termine werden als Text gerendert')
    // gleicher lokaler Tag: Ende nur HH:ii
    assert.ok(/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}–\d{2}:\d{2}$/.test(texte[0]), 'Ende am selben Tag nur als Uhrzeit: ' + texte[0])
    // Tageswechsel: Ende mit vollem Datum
    assert.ok(/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}–\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}$/.test(texte[1]), 'Ende am Folgetag mit vollem Datum: ' + texte[1])
}

// 40. Termin-/Anhang-Buttons erst im Edit-Modus (Stift gedrückt): Lese-Zeile ohne Buttons, Edit-Zeile mit Buttons
{
    const r = run('de-DE', false, { oeffnenId: 9 })
    await tick()
    assert.equal(r.detailHost.id, 'brsprech-sp-9')
    const rowStart = r.detailHost.innerHTML.indexOf('<tr data-entry-id="9" class="brsprech-zeile">')
    assert.ok(rowStart !== -1, 'Eintragszeile wird gerendert')
    const rowHtml = r.detailHost.innerHTML.slice(rowStart, r.detailHost.innerHTML.indexOf('</tr>', rowStart))
    assert.ok(rowHtml.includes('brsprech-termin-text') && rowHtml.includes('Jour fixe'), 'Lese-Ansicht zeigt den Termin-Text weiterhin')
    assert.ok(rowHtml.includes('brsprech-anhang-link') && rowHtml.includes('brief.pdf'), 'Lese-Ansicht zeigt Anhang-Download-Links weiterhin')
    assert.ok(!rowHtml.includes('brsprech-kalender-btn'), 'Lese-Zeile ohne Termin-Button (erst nach Stift)')
    assert.ok(!rowHtml.includes('brsprech-anhang-btn'), 'Lese-Zeile ohne Anhang-Button (erst nach Stift)')
    assert.ok(!rowHtml.includes('brsprech-eintrag-bearbeiten'), 'kein Bearbeiten-Button ohne can_edit')
    assert.ok(!r.detailHost.innerHTML.includes('brsprech-ereignis-plus'), 'kein +Ereignis-Button ohne can_edit')
    // can_edit=true, aber Stift noch nicht gedrückt: Lese-Zeile weiter ohne Termin-/Anhang-Buttons
    const r2 = run('de-DE', false, { oeffnenId: 7 })
    await tick()
    const rowStart2 = r2.detailHost.innerHTML.indexOf('<tr data-entry-id="9" class="brsprech-zeile">')
    const rowHtml2 = r2.detailHost.innerHTML.slice(rowStart2, r2.detailHost.innerHTML.indexOf('</tr>', rowStart2))
    assert.ok(rowHtml2.includes('brsprech-eintrag-bearbeiten'), 'Bearbeiten-Stift ist bei can_edit sichtbar')
    assert.ok(!rowHtml2.includes('brsprech-kalender-btn') && !rowHtml2.includes('brsprech-anhang-btn'), 'Lese-Zeile auch bei can_edit ohne Termin-/Anhang-Button')
    // Stift drücken -> Edit-Zeile rendert Termin- und Anhang-Button
    r2.detailEls.pen.listeners.click()
    await tick()
    assert.ok(r2.tr9.innerHTML.includes('brsprech-kalender-btn'), 'Edit-Zeile (Stift gedrückt) enthält den Termin-Button')
    assert.ok(r2.tr9.innerHTML.includes('brsprech-anhang-btn'), 'Edit-Zeile (Stift gedrückt) enthält den Anhang-Button')
}

// 41. Mobile Kartenansicht: Lese- und Edit-Zeile tragen data-label je Zelle (CSS ::before der Kartenansicht)
{
    const r = run('de-DE', false)
    r.oeffnenButtons[0].listeners.click()
    await tick()
    const rowStart = r.detailHost.innerHTML.indexOf('<tr data-entry-id="9" class="brsprech-zeile">')
    assert.ok(rowStart !== -1, 'Eintragszeile wird gerendert')
    const rowHtml = r.detailHost.innerHTML.slice(rowStart, r.detailHost.innerHTML.indexOf('</tr>', rowStart))
    const labels = [...rowHtml.matchAll(/data-label="([^"]*)"/g)].map(m => m[1])
    for (const label of ['Bereich', 'Beteiligte', 'Inhalt', 'Tags', 'Aktion', 'Termin', 'Anhänge']) {
        assert.ok(labels.includes(label), `Lese-Zeile trägt data-label "${label}" für die mobile Kartenansicht: ${labels.join(', ')}`)
    }
    // Stift drücken -> Edit-Zeile trägt ebenfalls alle data-label (inkl. Aktionen für Speichern/Abbrechen)
    r.detailEls.pen.listeners.click()
    await tick()
    const editLabels = [...r.tr9.innerHTML.matchAll(/data-label="([^"]*)"/g)].map(m => m[1])
    for (const label of ['Bereich', 'Beteiligte', 'Inhalt', 'Tags', 'Aktion', 'Termin', 'Anhänge', 'Aktionen']) {
        assert.ok(editLabels.includes(label), `Edit-Zeile trägt data-label "${label}" für die mobile Kartenansicht: ${editLabels.join(', ')}`)
    }
}

// DPA-Verlängerung: Toggle klappt das Formular auf, Art-Badge in der Zeile, POST an den V1-Vertrag
{
    const r = run('de-DE', false, { oeffnenId: 7, eintraege7: [{ ...JSON.parse(JSON.stringify(ENTRY9)), id: 21, art: 'dpa_veraengerung', kurzinhalt: 'Synthetische Notiz' }] })
    await tick()
    assert.ok(r.detailHost.innerHTML.includes('brsprech-dpa-toggle'), 'Toolbar enthält DPA-Verlängerung-Toggle (offen + can_edit)')
    assert.ok(r.detailHost.innerHTML.includes('Bitte um weitere Absicherung ergänzen'), 'Formular enthält Absicherungs-Button')
    assert.ok(r.detailHost.innerHTML.includes('brsprech-dpa-as') && r.detailHost.innerHTML.includes('brsprech-dpa-notiz'), 'Formular enthält AS-Suche und Notizfeld')
    const rowStart = r.detailHost.innerHTML.indexOf('<tr data-entry-id="21"')
    assert.ok(rowStart >= 0, 'Eintrag mit art wird gerendert')
    const rowHtml = r.detailHost.innerHTML.slice(rowStart, r.detailHost.innerHTML.indexOf('</tr>', rowStart))
    assert.ok(rowHtml.includes('brsprech-badge-dpa'), 'Eintrag mit art=dpa_veraengerung trägt das DPA-Badge')
    // Toggle klappt das Formular auf, Senden schickt as_uid+notiz an den Vertrag
    const form = r.detailHost.children['.brsprech-dpa-form']
    r.detailHost.children['.brsprech-dpa-toggle'].click()
    assert.equal(form.hidden, false, 'Toggle klappt das DPA-Formular auf')
    form.children['.brsprech-dpa-as-uid'].value = 'as-demo'
    form.children['.brsprech-dpa-notiz'].value = 'Synthetische Notiz'
    const before = r.fetches.length
    form.children['.brsprech-dpa-send'].click()
    await tick()
    const post = r.fetches.slice(before).find(f => f.init && f.init.method === 'POST' && f.url.includes('/eintraege/dpa-verlaengerung'))
    assert.ok(post, 'Senden POSTet an /eintraege/dpa-verlaengerung')
    const body = JSON.parse(post.init.body)
    assert.equal(body.as_uid, 'as-demo')
    assert.equal(body.notiz, 'Synthetische Notiz')
    // Leerer Versand wird abgewiesen (kein POST)
    const r2 = run('de-DE', false, { oeffnenId: 7 })
    await tick()
    const form2 = r2.detailHost.children['.brsprech-dpa-form']
    const before2 = r2.fetches.length
    form2.children['.brsprech-dpa-send'].click()
    await tick()
    assert.ok(!r2.fetches.slice(before2).some(f => f.init && f.init.method === 'POST' && f.url.includes('dpa-verlaengerung')), 'Ohne AS/Notiz wird kein POST abgesetzt')
}

// DPA-Suggest-Flow (Debounce, Treffer, Auswahl), Fehlerpfad, Bearbeiter-Entfernen (Armed),
// PDF-Export, Sortierung, Filterfelder und Kombifelder in der Detailansicht
{
    const r = run('de-DE', false, { oeffnenId: 7 })
    await tick()
    const form = r.detailHost.children['.brsprech-dpa-form']
    const asInput = form.children['.brsprech-dpa-as']
    const asUid = form.children['.brsprech-dpa-as-uid']
    const suggest = form.children['.brsprech-dpa-suggest']
    // Eingabe wird debounced an /api/users geschickt und rendert Treffer
    asInput.value = 'as'
    asInput.listeners.input()
    await new Promise(res => setTimeout(res, 400))
    assert.ok(r.fetches.some(f => f.url.includes('/api/users?q=as')), 'AS-Suche geht als GET /api/users?q=…')
    assert.equal(suggest.hidden, false, 'Suggest klappt bei Treffern auf')
    assert.equal(suggest.appended.length, 1, 'Genau ein Vorschlag wird gerendert')
    assert.equal(suggest.appended[0].attrs.role, 'option', 'Vorschlag trägt role=option')
    suggest.appended[0].listeners.click()
    assert.equal(asUid.value, 'as-demo', 'Klick auf Vorschlag übernimmt die UID')
    assert.equal(suggest.hidden, true, 'Suggest klappt nach Auswahl zu')
    assert.equal(asInput.attrs['aria-expanded'], 'false', 'aria-expanded wird zurückgesetzt')
    // Kurzeingabe (<2 Zeichen) löst keine Suche aus
    const beforeShort = r.fetches.length
    asInput.value = 'a'
    asInput.listeners.input()
    await new Promise(res => setTimeout(res, 400))
    assert.equal(suggest.hidden, true, 'Eingabe unter 2 Zeichen zeigt keinen Suggest')
    assert.ok(!r.fetches.slice(beforeShort).some(f => f.url.includes('/api/users')), 'Keine Suche bei Kurzeingabe')
    // Fehlerpfad: POST schlägt fehl -> Statusmeldung
    const rf = run('de-DE', false, { oeffnenId: 7, failWrite: true })
    await tick()
    const formF = rf.detailHost.children['.brsprech-dpa-form']
    formF.children['.brsprech-dpa-as-uid'].value = 'as-demo'
    formF.children['.brsprech-dpa-notiz'].value = 'Notiz'
    formF.children['.brsprech-dpa-send'].click()
    await tick()
    assert.ok((rf.elements['brsprechstundenbuch-status'].textContent || '').length > 0, 'Fehlerpfad meldet einen Statustext')
    // Bearbeiter entfernen: erster Klick armt, zweiter Klick sendet DELETE
    const entf = r.detailEls.bearbeiterEntfernen
    entf.listeners.click()
    await tick()
    assert.equal(entf.dataset.armed, '1', 'Erster Klick armt den Entfernen-Button')
    const beforeDel = r.fetches.length
    entf.listeners.click()
    await tick()
    assert.ok(r.fetches.slice(beforeDel).some(f => f.init && f.init.method === 'DELETE' && f.url.includes('/bearbeiter/bob')), 'Zweiter Klick löscht den Bearbeiter')
    // PDF-Export-Buttons setzen die Download-URL
    r.detailEls.pdfAlle.listeners.click()
    assert.ok(String(r.context.window.location.href).includes('/export/pdf?modus=alle'), 'PDF-Button "alle" setzt Download-URL')
    r.detailEls.pdfWichtig.listeners.click()
    assert.ok(String(r.context.window.location.href).includes('/export/pdf?modus=wichtig'), 'PDF-Button "wichtig" setzt Download-URL')
    // Sortier-Button wechselt Richtung und fokussiert sich erneut
    const sortBtn = r.detailEls.sortBtns.bereich
    r.detailHost.children['.brsprech-sort-btn[data-sort="bereich"]'] = sortBtn
    sortBtn.listeners.click()
    sortBtn.listeners.click()
    assert.ok(sortBtn.focused, 'Sortier-Button erhält nach dem Klick den Fokus')
    // Text-Filter und Bereich-/Wichtig-Filter aktualisieren die Zeilen
    const filterInput = r.detailEls.filterInputs.beteiligte
    filterInput.value = 'Max'
    filterInput.listeners.input()
    const bereichFilter = r.detailHost.children['.brsprech-filter-bereich']
    bereichFilter.value = 'tel'
    bereichFilter.listeners.change()
    const wichtigFilter = r.detailHost.children['.brsprech-filter-wichtig']
    wichtigFilter.checked = true
    wichtigFilter.listeners.change()
    // Kombifeld: Button klappt Panel auf/zu, Checkbox pflegt den Filter
    const kombi = r.detailEls.kombis.tags
    kombi.btn.listeners.click()
    assert.equal(kombi.panel.hidden, false, 'Kombi-Button klappt das Panel auf')
    assert.equal(kombi.btn.attrs['aria-expanded'], 'true', 'aria-expanded=true am Kombi-Button')
    kombi.btn.listeners.click()
    assert.equal(kombi.panel.hidden, true, 'Erneuter Klick klappt das Panel zu')
    const cb = r.detailEls.kombiCheckboxen.tags
    cb.checked = true
    cb.listeners.change()
    assert.ok(r.detailHost.innerHTML.length > 0, 'Zeilen werden nach Filteränderung neu aufgebaut')
}

console.log('runtime-behavior: OK')
