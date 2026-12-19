  <section id="panel-faelle" role="tabpanel" aria-labelledby="tab-faelle" hidden>
    <h2 class="hidden-visually"><?php p($l->t('Einzelfälle')); ?></h2>
    <p class="brsprech-toolbar"><button type="button" class="primary" id="brsprech-fall-neu">+ <?php p($l->t('Einzelfall anlegen')); ?></button></p>
    <?php if ($faelle === []): ?>
    <p><?php p($l->t('Noch kein Einzelfall angelegt.')); ?></p>
    <?php else: ?>
    <div class="table-scroll flz-table-wrap"><table id="brsprech-faelle-table" class="flz-table"><thead><tr><th><?php p($l->t('Datum')); ?></th><th><?php p($l->t('Thema / Fragestellung')); ?></th><th><?php p($l->t('Name')); ?></th><th><?php p($l->t('Status')); ?></th></tr></thead><tbody>
      <?php foreach ($faelle as $fall): ?>
      <tr><td class="brsprech-fall-datum" data-label="<?php p($l->t('Datum')); ?>"><?php p((string)($fall['sprechstunde_date'] ?? '')); ?></td><td data-label="<?php p($l->t('Thema / Fragestellung')); ?>"><?php p((string)$fall['thema']); ?></td><td data-label="<?php p($l->t('Name')); ?>"><?php p((string)$fall['kontakt_name']); ?></td><td data-label="<?php p($l->t('Status')); ?>"><label class="hidden-visually" for="brsprech-status-<?php p((int)$fall['id']); ?>"><?php p($l->t('Status')); ?></label><select id="brsprech-status-<?php p((int)$fall['id']); ?>" class="brsprech-fall-status" data-fall-id="<?php p((int)$fall['id']); ?>">
        <?php foreach ($statusWerte as $s): ?><option value="<?php p($s); ?>"<?php if ($fall['status'] === $s) echo ' selected'; ?>><?php p($l->t($s)); ?></option><?php endforeach; ?>
      </select></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>
