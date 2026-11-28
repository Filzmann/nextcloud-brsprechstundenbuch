const brsprechAdminForm = document.getElementById('brsprechstundenbuch-admin-bereiche')
if (brsprechAdminForm) {
  const brsprechAdminStatus = document.getElementById('brsprechstundenbuch-admin-status')
  const t = key => window.BrSprechstundenbuch.l10n.t(key)
  brsprechAdminForm.addEventListener('submit', async event => {
    event.preventDefault()
    const checked = Array.from(brsprechAdminForm.querySelectorAll('input[name="bereiche[]"]:checked')).map(el => el.value)
    try {
      const response = await fetch(window.OC.generateUrl('/apps/brsprechstundenbuch/api/admin/bereiche'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'requesttoken': window.OC.requestToken },
        body: JSON.stringify({ bereiche: checked }),
      })
      const body = await response.json().catch(() => ({}))
      if (response.ok) {
        brsprechAdminStatus.textContent = t('Bereiche gespeichert.')
        return
      }
      brsprechAdminStatus.textContent = body.error || t('Bereiche konnten nicht gespeichert werden.')
    } catch (error) {
      brsprechAdminStatus.textContent = t('Bereiche konnten nicht gespeichert werden.')
    }
  })
}
