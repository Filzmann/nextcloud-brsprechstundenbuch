  <div id="brsprech-menueleiste">
    <div role="tablist" class="flz-tabs" aria-label="<?php p($l->t('BR-Sprechstundenbuch')); ?>" id="brsprech-tabs">
      <button type="button" role="tab" id="tab-sprechstunden" aria-selected="true" aria-controls="panel-sprechstunden"><?php p($l->t('Sprechstunden')); ?></button>
      <button type="button" role="tab" id="tab-faelle" aria-selected="false" aria-controls="panel-faelle" tabindex="-1"><?php p($l->t('Einzelfälle')); ?></button>
      <button type="button" role="tab" id="tab-mog" aria-selected="false" aria-controls="panel-mog" tabindex="-1"><?php p($l->t('Monatsgespräch')); ?></button>
      <?php if ($isAdmin): ?>
      <button type="button" role="tab" id="tab-einstellungen" aria-selected="false" aria-controls="panel-einstellungen" tabindex="-1"><?php p($l->t('Einstellungen')); ?></button>
      <?php endif; ?>
    </div>
    <button type="button" id="brsprech-zurueck-leiste" class="brsprech-zurueck" hidden>&larr; <?php p($l->t('Zurück zur Übersicht')); ?></button>
    <p id="brsprechstundenbuch-status" role="status"></p>
  </div>
