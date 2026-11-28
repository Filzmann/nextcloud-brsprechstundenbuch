const root = document.getElementById('brsprechstundenbuch-app')
if (root) {
  const status = document.getElementById('brsprechstundenbuch-status')
  const setStatus = text => { if (status) status.textContent = text }
  setStatus(window.BrSprechstundenbuch.l10n.t('BR-Sprechstundenbuch: Seite betriebsbereit, fachliche Funktionen folgen.'))

  const postJson = async (url, payload) => {
    const response = await fetch(window.OC.generateUrl(url), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'requesttoken': window.OC.requestToken,
      },
      body: JSON.stringify(payload),
    })
    const body = await response.json().catch(() => ({}))
    return { ok: response.ok, status: response.status, body }
  }
  const failText = () => window.BrSprechstundenbuch.l10n.t('Sprechstunde konnte nicht angelegt werden.')

  const createForm = document.getElementById('brsprechstundenbuch-create')
  if (createForm) {
    createForm.addEventListener('submit', async event => {
      event.preventDefault()
      const dateInput = document.getElementById('brsprechstundenbuch-date')
      const date = dateInput && dateInput.value ? dateInput.value : ''
      try {
        const result = await postJson('/apps/brsprechstundenbuch/api/sprechstunden', { date })
        if (result.ok) {
          window.location.reload()
          return
        }
        setStatus(result.body.error || failText())
      } catch (error) {
        setStatus(failText())
      }
    })
  }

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
        if (result.ok) {
          window.location.reload()
          return
        }
        setStatus(result.body.error || window.BrSprechstundenbuch.l10n.t('Eintrag konnte nicht gespeichert werden.'))
      } catch (error) {
        setStatus(window.BrSprechstundenbuch.l10n.t('Eintrag konnte nicht gespeichert werden.'))
      }
    })
  })
}
