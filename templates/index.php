<?php
script('brsprechstundenbuch','l10n');
script('brsprechstundenbuch','app');
style('brsprechstundenbuch','app');
$bereiche = ['post' => 'Post', 'tel' => 'Telefon', 'email' => 'E-Mail', 'fax' => 'Fax', 'kopano' => 'Kopano', 'besuch' => 'Besuch', 'todo' => 'TODOs'];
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
    <?php endif; ?>
    <?php foreach ($sprechstunden as $sprechstunde): ?>
    <section class="brsprech-sp" aria-labelledby="brsprech-sp-<?php p((int)$sprechstunde['id']); ?>">
      <h3 id="brsprech-sp-<?php p((int)$sprechstunde['id']); ?>"><?php p($l->t('Sprechstunde vom {datum}', ['datum' => $l->l('date', (new DateTimeImmutable((string)$sprechstunde['sprechstunde_date']))->getTimestamp())])); ?></h3>
      <?php if ($sprechstunde['eintraege'] === []): ?>
      <p><?php p($l->t('Noch keine Einträge in dieser Sprechstunde.')); ?></p>
      <?php else: ?>
      <div class="table-scroll"><table><thead><tr><th><?php p($l->t('Bereich')); ?></th><th><?php p($l->t('Absender/Beteiligte')); ?></th><th><?php p($l->t('Kurzinhalt')); ?></th><th><?php p($l->t('Aktion/Ablage')); ?></th><th><?php p($l->t('Digital/Analog')); ?></th><th><?php p($l->t('Wichtig')); ?></th></tr></thead><tbody>
        <?php foreach ($sprechstunde['eintraege'] as $eintrag): ?>
        <tr><td><?php p($l->t($bereiche[$eintrag['bereich']] ?? (string)$eintrag['bereich'])); ?></td><td><?php p((string)$eintrag['absender']); ?></td><td><?php p((string)$eintrag['kurzinhalt']); ?></td><td><?php p((string)$eintrag['aktion']); ?></td><td><?php p($l->t($eintrag['digital'] ? 'digital' : 'analog')); ?></td><td><?php p($l->t($eintrag['wichtig'] ? 'Ja' : 'Nein')); ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
      <form class="brsprech-eintrag-form" data-sp-id="<?php p((int)$sprechstunde['id']); ?>">
        <h4><?php p($l->t('+ Eintrag erfassen')); ?></h4>
        <label><?php p($l->t('Bereich')); ?><select name="bereich" required>
          <?php foreach ($bereiche as $key => $label): ?><option value="<?php p($key); ?>"><?php p($l->t($label)); ?></option><?php endforeach; ?>
        </select></label>
        <label><?php p($l->t('Absender/Beteiligte')); ?><input type="text" name="absender" maxlength="255"></label>
        <label><?php p($l->t('Kurzinhalt')); ?><textarea name="kurzinhalt" rows="2" maxlength="2000"></textarea></label>
        <label><?php p($l->t('Aktion/Ablage')); ?><input type="text" name="aktion" maxlength="255"></label>
        <label><input type="checkbox" name="digital" value="1" checked> <?php p($l->t('Ablage digital')); ?></label>
        <label><input type="checkbox" name="wichtig" value="1"> <?php p($l->t('Wichtig')); ?></label>
        <button type="submit"><?php p($l->t('Eintrag speichern')); ?></button>
      </form>
    </section>
    <?php endforeach; ?>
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
