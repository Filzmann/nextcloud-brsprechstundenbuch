  <section id="panel-einstellungen" role="tabpanel" aria-labelledby="tab-einstellungen" hidden>
    <h2 class="hidden-visually"><?php p($l->t('Einstellungen')); ?></h2>
    <div id="brsprech-bereiche-bereich">
      <h3><?php p($l->t('Bereiche konfigurieren')); ?></h3>
      <p><?php p($l->t('Bereiche für neue Einträge. Beim Löschen eines Bereichs mit bestehenden Einträgen wird nach dem Verfahren für die Alteinträge gefragt.')); ?></p>
      <div class="table-scroll flz-table-wrap"><table id="brsprech-bereiche-tabelle" class="flz-table">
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
