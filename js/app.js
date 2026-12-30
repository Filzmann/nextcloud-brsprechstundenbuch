const brsprechRoot = document.getElementById('brsprechstundenbuch-app')
if (brsprechRoot) {
  const l10n = window.BrSprechstundenbuch.l10n
  const brsprechStatus = document.getElementById('brsprechstundenbuch-status')
  const brsprechSetStatus = text => { if (brsprechStatus) brsprechStatus.textContent = text }

  // App-Menüzeile klebt sticky unter dem Suite-Menü (orgsuite-host ist selbst sticky top:0)
  const orgsuiteHost = brsprechRoot.querySelector('.orgsuite-host')
  const menueleiste = document.getElementById('brsprech-menueleiste')
  const zurueckLeiste = document.getElementById('brsprech-zurueck-leiste')
  const suiteOffsetAktualisieren = () => {
    if (!orgsuiteHost || !menueleiste || !menueleiste.style || !menueleiste.style.setProperty) return
    menueleiste.style.setProperty('--brsprech-suite-top', (orgsuiteHost.offsetHeight + 8) + 'px') // 8px = margin-bottom des Suite-Menüs
  }
  suiteOffsetAktualisieren()
  if (typeof ResizeObserver !== 'undefined' && orgsuiteHost) new ResizeObserver(suiteOffsetAktualisieren).observe(orgsuiteHost)
  if (typeof window.addEventListener === 'function') window.addEventListener('resize', suiteOffsetAktualisieren)

  const appBase = window.OC.generateUrl('/apps/brsprechstundenbuch/')
  const currentUid = brsprechRoot.getAttribute('data-current-uid') || ''
  let aktiveBereiche = []
  try { aktiveBereiche = JSON.parse(brsprechRoot.getAttribute('data-aktive-bereiche') || '[]') } catch (error) { aktiveBereiche = [] }
  let vorschlaege = { beteiligte: [], tags: [], aktionen: [] }
  if (!Array.isArray(vorschlaege.aktionen)) vorschlaege.aktionen = []
  try { vorschlaege = JSON.parse(brsprechRoot.getAttribute('data-vorschlaege') || '{"beteiligte":[],"tags":[],"aktionen":[]}') } catch (error) { /* Attribut ungültig ignorieren */ }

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
  // Termin-Zeiten kommen als UTC-ISO (mit Z) oder als naive DB-Strings (Y-m-d H:i:s = UTC-Walltime).
  // Naive Strings duerfen NICHT als Lokalzeit geparst werden, sonst verschiebt sich die Zeit um den
  // UTC-Offset (Sommerzeit Europe/Berlin +2h, Winter +1h).
  const parseTerminDate = value => {
    const s = String(value || '')
    if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?(\.\d+)?$/.test(s)) return new Date(s.replace(' ', 'T') + 'Z')
    return new Date(s)
  }
  const isoToLocalInput = iso => {
    const d = parseTerminDate(iso)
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
    if (!dialog || dialog.open) return // bereits offen: erneutes showModal() wirft sonst InvalidStateError
    if (typeof dialog.showModal === 'function') dialog.showModal()
    else dialog.setAttribute('open', 'open')
  }
  const closeDialog = dialog => {
    if (!dialog) return
    if (typeof dialog.close === 'function') dialog.close()
    else dialog.removeAttribute('open')
  }
  // Overlay öffnet in der Nähe seines Auslöser-Buttons (position: fixed aus dem Button-Rechteck, klappt bei Bedarf nach oben)
  const DIALOG_IDS = ['brsprech-bearbeiter-dialog', 'brsprech-fall-dialog', 'brsprech-fall-wahl-dialog', 'brsprech-kalender-dialog', 'brsprech-anhang-dialog', 'brsprech-bereich-loeschen-dialog', 'brsprech-tags-dialog']
  const schliesseAndereDialoge = except => {
    if (!dialogsHost) return
    for (const id of DIALOG_IDS) {
      const d = dialogsHost.querySelector('#' + id)
      if (d && d !== except && d.open) closeDialog(d)
    }
  }
  // Anker der positionierten Overlays (für erneutes Einklemmen, wenn z. B. das Such-Dropdown auf-/zuklappt)
  const dialogAnker = new WeakMap()
  // Overlay komplett im Viewport halten — inkl. absolut aufgeklappter Inhalte (Such-Dropdown der Fallaufnahme),
  // die über den Dialog hinausragen und sonst unten aus dem Viewport laufen
  const dialogImViewport = dialog => {
    if (!dialog || !dialog.open) return
    const anchor = dialogAnker.get(dialog)
    if (!anchor || typeof anchor.getBoundingClientRect !== 'function') return
    const rect = anchor.getBoundingClientRect()
    const vw = window.innerWidth || 1024
    const vh = window.innerHeight || 768
    const margin = 8
    const dw = dialog.offsetWidth || 360
    let dh = dialog.offsetHeight || 240
    const suggests = Array.from(dialog.querySelectorAll('.brsprech-fall-suggest')).filter(el => !el.hidden)
    for (const el of suggests) {
      const wrap = el.offsetParent
      const basis = wrap && wrap !== dialog ? (wrap.offsetTop || 0) : 0
      dh = Math.max(dh, basis + (el.offsetTop || 0) + (el.offsetHeight || 0))
    }
    const left = Math.max(margin, Math.min(rect.left, vw - dw - margin))
    let top = rect.bottom + 4
    if (top + dh > vh - margin) top = rect.top - dh - 4
    top = Math.max(margin, Math.min(top, vh - dh - margin))
    dialog.style.position = 'fixed'
    dialog.style.margin = '0'
    dialog.style.left = `${Math.round(left)}px`
    dialog.style.top = `${Math.round(top)}px`
    // Passt es selbst eingeklemmt nicht (sehr kleiner Viewport): Dialog und Dropdown auf den verfügbaren Platz deckeln
    if (top + dh > vh - margin) {
      dialog.style.maxHeight = `${Math.max(0, vh - 2 * margin)}px`
      for (const el of suggests) {
        const wrap = el.offsetParent
        const basis = wrap && wrap !== dialog ? (wrap.offsetTop || 0) : 0
        el.style.maxHeight = `${Math.max(0, vh - 2 * margin - top - basis - (el.offsetTop || 0))}px`
      }
    } else {
      dialog.style.maxHeight = ''
      for (const el of suggests) el.style.maxHeight = ''
    }
  }
  // Overlay öffnet in der Nähe seines Auslöser-Buttons und bleibt vollständig im Viewport
  const showDialogNear = (dialog, anchor) => {
    if (!dialog) return
    schliesseAndereDialoge(dialog)
    showDialog(dialog)
    if (anchor) dialogAnker.set(dialog, anchor)
    dialogImViewport(dialog)
  }

  let bereichLabels = { post: 'Post', tel: 'Telefon', email: 'E-Mail', fax: 'Fax', kopano: 'Kopano', besuch: 'Besuch', todo: 'TODOs', dpa_verlaengerung: 'DPA-Verlängerung' }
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
    const d = parseTerminDate(iso)
    if (Number.isNaN(d.getTime())) return ''
    return `${l10n.date(d, { day: '2-digit', month: '2-digit', year: 'numeric' })} ${l10n.time(d)}`
  }
  // Kompaktes Termin-Format der Lese-Ansicht: dd.mm.YY HH:ii (lokale Zeit)
  const fmtTerminKurz = iso => {
    const d = parseTerminDate(iso)
    if (Number.isNaN(d.getTime())) return ''
    return `${pad2(d.getDate())}.${pad2(d.getMonth() + 1)}.${String(d.getFullYear()).slice(-2)} ${pad2(d.getHours())}:${pad2(d.getMinutes())}`
  }
  // Terminbereich: Start als dd.mm.YY HH:ii, Ende nur als Uhrzeit (HH:ii), solange derselbe lokale Tag
  const fmtTerminBereich = (startIso, endeIso) => {
    const start = fmtTerminKurz(startIso)
    if (!endeIso) return start
    const dStart = parseTerminDate(startIso)
    const dEnde = parseTerminDate(endeIso)
    if (Number.isNaN(dStart.getTime()) || Number.isNaN(dEnde.getTime())) return start
    const gleicherTag = dStart.getFullYear() === dEnde.getFullYear() && dStart.getMonth() === dEnde.getMonth() && dStart.getDate() === dEnde.getDate()
    if (gleicherTag) return `${start}–${pad2(dEnde.getHours())}:${pad2(dEnde.getMinutes())}`
    return `${start}–${fmtTerminKurz(endeIso)}`
  }
  const anhangUrl = id => window.OC.generateUrl(`/apps/brsprechstundenbuch/api/anhaenge/${id}`)
  // Anhang-Button pro Eintragszeile: Icon allein reicht nicht — die Anzahl (Badge) bzw. das Fehlen
  // des Badges zeigt, ob bereits Anhänge vorhanden sind oder nur der Upload angeboten wird.
  const anhangBtnHtml = entry => {
    const anh = entry && Array.isArray(entry.anhaenge) ? entry.anhaenge : []
    const n = anh.length
    const label = n > 0 ? l10n.t('Anhänge: {anzahl} vorhanden', { anzahl: String(n) }) : l10n.t('Anhänge hinzufügen')
    return `<button type="button" class="brsprech-anhang-btn${n > 0 ? ' brsprech-hat-anhaenge' : ''}" data-entry-id="${esc(entry ? entry.id : 'neu')}" title="${esc(label)}" aria-label="${esc(label)}">${anhangIconSvg}${n > 0 ? `<span class="brsprech-anhang-anzahl">${n}</span>` : ''}<span class="hidden-visually">${esc(label)}</span></button>`
  }
  // Lese-Ansicht: hochgeladene Anhänge als Download-Links direkt in der Anhang-Zelle der Zeile
  const anhangLinksHtml = entry => {
    const anh = entry && Array.isArray(entry.anhaenge) ? entry.anhaenge : []
    return anh.map(a => `<a class="brsprech-anhang-link" href="${esc(anhangUrl(a.id))}">${esc(a.file_name)}</a>`).join(' ')
  }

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
    if (tab.id === 'tab-mog') ladeMogListe()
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

  // Volltextsuche über alle Sprechstunden („wann war das nochmal mit …“), serverseitig via GET /api/suche
  const sucheInput = document.getElementById('brsprech-suche')
  const sucheErgebnisse = document.getElementById('brsprech-suche-ergebnisse')
  let sucheTimer = null
  const highlightTreffer = (text, q) => {
    const raw = String(text || '')
    const idx = raw.toLowerCase().indexOf(String(q || '').toLowerCase())
    if (idx === -1 || String(q || '') === '') return esc(raw)
    return esc(raw.slice(0, idx)) + '<mark>' + esc(raw.slice(idx, idx + String(q).length)) + '</mark>' + esc(raw.slice(idx + String(q).length))
  }
  const renderSucheErgebnisse = (treffer, q) => {
    if (!sucheErgebnisse) return
    if (!treffer.length) {
      sucheErgebnisse.innerHTML = `<p>${esc(l10n.t('Keine Treffer.'))}</p>`
      sucheErgebnisse.hidden = false
      return
    }
    sucheErgebnisse.innerHTML = treffer.map(gruppe => {
      const sp = gruppe.sprechstunde || {}
      const eintraege = Array.isArray(gruppe.eintraege) ? gruppe.eintraege : []
      const rows = eintraege.map(e => {
        const bet = (Array.isArray(e.beteiligte) ? e.beteiligte : []).join(', ')
        const tags = (Array.isArray(e.tags) ? e.tags : []).map(tg => `<span class="brsprech-badge">${esc(tg)}</span>`).join(' ')
        const wichtig = e.wichtig ? ` <span class="brsprech-badge brsprech-badge-wichtig">${esc(l10n.t('Wichtig'))}</span>` : ''
        const mog = e.mog ? ` <span class="brsprech-badge brsprech-badge-mog">${esc(l10n.t('MoG'))}</span>` : ''
        return `<li><span class="brsprech-badge">${esc(bereichLabel(e.bereich))}</span> ${highlightTreffer(e.kurzinhalt || e.aktion || '', q)}${wichtig}${mog} <span class="brsprech-suche-meta">${esc(bet)}${bet && tags ? ' · ' : ''}${tags}</span></li>`
      }).join('')
      return `<section class="brsprech-suche-gruppe"><h4>${esc(l10n.t('Sprechstunde {datum} - {mitglied}', { datum: fmtDatum(sp.sprechstunde_date), mitglied: sp.member_uid }))}</h4><ul class="brsprech-suche-liste">${rows}</ul><p><button type="button" class="brsprech-suche-oeffnen" data-sp-id="${esc(sp.id)}">${esc(l10n.t('Öffnen'))}</button></p></section>`
    }).join('')
    sucheErgebnisse.hidden = false
    sucheErgebnisse.querySelectorAll('.brsprech-suche-oeffnen').forEach(btn => {
      btn.addEventListener('click', () => { openDetail(btn.getAttribute('data-sp-id')) })
    })
  }
  const sucheAusfuehren = async () => {
    sucheTimer = null
    if (!sucheInput || !sucheErgebnisse) return
    const q = sucheInput.value.trim()
    if (q.length < 2) { sucheErgebnisse.hidden = true; sucheErgebnisse.innerHTML = ''; return }
    try {
      const res = await getJson('/apps/brsprechstundenbuch/api/suche?q=' + encodeURIComponent(q))
      if (!res.ok) {
        brsprechSetStatus((res.body && res.body.error) || l10n.t('Suche fehlgeschlagen.'))
        return
      }
      renderSucheErgebnisse(Array.isArray(res.body.treffer) ? res.body.treffer : [], q)
    } catch (error) {
      brsprechSetStatus(l10n.t('Suche fehlgeschlagen.'))
    }
  }
  if (sucheInput && sucheErgebnisse) {
    sucheInput.addEventListener('input', () => {
      if (sucheTimer) window.clearTimeout(sucheTimer)
      sucheTimer = window.setTimeout(sucheAusfuehren, 300)
    })
    sucheInput.addEventListener('keydown', event => {
      if (event.key === 'Enter') { event.preventDefault(); if (sucheTimer) window.clearTimeout(sucheTimer); sucheAusfuehren() }
    })
  }

  // ---- Detailansicht (wird erst beim Öffnen einer Sprechstunde dynamisch gerendert) ----
  const uebersicht = document.getElementById('brsprech-uebersicht')
  const detailHost = document.getElementById('brsprech-detail-host')
  let detailSp = null
  let detailEntries = []
  // Sortierung/Filter der Ereignistabelle: Klick auf eine Kopfzeile sortiert (asc/desc),
  // die Filterzeile im Tablehead schränkt die sichtbaren Zeilen ein.
  let eintragSort = { key: 'default', dir: 1 }
  // tags ist Kombifeld (Multi-Select mit Checkboxen) -> Array; aktion ist Textfeld -> Teilstring
  let eintragFilter = { bereich: '', beteiligte: '', inhalt: '', tags: [], aktion: '', wichtig: false }
  // Referenz auf die automatisch gestartete leere Edit-Zeile (data-entry-id="neu")
  let neuRowTr = null
  // Globale Panel-Zuklapp-Listener (Klick außerhalb/Escape) nur einmal registrieren
  let kombiGlobalGebunden = false
  const sichtbareEintraege = () => {
    const f = eintragFilter
    const norm = v => String(v || '').toLowerCase()
    const list = detailEntries.filter(e => {
      if (f.bereich && e.bereich !== f.bereich) return false
      if (f.wichtig && !e.wichtig) return false
      if (f.beteiligte) {
        const q = norm(f.beteiligte)
        if (!(Array.isArray(e.beteiligte) ? e.beteiligte : []).some(b => norm(b).includes(q)) && !norm(e.absender).includes(q)) return false
      }
      if (f.inhalt && !norm(e.kurzinhalt).includes(norm(f.inhalt))) return false
      if (Array.isArray(f.tags) && f.tags.length && !(Array.isArray(e.tags) ? e.tags : []).some(t => f.tags.includes(t))) return false
      if (f.aktion && !norm(e.aktion).includes(norm(f.aktion))) return false
      return true
    })
    if (eintragSort.key !== 'default') {
      const key = eintragSort.key
      const dir = eintragSort.dir
      const bereichOrder = aktiveBereiche
      const cmp = (a, b) => {
        if (key === 'termin') {
          const ta = String(a.termin_start || '')
          const tb = String(b.termin_start || '')
          // Einträge ohne Termin stehen immer hinten (unabhängig von der Richtung)
          if (ta === '' || tb === '') return (ta === '' ? 1 : -1) || ((a.id | 0) - (b.id | 0))
          return dir * (ta < tb ? -1 : ta > tb ? 1 : ((a.id | 0) - (b.id | 0)))
        }
        if (key === 'bereich') {
          const oa = bereichOrder.indexOf(a.bereich)
          const ob = bereichOrder.indexOf(b.bereich)
          return dir * (((oa === -1 ? 99 : oa) - (ob === -1 ? 99 : ob)) || ((a.id | 0) - (b.id | 0)))
        }
        const felder = { beteiligte: e => (Array.isArray(e.beteiligte) ? e.beteiligte : []).join(', '), tags: e => (Array.isArray(e.tags) ? e.tags : []).join(', '), inhalt: e => e.kurzinhalt || '', aktion: e => e.aktion || '' }
        const va = felder[key] ? felder[key](a) : ''
        const vb = felder[key] ? felder[key](b) : ''
        return dir * (norm(va).localeCompare(norm(vb)) || ((a.id | 0) - (b.id | 0)))
      }
      list.sort(cmp)
    }
    return list
  }
  // Nach Sortier-Änderung: Detail neu rendern (übernimmt Sortierung), offene Edit-Zeile wieder öffnen
  const reRenderSortFilter = () => {
    if (!detailSp) return
    const offen = inlineEditId
    renderDetail(detailSp, detailEntries)
    if (offen !== null && String(offen) !== 'neu') starteInlineEdit(offen)
  }
  const leerHinweis = () => detailEntries.length === 0 ? l10n.t('Noch keine Einträge in dieser Sprechstunde.') : l10n.t('Keine Einträge passen zum Filter.')
  // Anzeige-Zeilen (tbody) der Ereignistabelle aus den aktuell sichtbaren (sortiert/gefiltert) Einträgen
  const eintragZeilenHtml = () => {
    const canEdit = !!(detailSp && detailSp.can_edit === true)
    return sichtbareEintraege().map(e => {
      const bet = (Array.isArray(e.beteiligte) ? e.beteiligte : []).map(b => `<span class="brsprech-badge">${esc(b)}</span>`).join(' ')
      const tagList = Array.isArray(e.tags) ? e.tags : []
      // Tag-Cloud bleibt in der Zeile (eigener kleiner Scrollbalken); das Overlay zeigt alle Tags über der Tabelle
      const tags = tagList.length
        ? `<div class="brsprech-tag-cloud">${tagList.map(tg => `<span class="brsprech-badge">${esc(tg)}</span>`).join(' ')}</div><button type="button" class="brsprech-tag-overlay-btn" data-entry-id="${esc(e.id)}" title="${esc(l10n.t('Alle Tags anzeigen'))}" aria-label="${esc(l10n.t('Alle Tags anzeigen'))}"><span class="icon-tag" aria-hidden="true"></span>${tagList.length}</button>`
        : ''
      const ergaenzungen = (Array.isArray(e.ergaenzungen) ? e.ergaenzungen : []).map(g => `<li>${esc(g.text || '')} <span class="brsprech-ergaenzung-meta">${esc(l10n.t('Korrektur von {autor} am {datum}', { autor: String(g.actor_uid || ''), datum: fmtDatum(String(g.created_at || '').slice(0, 10)) }))}</span></li>`).join('')
      const ergHtml = ergaenzungen ? `<ul class="brsprech-ergaenzungen">${ergaenzungen}</ul>` : ''
      const pen = canEdit ? `<button type="button" class="brsprech-eintrag-bearbeiten" data-entry-id="${esc(e.id)}" aria-label="${esc(l10n.t('Eintrag bearbeiten'))}" title="${esc(l10n.t('Eintrag bearbeiten'))}"><span class="icon-rename" aria-hidden="true"></span><span class="hidden-visually">${esc(l10n.t('Eintrag bearbeiten'))}</span></button> ` : ''
      const del = canEdit ? `<button type="button" class="brsprech-eintrag-loeschen icon-delete" data-entry-id="${esc(e.id)}" aria-label="${esc(l10n.t('Eintrag löschen'))}" title="${esc(l10n.t('Eintrag löschen'))}"><span class="hidden-visually">${esc(l10n.t('Eintrag löschen'))}</span></button>` : ''
      const mogBtn = canEdit ? `<button type="button" class="brsprech-mog-btn${e.mog ? ' brsprech-mog-aktiv' : ''}" data-entry-id="${esc(e.id)}" aria-pressed="${e.mog ? 'true' : 'false'}" aria-label="${esc(e.mog ? l10n.t('MoG-Markierung entfernen') : l10n.t('Für das Monatsgespräch markieren'))}" title="${esc(e.mog ? l10n.t('MoG-Markierung entfernen') : l10n.t('Für das Monatsgespräch markieren'))}">${esc(l10n.t('MoG'))}</button> ` : ''
      // Lese-Ansicht: Termin als "dd.mm.YY HH:ii <Titel>" direkt in der Zelle sichtbar; der
      // Termin-/Anhang-Button wird erst im Bearbeitungsmodus (Stift gedrückt) gerendert
      const terminAnzeige = e.termin_start
        ? `<span class="brsprech-termin-text">${esc(fmtTerminBereich(e.termin_start, e.termin_ende))}${e.termin_titel ? ` ${esc(e.termin_titel)}` : ''}</span>`
        : ''
      // Aktionen-Spalte der Lese-Zeile: nur der Stift (Bearbeiten). Korrektur = Bearbeiten (kein
      // eigener Button/Overlay mehr); Fallaufnahme hängt am „→ Fallaufnahme“-Button vorn beim Inhalt
      const mogBadge = e.mog ? ` <span class="brsprech-badge brsprech-badge-mog">${esc(l10n.t('MoG'))}</span>` : ''
      const artBadge = e.art === 'dpa_veraengerung' ? ` <span class="brsprech-badge brsprech-badge-dpa">${esc(l10n.t('DPA-Verlängerung'))}</span>` : ''
      return `<tr data-entry-id="${esc(e.id)}" class="brsprech-zeile"><td data-label="${esc(l10n.t('Bereich'))}">${esc(bereichLabel(e.bereich))}</td><td data-label="${esc(l10n.t('Beteiligte'))}">${bet || esc(e.absender || '')}</td><td data-label="${esc(l10n.t('Inhalt'))}">${esc(e.kurzinhalt || '')}${e.wichtig ? ` <span class="brsprech-badge brsprech-badge-wichtig">${esc(l10n.t('Wichtig'))}</span>` : ''}${mogBadge}${artBadge}${ergHtml}</td><td data-label="${esc(l10n.t('Tags'))}" class="brsprech-tags-zelle">${tags}</td><td data-label="${esc(l10n.t('Aktion'))}">${esc(e.aktion || '')}</td><td data-label="${esc(l10n.t('Termin'))}">${terminAnzeige}</td><td data-label="${esc(l10n.t('Anhänge'))}"><span class="brsprech-anhang-zelle">${anhangLinksHtml(e)}</span></td><td>${mogBtn}${pen}${del}</td></tr>`
    }).join('')
  }
  // Zeilen-Buttons idempotent binden (dataset-Flag); Buttons in einer offenen Edit-Zeile bleiben der Edit-Zeile vorbehalten
  const bindeNeu = (sel, handler) => {
    detailHost.querySelectorAll(sel).forEach(el => {
      if (el.dataset && el.dataset.gebunden === '1') return
      if (typeof el.closest === 'function' && el.closest('tr.brsprech-edit-zeile')) return
      if (el.dataset) el.dataset.gebunden = '1'
      el.addEventListener('click', () => handler(el))
    })
  }
  const bindeNeueZeilen = () => {
    if (!detailHost || !detailSp) return
    const spId = detailSp.id
    const entryOf = btn => detailEntries.find(e => String(e.id) === String(btn.getAttribute('data-entry-id')))
    bindeNeu('.brsprech-eintrag-bearbeiten', btn => starteInlineEdit(btn.getAttribute('data-entry-id')))
    bindeNeu('.brsprech-eintrag-loeschen', async btn => {
      const entryId = btn.getAttribute('data-entry-id')
      const label = btn.getAttribute('aria-label') || btn.textContent
      // zweistufige Bestätigung direkt am Button (wie Sprechstunde löschen)
      if (btn.dataset.armed !== '1') {
        btn.dataset.armed = '1'
        btn.setAttribute('aria-label', l10n.t('Wirklich löschen?'))
        window.setTimeout(() => { btn.dataset.armed = '0'; btn.setAttribute('aria-label', label) }, 5000)
        return
      }
      btn.dataset.armed = '0'
      btn.setAttribute('aria-label', label)
      try {
        const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/eintraege/${entryId}`), {
          method: 'DELETE',
          headers: { 'requesttoken': window.OC.requestToken },
        })
        if (response.ok) { window.location.href = `${appBase}?oeffnen=${detailSp.id}`; return }
        const body = await response.json().catch(() => ({}))
        brsprechSetStatus(body.error || l10n.t('Eintrag konnte nicht gelöscht werden.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('Eintrag konnte nicht gelöscht werden.'))
      }
    })
    bindeNeu('.brsprech-kalender-btn', btn => openKalenderOverlay(btn.getAttribute('data-entry-id') || '', entryOf(btn), null, btn))
    bindeNeu('.brsprech-anhang-btn', btn => openAnhangOverlay(entryOf(btn), btn))
    bindeNeu('.brsprech-tag-overlay-btn', btn => openTagOverlay(entryOf(btn), btn))
    bindeNeu('.brsprech-mog-btn', btn => toggleEntryMog(btn))
  }
  // MoG-Button in der Eintrags-Zeile: Markierung serverseitig umschalten, lokale Daten + Anzeige aktualisieren
  const toggleEntryMog = async btn => {
    const entry = detailEntries.find(e => String(e.id) === String(btn.getAttribute('data-entry-id')))
    if (!entry) return
    const mog = !(entry.mog === true)
    try {
      const result = await postJson(`/apps/brsprechstundenbuch/api/eintraege/${entry.id}/mog`, { mog })
      if (!result.ok) {
        brsprechSetStatus((result.body && result.body.error) || l10n.t('MoG-Markierung konnte nicht geändert werden.'))
        return
      }
      entry.mog = mog
      if (result.body && result.body.eintrag) Object.assign(entry, result.body.eintrag)
      aktualisiereEintragsZeilen()
      brsprechSetStatus(mog ? l10n.t('Für das Monatsgespräch markiert.') : l10n.t('MoG-Markierung entfernt.'))
    } catch (error) {
      brsprechSetStatus(l10n.t('MoG-Markierung konnte nicht geändert werden.'))
    }
  }
  // Nur die Anzeige-Zeilen neu aufbauen — das Tablehead mit den Filterfeldern bleibt unangetastet,
  // damit Fokus und Caret-Position im gerade benutzten Filterfeld erhalten bleiben.
  const aktualisiereEintragsZeilen = () => {
    if (!detailHost || !detailSp) return
    const tbody = detailHost.querySelector('.brsprech-eintraege-table tbody')
    if (!tbody) return
    const editTr = tbody.querySelector('tr.brsprech-edit-zeile')
    const html = eintragZeilenHtml()
    Array.from(tbody.querySelectorAll('tr.brsprech-zeile')).forEach(tr => tr.remove())
    if (editTr && typeof editTr.insertAdjacentHTML === 'function') editTr.insertAdjacentHTML('beforebegin', html)
    else if (typeof tbody.insertAdjacentHTML === 'function') tbody.insertAdjacentHTML('beforeend', html)
    else tbody.innerHTML = html
    const leer = detailHost.querySelector('#brsprech-eintraege-leer')
    if (leer) {
      leer.hidden = sichtbareEintraege().length > 0
      leer.textContent = leerHinweis()
    }
    bindeNeueZeilen()
  }

  // Kombifeld (Tags) in der Filterzeile: Multi-Select als aufklappbares Panel mit Checkboxen.
  // Optionen: Tags aus den Server-Vorschlägen. Aktion ist ein normales Textfeld (s. filterInput).
  const kombiOptionen = (feld) => {
    if (feld === 'tags') return (Array.isArray(vorschlaege.tags) ? vorschlaege.tags : []).slice()
    return []
  }
  const kombiBtnInhalt = (feld) => {
    const gewaehlt = Array.isArray(eintragFilter[feld]) ? eintragFilter[feld] : []
    return gewaehlt.length
      ? gewaehlt.map(v => `<span class="brsprech-badge">${esc(v)}</span>`).join(' ')
      : esc(l10n.t('Alle'))
  }
  const kombiHtml = (feld, ariaLabel) => {
    const opts = kombiOptionen(feld)
    const gewaehlt = Array.isArray(eintragFilter[feld]) ? eintragFilter[feld] : []
    const optionen = opts.length
      ? opts.map(o => `<li class="brsprech-kombi-option"><label><input type="checkbox" data-kombi="${feld}" value="${esc(o)}"${gewaehlt.includes(o) ? ' checked' : ''}> ${esc(o)}</label></li>`).join('')
      : `<li class="brsprech-kombi-leer">${esc(l10n.t('Keine Werte vorhanden.'))}</li>`
    return `<div class="brsprech-kombi" data-kombi-feld="${feld}"><button type="button" class="brsprech-kombi-btn" aria-haspopup="true" aria-expanded="false" aria-label="${esc(ariaLabel)}"><span class="brsprech-kombi-btn-inhalt">${kombiBtnInhalt(feld)}</span><span class="brsprech-kombi-pfeil" aria-hidden="true">▾</span></button><ul class="brsprech-kombi-panel" hidden>${optionen}</ul></div>`
  }
  // Button-Badges des Kombifelds aktualisieren, ohne das Tablehead neu zu rendern (Fokus bleibt erhalten)
  const aktualisiereKombiBtn = (feld) => {
    if (!detailHost) return
    const kombi = detailHost.querySelector(`.brsprech-kombi[data-kombi-feld="${feld}"]`)
    const btn = kombi ? kombi.querySelector('.brsprech-kombi-btn') : null
    const inhalt = btn ? btn.querySelector('.brsprech-kombi-btn-inhalt') : null
    if (inhalt) inhalt.innerHTML = kombiBtnInhalt(feld)
  }

  const kalenderIconSvg = '<svg class="brsprech-kalender-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M5 1v2H3a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-2V1h-2v2H7V1H5zM3 7h10v6H3V7z"/></svg>'
  // .icon-attachment existiert in NC 35 nicht — inline SVG (Paperclip), damit das Icon sichtbar ist
  const anhangIconSvg = '<svg class="brsprech-anhang-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.5 6v11.5a4 4 0 0 1-8 0V5a2.5 2.5 0 0 1 5 0v10.5a1 1 0 0 1-2 0V6H10v9.5a2.5 2.5 0 0 0 5 0V5a4 4 0 0 0-8 0v12.5a5.5 5.5 0 0 0 11 0V6h-1.5z"/></svg>'
  // Close-X als inline SVG: .icon-close malt in NC 35 bei 32px-Buttons das X doppelt (background-repeat)
  const closeIconSvg = '<svg class="brsprech-close-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>'

  const renderDetail = (sp, entries) => {
    detailSp = sp
    detailEntries = entries
    inlineEditId = null
    neuRowTr = null
    const canEdit = sp.can_edit === true
    const isErsteller = String(sp.member_uid) === currentUid
    const zeit = [sp.start_time, sp.end_time].filter(v => v !== null && v !== undefined && v !== '').join('–')
    const abgeschlossen = (sp.status || 'offen') === 'abgeschlossen'
    const meta = [
      l10n.t('Anlass: {anlass}', { anlass: anlassLabel(sp.anlass || 'sonstiges') }),
      zeit ? l10n.t('Uhrzeit: {zeit}', { zeit }) : '',
      sp.vorbereitung ? l10n.t('Vorbereitung') : '',
      sp.nachbereitung ? l10n.t('Nachbereitung') : '',
      l10n.t('Bearbeiter: {bearbeiter}', { bearbeiter: (sp.bearbeiter || []).join(', ') || '—' }),
      abgeschlossen && sp.abgeschlossen_am ? l10n.t('Abgeschlossen am {datum}', { datum: fmtDatum(sp.abgeschlossen_am) }) : '',
    ].filter(Boolean).join(' · ')
    const sichtbare = sichtbareEintraege()
    const rows = eintragZeilenHtml()
    const bearbeiterListe = isErsteller && (sp.bearbeiter || []).length
      ? `<ul class="brsprech-bearbeiter-liste">${(sp.bearbeiter || []).map(b => `<li>${esc(b)} <button type="button" class="brsprech-bearbeiter-entfernen" data-uid="${esc(b)}">${esc(l10n.t('Entfernen'))}</button></li>`).join('')}</ul>`
      : ''
    // Tablehead: Sortier-Buttons in der Kopfzeile, Filter in der zweiten Kopfzeile
    const sortTh = (key, label) => {
      const aktiv = eintragSort.key === key
      const pfeil = aktiv ? (eintragSort.dir === 1 ? ' ▲' : ' ▼') : ''
      return `<th aria-sort="${aktiv ? (eintragSort.dir === 1 ? 'ascending' : 'descending') : 'none'}"><button type="button" class="brsprech-sort-btn" data-sort="${key}" aria-label="${esc(l10n.t('Nach {spalte} sortieren', { spalte: label }))}">${esc(label)}<span class="brsprech-sort-pfeil" aria-hidden="true">${pfeil}</span></button></th>`
    }
    const filterInput = (feld, platzhalter) => `<input type="search" class="brsprech-filter-input" data-filter="${feld}" value="${esc(eintragFilter[feld])}" placeholder="${esc(platzhalter)}" aria-label="${esc(platzhalter)}">`
    const thead = `<thead>
      <tr class="brsprech-kopf-zeile">${sortTh('bereich', l10n.t('Bereich'))}${sortTh('beteiligte', l10n.t('Beteiligte'))}${sortTh('inhalt', l10n.t('Inhalt'))}${sortTh('tags', l10n.t('Tags'))}${sortTh('aktion', l10n.t('Aktion'))}${sortTh('termin', l10n.t('Termin'))}<th>${esc(l10n.t('Anhänge'))}</th><th><span class="hidden-visually">${esc(l10n.t('Aktionen'))}</span></th></tr>
      <tr class="brsprech-filter-zeile"><td><label class="hidden-visually" for="brsprech-filter-bereich">${esc(l10n.t('Bereich filtern'))}</label><select id="brsprech-filter-bereich" class="brsprech-filter-bereich"><option value="">${esc(l10n.t('Alle Bereiche'))}</option>${aktiveBereiche.map(b => `<option value="${esc(b)}"${eintragFilter.bereich === b ? ' selected' : ''}>${esc(bereichLabel(b))}</option>`).join('')}</select></td><td>${filterInput('beteiligte', l10n.t('Beteiligte filtern …'))}</td><td>${filterInput('inhalt', l10n.t('Inhalt filtern …'))}</td><td>${kombiHtml('tags', l10n.t('Tags filtern …'))}</td><td>${filterInput('aktion', l10n.t('Aktion filtern …'))}</td><td></td><td></td><td><label class="brsprech-filter-wichtig-label"><input type="checkbox" class="brsprech-filter-wichtig"${eintragFilter.wichtig ? ' checked' : ''}> ${esc(l10n.t('nur wichtige'))}</label></td></tr>
    </thead>`
    detailHost.id = `brsprech-sp-${sp.id}`
    detailHost.innerHTML = `
      <h3>${esc(l10n.t('Sprechstunde {datum} - {mitglied}', { datum: fmtDatum(sp.sprechstunde_date), mitglied: sp.member_uid }))}${isErsteller ? ` <button type="button" class="brsprech-bearbeiter-plus" aria-label="${esc(l10n.t('Mitbearbeiter einladen'))}" title="${esc(l10n.t('Mitbearbeiter einladen'))}">+</button>` : ''}</h3>
      <p class="brsprech-meta">${esc(meta)}</p>
      ${bearbeiterListe}
      <p class="brsprech-toolbar brsprech-pdf-toolbar"><button type="button" class="brsprech-pdf-btn" data-sp-id="${esc(sp.id)}" data-modus="alle">${esc(l10n.t('PDF: alle Ereignisse'))}</button> <button type="button" class="brsprech-pdf-btn" data-sp-id="${esc(sp.id)}" data-modus="wichtig">${esc(l10n.t('PDF: nur wichtige Ereignisse'))}</button></p>
      ${canEdit ? `<p class="brsprech-toolbar"><button type="button" class="brsprech-ereignis-plus primary">+ ${esc(l10n.t('Ereignis'))}</button>${abgeschlossen ? '' : ` <button type="button" class="brsprech-abschluss-btn">${esc(l10n.t('Sprechstunde abschließen'))}</button>`}</p>` : ''}
      <datalist id="brsprech-aktion-datalist-inline">${AKTION_VORSCHLAEGE.map(a => `<option value="${esc(l10n.t(a))}"></option>`).join('')}</datalist>
      <p id="brsprech-eintraege-leer"${sichtbare.length === 0 ? '' : ' hidden'}>${esc(leerHinweis())}</p>
      <div class="table-scroll flz-table-wrap"><table class="brsprech-eintraege-table flz-table">${thead}<tbody>${rows}</tbody></table></div>
      ${canEdit ? `<p class="brsprech-toolbar brsprech-toolbar-unten"><button type="button" class="brsprech-ereignis-plus primary">+ ${esc(l10n.t('Ereignis'))}</button>${abgeschlossen ? '' : ` <button type="button" class="brsprech-dpa-toggle">${esc(l10n.t('DPA-Verlängerung'))}</button>`}</p>` : ''}
      ${canEdit && !abgeschlossen ? `<div class="brsprech-dpa-form" hidden>
        <p><label for="brsprech-dpa-as">${esc(l10n.t('Assistenzkraft'))}</label>
        <input type="text" id="brsprech-dpa-as" class="brsprech-dpa-as" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="brsprech-dpa-as-suggest" placeholder="${esc(l10n.t('Assistenzkraft suchen …'))}" aria-label="${esc(l10n.t('Assistenzkraft suchen …'))}">
        <ul class="brsprech-dpa-suggest" id="brsprech-dpa-as-suggest" role="listbox" hidden></ul>
        <input type="hidden" class="brsprech-dpa-as-uid"></p>
        <p><label for="brsprech-dpa-notiz">${esc(l10n.t('Notiz'))}</label>
        <textarea id="brsprech-dpa-notiz" class="brsprech-dpa-notiz" rows="3" maxlength="2000"></textarea></p>
        <p><button type="button" class="brsprech-dpa-send primary">${esc(l10n.t('Bitte um weitere Absicherung ergänzen'))}</button></p>
      </div>` : ''}
      ${isErsteller ? `<p><button type="button" class="brsprech-loeschen">${esc(l10n.t('Sprechstunde löschen'))}</button></p>` : ''}
    `
    detailHost.hidden = false
    wireDetail()
    // Eine bearbeitbare Sprechstunde startet immer mit einer leeren Ereigniszeile
    if (canEdit && !abgeschlossen) starteNeueZeile()
  }

  const closeDetail = () => {
    detailSp = null
    detailEntries = []
    if (detailHost) { detailHost.hidden = true; detailHost.innerHTML = ''; detailHost.removeAttribute('id') }
    if (uebersicht) uebersicht.hidden = false
    if (zurueckLeiste) zurueckLeiste.hidden = true
  }

  const openDetail = async spId => {
    if (!spId || !detailHost) return
    if (uebersicht) uebersicht.hidden = true
    detailHost.hidden = false
    detailHost.id = `brsprech-sp-${spId}`
    if (zurueckLeiste) zurueckLeiste.hidden = false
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
  // „Zurück zur Übersicht“ sitzt in der App-Menüzeile und ist nur in der Detailansicht sichtbar
  if (zurueckLeiste) zurueckLeiste.addEventListener('click', () => closeDetail())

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
    ['massnahmen', 'Maßnahmen', 'textarea', 4000],
    ['weiterleiten_an', 'Weiterleiten an', 'text', 255],
    ['uebergeben_an', 'Übergeben an', 'text', 255],
  ]

  // Sektionen des Einzelfall-Formulars: Felder werden sinnvoll auf der Seite verteilt (Grid, Textareas volle Breite).
  // Bookmarks sind Tags und werden über das Tag-Badgefeld (Sektion „Tags“) gepflegt — zusammengeführt in tags.
  const FALL_SECTIONS = [
    ['Einzelfall', ['thema']],
    ['Kontakt', ['kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'buero']],
    ['Einsatz', ['einsaetze', 'einsatzbegleitung']],
    ['Verlauf und Notizen', ['notiz', 'information', 'bisherige_massnahmen', 'massnahmen']],
    ['Weitergabe', ['weiterleiten_an', 'uebergeben_an']],
  ]
  // Gefüllte Felder werden als Text gezeigt (versehentliche Änderungen vermeiden); erst der Stift der
  // Sektion schaltet die ganze Sektion editierbar. „Maßnahmen“ ist immer offen (schnelle Eintragungen).
  // Leere Felder sind sofort editierbar. Beim ersten Kontakt (Fallaufnahme) sind alle Sektionen offen.
  const fallFieldHtml = name => {
    const def = FALL_FIELDS.find(([n]) => n === name)
    if (!def) return ''
    const [, label, type, max] = def
    const breit = type === 'textarea' ? ' brsprech-breit' : ''
    const control = type === 'textarea'
      ? `<textarea name="${esc(name)}" rows="3" maxlength="${max}"></textarea>`
      : `<input type="${type}" name="${esc(name)}" maxlength="${max}">`
    return `<label class="brsprech-fall-feld${breit}"><span class="brsprech-fall-label">${esc(l10n.t(label))}</span><span class="brsprech-fall-lesen" hidden><span class="brsprech-fall-wert"></span></span>${control}</label>`
  }
  // Sektionen-Editiermodus: Titel der Sektionen, die per Stift entsperrt sind
  const fallSecEdit = new Set()
  const applyFallSectionModes = form => {
    if (!form) return
    for (const [titel, felder] of FALL_SECTIONS) {
      const editing = fallSecEdit.has(titel)
      for (const name of felder) {
        const el = form.querySelector(`[name="${name}"]`)
        const feld = el && typeof el.closest === 'function' ? el.closest('.brsprech-fall-feld') : null
        const lesen = feld ? feld.querySelector('.brsprech-fall-lesen') : null
        const wert = feld ? feld.querySelector('.brsprech-fall-wert') : null
        if (!el || !feld || !lesen || !wert) continue
        const filled = String(el.value || '').trim() !== ''
        const editable = editing || name === 'massnahmen' || !filled
        wert.textContent = String(el.value || '')
        lesen.hidden = editable || !filled
        el.hidden = !editable && filled
      }
    }
  }
  const buildDialogs = () => {
    if (dialogsBuilt || !dialogsHost) return
    dialogsBuilt = true
    const fallSectionsHtml = FALL_SECTIONS.map(([titel, felder], i) =>
      `<section class="brsprech-fall-sec" id="brsprech-fall-sec-${i}" data-sec="${esc(titel)}"><h4>${esc(l10n.t(titel))} <button type="button" class="brsprech-fall-sec-edit icon-rename" data-sec="${esc(titel)}" title="${esc(l10n.t('Abschnitt bearbeiten'))}" aria-label="${esc(l10n.t('Abschnitt bearbeiten'))}"><span class="hidden-visually">${esc(l10n.t('Abschnitt bearbeiten'))}</span></button></h4><div class="brsprech-fall-grid">${felder.map(fallFieldHtml).join('')}</div></section>`).join('')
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
    <dialog id="brsprech-fall-dialog" aria-labelledby="brsprech-fall-title" class="brsprech-fall-dialog">
      <form id="brsprech-fall-create">
        <div class="brsprech-overlay-kopf">
          <h3 id="brsprech-fall-title">${esc(l10n.t('+ Einzelfall anlegen'))}</h3>
          <button type="button" id="brsprech-fall-close" class="brsprech-overlay-close" title="${esc(l10n.t('Schließen'))}" aria-label="${esc(l10n.t('Schließen'))}">${closeIconSvg}<span class="hidden-visually">${esc(l10n.t('Schließen'))}</span></button>
        </div>
        <input type="hidden" id="brsprech-fall-id" value="">
        <section class="brsprech-fall-sec">
          <h4>${esc(l10n.t('Verknüpfung'))}</h4>
          <div class="brsprech-fall-grid">
            <label>${esc(l10n.t('Sprechstunde'))}<select name="sprechstunden_id" id="brsprech-fall-sp" required></select></label>
            <label>${esc(l10n.t('Verknüpfter Eintrag'))}<select name="eintrag_id" id="brsprech-fall-eintrag"><option value="">${esc(l10n.t('Kein Eintrag'))}</option></select></label>
          </div>
          <p class="brsprech-hinweis" id="brsprech-fall-sp-links" hidden></p>
        </section>
        ${fallSectionsHtml}
        <section class="brsprech-fall-sec"><h4>${esc(l10n.t('Tags'))}</h4>${badgeInputHtml('brsprech-fall-tags', 'tags')}</section>
        <section class="brsprech-fall-sec brsprech-fall-verlauf-sec">
          <h4>${esc(l10n.t('Verknüpfte Sprechstundenbucheinträge'))}</h4>
          <p class="brsprech-hinweis">${esc(l10n.t('Textinhalte aller verknüpften und ehemals verknüpften Einträge — chronologisch mit Datum.'))}</p>
          <ul id="brsprech-fall-verlauf" class="brsprech-fall-verlauf"></ul>
        </section>
        <p class="brsprech-fall-aktionen"><button type="button" id="brsprech-fall-save">${esc(l10n.t('Speichern'))}</button>
        <button type="submit" class="primary" id="brsprech-fall-submit">${esc(l10n.t('Fall speichern'))}</button>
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
          <button type="button" id="brsprech-kalender-abbrechen" class="brsprech-kalender-close" title="${esc(l10n.t('Abbrechen'))}" aria-label="${esc(l10n.t('Abbrechen'))}">${closeIconSvg}<span class="hidden-visually">${esc(l10n.t('Abbrechen'))}</span></button>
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
    </dialog>
    <dialog id="brsprech-anhang-dialog" aria-labelledby="brsprech-anhang-title" class="brsprech-overlay-dialog">
      <div class="brsprech-overlay-kopf">
        <h3 id="brsprech-anhang-title">${esc(l10n.t('Anhänge'))}</h3>
        <button type="button" id="brsprech-anhang-abbrechen" class="brsprech-overlay-close" title="${esc(l10n.t('Schließen'))}" aria-label="${esc(l10n.t('Schließen'))}">${closeIconSvg}<span class="hidden-visually">${esc(l10n.t('Schließen'))}</span></button>
      </div>
      <ul class="brsprech-anhang-liste" id="brsprech-anhang-liste"></ul>
      <div class="brsprech-dropzone" tabindex="0" role="button" aria-label="${esc(l10n.t('Dateien hierher ziehen oder klicken zum Auswählen'))}">
        <span class="icon-upload" aria-hidden="true"></span>
        <span>${esc(l10n.t('Dateien hierher ziehen oder klicken zum Auswählen'))}</span>
        <input type="file" id="brsprech-anhang-dateien" class="brsprech-anhang-dateien" multiple hidden>
      </div>
    </dialog>
    <dialog id="brsprech-fall-wahl-dialog" aria-labelledby="brsprech-fall-wahl-title" class="brsprech-overlay-dialog">
      <div class="brsprech-overlay-kopf">
        <h3 id="brsprech-fall-wahl-title">${esc(l10n.t('Fallaufnahme'))}</h3>
        <button type="button" id="brsprech-fall-wahl-abbrechen" class="brsprech-overlay-close" title="${esc(l10n.t('Schließen'))}" aria-label="${esc(l10n.t('Schließen'))}">${closeIconSvg}<span class="hidden-visually">${esc(l10n.t('Schließen'))}</span></button>
      </div>
      <label for="brsprech-fall-suche">${esc(l10n.t('Bestehenden Einzelfall zuordnen'))}</label>
      <div class="brsprech-fall-suche-wrap">
        <input type="text" id="brsprech-fall-suche" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="brsprech-fall-suggest" placeholder="${esc(l10n.t('Einzelfall suchen …'))}" aria-label="${esc(l10n.t('Einzelfall suchen …'))}">
        <ul class="brsprech-fall-suggest" id="brsprech-fall-suggest" role="listbox" hidden></ul>
      </div>
      <p class="brsprech-fall-wahl-fuss"><button type="button" id="brsprech-fall-neu-btn" class="primary">+ ${esc(l10n.t('Neuer Einzelfall'))}</button></p>
    </dialog>
    <dialog id="brsprech-tags-dialog" aria-labelledby="brsprech-tags-title" class="brsprech-overlay-dialog">
      <div class="brsprech-overlay-kopf">
        <h3 id="brsprech-tags-title">${esc(l10n.t('Tags'))}</h3>
        <button type="button" id="brsprech-tags-abbrechen" class="brsprech-overlay-close" title="${esc(l10n.t('Schließen'))}" aria-label="${esc(l10n.t('Schließen'))}">${closeIconSvg}<span class="hidden-visually">${esc(l10n.t('Schließen'))}</span></button>
      </div>
      <div id="brsprech-tags-liste" class="brsprech-tags-liste"></div>
    </dialog>`
    wireDialogs()
    wireLoeschDialog()
    wireAnhangOverlay()
    wireFallWahl()
    wireTagsDialog()
  }

  // Tag-Overlay: zeigt alle Tags eines Eintrags als Badges in einem Overlay über der Tabelle
  const openTagOverlay = (entry, anchor) => {
    buildDialogs()
    const liste = dialogsHost ? dialogsHost.querySelector('#brsprech-tags-liste') : null
    if (liste) {
      const tags = entry && Array.isArray(entry.tags) ? entry.tags : []
      liste.innerHTML = tags.length
        ? tags.map(t => `<span class="brsprech-badge">${esc(t)}</span>`).join(' ')
        : esc(l10n.t('Keine Tags vergeben.'))
    }
    showDialogNear(dialogsHost.querySelector('#brsprech-tags-dialog'), anchor)
  }
  const wireTagsDialog = () => {
    const dialog = dialogsHost ? dialogsHost.querySelector('#brsprech-tags-dialog') : null
    if (!dialog) return
    const abbrechen = dialogsHost.querySelector('#brsprech-tags-abbrechen')
    if (abbrechen) abbrechen.addEventListener('click', () => closeDialog(dialog))
  }

  // Badge-Eingabefelder (Beteiligte / Tags): Badges im Eingabefeld, Vorschläge aus bekannten Werten
  const setupBadgeInput = (container, suggestions, opts) => {
    if (!container) return { add: () => {}, values: () => [], clear: () => {} }
    const userSearch = Boolean(opts && opts.userSearch)
    let userMatches = []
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
    // Vorschläge als klickbare Badges; beim Klick/Fokus ins Feld alle, beim Tippen gefiltert
    const renderSuggest = query => {
      if (!suggest) return
      const q = String(query || '').trim().toLowerCase()
      const pool = (suggestions || []).concat(userSearch ? userMatches : [])
      const matches = pool.filter(s => s.toLowerCase().includes(q) && !values.includes(s)).slice(0, 20)
      suggest.innerHTML = ''
      matches.forEach(match => {
        const li = document.createElement('li')
        const btn = document.createElement('button')
        btn.type = 'button'
        btn.className = 'brsprech-badge brsprech-badge-vorschlag'
        btn.textContent = match
        // mousedown preventDefault: Der Input verliert nicht den Fokus (kein blur), sonst kann
        // das Aufklappen-Zu über den blur-Timeout den click antes Suggestion-Badges verhindern
        btn.addEventListener('mousedown', event => event.preventDefault())
        btn.addEventListener('click', () => add(match))
        li.appendChild(btn)
        suggest.appendChild(li)
      })
      suggest.hidden = matches.length === 0
    }
    // Offener Freitext wird übernommen, sobald das Feld nicht mehr fokussiert ist
    // (Blur oder Klick auf Speichern) — so landen auch nicht im System bekannte
    // Beteiligte als Badge im Payload. Beim reinen Tippen (Feld fokussiert) nicht.
    const commit = () => {
      if (!input || (typeof document !== 'undefined' && document.activeElement === input)) return
      if (input.value.trim() !== '') add(input.value)
    }
    if (input) {
      input.addEventListener('focus', () => renderSuggest(''))
      input.addEventListener('click', () => renderSuggest(input.value))
      input.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ',') { event.preventDefault(); add(input.value) }
        else if (event.key === 'Backspace' && input.value === '' && values.length > 0) { values.pop(); render() }
        else if (event.key === 'Escape' && suggest) { suggest.hidden = true }
      })
      let searchTimer = null
      input.addEventListener('input', () => {
        renderSuggest(input.value)
        if (!userSearch) return
        const q = input.value.trim()
        if (searchTimer) window.clearTimeout(searchTimer)
        if (q.length < 2) { userMatches = []; return }
        searchTimer = window.setTimeout(async () => {
          const res = await getJson(`/apps/brsprechstundenbuch/api/users?q=${encodeURIComponent(q)}`)
          if (!res.ok) return
          const users = Array.isArray(res.body.users) ? res.body.users : []
          userMatches = users.map(u => `${u.displayName} (${u.uid})`)
          renderSuggest(input.value)
        }, 250)
      })
      input.addEventListener('blur', () => {
        commit()
        window.setTimeout(() => { if (suggest) suggest.hidden = true }, 150)
      })
    }
    return { add, values: () => values.slice(), clear: () => { values.length = 0; render() }, commit }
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

  // Fall-Formular: preset.fall gesetzt = bestehender Fall (bearbeiten; Eintrag wurde beim Klick bereits direkt verknüpft,
  // sein Text steht mit Datum im chronologischen Verlauf), sonst neuer Fall.
  const oeffneFallFormular = async preset => {
    buildDialogs()
    preset = preset || {}
    const dialog = dialogsHost.querySelector('#brsprech-fall-dialog')
    const form = dialogsHost.querySelector('#brsprech-fall-create')
    const spSelect = dialogsHost.querySelector('#brsprech-fall-sp')
    const eintragSelect = dialogsHost.querySelector('#brsprech-fall-eintrag')
    const fallIdInput = dialogsHost.querySelector('#brsprech-fall-id')
    const titleEl = dialogsHost.querySelector('#brsprech-fall-title')
    const submitBtn = dialogsHost.querySelector('#brsprech-fall-submit')
    const saveBtn = dialogsHost.querySelector('#brsprech-fall-save')
    let fall = preset.fall || null
    // Verknüpfung zur Sprechstunde kommt über die Sprechstunde, aus der geöffnet wird:
    // alter Fall aus neuer Sprechstunde -> Verknüpfung wird serverseitig hinzugefügt (idempotent)
    if (fall && preset.spId) {
      const spIdNum = Number(preset.spId)
      const bereits = (Array.isArray(fall.sprechstunden_ids) ? fall.sprechstunden_ids : []).map(Number).includes(spIdNum)
      if (!bereits) {
        try {
          const link = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege`, { eintrag_id: preset.entryId ? Number(preset.entryId) : null, sprechstunden_id: spIdNum })
          if (link.ok && link.body && link.body.fall) fall = link.body.fall
        } catch (error) { /* Verknüpfung fehlgeschlagen: Formular zeigt den Fall trotzdem */ }
      }
    }
    if (fallIdInput) fallIdInput.value = fall ? String(fall.id) : ''
    if (saveBtn) saveBtn.hidden = !fall
    if (titleEl) titleEl.textContent = fall ? l10n.t('Einzelfall bearbeiten') : l10n.t('+ Einzelfall anlegen')
    if (submitBtn) submitBtn.textContent = fall ? l10n.t('Fall aktualisieren') : l10n.t('Fall speichern')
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
      spSelect.disabled = !!fall
      // bestehende Fälle: die Sprechstunde, aus der geöffnet wird, ist die Verknüpfung
      if (fall && preset.spId) spSelect.value = String(preset.spId)
      else if (fall && fall.sprechstunden_id) spSelect.value = String(fall.sprechstunden_id)
      else if (preset.spId) spSelect.value = String(preset.spId)
      await loadFallEintraege(spSelect.value)
      // verknüpfte Sprechstunden des Falls read-only anzeigen
      const linksEl = dialogsHost.querySelector('#brsprech-fall-sp-links')
      if (linksEl) {
        const labels = (Array.isArray(fall && fall.sprechstunden_ids) ? fall.sprechstunden_ids : []).map(id => {
          const opt = Array.from(spSelect.options || []).find(o => String(o.value) === String(id))
          return opt ? opt.textContent : String(id)
        })
        if (fall && labels.length) {
          linksEl.hidden = false
          linksEl.textContent = l10n.t('Verknüpfte Sprechstunden: {liste}', { liste: labels.join(', ') })
        } else {
          linksEl.hidden = true
          linksEl.textContent = ''
        }
      }
    }
    if (eintragSelect) eintragSelect.value = preset.entryId || ''
    FALL_FIELDS.forEach(([name]) => {
      const el = form ? form.querySelector(`[name="${name}"]`) : null
      if (!el) return
      if (fall) el.value = fall[name] !== undefined && fall[name] !== null ? String(fall[name]) : ''
      else if (preset[name] !== undefined) el.value = preset[name]
    })
    // Sektionen-Modi: neuer Fall (erster Kontakt/Fallaufnahme) komplett offen, bestehender Fall
    // nur „Maßnahmen“ und leere Felder — der Stift je Sektion schaltet die ganze Sektion frei
    fallSecEdit.clear()
    if (!fall) FALL_SECTIONS.forEach(([titel]) => fallSecEdit.add(titel))
    applyFallSectionModes(form)
    if (fallTagInput) {
      fallTagInput.clear()
      const tags = fall && Array.isArray(fall.tags) ? fall.tags : (Array.isArray(preset.tags) ? preset.tags : [])
      tags.forEach(t => fallTagInput.add(t))
    }
    renderFallVerlauf(fall && Array.isArray(fall.eintrag_verlauf) ? fall.eintrag_verlauf : [])
    showDialogNear(dialog, preset.anchor || null)
  }

  // Chronologischer Verlauf aller verknüpften und ehemals verknüpften Sprechstundenbucheinträge (read-only)
  const renderFallVerlauf = verlauf => {
    const ul = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-verlauf') : null
    if (!ul) return
    const items = (Array.isArray(verlauf) ? verlauf : []).slice().sort((a, b) =>
      String(a.datum || '').localeCompare(String(b.datum || '')) || String(a.verknuepft_am || '').localeCompare(String(b.verknuepft_am || '')))
    ul.innerHTML = items.length
      ? items.map(v => {
          const meta = [v.bereich, v.aktion].filter(x => x !== undefined && x !== null && x !== '').join(' · ')
          const removedTag = v.removed ? ` <span class="brsprech-verlauf-removed-tag">(${esc(l10n.t('ehemals verknüpft'))})</span>` : ''
          return `<li class="${v.removed ? 'brsprech-verlauf-removed' : ''}"><strong>${esc(fmtDatum(v.datum || ''))}</strong>${meta ? ' · ' + esc(meta) : ''} — ${esc(v.kurzinhalt || '')}${removedTag}</li>`
        }).join('')
      : `<li class="brsprech-fall-leer">${esc(l10n.t('Noch keine Einträge verknüpft.'))}</li>`
  }

  // Wahl-Overlay der Fallaufnahme: bestehenden Fall per Suche-Dropdown zuordnen ODER neuen Einzelfall anlegen
  let fallWahlCtx = null
  // Tag-Badgefeld des Fall-Formulars (Vorschläge aus der Fall-Tagliste)
  let fallTagInput = null
  let fallWahlFaelle = []
  const fallLabel = fall => `${fall.thema || fall.kontakt_name || ('#' + fall.id)} — ${fall.kontakt_name || ''} (${fmtDatum(fall.sprechstunde_date || '')})`.trim()
  const FALL_VOLLTEXT_FELDER = ['thema', 'notiz', 'kontakt_name', 'kontakt_tel', 'kontakt_email', 'betriebszugehoerigkeit', 'einsaetze', 'buero', 'einsatzbegleitung', 'information', 'bisherige_massnahmen', 'massnahmen', 'weiterleiten_an', 'uebergeben_an']
  const fallVolltext = f => FALL_VOLLTEXT_FELDER.map(k => f[k]).filter(v => v !== undefined && v !== null && v !== '').join(' ').toLowerCase()
  // Suchreihenfolge: erst Name (kontakt_name), dann Tag, dann Volltext
  const fallSuchScore = (f, q) => {
    if (!q) return 0
    if ((f.kontakt_name || '').toLowerCase().includes(q)) return 0
    if ((Array.isArray(f.tags) ? f.tags : []).some(t => String(t).toLowerCase().includes(q))) return 1
    if (fallVolltext(f).includes(q)) return 2
    return -1
  }
  // Direkte Verknüpfung: Klick auf einen bestehenden Fall im Sprechstundenbuch verknüpft den Eintrag sofort serverseitig
  const fallDirektVerknuepfen = async fall => {
    if (!fallWahlCtx || !fallWahlCtx.entryId) return fall
    // Verknüpfung: Eintrag + die Sprechstunde, aus der geöffnet wird (serverseitig idempotent)
    const res = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fall.id}/eintraege`, { eintrag_id: Number(fallWahlCtx.entryId), sprechstunden_id: fallWahlCtx.spId ? Number(fallWahlCtx.spId) : null })
    if (res.ok && res.body && res.body.fall) return res.body.fall
    return fall
  }
  // Neuer Einzelfall: Klick legt den Fall direkt an (Eintrag verknüpft, Text landet im chronologischen Verlauf)
  const fallDirektAnlegen = async thema => {
    const ctx = fallWahlCtx || {}
    if (ctx.entryId && ctx.spId) {
      const res = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${ctx.spId}/faelle`, { eintrag_id: Number(ctx.entryId), thema: thema || '' })
      if (res.ok && res.body && res.body.fall) return res.body.fall
      brsprechSetStatus((res.body && res.body.error) || l10n.t('Einzelfall konnte nicht gespeichert werden.'))
    }
    return null
  }
  const renderFallVorschlaege = query => {
    const suggest = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-suggest') : null
    const suche = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-suche') : null
    if (!suggest) return
    const raw = String(query || '').trim()
    const q = raw.toLowerCase()
    const matches = fallWahlFaelle
      .map(f => ({ f, s: fallSuchScore(f, q) }))
      .filter(x => x.s >= 0)
      .sort((a, b) => a.s - b.s || fallLabel(a.f).localeCompare(fallLabel(b.f)))
      .slice(0, 6)
      .map(x => x.f)
    const neuLabel = raw ? l10n.t('Neuer Einzelfall „{query}“ anlegen', { query: raw }) : l10n.t('Neuer Einzelfall anlegen')
    const items = matches.map(f => `<li role="option"><button type="button" data-fall-id="${esc(f.id)}">${esc(fallLabel(f))}</button></li>`).join('')
    const leer = (!matches.length && !q) ? `<li class="brsprech-fall-leer">${esc(l10n.t('Keine Einzelfälle vorhanden.'))}</li>` : ''
    suggest.innerHTML = items + leer + `<li role="option" class="brsprech-fall-neu-item"><button type="button" data-fall-neu="1">+ ${esc(neuLabel)}</button></li>`
    suggest.hidden = false
    if (suche) suche.setAttribute('aria-expanded', 'true')
    suggest.querySelectorAll('button[data-fall-id]').forEach(btn => {
      btn.addEventListener('click', async () => {
        const fall = fallWahlFaelle.find(f => String(f.id) === String(btn.getAttribute('data-fall-id')))
        closeDialog(dialogsHost.querySelector('#brsprech-fall-wahl-dialog'))
        if (!fall) return
        const fresh = await fallDirektVerknuepfen(fall)
        oeffneFallFormular({ spId: fallWahlCtx ? fallWahlCtx.spId : (detailSp ? detailSp.id : null), entryId: fallWahlCtx ? fallWahlCtx.entryId : '', fall: fresh, anchor: dialogsHost.querySelector('#brsprech-fall-wahl-dialog') })
      })
    })
    const neuVorschlag = suggest.querySelector('button[data-fall-neu]')
    if (neuVorschlag) neuVorschlag.addEventListener('click', async () => {
      closeDialog(dialogsHost.querySelector('#brsprech-fall-wahl-dialog'))
      const created = await fallDirektAnlegen(raw)
      oeffneFallFormular({ spId: fallWahlCtx ? fallWahlCtx.spId : (detailSp ? detailSp.id : null), entryId: fallWahlCtx ? fallWahlCtx.entryId : '', thema: raw, fall: created, anchor: dialogsHost.querySelector('#brsprech-fall-wahl-dialog') })
    })
    // Dropdown hat sich geöffnet: Overlay inkl. Dropdown ggf. neu im Viewport einklemmen
    const wahlDialog = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-wahl-dialog') : null
    if (wahlDialog) dialogImViewport(wahlDialog)
  }
  const openFallWahl = async (ctx, anchor) => {
    buildDialogs()
    fallWahlCtx = ctx || {}
    const suche = dialogsHost.querySelector('#brsprech-fall-suche')
    if (suche) suche.value = ''
    try {
      const result = await getJson('/apps/brsprechstundenbuch/api/faelle')
      fallWahlFaelle = result.ok && result.body && Array.isArray(result.body.faelle) ? result.body.faelle : []
    } catch (error) { fallWahlFaelle = [] }
    renderFallVorschlaege('')
    showDialogNear(dialogsHost.querySelector('#brsprech-fall-wahl-dialog'), anchor)
    if (suche && typeof suche.focus === 'function') suche.focus()
  }
  const wireFallWahl = () => {
    const dialog = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-wahl-dialog') : null
    const suche = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-suche') : null
    const neuBtn = dialogsHost ? dialogsHost.querySelector('#brsprech-fall-neu-btn') : null
    if (!dialog) return
    dialogsHost.querySelector('#brsprech-fall-wahl-abbrechen').addEventListener('click', () => closeDialog(dialog))
    if (suche) {
      suche.addEventListener('input', () => renderFallVorschlaege(suche.value))
      suche.addEventListener('focus', () => renderFallVorschlaege(suche.value))
      suche.addEventListener('keydown', event => {
        const suggest = dialogsHost.querySelector('#brsprech-fall-suggest')
        if (!suggest || suggest.hidden) return
        const buttons = Array.from(suggest.querySelectorAll('button'))
        if (!buttons.length) return
        let idx = buttons.findIndex(b => b.classList.contains('active'))
        if (event.key === 'ArrowDown') { event.preventDefault(); idx = (idx + 1) % buttons.length }
        else if (event.key === 'ArrowUp') { event.preventDefault(); idx = idx <= 0 ? buttons.length - 1 : idx - 1 }
        else if (event.key === 'Enter') { event.preventDefault(); buttons[idx >= 0 ? idx : 0].click(); return }
        else if (event.key === 'Escape') { suggest.hidden = true; suche.setAttribute('aria-expanded', 'false'); dialogImViewport(dialog); return }
        else return
        buttons.forEach(b => b.classList.remove('active'))
        buttons[idx].classList.add('active')
        if (typeof buttons[idx].focus === 'function') buttons[idx].focus()
      })
    }
    if (neuBtn) neuBtn.addEventListener('click', async () => {
      closeDialog(dialog)
      const raw = suche ? String(suche.value || '').trim() : ''
      const created = await fallDirektAnlegen(raw)
      oeffneFallFormular({ spId: fallWahlCtx ? fallWahlCtx.spId : (detailSp ? detailSp.id : null), entryId: fallWahlCtx ? fallWahlCtx.entryId : '', thema: raw, fall: created, anchor: dialog })
    })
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
      const fallClose = dialogsHost.querySelector('#brsprech-fall-close')
      if (fallClose) fallClose.addEventListener('click', () => closeDialog(fallDialog))
      // Stift je Sektion: schaltet die ganze Sektion zwischen read-only (gefüllte Felder als Text) und editierbar um
      dialogsHost.querySelectorAll('#brsprech-fall-create .brsprech-fall-sec-edit').forEach(btn => {
        btn.addEventListener('click', () => {
          const titel = btn.getAttribute('data-sec')
          if (!titel) return
          if (fallSecEdit.has(titel)) fallSecEdit.delete(titel)
          else fallSecEdit.add(titel)
          applyFallSectionModes(fallForm)
          const felder = (FALL_SECTIONS.find(([t]) => t === titel) || [null, []])[1]
          const first = felder.map(n => fallForm.querySelector(`[name="${n}"]`)).find(el => el && !el.hidden)
          if (first && typeof first.focus === 'function') first.focus()
        })
      })
      // Payload aller Fall-Felder (unabhängig vom Read-only-/Sichtbarkeitszustand der Inputs)
      const fallPayload = () => {
        const payload = {}
        FALL_FIELDS.forEach(([name]) => {
          const el = fallForm.querySelector(`[name="${name}"]`)
          payload[name] = el ? el.value : ''
        })
        if (fallTagInput) fallTagInput.commit()
        payload.tags = fallTagInput ? fallTagInput.values() : []
        return payload
      }
      // Bestehenden Fall serverseitig speichern (PUT), Sektionen danach wieder im Ausgangsmodus; Formular bleibt offen
      const speicherFallFelder = async () => {
        const fallId = (dialogsHost.querySelector('#brsprech-fall-id') || { value: '' }).value
        if (!fallId) return null
        const res = await putJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}`, fallPayload())
        if (!res.ok) {
          brsprechSetStatus((res.body && res.body.error) || l10n.t('Einzelfall konnte nicht gespeichert werden.'))
          return null
        }
        const fall = res.body && res.body.fall ? res.body.fall : null
        // nach dem Speichern wieder read-only (gefüllte Felder als Text); „Maßnahmen“ bleibt über die Feldregel immer offen
        fallSecEdit.clear()
        applyFallSectionModes(fallForm)
        if (fall && Array.isArray(fall.eintrag_verlauf)) renderFallVerlauf(fall.eintrag_verlauf)
        brsprechSetStatus(l10n.t('Einzelfall gespeichert.'))
        return fall
      }
      // Blur-Save: Verlässt ein entsperrtes Feld mit geändertem Wert, wird gespeichert
      FALL_FIELDS.forEach(([name]) => {
        const el = fallForm.querySelector(`[name="${name}"]`)
        if (!el) return
        el.addEventListener('blur', async () => {
          const fallId = (dialogsHost.querySelector('#brsprech-fall-id') || { value: '' }).value
          if (!fallId) return
          const feld = typeof el.closest === 'function' ? el.closest('.brsprech-fall-feld') : null
          const wertEl = feld ? feld.querySelector('.brsprech-fall-wert') : null
          if (wertEl && String(el.value || '') === String(wertEl.textContent || '')) return
          await speicherFallFelder()
        })
      })
      // Zusätzlicher Speichern-Button: alle Felder speichern, ohne das Formular zu schließen
      const fallSaveBtn = dialogsHost.querySelector('#brsprech-fall-save')
      if (fallSaveBtn) fallSaveBtn.addEventListener('click', async () => { await speicherFallFelder() })
      // Tag-Badgefeld des Fall-Formulars (Vorschläge: Fall-Tagliste + verwendete Fall-Tags)
      fallTagInput = setupBadgeInput(dialogsHost.querySelector('#brsprech-fall-tags'), vorschlaege.tags || [])
      if (fallSpSelect) {
        fallSpSelect.addEventListener('change', () => { loadFallEintraege(fallSpSelect.value) })
      }
      fallForm.addEventListener('submit', async event => {
        event.preventDefault()
        const eintragSelect = dialogsHost.querySelector('#brsprech-fall-eintrag')
        const eintragRaw = eintragSelect && eintragSelect.value ? eintragSelect.value : ''
        const eintragId = eintragRaw === '' ? null : Number(eintragRaw)
        const payload = fallPayload()
        const fallId = (dialogsHost.querySelector('#brsprech-fall-id') || { value: '' }).value
        try {
          if (fallId) {
            // bestehender Fall: Felder aktualisieren, dann Eintrag zuordnen (idempotent)
            const upd = await putJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}`, payload)
            if (!upd.ok) {
              brsprechSetStatus(upd.body.error || l10n.t('Einzelfall konnte nicht gespeichert werden.'))
              return
            }
            if (eintragId || (fallSpSelect && fallSpSelect.value)) {
              const assign = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}/eintraege`, { eintrag_id: eintragId, sprechstunden_id: fallSpSelect && fallSpSelect.value ? Number(fallSpSelect.value) : null })
              if (!assign.ok) {
                brsprechSetStatus(assign.body.error || l10n.t('Eintrag konnte nicht zugeordnet werden.'))
                return
              }
              brsprechSetStatus(l10n.t('Eintrag wurde dem Einzelfall zugeordnet.'))
            }
            if (detailSp) { window.location.href = `${appBase}?oeffnen=${detailSp.id}`; return }
            window.location.reload()
            return
          }
          const spId = fallSpSelect ? fallSpSelect.value : ''
          const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/faelle`, { ...payload, eintrag_id: eintragId })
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
          cb(startIso, endeIso, payload.summary)
          return
        }
        try {
          const terminSave = await putJson(`/apps/brsprechstundenbuch/api/eintraege/${entryId}`, { termin_start: startIso, termin_ende: endeIso, termin_titel: payload.summary })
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
  // Kontext der aktuell offenen Edit-Zeile (Upload aus dem Anhang-Overlay bei noch nicht gespeicherter neuer Zeile)
  let aktiverEdit = null
  // Callback der neuen (noch nicht gespeicherten) Edit-Zeile: Overlay trägt nur den Termin lokal ein
  let kalenderNewRowCb = null
  // Inline-Edit: eine einzige Zeile pro Eintrag — Edit-Felder in den vorhandenen Spalten,
  // Anhänge/Upload laufen nur noch über das Anhang-Overlay am Anhang-Button.
  const editZeilenHtml = entry => {
    const id = entry ? entry.id : 'neu'
    const betId = `brsprech-edit-beteiligte-${id}`
    const tagId = `brsprech-edit-tags-${id}`
    return `
      <td data-label="${esc(l10n.t('Bereich'))}"><select class="brsprech-edit-bereich" aria-label="${esc(l10n.t('Bereich'))}">${aktiveBereiche.map(b => `<option value="${esc(b)}">${esc(bereichLabel(b))}</option>`).join('')}</select></td>
      <td data-label="${esc(l10n.t('Beteiligte'))}">${badgeInputHtml(betId, 'beteiligte')}</td>
      <td data-label="${esc(l10n.t('Inhalt'))}"><div class="brsprech-edit-inhalt"><div class="brsprech-edit-inhalt-kopf"><label><input type="checkbox" class="brsprech-edit-wichtig"> ${esc(l10n.t('Wichtig'))}</label><label><input type="checkbox" class="brsprech-edit-mog" aria-label="${esc(l10n.t('MoG'))}" title="${esc(l10n.t('Für das Monatsgespräch markieren'))}"> ${esc(l10n.t('MoG'))}</label><button type="button" class="brsprech-edit-zu-fallaufnahme" title="${esc(l10n.t('Als Fallaufnahme öffnen'))}" aria-label="${esc(l10n.t('Als Fallaufnahme öffnen'))}">&rarr; ${esc(l10n.t('Fallaufnahme'))}</button></div><textarea class="brsprech-edit-kurzinhalt" rows="5" maxlength="2000" aria-label="${esc(l10n.t('Inhalt'))}"></textarea></div></td>
      <td data-label="${esc(l10n.t('Tags'))}">${badgeInputHtml(tagId, 'tags')}</td>
      <td data-label="${esc(l10n.t('Aktion'))}"><input type="text" class="brsprech-edit-aktion" maxlength="255" list="brsprech-aktion-datalist-inline" autocomplete="off" aria-label="${esc(l10n.t('Aktion'))}"></td>
      <td data-label="${esc(l10n.t('Termin'))}"><button type="button" class="brsprech-kalender-btn" data-entry-id="${esc(id)}" title="${esc(l10n.t('Termin bearbeiten'))}" aria-label="${esc(l10n.t('Termin bearbeiten'))}">${kalenderIconSvg}<span class="hidden-visually">${esc(l10n.t('Termin bearbeiten'))}</span></button></td>
      <td data-label="${esc(l10n.t('Anhänge'))}">${anhangBtnHtml(entry)}</td>
      <td data-label="${esc(l10n.t('Aktionen'))}"><button type="button" class="brsprech-edit-save icon-checkmark" title="${esc(l10n.t('Änderung speichern'))}" aria-label="${esc(l10n.t('Änderung speichern'))}"><span class="hidden-visually">${esc(l10n.t('Änderung speichern'))}</span></button>
      <button type="button" class="brsprech-edit-cancel icon-close" title="${esc(l10n.t('Abbrechen'))}" aria-label="${esc(l10n.t('Abbrechen'))}"><span class="hidden-visually">${esc(l10n.t('Abbrechen'))}</span></button></td>`
  }

  const verdrahteEditZeile = (tr, entry) => {
    const q = sel => tr.querySelector(sel)
    const id = entry ? entry.id : 'neu'
    const betId = `brsprech-edit-beteiligte-${id}`
    const tagId = `brsprech-edit-tags-${id}`
    const bereichSelect = q('.brsprech-edit-bereich')
    if (bereichSelect) bereichSelect.value = (entry && entry.bereich) || (aktiveBereiche[0] || '')
    const kurzInput = q('.brsprech-edit-kurzinhalt')
    if (kurzInput) kurzInput.value = (entry && entry.kurzinhalt) || ''
    const aktionInput = q('.brsprech-edit-aktion')
    if (aktionInput) aktionInput.value = (entry && entry.aktion) || ''
    const wichtigInput = q('.brsprech-edit-wichtig')
    if (wichtigInput) wichtigInput.checked = !!(entry && entry.wichtig)
    const mogInput = q('.brsprech-edit-mog')
    if (mogInput) mogInput.checked = !!(entry && entry.mog)
    // Termin wird nur über das Kalender-Overlay gesetzt (neue Zeile: lokal bis zum Autosave)
    let terminOverride = null
    const betInput = setupBadgeInput(q('#' + betId), vorschlaege.beteiligte || [], { userSearch: true })
    const tagInput = setupBadgeInput(q('#' + tagId), vorschlaege.tags || [])
    ;(entry && Array.isArray(entry.beteiligte) ? entry.beteiligte : []).forEach(v => betInput.add(v))
    ;(entry && Array.isArray(entry.tags) ? entry.tags : []).forEach(v => tagInput.add(v))
    // Anhang-Button der Edit-Zeile: Overlay mit Anhänge-Liste + Dropzone (Upload mehrerer Dateien)
    const anhBtn = q('.brsprech-anhang-btn')
    if (anhBtn) anhBtn.addEventListener('click', () => openAnhangOverlay(entry, anhBtn))
    const fallBtn = q('.brsprech-edit-zu-fallaufnahme')
    if (fallBtn) fallBtn.addEventListener('click', () => {
      const kurz = q('.brsprech-edit-kurzinhalt')
      openFallWahl({ spId: detailSp ? detailSp.id : null, entryId: entry ? String(entry.id) : '', kurzinhalt: kurz ? kurz.value : '' }, fallBtn)
    })
    const val = sel => { const el = q(sel); return el ? el.value : '' }
    const chk = sel => { const el = q(sel); return el ? !!el.checked : false }
    const payloadBauen = () => {
      betInput.commit()
      tagInput.commit()
      return {
      bereich: val('.brsprech-edit-bereich'),
      beteiligte: betInput.values(),
      kurzinhalt: val('.brsprech-edit-kurzinhalt'),
      aktion: val('.brsprech-edit-aktion'),
      tags: tagInput.values(),
      wichtig: chk('.brsprech-edit-wichtig'),
      mog: chk('.brsprech-edit-mog'),
      termin_start: entry ? (entry.termin_start || '') : (terminOverride ? terminOverride.start : ''),
      termin_ende: entry ? (entry.termin_ende || '') : (terminOverride ? terminOverride.ende : ''),
      termin_titel: entry ? (entry.termin_titel || '') : (terminOverride ? (terminOverride.titel || '') : ''),
      }
    }
    // Autosave für neue Zeilen: Sobald ein Feld der Zeile Inhalt hat, wird (debounced) gespeichert
    let autoSavedId = null
    let autoSaveTimer = null
    const hatInhalt = () => {
      if (val('.brsprech-edit-kurzinhalt').trim() !== '') return true
      if (val('.brsprech-edit-aktion').trim() !== '') return true
      if (betInput.values().length > 0 || tagInput.values().length > 0) return true
      if (chk('.brsprech-edit-wichtig')) return true
      if (chk('.brsprech-edit-mog')) return true
      if (terminOverride) return true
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
          tr.setAttribute('data-entry-id', String(autoSavedId))
          detailEntries.push({ id: autoSavedId, sprechstunden_id: detailSp.id, ...payload, anhaenge: [] })
        }
        const local = detailEntries.find(e => String(e.id) === String(autoSavedId))
        if (local) Object.assign(local, payload)
        tr.classList.add('brsprech-autosaved')
        brsprechSetStatus(l10n.t('Eintrag gespeichert.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('Eintrag konnte nicht gespeichert werden.'))
      }
    }
    const scheduleAutosave = () => {
      if (autoSaveTimer) window.clearTimeout(autoSaveTimer)
      autoSaveTimer = window.setTimeout(autosave, 700)
    }
    // Kontext der offenen Edit-Zeile: Uploads aus dem Anhang-Overlay einer noch nicht gespeicherten
    // neuen Zeile lösen zuerst den Autosave aus und laden dann auf die serverseitige ID hoch.
    aktiverEdit = { entry, autosave, getId: () => (entry ? entry.id : autoSavedId) }
    if (!entry) {
      tr.addEventListener('input', scheduleAutosave)
      tr.addEventListener('change', scheduleAutosave)
      tr.addEventListener('keydown', scheduleAutosave)
    }
    const kalBtn = q('.brsprech-kalender-btn')
    if (kalBtn) kalBtn.addEventListener('click', () => {
      openKalenderOverlay(entry ? String(entry.id) : '', entry, entry ? null : (start, ende, titel) => {
        terminOverride = { start, ende, titel }
        scheduleAutosave()
      }, kalBtn)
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
        if (!entry && result.body.eintrag) autoSavedId = result.body.eintrag.id
        aktiverEdit = null
        inlineEditId = null
        window.location.href = `${appBase}?oeffnen=${detailSp.id}`
      } catch (error) {
        brsprechSetStatus(l10n.t('Eintrag konnte nicht gespeichert werden.'))
      }
    })
    const cancelBtn = q('.brsprech-edit-cancel')
    if (cancelBtn) cancelBtn.addEventListener('click', () => {
      aktiverEdit = null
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
    tr.classList.add('brsprech-edit-zeile')
    tr.innerHTML = editZeilenHtml(entry)
    verdrahteEditZeile(tr, entry)
  }

  // +Ereignis: hängt eine neue leere einzeilige Edit-Zeile an die Ereignistabelle an.
  // Existiert bereits eine leere Neu-Zeile, wird sie nur fokussiert (nie doppelt angelegt).
  const starteNeueZeile = () => {
    if (!detailHost || !detailSp) return
    if (neuRowTr && !neuRowTr.classList.contains('brsprech-autosaved')) {
      const inp = neuRowTr.querySelector('.brsprech-edit-kurzinhalt')
      if (inp && typeof inp.focus === 'function') inp.focus()
      return
    }
    if (inlineEditId !== null || neuRowTr) { renderDetail(detailSp, detailEntries); return }
    inlineEditId = 'neu'
    const tbody = detailHost.querySelector('.brsprech-eintraege-table tbody')
    if (!tbody) { inlineEditId = null; return }
    const tr = document.createElement('tr')
    tr.setAttribute('data-entry-id', 'neu')
    tr.classList.add('brsprech-edit-zeile')
    tbody.appendChild(tr)
    tr.innerHTML = editZeilenHtml(null)
    neuRowTr = tr
    verdrahteEditZeile(tr, null)
  }

  // Kalender-Overlay (Nextcloud-Calendar-Optik) für einen Eintrag oder eine neue Edit-Zeile
  const openKalenderOverlay = async (entryId, entry, newRowCb, anchor) => {
    buildDialogs()
    kalenderNewRowCb = newRowCb || null
    const entryIdInput = dialogsHost.querySelector('#brsprech-kalender-entry-id')
    if (entryIdInput) entryIdInput.value = entryId || ''
    dialogsHost.querySelector('#brsprech-kalender-summary').value = entry && entry.termin_titel ? entry.termin_titel : (entry && entry.kurzinhalt ? entry.kurzinhalt : '')
    dialogsHost.querySelector('#brsprech-kalender-datum').value = entry && entry.termin_start ? isoToLocalDatum(entry.termin_start) : ''
    dialogsHost.querySelector('#brsprech-kalender-beginn').value = entry && entry.termin_start ? isoToLocalZeit(entry.termin_start) : ''
    dialogsHost.querySelector('#brsprech-kalender-ende-datum').value = entry && entry.termin_ende ? isoToLocalDatum(entry.termin_ende) : (entry && entry.termin_start ? isoToLocalDatum(entry.termin_start) : '')
    dialogsHost.querySelector('#brsprech-kalender-ende').value = entry && entry.termin_ende ? isoToLocalZeit(entry.termin_ende) : ''
    dialogsHost.querySelector('#brsprech-kalender-description').value = ''
    await ladeKalenderAuswahl()
    showDialogNear(dialogsHost.querySelector('#brsprech-kalender-dialog'), anchor)
  }

  // ---- Anhang-Overlay: Liste vorhandener Anhänge + Dropzone für Mehrfach-Upload (Drag'n'Drop) ----
  let anhangCtx = null
  const anhangCtxEntry = () => {
    if (!anhangCtx) return null
    if (anhangCtx.entry) return anhangCtx.entry
    const id = aktiverEdit ? aktiverEdit.getId() : null
    return id ? detailEntries.find(e => String(e.id) === String(id)) || null : null
  }
  const anhangListeRendern = () => {
    const liste = dialogsHost ? dialogsHost.querySelector('#brsprech-anhang-liste') : null
    if (!liste || !anhangCtx) return
    const entry = anhangCtxEntry()
    const anh = entry && Array.isArray(entry.anhaenge) ? entry.anhaenge : []
    const canDelete = !!(detailSp && detailSp.can_edit === true && entry)
    liste.innerHTML = anh.length
      ? anh.map(a => `<li><a class="brsprech-anhang-link" href="${esc(anhangUrl(a.id))}">${esc(a.file_name)}</a> (${esc(l10n.t('{size} KB', { size: String(Math.max(1, Math.round((a.size || 0) / 1024))) }))})${canDelete ? ` <button type="button" class="brsprech-anhang-loeschen" data-anhang-id="${esc(a.id)}" title="${esc(l10n.t('Anhang entfernen'))}" aria-label="${esc(l10n.t('Anhang entfernen'))}">${esc(l10n.t('Anhang entfernen'))}</button>` : ''}</li>`).join('')
      : `<li>${esc(l10n.t('Keine Anhänge vorhanden.'))}</li>`
    liste.querySelectorAll('.brsprech-anhang-loeschen').forEach(button => {
      button.addEventListener('click', async () => {
        const anhangId = button.getAttribute('data-anhang-id')
        try {
          const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/anhaenge/${anhangId}`), {
            method: 'DELETE',
            headers: { 'requesttoken': window.OC.requestToken },
          })
          if (response.ok) {
            const entry = anhangCtxEntry()
            if (entry) entry.anhaenge = (Array.isArray(entry.anhaenge) ? entry.anhaenge : []).filter(a => String(a.id) !== String(anhangId))
            anhangListeRendern()
            anhangIconAktualisieren()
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
  // Icon-Zustand der Zeile: Badge + Klasse zeigen, ob Anhänge vorhanden sind oder nur Upload angeboten wird
  const anhangIconAktualisieren = () => {
    if (!anhangCtx || !anhangCtx.anchor) return
    const entry = anhangCtxEntry()
    const anh = entry && Array.isArray(entry.anhaenge) ? entry.anhaenge : []
    const btn = anhangCtx.anchor
    const n = anh.length
    if (n > 0) {
      btn.classList.add('brsprech-hat-anhaenge')
      let badge = btn.querySelector('.brsprech-anhang-anzahl')
      if (!badge) {
        badge = document.createElement('span')
        badge.className = 'brsprech-anhang-anzahl'
        btn.appendChild(badge)
      }
      badge.textContent = String(n)
      const label = l10n.t('Anhänge: {anzahl} vorhanden', { anzahl: String(n) })
      btn.setAttribute('title', label)
      btn.setAttribute('aria-label', label)
    } else {
      btn.classList.remove('brsprech-hat-anhaenge')
      const badge = btn.querySelector('.brsprech-anhang-anzahl')
      if (badge) badge.remove()
      const label = l10n.t('Anhänge hinzufügen')
      btn.setAttribute('title', label)
      btn.setAttribute('aria-label', label)
    }
  }
  const dateienVerarbeiten = async files => {
    if (!anhangCtx) return
    // FileList sofort materialisieren: Das Zurücksetzen des Inputs (value = '') kann die live
    // FileList leeren, bevor der asynchrone Upload läuft — Mehrfach-Uploads gingen sonst verloren.
    const dateiListe = Array.from(files || [])
    if (dateiListe.length === 0) return
    let entry = anhangCtxEntry()
    if (!entry && aktiverEdit) {
      // Neue, noch nicht gespeicherte Zeile: erst Autosave (legt den Eintrag an), dann Upload
      await aktiverEdit.autosave()
      entry = anhangCtxEntry()
    }
    if (!entry) {
      brsprechSetStatus(l10n.t('Eintrag konnte nicht gespeichert werden.'))
      return
    }
    let hochgeladen = 0
    for (const file of dateiListe) {
      const formData = new FormData()
      formData.append('file', file)
      const upload = await sendForm(`/apps/brsprechstundenbuch/api/eintraege/${entry.id}/anhaenge`, formData)
      if (!upload.ok) {
        brsprechSetStatus(upload.body.error || l10n.t('Dokument konnte nicht hochgeladen werden.'))
        continue
      }
      if (upload.body && upload.body.anhang) {
        if (Array.isArray(entry.anhaenge)) entry.anhaenge.push(upload.body.anhang)
        else entry.anhaenge = [upload.body.anhang]
      }
      hochgeladen++
    }
    if (hochgeladen > 0) {
      anhangListeRendern()
      anhangIconAktualisieren()
      brsprechSetStatus(hochgeladen === 1 ? l10n.t('Anhang wurde hochgeladen.') : l10n.t('{anzahl} Anhänge wurden hochgeladen.', { anzahl: String(hochgeladen) }))
    }
  }
  const openAnhangOverlay = (entry, anchor) => {
    buildDialogs()
    anhangCtx = { entry: entry || null, anchor: anchor || null }
    anhangListeRendern()
    // Ohne Schreibrecht (z. B. nach Abschluss): Anhänge nur ansehen, kein Upload/Löschen anbieten
    const dropzone = dialogsHost.querySelector('.brsprech-dropzone')
    if (dropzone) dropzone.hidden = !(detailSp && detailSp.can_edit === true)
    showDialogNear(dialogsHost.querySelector('#brsprech-anhang-dialog'), anchor)
  }
  const wireAnhangOverlay = () => {
    const dialog = dialogsHost ? dialogsHost.querySelector('#brsprech-anhang-dialog') : null
    const dropzone = dialogsHost ? dialogsHost.querySelector('.brsprech-dropzone') : null
    const dateien = dialogsHost ? dialogsHost.querySelector('#brsprech-anhang-dateien') : null
    if (!dialog || !dropzone || !dateien) return
    dialogsHost.querySelector('#brsprech-anhang-abbrechen').addEventListener('click', () => closeDialog(dialog))
    dropzone.addEventListener('click', () => dateien.click())
    dropzone.addEventListener('keydown', event => {
      if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); dateien.click() }
    })
    dropzone.addEventListener('dragover', event => { event.preventDefault(); dropzone.classList.add('brsprech-dragover') })
    dropzone.addEventListener('dragleave', event => { event.preventDefault(); dropzone.classList.remove('brsprech-dragover') })
    dropzone.addEventListener('drop', event => {
      event.preventDefault()
      dropzone.classList.remove('brsprech-dragover')
      dateienVerarbeiten(event.dataTransfer ? event.dataTransfer.files : null)
    })
    dateien.addEventListener('change', () => {
      dateienVerarbeiten(dateien.files)
      dateien.value = ''
    })
  }

  // ---- Fall-Verknüpfungs-Overlay: Eintrag einem bestehenden Einzelfall zuordnen ----
  // ---- Handler in der Detailansicht ----
  const wireDetail = () => {
    if (!detailHost) return
    const spId = detailSp ? detailSp.id : null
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
    // DPA-Verlängerung: eigener Eintrag (Art dpa_veraengerung) über den flz_dpa-V1-Vertrag
    const dpaToggle = detailHost.querySelector('.brsprech-dpa-toggle')
    const dpaForm = detailHost.querySelector('.brsprech-dpa-form')
    if (dpaToggle && dpaForm) {
      dpaToggle.addEventListener('click', () => { dpaForm.hidden = !dpaForm.hidden })
      const asInput = dpaForm.querySelector('.brsprech-dpa-as')
      const asUid = dpaForm.querySelector('.brsprech-dpa-as-uid')
      const suggest = dpaForm.querySelector('.brsprech-dpa-suggest')
      let dpaUsers = []
      const renderSuggest = q => {
        const matches = dpaUsers.filter(u => !q || u.uid.toLowerCase().includes(q) || u.displayName.toLowerCase().includes(q)).slice(0, 10)
        suggest.innerHTML = ''
        for (const u of matches) {
          const li = document.createElement('li')
          li.setAttribute('role', 'option')
          li.textContent = `${u.displayName} (${u.uid})`
          li.addEventListener('click', () => {
            asInput.value = `${u.displayName} (${u.uid})`
            asUid.value = u.uid
            suggest.hidden = true
            asInput.setAttribute('aria-expanded', 'false')
          })
          suggest.appendChild(li)
        }
        suggest.hidden = matches.length === 0
        asInput.setAttribute('aria-expanded', matches.length ? 'true' : 'false')
      }
      let dpaSearchTimer = null
      if (asInput) asInput.addEventListener('input', () => {
        asUid.value = ''
        if (dpaSearchTimer) window.clearTimeout(dpaSearchTimer)
        const q = asInput.value.trim().toLowerCase()
        if (q.length < 2) { suggest.hidden = true; dpaUsers = []; return }
        dpaSearchTimer = window.setTimeout(async () => {
          const res = await getJson(`/apps/brsprechstundenbuch/api/users?q=${encodeURIComponent(asInput.value.trim())}`)
          if (!res.ok) { suggest.hidden = true; return }
          dpaUsers = Array.isArray(res.body.users) ? res.body.users : []
          renderSuggest(q)
        }, 250)
      })
      const sendBtn = dpaForm.querySelector('.brsprech-dpa-send')
      const notiz = dpaForm.querySelector('.brsprech-dpa-notiz')
      if (sendBtn) sendBtn.addEventListener('click', async () => {
        if (!asUid.value || !notiz.value.trim()) {
          brsprechSetStatus(l10n.t('Bitte Assistenzkraft auswählen und eine Notiz eingeben.'))
          return
        }
        const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/eintraege/dpa-verlaengerung`, {
          as_uid: asUid.value,
          notiz: notiz.value.trim(),
          bereich: (aktiveBereiche[0] || ''),
        })
        if (!result.ok) {
          brsprechSetStatus(result.body.error || l10n.t('DPA-Verlängerung konnte nicht erfasst werden.'))
          return
        }
        brsprechSetStatus(l10n.t('DPA-Verlängerung erfasst.'))
        if (detailSp) await openDetail(detailSp.id)
      })
    }
    // Zeilen-Buttons (Bearbeiten/Kalender/Anhang/Korrektur/Fallaufnahme/Tag-Overlay) idempotent binden
    bindeNeueZeilen()
    // PDF-Export der Ereignisse dieser Sprechstunde (alle / nur wichtige) als Download
    detailHost.querySelectorAll('.brsprech-pdf-btn').forEach(button => {
      button.addEventListener('click', () => {
        const modus = button.getAttribute('data-modus') === 'wichtig' ? 'wichtig' : 'alle'
        const target = button.getAttribute('data-sp-id') || spId
        window.location.href = window.OC.generateUrl(`/apps/brsprechstundenbuch/api/sprechstunden/${target}/export/pdf?modus=${modus}`)
      })
    })
    // Sortierung im Tablehead: Klick wechselt Spalte bzw. Richtung (asc/desc); danach Fokus auf den Sortier-Button
    detailHost.querySelectorAll('.brsprech-sort-btn').forEach(button => {
      button.addEventListener('click', () => {
        const key = button.getAttribute('data-sort')
        if (eintragSort.key === key) eintragSort = { key, dir: -eintragSort.dir }
        else eintragSort = { key, dir: 1 }
        reRenderSortFilter()
        const neu = detailHost.querySelector(`.brsprech-sort-btn[data-sort="${key}"]`)
        if (neu && typeof neu.focus === 'function') neu.focus()
      })
    })
    // Filterzeile im Tablehead: nur die Tabellenzeilen werden neu aufgebaut — das Filterfeld selbst
    // wird nicht neu gerendert, Fokus und Caret bleiben erhalten
    detailHost.querySelectorAll('.brsprech-filter-input').forEach(input => {
      input.addEventListener('input', () => {
        eintragFilter[input.getAttribute('data-filter')] = input.value
        aktualisiereEintragsZeilen()
      })
    })
    const bereichFilter = detailHost.querySelector('.brsprech-filter-bereich')
    if (bereichFilter) bereichFilter.addEventListener('change', () => { eintragFilter.bereich = bereichFilter.value; aktualisiereEintragsZeilen() })
    const wichtigFilter = detailHost.querySelector('.brsprech-filter-wichtig')
    if (wichtigFilter) wichtigFilter.addEventListener('change', () => { eintragFilter.wichtig = !!wichtigFilter.checked; aktualisiereEintragsZeilen() })
    // Kombifelder (Tags/Aktion): Button klappt das Checkbox-Panel auf/zu, Checkbox-Änderung filtert sofort
    detailHost.querySelectorAll('.brsprech-kombi-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const kombi = (typeof btn.closest === 'function' && btn.closest('.brsprech-kombi')) || btn.parentElement || null
        const panel = kombi ? kombi.querySelector('.brsprech-kombi-panel') : null
        if (!panel) return
        const oeffnen = panel.hidden
        panel.hidden = !oeffnen
        btn.setAttribute('aria-expanded', oeffnen ? 'true' : 'false')
      })
    })
    detailHost.querySelectorAll('.brsprech-kombi-option input[type="checkbox"]').forEach(input => {
      input.addEventListener('change', () => {
        const feld = input.getAttribute('data-kombi')
        if (!feld) return
        if (!Array.isArray(eintragFilter[feld])) eintragFilter[feld] = []
        const wert = input.value
        const idx = eintragFilter[feld].indexOf(wert)
        if (input.checked && idx === -1) eintragFilter[feld].push(wert)
        if (!input.checked && idx !== -1) eintragFilter[feld].splice(idx, 1)
        aktualisiereKombiBtn(feld)
        aktualisiereEintragsZeilen()
      })
    })
    // Kombifelder global nur einmal binden: Klick außerhalb oder Escape klappt offene Panels zu
    if (!kombiGlobalGebunden && typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
      kombiGlobalGebunden = true
      const kombiZuklappen = () => {
        if (!detailHost) return
        detailHost.querySelectorAll('.brsprech-kombi-panel').forEach(panel => {
          if (panel.hidden) return
          panel.hidden = true
          const kombi = typeof panel.closest === 'function' ? panel.closest('.brsprech-kombi') : null
          const btn = kombi ? kombi.querySelector('.brsprech-kombi-btn') : null
          if (btn) btn.setAttribute('aria-expanded', 'false')
        })
      }
      document.addEventListener('click', ev => {
        if (!detailHost) return
        const ziel = ev && ev.target
        detailHost.querySelectorAll('.brsprech-kombi-panel').forEach(panel => {
          if (panel.hidden) return
          const kombi = typeof panel.closest === 'function' ? panel.closest('.brsprech-kombi') : null
          if (kombi && ziel && typeof kombi.contains === 'function' && kombi.contains(ziel)) return
          panel.hidden = true
          const btn = kombi ? kombi.querySelector('.brsprech-kombi-btn') : null
          if (btn) btn.setAttribute('aria-expanded', 'false')
        })
      })
      document.addEventListener('keydown', ev => { if (ev && ev.key === 'Escape') kombiZuklappen() })
    }
    detailHost.querySelectorAll('.brsprech-abschluss-btn').forEach(button => {
      const label = button.textContent
      button.addEventListener('click', async () => {
        if (!spId) return
        if (button.dataset.armed !== '1') {
          button.dataset.armed = '1'
          button.textContent = l10n.t('Wirklich abschließen?')
          window.setTimeout(() => { button.dataset.armed = '0'; button.textContent = label }, 5000)
          return
        }
        button.dataset.armed = '0'
        button.textContent = label
        const heute = new Date()
        const abgeschlossenAm = `${heute.getFullYear()}-${pad2(heute.getMonth() + 1)}-${pad2(heute.getDate())}`
        try {
          const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/abschluss`, { abgeschlossen_am: abgeschlossenAm })
          if (result.ok) {
            brsprechSetStatus(l10n.t('Sprechstunde wurde abgeschlossen.'))
            window.location.href = `${appBase}?oeffnen=${spId}`
            return
          }
          brsprechSetStatus(result.body.error || l10n.t('Sprechstunde konnte nicht abgeschlossen werden.'))
        } catch (error) {
          brsprechSetStatus(l10n.t('Sprechstunde konnte nicht abgeschlossen werden.'))
        }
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
  if (fallNeuButton) fallNeuButton.addEventListener('click', () => { oeffneFallFormular({}) })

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

  // MoG-Button je Einzelfall in der Fälle-Tabelle: Markierung umschalten
  document.querySelectorAll('.brsprech-fall-mog').forEach(button => {
    button.addEventListener('click', async () => {
      const fallId = button.getAttribute('data-fall-id')
      const mog = button.getAttribute('aria-pressed') !== 'true'
      try {
        const result = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}/mog`, { mog })
        if (result.ok) {
          button.setAttribute('aria-pressed', mog ? 'true' : 'false')
          button.classList.toggle('brsprech-mog-aktiv', mog)
          const label = mog ? l10n.t('MoG-Markierung entfernen') : l10n.t('Für das Monatsgespräch markieren')
          button.setAttribute('aria-label', label)
          button.setAttribute('title', label)
          brsprechSetStatus(mog ? l10n.t('Für das Monatsgespräch markiert.') : l10n.t('MoG-Markierung entfernt.'))
          return
        }
        brsprechSetStatus(result.body.error || l10n.t('MoG-Markierung konnte nicht geändert werden.'))
      } catch (error) {
        brsprechSetStatus(l10n.t('MoG-Markierung konnte nicht geändert werden.'))
      }
    })
  })

  // ---- MoG-Liste (Tab „Monatsgespräch“): gesammelte MoG-markierte Einträge und Fälle ----
  const ladeMogListe = async () => {
    const host = document.getElementById('brsprech-mog-liste')
    if (!host) return
    const eintraegeHost = document.getElementById('brsprech-mog-eintraege')
    const faelleHost = document.getElementById('brsprech-mog-faelle')
    const ladeEl = document.getElementById('brsprech-mog-lade')
    let data = null
    try {
      const result = await getJson('/apps/brsprechstundenbuch/api/mog')
      if (result.ok && result.body) data = result.body
      else brsprechSetStatus((result.body && result.body.error) || l10n.t('MoG-Liste konnte nicht geladen werden.'))
    } catch (error) {
      brsprechSetStatus(l10n.t('MoG-Liste konnte nicht geladen werden.'))
    }
    if (ladeEl) ladeEl.hidden = true
    if (!data) return
    const eintraege = Array.isArray(data.eintraege) ? data.eintraege : []
    const faelle = Array.isArray(data.faelle) ? data.faelle : []
    const entmarkenBtn = (typ, id) => `<button type="button" class="brsprech-mog-entmarken" data-mog-typ="${esc(typ)}" data-mog-id="${esc(id)}" aria-label="${esc(l10n.t('MoG-Markierung entfernen'))}" title="${esc(l10n.t('MoG-Markierung entfernen'))}">${esc(l10n.t('MoG entfernen'))}</button>`
    if (eintraegeHost) {
      eintraegeHost.innerHTML = `<h3>${esc(l10n.t('Einträge für das Monatsgespräch'))}</h3>` + (eintraege.length
        ? `<ul class="brsprech-mog-liste">${eintraege.map(e => `<li><span class="brsprech-badge">${esc(bereichLabel(e.bereich))}</span> <strong>${esc(fmtDatum(String(e.date || '')))}</strong> ${esc(e.kurzinhalt || '')}${e.wichtig ? ` <span class="brsprech-badge brsprech-badge-wichtig">${esc(l10n.t('Wichtig'))}</span>` : ''} ${entmarkenBtn('eintrag', e.id)}</li>`).join('')}</ul>`
        : `<p>${esc(l10n.t('Keine Einträge für das Monatsgespräch markiert.'))}</p>`)
    }
    if (faelleHost) {
      faelleHost.innerHTML = `<h3>${esc(l10n.t('Einzelfälle für das Monatsgespräch'))}</h3>` + (faelle.length
        ? `<ul class="brsprech-mog-liste">${faelle.map(f => `<li><strong>${esc(fmtDatum(String(f.date || '')))}</strong> ${esc(f.thema || '')}${f.kontakt_name ? ` (${esc(f.kontakt_name)})` : ''} · ${esc(l10n.t(String(f.status || 'offen')))} ${entmarkenBtn('fall', f.id)}</li>`).join('')}</ul>`
        : `<p>${esc(l10n.t('Keine Einzelfälle für das Monatsgespräch markiert.'))}</p>`)
    }
    document.querySelectorAll('.brsprech-mog-entmarken').forEach(button => {
      button.addEventListener('click', async () => {
        const typ = button.getAttribute('data-mog-typ')
        const id = button.getAttribute('data-mog-id')
        const url = typ === 'fall' ? `/apps/brsprechstundenbuch/api/faelle/${id}/mog` : `/apps/brsprechstundenbuch/api/eintraege/${id}/mog`
        try {
          const result = await postJson(url, { mog: false })
          if (result.ok) { brsprechSetStatus(l10n.t('MoG-Markierung entfernt.')); await ladeMogListe(); return }
          brsprechSetStatus(result.body.error || l10n.t('MoG-Markierung konnte nicht geändert werden.'))
        } catch (error) {
          brsprechSetStatus(l10n.t('MoG-Markierung konnte nicht geändert werden.'))
        }
      })
    })
  }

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

  // ---- Einstellungen: Tag-Verwaltung (alle Tags aller Sprechstunden; Vorschläge erscheinen als Badges in allen Tagfeldern) ----
  let tagPoolCfg = []
  try { tagPoolCfg = JSON.parse(brsprechRoot.getAttribute('data-alle-tags') || '[]') } catch (error) { /* Attribut ungültig ignorieren */ }
  const tagsStatusEl = document.getElementById('brsprech-tags-status')
  const mkTagEditor = (hostId, werte) => {
    const host = document.getElementById(hostId)
    if (!host) return null
    host.innerHTML = badgeInputHtml(hostId + '-feld', 'tags')
    const editor = setupBadgeInput(host.querySelector('.brsprech-badge-input'), [])
    ;(Array.isArray(werte) ? werte : []).forEach(v => editor.add(v))
    return editor
  }
  const poolTagEditor = mkTagEditor('brsprech-tags-pool', tagPoolCfg)
  const tagsSpeichernBtn = document.getElementById('brsprech-tags-speichern')
  if (tagsSpeichernBtn) tagsSpeichernBtn.addEventListener('click', async () => {
    if (poolTagEditor) poolTagEditor.commit()
    const tags = poolTagEditor ? poolTagEditor.values() : []
    // zentral löschen: Tags, die gegenüber dem gerenderten Stand entfernt wurden
    const geloeschte = (Array.isArray(tagPoolCfg) ? tagPoolCfg : []).filter(t => !tags.includes(t))
    try {
      const result = await postJson('/apps/brsprechstundenbuch/api/admin/tags', { tags, geloeschte })
      if (result.ok) { window.location.href = appBase; return }
      if (tagsStatusEl) tagsStatusEl.textContent = (result.body && result.body.error) || l10n.t('Tag-Pool konnte nicht gespeichert werden.')
    } catch (error) {
      if (tagsStatusEl) tagsStatusEl.textContent = l10n.t('Tag-Pool konnte nicht gespeichert werden.')
    }
  })
}
