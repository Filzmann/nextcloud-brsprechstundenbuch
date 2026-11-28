const brsprechRoot = document.getElementById('brsprechstundenbuch-app')
if (brsprechRoot) {
  const brsprechStatus = document.getElementById('brsprechstundenbuch-status')
  const brsprechSetStatus = text => { if (brsprechStatus) brsprechStatus.textContent = text }
  const t = key => window.BrSprechstundenbuch.l10n.t(key)
  brsprechSetStatus(t('BR-Sprechstundenbuch: Seite betriebsbereit, fachliche Funktionen folgen.'))

  const postJson = async (url, payload) => {
    const response = await fetch(window.OC.generateUrl(url), {
      method: 'POST',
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

  // Tabs: Sprechstunden / Einzelfälle (ARIA-Tabellenmuster mit Pfeiltasten)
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

  // Sprechstunde anlegen
  const createForm = document.getElementById('brsprechstundenbuch-create')
  if (createForm) {
    createForm.addEventListener('submit', async event => {
      event.preventDefault()
      const dateInput = document.getElementById('brsprechstundenbuch-date')
      const date = dateInput && dateInput.value ? dateInput.value : ''
      try {
        const result = await postJson('/apps/brsprechstundenbuch/api/sprechstunden', { date })
        if (result.ok) { window.location.reload(); return }
        brsprechSetStatus(result.body.error || t('Sprechstunde konnte nicht angelegt werden.'))
      } catch (error) {
        brsprechSetStatus(t('Sprechstunde konnte nicht angelegt werden.'))
      }
    })
  }

  // Eintrag erfassen
  document.querySelectorAll('.brsprech-eintrag-form').forEach(form => {
    form.addEventListener('submit', async event => {
      event.preventDefault()
      const spId = form.getAttribute('data-sp-id')
      const field = name => {
        const el = form.querySelector(`[name="${name}"]`)
        return el ? el.value : ''
      }
      const payload = {
        bereich: field('bereich'),
        absender: field('absender'),
        kurzinhalt: field('kurzinhalt'),
        aktion: field('aktion'),
        digital: form.querySelector('[name="digital"]') ? form.querySelector('[name="digital"]').checked : true,
        wichtig: form.querySelector('[name="wichtig"]') ? form.querySelector('[name="wichtig"]').checked : false,
      }
      try {
        const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/eintraege`, payload)
        if (result.ok) { window.location.reload(); return }
        brsprechSetStatus(result.body.error || t('Eintrag konnte nicht gespeichert werden.'))
      } catch (error) {
        brsprechSetStatus(t('Eintrag konnte nicht gespeichert werden.'))
      }
    })
  })

  // Eintrag-Select des Fall-Formulars abhängig von der gewählten Sprechstunde
  const fallSpSelect = document.getElementById('brsprech-fall-sp')
  const fallEintragSelect = document.getElementById('brsprech-fall-eintrag')
  const loadFallEintraege = async spId => {
    if (!fallEintragSelect) return
    fallEintragSelect.innerHTML = ''
    const leer = document.createElement('option')
    leer.value = ''
    leer.textContent = t('Kein Eintrag')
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
  if (fallSpSelect) {
    loadFallEintraege(fallSpSelect.value)
    fallSpSelect.addEventListener('change', () => { loadFallEintraege(fallSpSelect.value) })
  }

  // Einzelfall anlegen
  const fallForm = document.getElementById('brsprech-fall-create')
  if (fallForm) {
    fallForm.addEventListener('submit', async event => {
      event.preventDefault()
      const field = name => {
        const el = fallForm.querySelector(`[name="${name}"]`)
        return el ? el.value : ''
      }
      const eintragRaw = fallEintragSelect && fallEintragSelect.value ? fallEintragSelect.value : ''
      const payload = {
        eintrag_id: eintragRaw === '' ? null : Number(eintragRaw),
        notiz: field('notiz'),
        kontakt_name: field('kontakt_name'),
        kontakt_tel: field('kontakt_tel'),
        kontakt_email: field('kontakt_email'),
        betriebszugehoerigkeit: field('betriebszugehoerigkeit'),
        einsaetze: field('einsaetze'),
        buero: field('buero'),
        einsatzbegleitung: field('einsatzbegleitung'),
        thema: field('thema'),
        information: field('information'),
        bisherige_massnahmen: field('bisherige_massnahmen'),
        bookmarks: field('bookmarks'),
        massnahmen: field('massnahmen'),
        weiterleiten_an: field('weiterleiten_an'),
        uebergeben_an: field('uebergeben_an'),
      }
      const spId = fallSpSelect ? fallSpSelect.value : ''
      try {
        const result = await postJson(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}/faelle`, payload)
        if (result.ok) { window.location.reload(); return }
        brsprechSetStatus(result.body.error || t('Einzelfall konnte nicht gespeichert werden.'))
      } catch (error) {
        brsprechSetStatus(t('Einzelfall konnte nicht gespeichert werden.'))
      }
    })
  }

  // Status eines Falls ändern
  document.querySelectorAll('.brsprech-fall-status').forEach(select => {
    select.addEventListener('change', async () => {
      const fallId = select.getAttribute('data-fall-id')
      try {
        const result = await postJson(`/apps/brsprechstundenbuch/api/faelle/${fallId}/status`, { status: select.value })
        if (result.ok) { brsprechSetStatus(t('Status aktualisiert.')); return }
        brsprechSetStatus(result.body.error || t('Status konnte nicht geändert werden.'))
      } catch (error) {
        brsprechSetStatus(t('Status konnte nicht geändert werden.'))
      }
    })
  })

  // Manuelles Löschrecht: eigene Sprechstunde samt Einträgen/Fällen löschen (vor Retention-Frist).
  // Zweistufige Inline-Bestätigung (Browser-Prompts sind laut UI-Vertrag nicht erlaubt).
  document.querySelectorAll('.brsprech-loeschen').forEach(button => {
    const label = button.textContent
    button.addEventListener('click', async () => {
      const spId = button.getAttribute('data-sp-id')
      if (!spId) return
      if (button.dataset.armed !== '1') {
        button.dataset.armed = '1'
        button.textContent = t('Wirklich löschen?')
        window.setTimeout(() => { button.dataset.armed = '0'; button.textContent = label }, 5000)
        return
      }
      button.dataset.armed = '0'
      button.textContent = label
      const response = await fetch(window.OC.generateUrl(`/apps/brsprechstundenbuch/api/sprechstunden/${spId}`), {
        method: 'DELETE',
        headers: { 'requesttoken': window.OC.requestToken },
      })
      if (response.ok) {
        const section = button.closest('.brsprech-sp')
        if (section) section.remove()
        brsprechSetStatus(t('Sprechstunde wurde gelöscht.'))
      } else {
        const body = await response.json().catch(() => ({}))
        brsprechSetStatus(body.error || t('Sprechstunde konnte nicht gelöscht werden.'))
      }
    })
  })

  // "Zum Einzelfall" an einem Eintrag: Tab wechseln und Formular vorbelegen
  document.querySelectorAll('.brsprech-zum-fall').forEach(button => {
    button.addEventListener('click', async () => {
      const faelleTab = document.getElementById('tab-faelle')
      if (faelleTab) activateTab(faelleTab, false)
      const spId = button.getAttribute('data-sp-id')
      if (fallSpSelect && spId) {
        fallSpSelect.value = spId
        await loadFallEintraege(spId)
      }
      if (fallEintragSelect) fallEintragSelect.value = button.getAttribute('data-entry-id')
    })
  })
}
