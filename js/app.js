const brsprechRoot = document.getElementById('brsprechstundenbuch-app')
if (brsprechRoot) {
  const l10n = window.BrSprechstundenbuch.l10n
  const brsprechStatus = document.getElementById('brsprechstundenbuch-status')
  const brsprechSetStatus = text => { if (brsprechStatus) brsprechStatus.textContent = text }
  brsprechSetStatus(window.BrSprechstundenbuch.l10n.t('BR-Sprechstundenbuch: Seite betriebsbereit.'))

  const appBase = window.OC.generateUrl('/apps/brsprechstundenbuch/')
  const currentUid = brsprechRoot.getAttribute('data-current-uid') || ''
  let aktiveBereiche = []
  try { aktiveBereiche = JSON.parse(brsprechRoot.getAttribute('data-aktive-bereiche') || '[]') } catch (error) { aktiveBereiche = [] }
  let vorschlaege = { beteiligte: [], tags: [] }
  try { vorschlaege = JSON.parse(brsprechRoot.getAttribute('data-vorschlaege') || '{"beteiligte":[],"tags":[]}') } catch (error) { /* Attribut ungültig ignorieren */ }

  const postJson = async (url, payload) => {
    const response = await fetch(window.OC.generateUrl(url), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'requesttoken': window.OC.requestToken },
      body: JSON.stringify(payload),
    })
    const body = await response.json().catch(() => ({}))
    return { ok: response.ok, status: response.status, body }
  }
  const putJson = async (url, payload) => {
    const response = await fetch(window.OC.generateUrl(url), {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'requesttoken': window.OC.requestToken },
      body: JSON.stringify(payload),
    })
    const body = await response.json().catch(() => ({}))
    return { ok: response.ok, status: response.status, body }
  }
  const getJson = async (url) => {
    const response = await fetch(window.OC.generateUrl(url), { headers: { 'requesttoken': window.OC.requestToken } })
    const body = await response.json().catch(() => ({}))
    return { ok: response.ok, status: response.status, body }
  }
  const sendForm = async (url, formData, method) => {
    const response = await fetch(window.OC.generateUrl(url), {
      method: method || 'POST',
      headers: { 'requesttoken': window.OC.requestToken },
      body: formData,
    })
    const body = await response.json().catch(() => ({}))
    return { ok: response.ok, status: response.status, body }
  }
  const pad2 = n => String(n).padStart(2, '0')
  const isoToLocalInput = iso => {
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return ''
    return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}T${pad2(d.getHours())}:${pad2(d.getMinutes())}`
  }
  const isoToLocalDatum = iso => { const v = isoToLocalInput(iso); return v ? v.slice(0, 10) : '' }
  const isoToLocalZeit = iso => { const v = isoToLocalInput(iso); return v ? v.slice(11) : '' }
  const datumZeitToIso = (datum, zeit) => {
    if (!datum || !zeit) return ''
    const d = new Date(datum + 'T' + zeit)
    return Number.isNaN(d.getTime()) ? '' : d.toISOString()
  }
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
  const showDialog = dialog => {
    if (!dialog) return
    if (typeof dialog.showModal === 'function') dialog.showModal()
    else dialog.setAttribute('open', 'open')
  }
  const closeDialog = dialog => {
    if (!dialog) return
    if (typeof dialog.close === 'function') dialog.close()
    else dialog.removeAttribute('open')
  }

  let bereichLabels = { post: 'Post', tel: 'Telefon', email: 'E-Mail', fax: 'Fax', kopano: 'Kopano', besuch: 'Besuch', todo: 'TODOs' }
  try { bereichLabels = Object.assign(bereichLabels, JSON.parse(brsprechRoot.getAttribute('data-bereich-labels') || '{}')) } catch (error) { /* Attribut ungültig ignorieren */ }
  const BEREICH_LABELS = bereichLabels
  const ANLASS_LABELS = { regel: 'Reguläre Sprechstunde', br_sitzung: 'Nachbereitung der BR-Sitzung', sonstiges: 'Sonstiger Anlass' }
  const AKTION_VORSCHLAEGE = ['Ablage digital', 'Ablage analog', 'Weitergabe an', 'Person informiert']
  const bereichLabel = key => l10n.t(BEREICH_LABELS[key] || key)
  const anlassLabel = key => l10n.t(ANLASS_LABELS[key] || 'Sonstiger Anlass')
  const fmtDatum = value => {
    const m = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
    return m ? `${m[3]}.${m[2]}.${m[1]}` : String(value || '')
  }
  const fmtTermin = iso => {
    const d = new Date(iso)
    if (Number.isNaN(d.getTime())) return ''
    return `${l10n.date(d, { day: '2-digit', month: '2-digit', year: 'numeric' })} ${l10n.time(d)}`
  }
  const anhangUrl = id => window.OC.generateUrl(`/apps/brsprechstundenbuch/api/anhaenge/${id}`)

  // Tabs: Sprechstunden / Einzelfälle / Einstellungen (ARIA-Tabellenmuster mit Pfeiltasten)
  const tabs = Array.from(document.querySelectorAll('#brsprech-tabs [role="tab"]'))
  const activateTab = (tab, focus) => {
    tabs.forEach(other => {
      const selected = other === tab
      other.setAttribute('aria-selected', selected ? 'true' : 'false')
      other.tabIndex = selected ? 0 : -1
      const panel = document.getElementById(other.getAttribute('aria-controls'))
      if (panel) panel.hidden = !selected
    })
    if (focus) tab.focus()
  }
  tabs.forEach((tab, index) => {
    tab.addEventListener('click', () => activateTab(tab, false))
    tab.addEventListener('keydown', event => {
      let target = null
      if (event.key === 'ArrowRight') target = tabs[(index + 1) % tabs.length]
      else if (event.key === 'ArrowLeft') target = tabs[(index - 1 + tabs.length) % tabs.length]
      else if (event.key === 'Home') target = tabs[0]
      else if (event.key === 'End') target = tabs[tabs.length - 1]
      if (target) { event.preventDefault(); activateTab(target, true) }
    })
  })

  // Plus-Button: "Ich habe jetzt Sprechstunde" — Datumsvorgabe ist der aktuelle Tag, ausführendes Mitglied der eingeloggte Nutzer
  const jetztButton = document.getElementById('brsprechstundenbuch-jetzt')
  if (jetztButton) {
    jetztButton.addEventListener('click', async () => {
      try {
        const result = await postJson('/apps/brsprechstundenbuch/api/sprechstunden', {})
        if (result.ok) {
          const id = result.body && result.body.sprechstunde ? result.body.sprechstunde.id : null
          if (id) { window.location.href = `${appBase}?oeffnen=${id}`; return }
          window.location.reload()
          return
        }
        brsprechSetStatus(result.body.error || l10n.t('Sprechstunde konnte nicht angelegt werden.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('Sprechstunde konnte nicht angelegt werden.'))
      }
    })
  }

  // ---- Detailansicht (wird erst beim Öffnen einer Sprechstunde dynamisch gerendert) ----
  const uebersicht = document.getElementById('brsprech-uebersicht')
  const detailHost = document.getElementById('brsprech-detail-host')
  let detailSp = null
  let detailEntries = []

  const kalenderIconSvg = '<svg class="brsprech-kalender-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M5 1v2H3a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-2V1h-2v2H7V1H5zM3 7h10v6H3V7z"/></svg>'

  const renderDetail = (sp, entries) => {
    detailSp = sp
    detailEntries = entries
    const canEdit = sp.can_edit === true
    const isErsteller = String(sp.member_uid) === currentUid
    const zeit = [sp.start_time, sp.end_time].filter(v => v !== null && v !== undefined && v !== '').join('–')
    const meta = [
      l10n.t('Anlass: {anlass}', { anlass: anlassLabel(sp.anlass || 'sonstiges') }),
      zeit ? l10n.t('Uhrzeit: {zeit}', { zeit }) : '',
      sp.vorbereitung ? l10n.t('Vorbereitung') : '',
      sp.nachbereitung ? l10n.t('Nachbereitung') : '',
      l10n.t('Bearbeiter: {bearbeiter}', { bearbeiter: (sp.bearbeiter || []).join(', ') || '—' }),
    ].filter(Boolean).join(' · ')
    const rows = entries.map(e => {
      const bet = (Array.isArray(e.beteiligte) ? e.beteiligte : []).map(b => `<span class="brsprech-badge">${esc(b)}</span>`).join(' ')
      const tags = (Array.isArray(e.tags) ? e.tags : []).map(tg => `<span class="brsprech-badge">${esc(tg)}</span>`).join(' ')
      const anh = (Array.isArray(e.anhaenge) ? e.anhaenge : [])
      const anhHtml = anh.length
        ? anh.map(a => `<a class="brsprech-anhang-link" href="${esc(anhangUrl(a.id))}">${esc(a.file_name)}</a> (${esc(l10n.t('{size} KB', { size: String(Math.max(1, Math.round((a.size || 0) / 1024))) }))})`).join('<br>')
        : '—'
      const pen = canEdit ? `<button type="button" class="brsprech-eintrag-bearbeiten" data-entry-id="${esc(e.id)}" aria-label="${esc(l10n.t('Eintrag bearbeiten'))}" title="${esc(l10n.t('Eintrag bearbeiten'))}"><span class="icon-rename" aria-hidden="true"></span><span class="hidden-visually">${esc(l10n.t('Eintrag bearbeiten'))}</span></button> ` : ''
      const terminText = e.termin_start ? ` (${fmtTermin(e.termin_start)}–${fmtTermin(e.termin_ende)})` : ''
      const kalender = `<button type="button" class="brsprech-kalender-btn" data-entry-id="${esc(e.id)}" title="${esc(l10n.t('Termin bearbeiten'))}${esc(terminText)}" aria-label="${esc(l10n.t('Termin bearbeiten'))}${esc(terminText)}">${kalenderIconSvg}<span class="hidden-visually">${esc(l10n.t('Termin bearbeiten'))}</span></button>`
      return `<tr data-entry-id="${esc(e.id)}" class="brsprech-haupt"><td>${esc(bereichLabel(e.bereich))}</td><td>${bet || esc(e.absender || '')}</td><td>${esc(e.kurzinhalt || '')}${e.wichtig ? ` <span class="brsprech-badge brsprech-badge-wichtig">${esc(l10n.t('Wichtig'))}</span>` : ''}</td><td>${tags}</td><td>${esc(e.aktion || '')}</td><td colspan="3"></td></tr>`
        + `<tr data-entry-id="${esc(e.id)}" class="brsprech-neben"><td colspan="5"></td><td>${kalender}</td><td>${anhHtml}</td><td>${pen}</td></tr>`
    }).join('')
    const bearbeiterListe = isErsteller && (sp.bearbeiter || []).length
      ? `<ul class="brsprech-bearbeiter-liste">${(sp.bearbeiter || []).map(b => `<li>${esc(b)} <button type="button" class="brsprech-bearbeiter-entfernen" data-uid="${esc(b)}">${esc(l10n.t('Entfernen'))}</button></li>`).join('')}</ul>`
      : ''
    detailHost.id = `brsprech-sp-${sp.id}`
    detailHost.innerHTML = `
      <p><button type="button" class="brsprech-zurueck">&larr; ${esc(l10n.t('Zurück zur Übersicht'))}</button></p>
      <h3>${esc(l10n.t('Sprechstunde {datum} - {mitglied}', { datum: fmtDatum(sp.sprechstunde_date), mitglied: sp.member_uid }))}${isErsteller ? ` <button type="button" class="brsprech-bearbeiter-plus" aria-label="${esc(l10n.t('Mitbearbeiter einladen'))}" title="${esc(l10n.t('Mitbearbeiter einladen'))}">+</button>` : ''}</h3>
      <p class="brsprech-meta">${esc(meta)}</p>
      ${bearbeiterListe}
      ${canEdit ? `<p class="brsprech-toolbar"><button type="button" class="brsprech-ereignis-plus primary">+ ${esc(l10n.t('Ereignis'))}</button></p>` : ''}
      <datalist id="brsprech-aktion-datalist-inline">${AKTION_VORSCHLAEGE.map(a => `<option value="${esc(l10n.t(a))}"></option>`).join('')}</datalist>
      ${entries.length === 0 ? `<p>${esc(l10n.t('Noch keine Einträge in dieser Sprechstunde.'))}</p>` : ''}
      <div class="table-scroll"><table class="brsprech-eintraege-table"><thead><tr><th>${esc(l10n.t('Bereich'))}</th><th>${esc(l10n.t('Beteiligte'))}</th><th>${esc(l10n.t('Inhalt'))}</th><th>${esc(l10n.t('Tags'))}</th><th>${esc(l10n.t('Aktion'))}</th><th>${esc(l10n.t('Termin'))}</th><th>${esc(l10n.t('Anhänge'))}</th><th><span class="hidden-visually">${esc(l10n.t('Aktionen'))}</span></th></tr></thead><tbody>${rows}</tbody></table></div>
      ${isErsteller ? `<p><button type="button" class="brsprech-loeschen">${esc(l10n.t('Sprechstunde löschen'))}</button></p>` : ''}
    `
    detailHost.hidden = false
    wireDetail()
  }

  const closeDetail = () => {
    detailSp = null
    detailEntries = []
    if (detailHost) { detailHost.hidden = true; detailHost.innerHTML = ''; detailHost.removeAttribute('id') }
    if (uebersicht) uebersicht.hidden = false
  }

  const openDetail = async spId => {
    if (!spId || !detailHost) return
    if (uebersicht) uebersicht.hidden = true
    detailHost.hidden = false
    detailHost.id = `brsprech-sp-${spId}`
    try {
      const listRes = await getJson('/apps/brsprechstundenbuch/api/sprechstunden')
      const entriesRes = await getJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/eintraege`)
      if (!listRes.ok) {
        brsprechSetStatus(listRes.body.error || l10n.t('Sprechstunden konnten nicht geladen werden.'))
        closeDetail()
        return
      }
      const sp = (listRes.body.sprechstunden || []).find(s => String(s.id) === String(spId))
      if (!sp) { closeDetail(); return }
      renderDetail(sp, entriesRes.ok ? (entriesRes.body.eintraege || []) : [])
    } catch (error) {
      brsprechSetStatus(l10n.t('Sprechstunden konnten nicht geladen werden.'))
      closeDetail()
    }
  }

  document.querySelectorAll('.brsprech-sp-oeffnen').forEach(button => {
    button.addEventListener('click', () => { openDetail(button.getAttribute('data-sp-id')) })
  })
  const oeffnenAttr = brsprechRoot.getAttribute('data-oeffnen-id')
  if (oeffnenAttr) openDetail(oeffnenAttr)

  // ---- Dialoge (werden erst bei Bedarf gebaut; auf der Startseite steht kein Formular) ----
  const dialogsHost = document.getElementById('brsprech-dialogs')
  let dialogsBuilt = false

  const badgeInputHtml = (id, field) => `<div class="brsprech-badge-input" id="${id}" data-field="${field}"><span class="brsprech-badges"></span><input type="text" id="${id}-input" class="brsprech-badge-text" autocomplete="off"><ul class="brsprech-badge-suggest" hidden></ul></div>`

  const FALL_FIELDS = [
    ['notiz', 'Notiz (Kontakt, annehmende Person)', 'textarea', 4000],
    ['kontakt_name', 'Name', 'text', 255],
    ['kontakt_tel', 'Tel.', 'text', 64],
    ['kontakt_email', 'E-Mail', 'email', 255],
    ['betriebszugehoerigkeit', 'Betriebszugehörigkeit', 'text', 64],
    ['einsaetze', 'Einsätze (aktuell)', 'text', 255],
    ['buero', 'Büro', 'text', 64],
    ['einsatzbegleitung', 'Einsatzbegleitung', 'text', 255],
    ['thema', 'Thema / Fragestellung', 'text', 500],
    ['information', 'Information', 'textarea', 4000],
    ['bisherige_massnahmen', 'Bisherige Maßnahmen', 'textarea', 4000],
    ['bookmarks', 'Bookmarks', 'textarea', 2000],
    ['massnahmen', 'Maßnahmen', 'textarea', 4000],
    ['weiterleiten_an', 'Weiterleiten an', 'text', 255],
    ['uebergeben_an', 'Übergeben an', 'text', 255],
  ]

  const buildDialogs = () => {
    if (dialogsBuilt || !dialogsHost) return
    dialogsBuilt = true
    const fallFieldsHtml = FALL_FIELDS.map(([name, label, type, max]) => type === 'textarea'
      ? `<label>${esc(l10n.t(label))}<textarea name="${esc(name)}" rows="2" maxlength="${max}"></textarea></label>`
      : `<label>${esc(l10n.t(label))}<input type="${type}" name="${esc(name)}" maxlength="${max}"></label>`).join('')
    dialogsHost.innerHTML = `
    <dialog id="brsprech-bearbeiter-dialog" aria-labelledby="brsprech-bearbeiter-title">
      <form id="brsprech-bearbeiter-form" class="brsprech-bearbeiter-form" data-sp-id="">
        <h3 id="brsprech-bearbeiter-title">${esc(l10n.t('Bearbeiter einladen'))}</h3>
        <label for="brsprech-bearbeiter-uid">${esc(l10n.t('BR-Mitglied (Nutzername)'))}</label>
        <input type="text" id="brsprech-bearbeiter-uid" name="uid" maxlength="64" required>
        <p><button type="submit" class="primary">${esc(l10n.t('Einladen'))}</button>
        <button type="button" id="brsprech-bearbeiter-abbrechen">${esc(l10n.t('Abbrechen'))}</button></p>
      </form>
    </dialog>
    <dialog id="brsprech-fall-dialog" aria-labelledby="brsprech-fall-title">
      <form id="brsprech-fall-create">
        <h3 id="brsprech-fall-title">${esc(l10n.t('+ Einzelfall anlegen'))}</h3>
        <label>${esc(l10n.t('Sprechstunde'))}<select name="sprechstunden_id" id="brsprech-fall-sp" required></select></label>
        <label>${esc(l10n.t('Verknüpfter Eintrag'))}<select name="eintrag_id" id="brsprech-fall-eintrag"><option value="">${esc(l10n.t('Kein Eintrag'))}</option></select></label>
        ${fallFieldsHtml}
        <p><button type="submit" class="primary">${esc(l10n.t('Fall speichern'))}</button>
        <button type="button" id="brsprech-fall-abbrechen">${esc(l10n.t('Abbrechen'))}</button></p>
      </form>
    </dialog>
    <dialog id="brsprech-kalender-dialog" aria-labelledby="brsprech-kalender-title" class="brsprech-kalender-dialog">
      <form id="brsprech-kalender-form" class="brsprech-kalender-form">
        <h3 id="brsprech-kalender-title" class="hidden-visually">${esc(l10n.t('Termin in den Kalender eintragen'))}</h3>
        <input type="hidden" name="entry_id" id="brsprech-kalender-entry-id">
        <div class="brsprech-kalender-kopf">
          <span class="brsprech-kalender-farbpunkt" id="brsprech-kalender-farbpunkt" aria-hidden="true"></span>
          <span class="brsprech-kalender-auswahl-wrap"><select id="brsprech-kalender-auswahl" aria-label="${esc(l10n.t('Kalender'))}"></select></span>
          <button type="button" id="brsprech-kalender-abbrechen" class="brsprech-kalender-close icon-close" title="${esc(l10n.t('Abbrechen'))}" aria-label="${esc(l10n.t('Abbrechen'))}"><span class="hidden-visually">${esc(l10n.t('Abbrechen'))}</span></button>
        </div>
        <input type="text" name="summary" id="brsprech-kalender-summary" class="brsprech-kalender-titel" placeholder="${esc(l10n.t('Titel'))}" aria-label="${esc(l10n.t('Titel'))}" maxlength="255" required>
        <div class="brsprech-kalender-zeile">
          <span class="brsprech-kalender-zeilenlabel">${esc(l10n.t('Von'))}</span>
          <input type="date" id="brsprech-kalender-datum" required aria-label="${esc(l10n.t('Von'))} ${esc(l10n.t('Datum'))}">
          <input type="time" id="brsprech-kalender-beginn" required aria-label="${esc(l10n.t('Von'))} ${esc(l10n.t('Beginn'))}">
        </div>
        <div class="brsprech-kalender-zeile">
          <span class="brsprech-kalender-zeilenlabel">${esc(l10n.t('Bis'))}</span>
          <input type="date" id="brsprech-kalender-ende-datum" aria-label="${esc(l10n.t('Bis'))} ${esc(l10n.t('Datum'))}">
          <input type="time" id="brsprech-kalender-ende" aria-label="${esc(l10n.t('Bis'))} ${esc(l10n.t('Ende'))}">
        </div>
        <label class="brsprech-kalender-beschreibung" for="brsprech-kalender-description"><span class="icon-list" aria-hidden="true"></span><textarea name="description" id="brsprech-kalender-description" rows="3" maxlength="4000" placeholder="${esc(l10n.t('Beschreibung'))}" aria-label="${esc(l10n.t('Beschreibung'))}"></textarea></label>
        <p class="brsprech-kalender-aktionen"><button type="submit" class="primary" id="brsprech-kalender-submit"><span class="icon-checkmark" aria-hidden="true"></span> ${esc(l10n.t('Speichern'))}</button></p>
      </form>
    </dialog>
    <dialog id="brsprech-bereich-loeschen-dialog" aria-labelledby="brsprech-bereich-loeschen-title">
      <form id="brsprech-bereich-loeschen-form">
        <h3 id="brsprech-bereich-loeschen-title">${esc(l10n.t('Bereich löschen'))}</h3>
        <input type="hidden" id="brsprech-bereich-loeschen-key" value="">
        <p id="brsprech-bereich-loeschen-info"></p>
        <label><input type="radio" name="verfahren" value="behalten" checked> ${esc(l10n.t('Alteinträge behalten (Bereich wird archiviert)'))}</label>
        <label><input type="radio" name="verfahren" value="zuordnen"> ${esc(l10n.t('Alteinträge einem anderen Bereich zuordnen'))}</label>
        <label>${esc(l10n.t('Zielbereich'))}<select id="brsprech-bereich-loeschen-ziel"></select></label>
        <p><button type="submit" class="primary">${esc(l10n.t('Bereich löschen'))}</button>
        <button type="button" id="brsprech-bereich-loeschen-abbrechen">${esc(l10n.t('Abbrechen'))}</button></p>
      </form>
    </dialog>`
    wireDialogs()
    wireLoeschDialog()
  }

  // Badge-Eingabefelder (Beteiligte / Tags): Badges im Eingabefeld, Vorschläge aus bekannten Werten
  const setupBadgeInput = (container, suggestions) => {
    if (!container) return { add: () => {}, values: () => [], clear: () => {} }
    const badgesHost = container.querySelector('.brsprech-badges')
    const input = container.querySelector('.brsprech-badge-text')
    const suggest = container.querySelector('.brsprech-badge-suggest')
    const values = []
    const render = () => {
      if (!badgesHost) return
      badgesHost.innerHTML = ''
      values.forEach(value => {
        const badge = document.createElement('span')
        badge.className = 'brsprech-badge'
        badge.setAttribute('data-value', value)
        badge.textContent = value
        const remove = document.createElement('button')
        remove.type = 'button'
        remove.className = 'brsprech-badge-remove'
        remove.setAttribute('aria-label', l10n.t('Entfernen'))
        remove.textContent = '×'
        remove.addEventListener('click', () => {
          const i = values.indexOf(value)
          if (i !== -1) values.splice(i, 1)
          render()
        })
        badge.appendChild(remove)
        badgesHost.appendChild(badge)
      })
    }
    const add = value => {
      const clean = (value || '').trim()
      if (!clean || values.includes(clean)) { if (input) input.value = ''; return }
      values.push(clean)
      render()
      if (input) input.value = ''
      if (suggest) suggest.hidden = true
    }
    if (input) {
      input.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ',') { event.preventDefault(); add(input.value) }
        else if (event.key === 'Backspace' && input.value === '' && values.length > 0) { values.pop(); render() }
      })
      input.addEventListener('input', () => {
        if (!suggest) return
        const query = input.value.trim().toLowerCase()
        const matches = (suggestions || []).filter(s => s.toLowerCase().includes(query) && !values.includes(s)).slice(0, 8)
        suggest.innerHTML = ''
        matches.forEach(match => {
          const li = document.createElement('li')
          const btn = document.createElement('button')
          btn.type = 'button'
          btn.textContent = match
          btn.addEventListener('click', () => add(match))
          li.appendChild(btn)
          suggest.appendChild(li)
        })
        suggest.hidden = matches.length === 0
      })
    }
    return { add, values: () => values.slice(), clear: () => { values.length = 0; render() } }
  }
  const loadFallEintraege = async spId => {
    const fallEintragSelect = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-eintrag') : null
    if (!fallEintragSelect) return
    fallEintragSelect.innerHTML = ''
    const leer = document.createElement('option')
    leer.value = ''
    leer.textContent = l10n.t('Kein Eintrag')
    fallEintragSelect.appendChild(leer)
    try {
      const result = await getJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/eintraege`)
      const eintraege = result.ok && result.body && Array.isArray(result.body.eintraege) ? result.body.eintraege : []
      eintraege.forEach(eintrag => {
        const option = document.createElement('option')
        option.value = eintrag.id
        option.textContent = `${eintrag.bereich || ''}: ${(eintrag.kurzinhalt || '').slice(0, 60)}`
        fallEintragSelect.appendChild(option)
      })
    } catch (error) { /* Select bleibt mit leerer Option nutzbar */ }
  }

  const openFallDialog = async preset => {
    buildDialogs()
    const dialog = dialogsHost.querySelector('#brsprech-fall-dialog')
    const spSelect = dialogsHost.querySelector('#brsprech-fall-sp')
    const eintragSelect = dialogsHost.querySelector('#brsprech-fall-eintrag')
    const notiz = dialogsHost.querySelector('[name="notiz"]')
    if (spSelect) {
      try {
        const result = await getJson('/apps/brsprechstundenbuch/api/sprechstunden')
        const list = result.ok && result.body && Array.isArray(result.body.sprechstunden) ? result.body.sprechstunden : []
        spSelect.innerHTML = ''
        list.forEach(sp => {
          const option = document.createElement('option')
          option.value = sp.id
          option.textContent = l10n.t('Sprechstunde {datum} - {mitglied}', { datum: fmtDatum(sp.sprechstunde_date), mitglied: sp.member_uid })
          spSelect.appendChild(option)
        })
      } catch (error) { /* Select bleibt leer */ }
      if (preset && preset.spId) spSelect.value = preset.spId
      await loadFallEintraege(spSelect.value)
    }
    if (eintragSelect && preset) eintragSelect.value = preset.entryId || ''
    if (notiz && preset && preset.notiz) notiz.value = preset.notiz
    showDialog(dialog)
  }

  const updateKalenderFarbpunkt = () => {
    const select = dialogsHost ? dialogsHost.querySelector('#brsprech-kalender-auswahl') : null
    const dot = dialogsHost ? dialogsHost.querySelector('#brsprech-kalender-farbpunkt') : null
    if (!select || !dot) return
    const opt = select.selectedOptions && select.selectedOptions.length ? select.selectedOptions[0] : null
    dot.style.backgroundColor = (opt && opt.dataset && opt.dataset.color) || 'var(--color-primary-element)'
  }

  const ladeKalenderAuswahl = async () => {
    const select = dialogsHost ? dialogsHost.querySelector('#brsprech-kalender-auswahl') : null
    if (select && !select.dataset.farbpunktVerdrahtet) {
      select.dataset.farbpunktVerdrahtet = '1'
      select.addEventListener('change', updateKalenderFarbpunkt)
    }
    if (!select) return
    try {
      const result = await getJson('/apps/brsprechstundenbuch/api/kalender')
      const list = result.ok && result.body && Array.isArray(result.body.kalender) ? result.body.kalender : []
      select.innerHTML = ''
      if (list.length === 0) {
        const opt = document.createElement('option')
        opt.value = ''
        opt.textContent = l10n.t('Keine Kalender verfügbar.')
        select.appendChild(opt)
        select.disabled = true
        return
      }
      select.disabled = false
      list.forEach(kal => {
        const opt = document.createElement('option')
        opt.value = kal.uri
        opt.textContent = kal.display_name + (kal.shared ? ' ' + l10n.t('(geteilt)') : '')
        opt.dataset.color = kal.color || ''
        select.appendChild(opt)
      })
      if (!Array.from(select.options).some(o => o.value === 'personal')) {
        const opt = document.createElement('option')
        opt.value = 'personal'
        opt.textContent = l10n.t('Kalender')
        select.appendChild(opt)
      }
      select.value = 'personal'
      updateKalenderFarbpunkt()
    } catch (error) {
      select.innerHTML = ''
      const opt = document.createElement('option')
      opt.value = ''
      opt.textContent = l10n.t('Keine Kalender verfügbar.')
      select.appendChild(opt)
      select.disabled = true
    }
  }

  const wireDialogs = () => {
    const bearbeiterDialog = dialogsHost.querySelector('#brsprech-bearbeiter-dialog')
    const bearbeiterForm = dialogsHost.querySelector('#brsprech-bearbeiter-form')
    if (bearbeiterForm) {
      dialogsHost.querySelector('#brsprech-bearbeiter-abbrechen').addEventListener('click', () => closeDialog(bearbeiterDialog))
      bearbeiterForm.addEventListener('submit', async event => {
        event.preventDefault()
        const spId = bearbeiterForm.getAttribute('data-sp-id')
        const uidInput = bearbeiterForm.querySelector('[name="uid"]')
        const uid = uidInput ? uidInput.value.trim() : ''
        if (!uid) return
        try {
          const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/bearbeiter`, { uid })
          if (result.ok) { window.location.reload(); return }
          brsprechSetStatus(result.body.error || l10n.t('Bearbeiter konnte nicht eingeladen werden.'))
        } catch (error) {
          brsprechSetStatus(l10n.t('Bearbeiter konnte nicht eingeladen werden.'))
        }
      })
    }

    const fallDialog = dialogsHost.querySelector('#brsprech-fall-dialog')
    const fallForm = dialogsHost.querySelector('#brsprech-fall-create')
    const fallSpSelect = dialogsHost.querySelector('#brsprech-fall-sp')
    if (fallForm) {
      dialogsHost.querySelector('#brsprech-fall-abbrechen').addEventListener('click', () => closeDialog(fallDialog))
      if (fallSpSelect) {
        fallSpSelect.addEventListener('change', () => { loadFallEintraege(fallSpSelect.value) })
      }
      fallForm.addEventListener('submit', async event => {
        event.preventDefault()
        const field = name => {
          const el = fallForm.querySelector(`[name="${name}"]`)
          return el ? el.value : ''
        }
        const eintragSelect = dialogsHost.querySelector('#brsprech-fall-eintrag')
        const eintragRaw = eintragSelect && eintragSelect.value ? eintragSelect.value : ''
        const payload = { eintrag_id: eintragRaw === '' ? null : Number(eintragRaw) }
        FALL_FIELDS.forEach(([name]) => { payload[name] = field(name) })
        const spId = fallSpSelect ? fallSpSelect.value : ''
        try {
          const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/faelle`, payload)
          if (result.ok) { window.location.reload(); return }
          brsprechSetStatus(result.body.error || l10n.t('Einzelfall konnte nicht gespeichert werden.'))
        } catch (error) {
          brsprechSetStatus(l10n.t('Einzelfall konnte nicht gespeichert werden.'))
        }
      })
    }

    const kalenderDialog = dialogsHost.querySelector('#brsprech-kalender-dialog')
    const kalenderForm = dialogsHost.querySelector('#brsprech-kalender-form')
    if (kalenderForm) {
      dialogsHost.querySelector('#brsprech-kalender-abbrechen').addEventListener('click', () => closeDialog(kalenderDialog))
      kalenderForm.addEventListener('submit', async event => {
        event.preventDefault()
        const entryId = dialogsHost.querySelector('#brsprech-kalender-entry-id').value
        const datum = dialogsHost.querySelector('#brsprech-kalender-datum').value
        const beginn = dialogsHost.querySelector('#brsprech-kalender-beginn').value
        const endeDatum = dialogsHost.querySelector('#brsprech-kalender-ende-datum').value || datum
        const ende = dialogsHost.querySelector('#brsprech-kalender-ende').value
        const startIso = datumZeitToIso(datum, beginn)
        let endeIso = datumZeitToIso(endeDatum, ende)
        if (startIso && !endeIso) {
          const d = new Date(startIso)
          endeIso = new Date(d.getTime() + 3600000).toISOString()
        }
        const payload = {
          summary: dialogsHost.querySelector('#brsprech-kalender-summary').value,
          start: startIso,
          ende: endeIso,
          description: dialogsHost.querySelector('#brsprech-kalender-description').value,
          calendar_uri: dialogsHost.querySelector('#brsprech-kalender-auswahl').value || '',
        }
        if (kalenderNewRowCb) {
          const cb = kalenderNewRowCb
          kalenderNewRowCb = null
          closeDialog(kalenderDialog)
          cb(startIso, endeIso)
          return
        }
        try {
          const terminSave = await putJson(`/apps/brsprechstundenbuch/api/eintraege/${entryId}`, { termin_start: startIso, termin_ende: endeIso })
          if (!terminSave.ok) {
            closeDialog(kalenderDialog)
            brsprechSetStatus(terminSave.body.error || l10n.t('Termin konnte nicht gespeichert werden.'))
            return
          }
          const result = await postJson(`/apps/brsprechstundenbuch/api/eintraege/${entryId}/kalendertermin`, payload)
          closeDialog(kalenderDialog)
          if (result.ok) { window.location.reload(); return }
          brsprechSetStatus(result.body.error || l10n.t('Termin konnte nicht in den Kalender eingetragen werden.'))
        } catch (error) {
          closeDialog(kalenderDialog)
          brsprechSetStatus(l10n.t('Termin konnte nicht in den Kalender eingetragen werden.'))
        }
      })
    }
  }

  // ---- Inline-Edit einer Eintrags-Zeile direkt in der Ereignistabelle ----
  // entry === null bedeutet: neue Zeile (Speichern legt den Eintrag per POST an)
  let inlineEditId = null
  // Callback der neuen (noch nicht gespeicherten) Edit-Zeile: Overlay trägt nur den Termin lokal ein
  let kalenderNewRowCb = null
  const editHauptHtml = entry => {
    const id = entry ? entry.id : 'neu'
    const betId = `brsprech-edit-beteiligte-${id}`
    const tagId = `brsprech-edit-tags-${id}`
    return `
      <td><select class="brsprech-edit-bereich" aria-label="${esc(l10n.t('Bereich'))}">${aktiveBereiche.map(b => `<option value="${esc(b)}">${esc(bereichLabel(b))}</option>`).join('')}</select></td>
      <td>${badgeInputHtml(betId, 'beteiligte')}</td>
      <td><div class="brsprech-edit-inhalt"><textarea class="brsprech-edit-kurzinhalt" rows="1" maxlength="2000" aria-label="${esc(l10n.t('Inhalt'))}"></textarea><label><input type="checkbox" class="brsprech-edit-wichtig"> ${esc(l10n.t('Wichtig'))}</label><button type="button" class="brsprech-edit-zu-fallaufnahme" title="${esc(l10n.t('Als Fallaufnahme öffnen'))}" aria-label="${esc(l10n.t('Als Fallaufnahme öffnen'))}">&rarr; ${esc(l10n.t('Fallaufnahme'))}</button></div></td>
      <td>${badgeInputHtml(tagId, 'tags')}</td>
      <td><input type="text" class="brsprech-edit-aktion" maxlength="255" list="brsprech-aktion-datalist-inline" autocomplete="off" aria-label="${esc(l10n.t('Aktion'))}"></td>
      <td colspan="3"></td>`
  }
  const editNebenHtml = entry => {
    return `
      <td colspan="5"></td>
      <td><button type="button" class="brsprech-kalender-btn" data-entry-id="${esc(entry ? entry.id : 'neu')}" title="${esc(l10n.t('Termin bearbeiten'))}" aria-label="${esc(l10n.t('Termin bearbeiten'))}">${kalenderIconSvg}<span class="hidden-visually">${esc(l10n.t('Termin bearbeiten'))}</span></button></td>
      <td><ul class="brsprech-edit-anhaenge"></ul><label>${esc(l10n.t('Dateien auswählen'))}<input type="file" class="brsprech-edit-dateien" multiple></label></td>
      <td><button type="button" class="brsprech-edit-save icon-checkmark" title="${esc(l10n.t('Änderung speichern'))}" aria-label="${esc(l10n.t('Änderung speichern'))}"><span class="hidden-visually">${esc(l10n.t('Änderung speichern'))}</span></button>
      <button type="button" class="brsprech-edit-cancel icon-close" title="${esc(l10n.t('Abbrechen'))}" aria-label="${esc(l10n.t('Abbrechen'))}"><span class="hidden-visually">${esc(l10n.t('Abbrechen'))}</span></button></td>`
  }

  const verdrahteEditZeile = (tr1, tr2, entry) => {
    const trs = [tr1, tr2].filter(Boolean)
    const tr = tr1
    const q = sel => { for (const t of trs) { const el = t.querySelector(sel); if (el) return el } return null }
    const id = entry ? entry.id : 'neu'
    const betId = `brsprech-edit-beteiligte-${id}`
    const tagId = `brsprech-edit-tags-${id}`
    const anh = entry && Array.isArray(entry.anhaenge) ? entry.anhaenge : []
    const anhHtml = anh.length
      ? anh.map(a => `<li><a class="brsprech-anhang-link" href="${esc(anhangUrl(a.id))}">${esc(a.file_name)}</a> (${esc(l10n.t('{size} KB', { size: String(Math.max(1, Math.round((a.size || 0) / 1024))) }))}) <button type="button" class="brsprech-edit-anhang-loeschen" data-anhang-id="${esc(a.id)}" title="${esc(l10n.t('Anhang entfernen'))}" aria-label="${esc(l10n.t('Anhang entfernen'))}">${esc(l10n.t('Anhang entfernen'))}</button></li>`).join('')
      : `<li>${esc(l10n.t('Keine Anhänge vorhanden.'))}</li>`
    const bereichSelect = q('.brsprech-edit-bereich')
    if (bereichSelect) bereichSelect.value = (entry && entry.bereich) || (aktiveBereiche[0] || '')
    const kurzInput = q('.brsprech-edit-kurzinhalt')
    if (kurzInput) kurzInput.value = (entry && entry.kurzinhalt) || ''
    const aktionInput = q('.brsprech-edit-aktion')
    if (aktionInput) aktionInput.value = (entry && entry.aktion) || ''
    const wichtigInput = q('.brsprech-edit-wichtig')
    if (wichtigInput) wichtigInput.checked = !!(entry && entry.wichtig)
    // Termin wird nur über das Kalender-Overlay gesetzt (neue Zeile: lokal bis zum Autosave)
    let terminOverride = null
    const betInput = setupBadgeInput(q('#' + betId), vorschlaege.beteiligte || [])
    const tagInput = setupBadgeInput(q('#' + tagId), vorschlaege.tags || [])
    ;(entry && Array.isArray(entry.beteiligte) ? entry.beteiligte : []).forEach(v => betInput.add(v))
    ;(entry && Array.isArray(entry.tags) ? entry.tags : []).forEach(v => tagInput.add(v))
    const anhList = q('.brsprech-edit-anhaenge')
    if (anhList) {
      anhList.innerHTML = anhHtml
      if (entry) {
        anhList.querySelectorAll('.brsprech-edit-anhang-loeschen').forEach(button => {
          button.addEventListener('click', async () => {
            const anhangId = button.getAttribute('data-anhang-id')
            try {
              const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/anhaenge/${anhangId}`), {
                method: 'DELETE',
                headers: { 'requesttoken': window.OC.requestToken },
              })
              if (response.ok) {
                const current = detailEntries.find(e => String(e.id) === String(entry.id))
                if (current) current.anhaenge = (Array.isArray(current.anhaenge) ? current.anhaenge : []).filter(a => String(a.id) !== String(anhangId))
                starteInlineEdit(entry.id)
                return
              }
              const body = await response.json().catch(() => ({}))
              brsprechSetStatus(body.error || l10n.t('Dokument konnte nicht entfernt werden.'))
            } catch (error) {
              brsprechSetStatus(l10n.t('Dokument konnte nicht entfernt werden.'))
            }
          })
        })
      }
    }
    const fallBtn = q('.brsprech-edit-zu-fallaufnahme')
    if (fallBtn) fallBtn.addEventListener('click', () => {
      const kurz = q('.brsprech-edit-kurzinhalt')
      openFallDialog({ spId: detailSp.id, entryId: entry ? String(entry.id) : '', notiz: kurz ? kurz.value : '' })
    })
    const val = sel => { const el = q(sel); return el ? el.value : '' }
    const chk = sel => { const el = q(sel); return el ? !!el.checked : false }
    const payloadBauen = () => ({
      bereich: val('.brsprech-edit-bereich'),
      beteiligte: betInput.values(),
      kurzinhalt: val('.brsprech-edit-kurzinhalt'),
      aktion: val('.brsprech-edit-aktion'),
      tags: tagInput.values(),
      wichtig: chk('.brsprech-edit-wichtig'),
      termin_start: entry ? (entry.termin_start || '') : (terminOverride ? terminOverride.start : ''),
      termin_ende: entry ? (entry.termin_ende || '') : (terminOverride ? terminOverride.ende : ''),
    })
    const dateienHochladen = async savedId => {
      const fileInput = q('.brsprech-edit-dateien')
      if (!savedId || !fileInput || !fileInput.files || fileInput.files.length === 0) return true
      for (const file of Array.from(fileInput.files)) {
        const formData = new FormData()
        formData.append('file', file)
        const upload = await sendForm(`/apps/brsprechstundenbuch/api/eintraege/${savedId}/anhaenge`, formData)
        if (!upload.ok) {
          brsprechSetStatus(upload.body.error || l10n.t('Dokument konnte nicht hochgeladen werden.'))
          return false
        }
      }
      return true
    }
    // Autosave für neue Zeilen: Sobald ein Feld der Zeile Inhalt hat, wird (debounced) gespeichert
    let autoSavedId = null
    let autoSaveTimer = null
    const hatInhalt = () => {
      if (val('.brsprech-edit-kurzinhalt').trim() !== '') return true
      if (val('.brsprech-edit-aktion').trim() !== '') return true
      if (betInput.values().length > 0 || tagInput.values().length > 0) return true
      if (chk('.brsprech-edit-wichtig')) return true
      if (terminOverride) return true
      const fileInput = q('.brsprech-edit-dateien')
      if (fileInput && fileInput.files && fileInput.files.length > 0) return true
      if (val('.brsprech-edit-bereich') !== (aktiveBereiche[0] || '')) return true
      return false
    }
    const autosave = async () => {
      autoSaveTimer = null
      if (!hatInhalt()) return
      const payload = payloadBauen()
      try {
        const result = autoSavedId
          ? await putJson(`/apps/brsprechstundenbuch/api/eintraege/${autoSavedId}`, payload)
          : await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${detailSp.id}/eintraege`, payload)
        if (!result.ok) {
          brsprechSetStatus(result.body.error || l10n.t('Eintrag konnte nicht gespeichert werden.'))
          return
        }
        if (!autoSavedId && result.body.eintrag) {
          autoSavedId = result.body.eintrag.id
          trs.forEach(t => t.setAttribute('data-entry-id', String(autoSavedId)))
          detailEntries.push({ id: autoSavedId, sprechstunden_id: detailSp.id, ...payload, anhaenge: [] })
        }
        const local = detailEntries.find(e => String(e.id) === String(autoSavedId))
        if (local) Object.assign(local, payload)
        if (!(await dateienHochladen(autoSavedId))) return
        trs.forEach(t => t.classList.add('brsprech-autosaved'))
        brsprechSetStatus(l10n.t('Eintrag gespeichert.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('Eintrag konnte nicht gespeichert werden.'))
      }
    }
    const scheduleAutosave = () => {
      if (autoSaveTimer) window.clearTimeout(autoSaveTimer)
      autoSaveTimer = window.setTimeout(autosave, 700)
    }
    if (!entry) {
      // Event-Delegation auf beiden Zeilen: input/change/keydown bubbeln (auch von Badge-Feldern und Datei-Input)
      trs.forEach(t => {
        t.addEventListener('input', scheduleAutosave)
        t.addEventListener('change', scheduleAutosave)
        t.addEventListener('keydown', scheduleAutosave)
      })
    }
    const kalBtn = q('.brsprech-kalender-btn')
    if (kalBtn) kalBtn.addEventListener('click', () => {
      openKalenderOverlay(entry ? String(entry.id) : '', entry, entry ? null : (start, ende) => {
        terminOverride = { start, ende }
        scheduleAutosave()
      })
    })
    const saveBtn = q('.brsprech-edit-save')
    if (saveBtn) saveBtn.addEventListener('click', async () => {
      if (!entry && !hatInhalt()) {
        brsprechSetStatus(l10n.t('Zeile ist leer — nichts zu speichern.'))
        return
      }
      const payload = payloadBauen()
      const effectiveId = entry ? entry.id : autoSavedId
      try {
        const result = effectiveId
          ? await putJson(`/apps/brsprechstundenbuch/api/eintraege/${effectiveId}`, payload)
          : await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${detailSp.id}/eintraege`, payload)
        if (!result.ok) {
          brsprechSetStatus(result.body.error || l10n.t('Eintrag konnte nicht gespeichert werden.'))
          return
        }
        const savedId = effectiveId || (result.body.eintrag ? result.body.eintrag.id : null)
        if (!entry && savedId) autoSavedId = savedId
        if (!(await dateienHochladen(savedId))) return
        inlineEditId = null
        window.location.href = `${appBase}?oeffnen=${detailSp.id}`
      } catch (error) {
        brsprechSetStatus(l10n.t('Eintrag konnte nicht gespeichert werden.'))
      }
    })
    const cancelBtn = q('.brsprech-edit-cancel')
    if (cancelBtn) cancelBtn.addEventListener('click', () => {
      inlineEditId = null
      renderDetail(detailSp, detailEntries)
    })
  }

  const starteInlineEdit = entryId => {
    if (!detailHost || !detailSp) return
    const entry = detailEntries.find(e => String(e.id) === String(entryId))
    if (!entry) return
    if (inlineEditId !== null && String(inlineEditId) !== String(entry.id)) renderDetail(detailSp, detailEntries)
    inlineEditId = entry.id
    const tr = detailHost.querySelector(`tr[data-entry-id="${esc(entry.id)}"]`)
    if (!tr) { inlineEditId = null; return }
    let neben = tr.nextElementSibling
    while (neben && neben.getAttribute && neben.getAttribute('data-entry-id') === String(entry.id)) {
      const next = neben.nextElementSibling
      neben.remove()
      neben = next
    }
    tr.classList.remove('brsprech-haupt')
    tr.innerHTML = editHauptHtml(entry)
    const tr2 = document.createElement('tr')
    tr2.setAttribute('data-entry-id', String(entry.id))
    tr2.innerHTML = editNebenHtml(entry)
    tr.after(tr2)
    verdrahteEditZeile(tr, tr2, entry)
  }

  // +Ereignis: hängt eine neue leere Zeile im Edit-Modus an die Ereignistabelle an
  const starteNeueZeile = () => {
    if (!detailHost || !detailSp) return
    if (inlineEditId !== null) renderDetail(detailSp, detailEntries)
    inlineEditId = 'neu'
    const tbody = detailHost.querySelector('.brsprech-eintraege-table tbody')
    if (!tbody) { inlineEditId = null; return }
    const tr = document.createElement('tr')
    tr.setAttribute('data-entry-id', 'neu')
    tbody.appendChild(tr)
    const tr2 = document.createElement('tr')
    tr2.setAttribute('data-entry-id', 'neu')
    tbody.appendChild(tr2)
    tr.innerHTML = editHauptHtml(null)
    tr2.innerHTML = editNebenHtml(null)
    verdrahteEditZeile(tr, tr2, null)
  }

  // Kalender-Overlay (Nextcloud-Calendar-Optik) für einen Eintrag oder eine neue Edit-Zeile
  const openKalenderOverlay = async (entryId, entry, newRowCb) => {
    buildDialogs()
    kalenderNewRowCb = newRowCb || null
    const entryIdInput = dialogsHost.querySelector('#brsprech-kalender-entry-id')
    if (entryIdInput) entryIdInput.value = entryId || ''
    dialogsHost.querySelector('#brsprech-kalender-summary').value = entry && entry.kurzinhalt ? entry.kurzinhalt : ''
    dialogsHost.querySelector('#brsprech-kalender-datum').value = entry && entry.termin_start ? isoToLocalDatum(entry.termin_start) : ''
    dialogsHost.querySelector('#brsprech-kalender-beginn').value = entry && entry.termin_start ? isoToLocalZeit(entry.termin_start) : ''
    dialogsHost.querySelector('#brsprech-kalender-ende-datum').value = entry && entry.termin_ende ? isoToLocalDatum(entry.termin_ende) : (entry && entry.termin_start ? isoToLocalDatum(entry.termin_start) : '')
    dialogsHost.querySelector('#brsprech-kalender-ende').value = entry && entry.termin_ende ? isoToLocalZeit(entry.termin_ende) : ''
    dialogsHost.querySelector('#brsprech-kalender-description').value = ''
    await ladeKalenderAuswahl()
    showDialog(dialogsHost.querySelector('#brsprech-kalender-dialog'))
  }

  // ---- Handler in der Detailansicht ----
  const wireDetail = () => {
    if (!detailHost) return
    const spId = detailSp ? detailSp.id : null
    detailHost.querySelectorAll('.brsprech-zurueck').forEach(button => {
      button.addEventListener('click', closeDetail)
    })
    detailHost.querySelectorAll('.brsprech-bearbeiter-plus').forEach(button => {
      button.addEventListener('click', () => {
        buildDialogs()
        const form = dialogsHost.querySelector('#brsprech-bearbeiter-form')
        form.setAttribute('data-sp-id', spId)
        const uidInput = form.querySelector('[name="uid"]')
        if (uidInput) uidInput.value = ''
        showDialog(dialogsHost.querySelector('#brsprech-bearbeiter-dialog'))
      })
    })
    detailHost.querySelectorAll('.brsprech-bearbeiter-entfernen').forEach(button => {
      const label = button.textContent
      button.addEventListener('click', async () => {
        const uid = button.getAttribute('data-uid')
        if (!spId || !uid) return
        if (button.dataset.armed !== '1') {
          button.dataset.armed = '1'
          button.textContent = l10n.t('Wirklich entfernen?')
          window.setTimeout(() => { button.dataset.armed = '0'; button.textContent = label }, 5000)
          return
        }
        button.dataset.armed = '0'
        button.textContent = label
        const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/bearbeiter/${encodeURIComponent(uid)}`), {
          method: 'DELETE',
          headers: { 'requesttoken': window.OC.requestToken },
        })
        if (response.ok) { window.location.reload(); return }
        const body = await response.json().catch(() => ({}))
        brsprechSetStatus(body.error || l10n.t('Bearbeiter konnte nicht entfernt werden.'))
      })
    })
    detailHost.querySelectorAll('.brsprech-ereignis-plus').forEach(button => {
      button.addEventListener('click', () => starteNeueZeile())
    })
    detailHost.querySelectorAll('.brsprech-eintrag-bearbeiten').forEach(button => {
      button.addEventListener('click', () => {
        starteInlineEdit(button.getAttribute('data-entry-id'))
      })
    })
    detailHost.querySelectorAll('.brsprech-kalender-btn').forEach(button => {
      button.addEventListener('click', () => {
        const entry = detailEntries.find(e => String(e.id) === String(button.getAttribute('data-entry-id')))
        openKalenderOverlay(button.getAttribute('data-entry-id') || '', entry, null)
      })
    })
    detailHost.querySelectorAll('.brsprech-loeschen').forEach(button => {
      const label = button.textContent
      button.addEventListener('click', async () => {
        if (!spId) return
        if (button.dataset.armed !== '1') {
          button.dataset.armed = '1'
          button.textContent = l10n.t('Wirklich löschen?')
          window.setTimeout(() => { button.dataset.armed = '0'; button.textContent = label }, 5000)
          return
        }
        button.dataset.armed = '0'
        button.textContent = label
        const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}`), {
          method: 'DELETE',
          headers: { 'requesttoken': window.OC.requestToken },
        })
        if (response.ok) { window.location.href = appBase; return }
        const body = await response.json().catch(() => ({}))
        brsprechSetStatus(body.error || l10n.t('Sprechstunde konnte nicht gelöscht werden.'))
      })
    })
  }

  // ---- Statische Bereiche: Fall-Neuer-Button, Fall-Status, Einstellungen ----
  const fallNeuButton = document.getElementById('brsprech-fall-neu')
  if (fallNeuButton) fallNeuButton.addEventListener('click', () => { openFallDialog({}) })

  document.querySelectorAll('.brsprech-fall-status').forEach(select => {
    select.addEventListener('change', async () => {
      const fallId = select.getAttribute('data-fall-id')
      try {
        const result = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}/status`, { status: select.value })
        if (result.ok) { brsprechSetStatus(l10n.t('Status aktualisiert.')); return }
        brsprechSetStatus(result.body.error || l10n.t('Status konnte nicht geändert werden.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('Status konnte nicht geändert werden.'))
      }
    })
  })

  // ---- Einstellungen: Bereiche anlegen/löschen (Lösch-Verfahren bei Alteinträgen) ----
  const slugifyBereich = label => {
    const map = { ä: 'ae', ö: 'oe', ü: 'ue', ß: 'ss', é: 'e', è: 'e', á: 'a', à: 'a', ú: 'u', ó: 'o' }
    return label.toLowerCase().split('').map(c => map[c] || c).join('')
      .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 32) || 'bereich'
  }
  const bereicheTabelle = document.getElementById('brsprech-bereiche-tabelle')
  const bereicheStatus = document.getElementById('brsprech-bereiche-status')
  const bereichStatus = text => { if (bereicheStatus) bereicheStatus.textContent = text }
  const aktionsHtml = key => `
            <button type="button" class="brsprech-bereich-rename icon-rename" data-key="${esc(key)}" title="${esc(l10n.t('Bereich umbenennen'))}" aria-label="${esc(l10n.t('Bereich umbenennen'))}"><span class="hidden-visually">${esc(l10n.t('Bereich umbenennen'))}</span></button>
            <button type="button" class="brsprech-bereich-loeschen icon-delete" data-key="${esc(key)}" title="${esc(l10n.t('Bereich löschen'))}" aria-label="${esc(l10n.t('Bereich löschen'))}"><span class="hidden-visually">${esc(l10n.t('Bereich löschen'))}</span></button>`
  const aktuelleBereichePayload = () => Array.from((bereicheTabelle || { querySelectorAll: () => [] }).querySelectorAll('tr[data-key]')).map(tr => {
    const renameInput = tr.querySelector('.brsprech-bereich-rename-input')
    const labelSpan = tr.querySelector('.brsprech-bereich-label')
    return {
      key: tr.getAttribute('data-key'),
      label: renameInput ? renameInput.value : (labelSpan ? labelSpan.textContent : tr.getAttribute('data-key')),
    }
  })
  const bereicheSpeichern = async (bereiche, loeschungen) => {
    const result = await postJson('/apps/brsprechstundenbuch/api/admin/bereiche', { bereiche, loeschungen: loeschungen || {} })
    return result
  }
  const anlegenForm = document.getElementById('brsprech-bereich-anlegen-form')
  if (anlegenForm) {
    anlegenForm.addEventListener('submit', async event => {
      event.preventDefault()
      const input = document.getElementById('brsprech-bereich-neu')
      const label = (input.value || '').trim()
      if (!label) return
      const key = slugifyBereich(label)
      const payload = aktuelleBereichePayload()
      if (payload.some(b => b.key === key)) {
        bereichStatus(l10n.t('Bereich existiert bereits.'))
        return
      }
      payload.push({ key, label })
      try {
        const result = await bereicheSpeichern(payload)
        if (result.ok) { window.location.href = appBase; return }
        bereichStatus(result.body.error || l10n.t('Bereich konnte nicht angelegt werden.'))
      } catch (error) {
        bereichStatus(l10n.t('Bereich konnte nicht angelegt werden.'))
      }
    })
  }
  // Inline-Rename: Stift-Icon -> Eingabefeld + Speichern/Abbrechen-Icons in der Zeile
  const starteRename = tr => {
    const key = tr.getAttribute('data-key')
    const label = ((tr.querySelector('.brsprech-bereich-label') || {}).textContent || key)
    const zelle = tr.querySelector('.brsprech-bereich-zelle')
    const aktionen = tr.querySelector('.brsprech-bereich-aktionen')
    if (zelle) zelle.innerHTML = `<input type="text" class="brsprech-bereich-rename-input" maxlength="64" value="${esc(label)}" aria-label="${esc(l10n.t('Bereich umbenennen'))}">`
    if (aktionen) aktionen.innerHTML = `
            <button type="button" class="brsprech-bereich-rename-save icon-checkmark" data-key="${esc(key)}" title="${esc(l10n.t('Änderung speichern'))}" aria-label="${esc(l10n.t('Änderung speichern'))}"><span class="hidden-visually">${esc(l10n.t('Änderung speichern'))}</span></button>
            <button type="button" class="brsprech-bereich-rename-cancel icon-close" data-key="${esc(key)}" title="${esc(l10n.t('Abbrechen'))}" aria-label="${esc(l10n.t('Abbrechen'))}"><span class="hidden-visually">${esc(l10n.t('Abbrechen'))}</span></button>`
    const input = tr.querySelector('.brsprech-bereich-rename-input')
    if (input) input.focus()
  }
  const renameAbbrechen = tr => {
    const key = tr.getAttribute('data-key')
    const b = aktuelleBereichePayload().find(x => x.key === key)
    const label = b ? b.label : key
    const zelle = tr.querySelector('.brsprech-bereich-zelle')
    const aktionen = tr.querySelector('.brsprech-bereich-aktionen')
    if (zelle) zelle.innerHTML = `<span class="brsprech-bereich-label">${esc(label)}</span> <span class="brsprech-bereich-key">(${esc(key)})</span>`
    if (aktionen) aktionen.innerHTML = aktionsHtml(key)
  }
  const renameSpeichern = async (tr, key) => {
    const input = tr.querySelector('.brsprech-bereich-rename-input')
    const label = ((input && input.value) || '').trim()
    if (!label) {
      bereichStatus(l10n.t('Ungültiges Bereichs-Label.'))
      return
    }
    const payload = aktuelleBereichePayload().map(b => b.key === key ? { key, label } : b)
    try {
      const result = await bereicheSpeichern(payload)
      if (result.ok) { window.location.href = appBase; return }
      bereichStatus(result.body.error || l10n.t('Bereich konnte nicht umbenannt werden.'))
    } catch (error) {
      bereichStatus(l10n.t('Bereich konnte nicht umbenannt werden.'))
    }
  }
  const loeschDialogKey = { value: null }
  const oeffneLoeschDialog = (key, label, anzahl, zielKeys) => {
    buildDialogs()
    const dialog = dialogsHost.querySelector('#brsprech-bereich-loeschen-dialog')
    loeschDialogKey.value = key
    dialogsHost.querySelector('#brsprech-bereich-loeschen-key').value = key
    dialogsHost.querySelector('#brsprech-bereich-loeschen-info').textContent = l10n.t('Es gibt {anzahl} Einträge im Bereich „{label}“. Wie soll mit den Alteinträgen verfahren werden?', { anzahl: String(anzahl), label })
    const zielSelect = dialogsHost.querySelector('#brsprech-bereich-loeschen-ziel')
    zielSelect.innerHTML = zielKeys.map(k => `<option value="${esc(k)}">${esc(bereichLabel(k))}</option>`).join('')
    const umordnenRadio = dialogsHost.querySelector('input[name="verfahren"][value="zuordnen"]')
    zielSelect.disabled = true
    umordnenRadio.onchange = () => { zielSelect.disabled = !umordnenRadio.checked }
    showDialog(dialog)
  }
  if (bereicheTabelle) {
    bereicheTabelle.addEventListener('click', async event => {
      const saveBtn = event.target.closest('.brsprech-bereich-rename-save')
      const cancelBtn = event.target.closest('.brsprech-bereich-rename-cancel')
      const renameBtn = event.target.closest('.brsprech-bereich-rename')
      const loeschBtn = event.target.closest('.brsprech-bereich-loeschen')
      const button = saveBtn || cancelBtn || renameBtn || loeschBtn
      if (!button) return
      const key = button.getAttribute('data-key')
      const tr = button.closest('tr')
      if (!tr) return
      if (saveBtn) { await renameSpeichern(tr, key); return }
      if (cancelBtn) { renameAbbrechen(tr); return }
      if (renameBtn) { starteRename(tr); return }
      // Löschen
      const label = ((tr.querySelector('.brsprech-bereich-label') || {}).textContent || key)
      const anzahl = Number(tr.getAttribute('data-anzahl') || '0')
      const zielKeys = aktuelleBereichePayload().map(b => b.key).filter(k => k !== key)
      if (zielKeys.length === 0) {
        bereichStatus(l10n.t('Mindestens ein Bereich muss aktiv bleiben.'))
        return
      }
      if (anzahl === 0) {
        // keine Alteinträge: direkt löschen
        try {
          const result = await bereicheSpeichern(aktuelleBereichePayload().filter(b => b.key !== key))
          if (result.ok) { window.location.href = appBase; return }
          bereichStatus(result.body.error || l10n.t('Bereich konnte nicht gelöscht werden.'))
        } catch (error) {
          bereichStatus(l10n.t('Bereich konnte nicht gelöscht werden.'))
        }
        return
      }
      oeffneLoeschDialog(key, label, anzahl, zielKeys)
    })
  }
  const wireLoeschDialog = () => {
    const form = dialogsHost ? dialogsHost.querySelector('#brsprech-bereich-loeschen-form') : null
    if (!form) return
    dialogsHost.querySelector('#brsprech-bereich-loeschen-abbrechen').addEventListener('click', () => closeDialog(dialogsHost.querySelector('#brsprech-bereich-loeschen-dialog')))
    form.addEventListener('submit', async event => {
      event.preventDefault()
      const key = dialogsHost.querySelector('#brsprech-bereich-loeschen-key').value
      const verfahren = (dialogsHost.querySelector('input[name="verfahren"]:checked') || { value: 'behalten' }).value
      const ziel = dialogsHost.querySelector('#brsprech-bereich-loeschen-ziel').value
      const loeschungen = { [key]: verfahren === 'zuordnen' ? { verfahren, ziel } : { verfahren: 'behalten' } }
      try {
        const result = await bereicheSpeichern(aktuelleBereichePayload().filter(b => b.key !== key), loeschungen)
        if (result.ok) { window.location.href = appBase; return }
        if (result.status === 422 && result.body.anzahl_eintraege !== undefined) {
          closeDialog(dialogsHost.querySelector('#brsprech-bereich-loeschen-dialog'))
          bereichStatus(result.body.error || l10n.t('Bereich konnte nicht gelöscht werden.'))
          return
        }
        bereichStatus(result.body.error || l10n.t('Bereich konnte nicht gelöscht werden.'))
      } catch (error) {
        bereichStatus(l10n.t('Bereich konnte nicht gelöscht werden.'))
      }
    })
  }
}
