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
      <div class="table-scroll flz-table-wrap"><table id="brsprech-sp-table" class="flz-table"><thead><tr><th><?php p($l->t('Datum')); ?></th><th><?php p($l->t('Uhrzeit')); ?></th><th><?php p($l->t('Anlass')); ?></th><th><?php p($l->t('BR-Mitglied')); ?></th><th><?php p($l->t('Bearbeiter')); ?></th><th><?php p($l->t('Einträge')); ?></th><th><span class="hidden-visually"><?php p($l->t('Details')); ?></span></th></tr></thead><tbody>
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
