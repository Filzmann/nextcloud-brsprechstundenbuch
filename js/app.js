const root = document.getElementById('brsprechstundenbuch-app')
if (root) {
  const status = document.getElementById('brsprechstundenbuch-status')
  if (status) {
    status.textContent = window.BrSprechstundenbuch.l10n.t('BR-Sprechstundenbuch: Seite betriebsbereit, fachliche Funktionen folgen.')
  }
  const form = document.getElementById('brsprechstundenbuch-create')
  if (form) {
    form.addEventListener('submit', async event => {
      event.preventDefault()
      const dateInput = document.getElementById('brsprechstundenbuch-date')
      const date = dateInput && dateInput.value ? dateInput.value : ''
      try {
        const response = await fetch(window.OC.generateUrl('/apps/brsprechstundenbuch/api/sprechstunden'), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'requesttoken': window.OC.requestToken,
          },
          body: JSON.stringify({ date }),
        })
        if (response.ok) {
          window.location.reload()
          return
        }
        const payload = await response.json().catch(() => ({}))
        const message = payload.error || window.BrSprechstundenbuch.l10n.t('Sprechstunde konnte nicht angelegt werden.')
        if (status) status.textContent = message
      } catch (error) {
        if (status) status.textContent = window.BrSprechstundenbuch.l10n.t('Sprechstunde konnte nicht angelegt werden.')
      }
    })
  }
}
