<?php
script('brsprechstundenbuch','l10n');
script('brsprechstundenbuch','app');
style('brsprechstundenbuch','app');
$bereichLabels = ['post' => 'Post', 'tel' => 'Telefon', 'email' => 'E-Mail', 'fax' => 'Fax', 'kopano' => 'Kopano', 'besuch' => 'Besuch', 'todo' => 'TODOs'];
$bereiche = [];
foreach (($_['aktive_bereiche'] ?? array_keys($bereichLabels)) as $aktiv) { $bereiche[$aktiv] = $bereichLabels[$aktiv] ?? $aktiv; }
$alleBereichLabels = $bereichLabels;
$statusWerte = ['offen', 'in_bearbeitung', 'erledigt'];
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
  <div role="tablist" aria-label="<?php p($l->t('BR-Sprechstundenbuch')); ?>" id="brsprech-tabs">
    <button type="button" role="tab" id="tab-sprechstunden" aria-selected="true" aria-controls="panel-sprechstunden"><?php p($l->t('Sprechstunden')); ?></button>
    <button type="button" role="tab" id="tab-faelle" aria-selected="false" aria-controls="panel-faelle" tabindex="-1"><?php p($l->t('Einzelfälle')); ?></button>
  </div>
  <section id="panel-sprechstunden" role="tabpanel" aria-labelledby="tab-sprechstunden">
    <h2 class="hidden-visually"><?php p($l->t('Sprechstunden')); ?></h2>
    <?php if ($sprechstunden === []): ?>
    <p id="brsprechstundenbuch-empty"><?php p($l->t('Noch keine Sprechstunde erfasst.')); ?></p>
    <?php endif; ?>
    <?php foreach ($sprechstunden as $sprechstunde): ?>
    <section class="brsprech-sp" aria-labelledby="brsprech-sp-<?php p((int)$sprechstunde['id']); ?>">
      <h3 id="brsprech-sp-<?php p((int)$sprechstunde['id']); ?>"><?php p($l->t('Sprechstunde vom {datum}', ['datum' => $l->l('date', (new DateTimeImmutable((string)$sprechstunde['sprechstunde_date']))->getTimestamp())])); ?></h3>
      <?php if ($sprechstunde['eintraege'] === []): ?>
      <p><?php p($l->t('Noch keine Einträge in dieser Sprechstunde.')); ?></p>
      <?php else: ?>
      <div class="table-scroll"><table><thead><tr><th><?php p($l->t('Bereich')); ?></th><th><?php p($l->t('Absender/Beteiligte')); ?></th><th><?php p($l->t('Kurzinhalt')); ?></th><th><?php p($l->t('Aktion/Ablage')); ?></th><th><?php p($l->t('Digital/Analog')); ?></th><th><?php p($l->t('Wichtig')); ?></th><th><span class="hidden-visually"><?php p($l->t('Zum Einzelfall')); ?></span></th></tr></thead><tbody>
        <?php foreach ($sprechstunde['eintraege'] as $eintrag): ?>
        <tr><td><?php p($l->t($alleBereichLabels[$eintrag['bereich']] ?? (string)$eintrag['bereich'])); ?></td><td><?php p((string)$eintrag['absender']); ?></td><td><?php p((string)$eintrag['kurzinhalt']); ?></td><td><?php p((string)$eintrag['aktion']); ?></td><td><?php p($l->t($eintrag['digital'] ? 'digital' : 'analog')); ?></td><td><?php p($l->t($eintrag['wichtig'] ? 'Ja' : 'Nein')); ?></td><td><button type="button" class="brsprech-zum-fall" data-sp-id="<?php p((int)$sprechstunde['id']); ?>" data-entry-id="<?php p((int)$eintrag['id']); ?>"><?php p($l->t('Zum Einzelfall')); ?></button></td></tr>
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
      <?php if (($sprechstunde['member_uid'] ?? null) === ($current_uid ?? null)): ?>
      <button type="button" class="brsprech-loeschen" data-sp-id="<?php p((int)$sprechstunde['id']); ?>"><?php p($l->t('Sprechstunde löschen')); ?></button>
      <?php endif; ?>
    </section>
    <?php endforeach; ?>
    <form id="brsprechstundenbuch-create">
      <h3><?php p($l->t('+ Sprechstunde anlegen')); ?></h3>
      <label for="brsprechstundenbuch-date"><?php p($l->t('Datum der Sprechstunde')); ?></label>
      <input type="date" id="brsprechstundenbuch-date" name="date" required>
      <button type="submit"><?php p($l->t('Anlegen')); ?></button>
    </form>
  </section>
  <section id="panel-faelle" role="tabpanel" aria-labelledby="tab-faelle" hidden>
    <h2 class="hidden-visually"><?php p($l->t('Einzelfälle')); ?></h2>
    <?php if ($faelle === []): ?>
    <p><?php p($l->t('Noch kein Einzelfall angelegt.')); ?></p>
    <?php else: ?>
    <div class="table-scroll"><table id="brsprech-faelle-table"><thead><tr><th><?php p($l->t('Datum')); ?></th><th><?php p($l->t('Thema / Fragestellung')); ?></th><th><?php p($l->t('Name')); ?></th><th><?php p($l->t('Status')); ?></th></tr></thead><tbody>
      <?php foreach ($faelle as $fall): ?>
      <tr><td><?php p((string)($fall['sprechstunde_date'] ?? '')); ?></td><td><?php p((string)$fall['thema']); ?></td><td><?php p((string)$fall['kontakt_name']); ?></td><td><label class="hidden-visually" for="brsprech-status-<?php p((int)$fall['id']); ?>"><?php p($l->t('Status')); ?></label><select id="brsprech-status-<?php p((int)$fall['id']); ?>" class="brsprech-fall-status" data-fall-id="<?php p((int)$fall['id']); ?>">
        <?php foreach ($statusWerte as $s): ?><option value="<?php p($s); ?>"<?php if ($fall['status'] === $s) echo ' selected'; ?>><?php p($l->t($s)); ?></option><?php endforeach; ?>
      </select></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
    <form id="brsprech-fall-create">
      <h3><?php p($l->t('+ Einzelfall anlegen')); ?></h3>
      <label><?php p($l->t('Sprechstunde')); ?><select name="sprechstunden_id" id="brsprech-fall-sp" required>
        <?php foreach ($sprechstunden as $sprechstunde): ?><option value="<?php p((int)$sprechstunde['id']); ?>"><?php p($l->t('Sprechstunde vom {datum}', ['datum' => $l->l('date', (new DateTimeImmutable((string)$sprechstunde['sprechstunde_date']))->getTimestamp())])); ?></option><?php endforeach; ?>
      </select></label>
      <label><?php p($l->t('Verknüpfter Eintrag')); ?><select name="eintrag_id" id="brsprech-fall-eintrag"><option value=""><?php p($l->t('Kein Eintrag')); ?></option></select></label>
      <label><?php p($l->t('Notiz (Kontakt, annehmende Person)')); ?><textarea name="notiz" rows="2" maxlength="4000"></textarea></label>
      <label><?php p($l->t('Name')); ?><input type="text" name="kontakt_name" maxlength="255"></label>
      <label><?php p($l->t('Tel.')); ?><input type="text" name="kontakt_tel" maxlength="64"></label>
      <label><?php p($l->t('E-Mail')); ?><input type="email" name="kontakt_email" maxlength="255"></label>
      <label><?php p($l->t('Betriebszugehörigkeit')); ?><input type="text" name="betriebszugehoerigkeit" maxlength="64"></label>
      <label><?php p($l->t('Einsätze (aktuell)')); ?><input type="text" name="einsaetze" maxlength="255"></label>
      <label><?php p($l->t('Büro')); ?><input type="text" name="buero" maxlength="64"></label>
      <label><?php p($l->t('Einsatzbegleitung')); ?><input type="text" name="einsatzbegleitung" maxlength="255"></label>
      <label><?php p($l->t('Thema / Fragestellung')); ?><input type="text" name="thema" maxlength="500"></label>
      <label><?php p($l->t('Information')); ?><textarea name="information" rows="2" maxlength="4000"></textarea></label>
      <label><?php p($l->t('Bisherige Maßnahmen')); ?><textarea name="bisherige_massnahmen" rows="2" maxlength="4000"></textarea></label>
      <label><?php p($l->t('Bookmarks')); ?><textarea name="bookmarks" rows="1" maxlength="2000"></textarea></label>
      <label><?php p($l->t('Maßnahmen')); ?><textarea name="massnahmen" rows="2" maxlength="4000"></textarea></label>
      <label><?php p($l->t('Weiterleiten an')); ?><input type="text" name="weiterleiten_an" maxlength="255"></label>
      <label><?php p($l->t('Übergeben an')); ?><input type="text" name="uebergeben_an" maxlength="255"></label>
      <button type="submit"><?php p($l->t('Fall speichern')); ?></button>
    </form>
  </section>
  <?php else: ?>
  <section aria-labelledby="brsprechstundenbuch-denied-title">
    <h2 id="brsprechstundenbuch-denied-title"><?php p($l->t('Kein Zugriff')); ?></h2>
    <p><?php p($l->t('Die Sprechstunden-Funktion steht nur BR-Mitgliedern zur Verfügung.')); ?></p>
  </section>
  <?php endif; ?>
</main>
