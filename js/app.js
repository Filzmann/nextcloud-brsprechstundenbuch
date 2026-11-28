const root = document.getElementById('brsprechstundenbuch-app')
if (root) {
  const status = document.getElementById('brsprechstundenbuch-status')
  if (status) {
    status.textContent = window.BrSprechstundenbuch.l10n.t('BR-Sprechstundenbuch: Seite betriebsbereit, fachliche Funktionen folgen.')
  }
}
