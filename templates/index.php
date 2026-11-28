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
  <?php if ($zugriff): ?>
  <section aria-labelledby="brsprechstundenbuch-own-title">
    <h2 id="brsprechstundenbuch-own-title"><?php p($l->t('Eigene Sprechstunden')); ?></h2>
    <?php if ($sprechstunden === []): ?>
    <p id="brsprechstundenbuch-empty"><?php p($l->t('Noch keine Sprechstunde erfasst.')); ?></p>
    <?php else: ?>
    <div class="table-scroll"><table id="brsprechstundenbuch-table"><thead><tr><th><?php p($l->t('Datum')); ?></th></tr></thead><tbody>
      <?php foreach ($sprechstunden as $sprechstunde): ?>
      <tr><td><?php p($l->l('date', (new DateTimeImmutable((string)$sprechstunde['sprechstunde_date']))->getTimestamp())); ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <form id="brsprechstundenbuch-create">
      <h3><?php p($l->t('+ Sprechstunde anlegen')); ?></h3>
      <label for="brsprechstundenbuch-date"><?php p($l->t('Datum der Sprechstunde')); ?></label>
      <input type="date" id="brsprechstundenbuch-date" name="date" required>
      <button type="submit"><?php p($l->t('Anlegen')); ?></button>
    </form>
  </section>
  <?php else: ?>
  <section aria-labelledby="brsprechstundenbuch-denied-title">
    <h2 id="brsprechstundenbuch-denied-title"><?php p($l->t('Kein Zugriff')); ?></h2>
    <p><?php p($l->t('Die Sprechstunden-Funktion steht nur BR-Mitgliedern zur Verfügung.')); ?></p>
  </section>
  <?php endif; ?>
</main>
