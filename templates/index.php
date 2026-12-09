<?php
script('brsprechstundenbuch','shared/l10n');
script('brsprechstundenbuch','app');
style('brsprechstundenbuch','app');
$bereichLabels = $_['bereich_labels'] ?? ['post' => 'Post', 'tel' => 'Telefon', 'email' => 'E-Mail', 'fax' => 'Fax', 'kopano' => 'Kopano', 'besuch' => 'Besuch', 'todo' => 'TODOs'];
$statusWerte = ['offen', 'in_bearbeitung', 'erledigt'];
$anlassLabels = $_['anlass_labels'] ?? ['regel' => 'Reguläre Sprechstunde', 'br_sitzung' => 'Nachbereitung der BR-Sitzung', 'sonstiges' => 'Sonstiger Anlass'];
$isAdmin = (bool)($_['is_admin'] ?? false);
$vorschlaege = $_['vorschlaege'] ?? ['beteiligte' => [], 'tags' => [], 'aktionen' => []];
$oeffnenId = $_['oeffnen_id'] ?? null;
$aktiveBereiche = array_values(array_filter($_['aktive_bereiche'] ?? array_keys($bereichLabels), 'is_string'));
$spDatum = static fn(string $date): string => (new DateTimeImmutable($date))->format('d.m.Y');
?>
<main id="brsprechstundenbuch-app" aria-labelledby="brsprechstundenbuch-title" data-current-uid="<?php p((string)($_['current_uid'] ?? '')); ?>" data-aktive-bereiche="<?php p((string)json_encode($aktiveBereiche, JSON_UNESCAPED_UNICODE)); ?>" data-bereich-labels="<?php p((string)json_encode($bereichLabels, JSON_UNESCAPED_UNICODE)); ?>" data-vorschlaege="<?php p((string)json_encode($vorschlaege, JSON_UNESCAPED_UNICODE)); ?>" data-alle-tags="<?php p((string)json_encode(($_['alle_tags'] ?? []), JSON_UNESCAPED_UNICODE)); ?>"<?php if ($oeffnenId !== null): ?> data-oeffnen-id="<?php p((string)$oeffnenId); ?>"<?php endif; ?>>
  <div class="orgsuite-host" data-orgsuite data-suite="br" data-current-app="brsprechstundenbuch"></div>
  <h1 id="brsprechstundenbuch-title" class="hidden-visually"><?php p($l->t('BR-Sprechstundenbuch')); ?></h1>
  <?php if ($zugriff): ?>
  <div id="brsprech-menueleiste">
    <div role="tablist" aria-label="<?php p($l->t('BR-Sprechstundenbuch')); ?>" id="brsprech-tabs">
      <button type="button" role="tab" id="tab-sprechstunden" aria-selected="true" aria-controls="panel-sprechstunden"><?php p($l->t('Sprechstunden')); ?></button>
      <button type="button" role="tab" id="tab-faelle" aria-selected="false" aria-controls="panel-faelle" tabindex="-1"><?php p($l->t('Einzelfälle')); ?></button>
      <?php if ($isAdmin): ?>
      <button type="button" role="tab" id="tab-einstellungen" aria-selected="false" aria-controls="panel-einstellungen" tabindex="-1"><?php p($l->t('Einstellungen')); ?></button>
      <?php endif; ?>
    </div>
    <button type="button" id="brsprech-zurueck-leiste" class="brsprech-zurueck" hidden>&larr; <?php p($l->t('Zurück zur Übersicht')); ?></button>
    <p id="brsprechstundenbuch-status" role="status"></p>
  </div>
  <section id="panel-sprechstunden" role="tabpanel" aria-labelledby="tab-sprechstunden">
    <h2 class="hidden-visually"><?php p($l->t('Sprechstunden')); ?></h2>
    <div id="brsprech-uebersicht">
      <p class="brsprech-toolbar">
        <button type="button" id="brsprechstundenbuch-jetzt" class="primary">+ <?php p($l->t('Ich habe jetzt Sprechstunde')); ?></button>
      </p>
      <div class="brsprech-suche-wrap">
        <label for="brsprech-suche"><?php p($l->t('Alle Sprechstunden durchsuchen')); ?></label>
        <input type="search" id="brsprech-suche" autocomplete="off" placeholder="<?php p($l->t('Wann war das nochmal mit …')); ?>">
        <div id="brsprech-suche-ergebnisse" class="brsprech-suche-ergebnisse" hidden></div>
      </div>
      <?php if ($sprechstunden === []): ?>
      <p id="brsprechstundenbuch-empty"><?php p($l->t('Noch keine Sprechstunde erfasst.')); ?></p>
      <?php else: ?>
      <div class="table-scroll"><table id="brsprech-sp-table"><thead><tr><th><?php p($l->t('Datum')); ?></th><th><?php p($l->t('Uhrzeit')); ?></th><th><?php p($l->t('Anlass')); ?></th><th><?php p($l->t('BR-Mitglied')); ?></th><th><?php p($l->t('Bearbeiter')); ?></th><th><?php p($l->t('Einträge')); ?></th><th><span class="hidden-visually"><?php p($l->t('Details')); ?></span></th></tr></thead><tbody>
        <?php foreach ($sprechstunden as $sprechstunde): ?>
        <tr><td class="brsprech-sp-datum" data-label="<?php p($l->t('Datum')); ?>"><?php p($spDatum((string)$sprechstunde['sprechstunde_date'])); ?></td><td data-label="<?php p($l->t('Uhrzeit')); ?>"><?php
          $zeit = trim((string)($sprechstunde['start_time'] ?? '') . '–' . (string)($sprechstunde['end_time'] ?? ''), '–');
          if ($zeit !== '') { p($zeit); }
          if (!empty($sprechstunde['vorbereitung'])) { echo ' +'; p($l->t('Vorbereitung')); }
          if (!empty($sprechstunde['nachbereitung'])) { echo ' +'; p($l->t('Nachbereitung')); }
        ?></td><td data-label="<?php p($l->t('Anlass')); ?>"><?php p($l->t($anlassLabels[$sprechstunde['anlass'] ?? 'sonstiges'] ?? 'Sonstiger Anlass')); ?></td><td data-label="<?php p($l->t('BR-Mitglied')); ?>"><?php p((string)$sprechstunde['member_uid']); ?></td><td data-label="<?php p($l->t('Bearbeiter')); ?>"><?php p($sprechstunde['bearbeiter'] === [] ? '—' : implode(', ', $sprechstunde['bearbeiter'])); ?></td><td data-label="<?php p($l->t('Einträge')); ?>"><?php p((string)count($sprechstunde['eintraege'])); ?></td><td class="brsprech-aktion"><button type="button" class="button brsprech-sp-oeffnen" data-sp-id="<?php p((int)$sprechstunde['id']); ?>"><?php p($l->t('Öffnen')); ?></button></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
      <?php endif; ?>
    </div>
    <div id="brsprech-detail-host" hidden></div>
  </section>
  <section id="panel-faelle" role="tabpanel" aria-labelledby="tab-faelle" hidden>
    <h2 class="hidden-visually"><?php p($l->t('Einzelfälle')); ?></h2>
    <p class="brsprech-toolbar"><button type="button" class="primary" id="brsprech-fall-neu">+ <?php p($l->t('Einzelfall anlegen')); ?></button></p>
    <?php if ($faelle === []): ?>
    <p><?php p($l->t('Noch kein Einzelfall angelegt.')); ?></p>
    <?php else: ?>
    <div class="table-scroll"><table id="brsprech-faelle-table"><thead><tr><th><?php p($l->t('Datum')); ?></th><th><?php p($l->t('Thema / Fragestellung')); ?></th><th><?php p($l->t('Name')); ?></th><th><?php p($l->t('Status')); ?></th></tr></thead><tbody>
      <?php foreach ($faelle as $fall): ?>
      <tr><td class="brsprech-fall-datum" data-label="<?php p($l->t('Datum')); ?>"><?php p((string)($fall['sprechstunde_date'] ?? '')); ?></td><td data-label="<?php p($l->t('Thema / Fragestellung')); ?>"><?php p((string)$fall['thema']); ?></td><td data-label="<?php p($l->t('Name')); ?>"><?php p((string)$fall['kontakt_name']); ?></td><td data-label="<?php p($l->t('Status')); ?>"><label class="hidden-visually" for="brsprech-status-<?php p((int)$fall['id']); ?>"><?php p($l->t('Status')); ?></label><select id="brsprech-status-<?php p((int)$fall['id']); ?>" class="brsprech-fall-status" data-fall-id="<?php p((int)$fall['id']); ?>">
        <?php foreach ($statusWerte as $s): ?><option value="<?php p($s); ?>"<?php if ($fall['status'] === $s) echo ' selected'; ?>><?php p($l->t($s)); ?></option><?php endforeach; ?>
      </select></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>
  <?php if ($isAdmin): ?>
  <section id="panel-einstellungen" role="tabpanel" aria-labelledby="tab-einstellungen" hidden>
    <h2 class="hidden-visually"><?php p($l->t('Einstellungen')); ?></h2>
    <div id="brsprech-bereiche-bereich">
      <h3><?php p($l->t('Bereiche konfigurieren')); ?></h3>
      <p><?php p($l->t('Bereiche für neue Einträge. Beim Löschen eines Bereichs mit bestehenden Einträgen wird nach dem Verfahren für die Alteinträge gefragt.')); ?></p>
      <div class="table-scroll"><table id="brsprech-bereiche-tabelle">
        <thead><tr><th><?php p($l->t('Bereich')); ?></th><th><?php p($l->t('Einträge')); ?></th><th><span class="hidden-visually"><?php p($l->t('Aktionen')); ?></span></th></tr></thead>
        <tbody>
        <?php foreach (($_['bereichs_liste'] ?? []) as $b): ?>
        <tr data-key="<?php p((string)$b['key']); ?>" data-anzahl="<?php p((string)$b['anzahl_eintraege']); ?>">
          <td class="brsprech-bereich-zelle"><span class="brsprech-bereich-label"><?php p((string)$b['label']); ?></span> <span class="brsprech-bereich-key">(<?php p((string)$b['key']); ?>)</span></td>
          <td class="brsprech-bereich-anzahl" data-label="<?php p($l->t('Einträge')); ?>"><?php p((string)$b['anzahl_eintraege']); ?></td>
          <td class="brsprech-bereich-aktionen" data-label="<?php p($l->t('Aktionen')); ?>">
            <button type="button" class="brsprech-bereich-rename icon-rename" data-key="<?php p((string)$b['key']); ?>" title="<?php p($l->t('Bereich umbenennen')); ?>" aria-label="<?php p($l->t('Bereich umbenennen')); ?>"><span class="hidden-visually"><?php p($l->t('Bereich umbenennen')); ?></span></button>
            <button type="button" class="brsprech-bereich-loeschen icon-delete" data-key="<?php p((string)$b['key']); ?>" title="<?php p($l->t('Bereich löschen')); ?>" aria-label="<?php p($l->t('Bereich löschen')); ?>"><span class="hidden-visually"><?php p($l->t('Bereich löschen')); ?></span></button>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <form id="brsprech-bereich-anlegen-form">
        <label for="brsprech-bereich-neu"><?php p($l->t('Neuer Bereich')); ?></label>
        <input type="text" id="brsprech-bereich-neu" name="label" maxlength="64" required>
        <button type="submit" class="primary icon-add" title="<?php p($l->t('Bereich anlegen')); ?>" aria-label="<?php p($l->t('Bereich anlegen')); ?>"><span class="hidden-visually"><?php p($l->t('Bereich anlegen')); ?></span></button>
      </form>
      <p id="brsprech-bereiche-status" role="status"></p>
    </div>
    <div id="brsprech-tags-bereich">
      <h3><?php p($l->t('Tag-Pool konfigurieren')); ?></h3>
      <p><?php p($l->t('Gemeinsamer Tag-Pool für Einträge und Einzelfälle — als Badge-Vorschläge beim Klick ins Tagfeld. Freitext-Tags sind weiterhin möglich und sammeln sich als Badge im Feld. Der Pool wird über die Capability auch anderen Apps (z. B. künftigen Protokollen) bereitgestellt.')); ?></p>
      <p><?php p($l->t('Alle Tags aus allen Sprechstunden und Einzelfällen erscheinen hier. Entfernst du einen Tag und speicherst, wird er zentral aus allen Einträgen und Fällen gelöscht.')); ?></p>
      <div id="brsprech-tags-pool"></div>
      <p><button type="button" id="brsprech-tags-speichern" class="primary"><?php p($l->t('Tag-Pool speichern')); ?></button></p>
      <p id="brsprech-tags-status" role="status"></p>
    </div>
  </section>
  <?php endif; ?>
  <div id="brsprech-dialogs"></div>
  <?php else: ?>
  <section aria-labelledby="brsprechstundenbuch-denied-title">
    <h2 id="brsprechstundenbuch-denied-title"><?php p($l->t('Kein Zugriff')); ?></h2>
    <p><?php p($l->t('Die Sprechstunden-Funktion steht nur BR-Mitgliedern zur Verfügung.')); ?></p>
  </section>
  <?php endif; ?>
</main>
