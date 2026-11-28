<?php
script('brsprechstundenbuch','l10n');
script('brsprechstundenbuch','app');
style('brsprechstundenbuch','app');
?>
<main id="brsprechstundenbuch-app" aria-labelledby="brsprechstundenbuch-title">
  <div class="orgsuite-host" data-orgsuite data-suite="br" data-current-app="brsprechstundenbuch"></div>
  <header>
    <h1 id="brsprechstundenbuch-title"><?php p($l->t('BR-Sprechstundenbuch')); ?></h1>
    <p id="brsprechstundenbuch-status" role="status"><?php p($l->t('Sprechstundenbuch wird geladen …')); ?></p>
  </header>
  <section aria-labelledby="brsprechstundenbuch-about-title">
    <h2 id="brsprechstundenbuch-about-title"><?php p($l->t('Sprechstunden dokumentieren')); ?></h2>
    <p><?php p($l->t('In einer Sprechstunde bearbeitet das BR-Mitglied Post, Telefonate, E-Mails, Faxe, Kopano, Besuche und TODOs je konfigurierbarem Bereich mit Absender/Beteiligten, Kurzinhalt und ausgeführter Aktion oder Ablage (digital oder analog). Wichtige Einträge lassen sich markieren, aus Einträgen kann ein Einzelfall entstehen, und Sprechstundenberichte stehen für das Protokoll der folgenden Sitzung bereit.')); ?></p>
  </section>
</main>
