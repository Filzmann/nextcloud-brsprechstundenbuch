<?php
/** @var OCP\IL10N $l */
/** @var array $_ */
$alleBereiche = $_['alle_bereiche'];
$aktiveBereiche = $_['aktive_bereiche'];
$bereichLabels = ['post' => 'Post', 'tel' => 'Telefon', 'email' => 'E-Mail', 'fax' => 'Fax', 'kopano' => 'Kopano', 'besuch' => 'Besuch', 'todo' => 'TODOs'];
?>
<section id="brsprechstundenbuch-admin" class="section" aria-labelledby="brsprechstundenbuch-admin-heading">
    <h2 id="brsprechstundenbuch-admin-heading"><?php p($l->t('BR-Sprechstundenbuch')); ?></h2>
    <p><?php p($l->t('Aktive Bereiche der Sprechstunde. Deaktivierte Bereiche können nicht neu erfasst werden; bereits erfasste Einträge bleiben sichtbar.')); ?></p>
    <form id="brsprechstundenbuch-admin-bereiche">
        <fieldset>
            <legend class="hidden-visually"><?php p($l->t('Aktive Bereiche')); ?></legend>
            <?php foreach ($alleBereiche as $bereich): ?>
            <label><input type="checkbox" name="bereiche[]" value="<?php p($bereich); ?>"<?php if (in_array($bereich, $aktiveBereiche, true)) echo ' checked'; ?>> <?php p($l->t($bereichLabels[$bereich] ?? $bereich)); ?></label>
            <?php endforeach; ?>
        </fieldset>
        <button type="submit" id="brsprechstundenbuch-admin-save"><?php p($l->t('Bereiche speichern')); ?></button>
        <span id="brsprechstundenbuch-admin-status" role="status"></span>
    </form>
</section>
