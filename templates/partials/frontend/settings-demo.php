<?php
/** Demo-Content (DC-01): Sektion der Admin-Oberfläche mit Statusanzeige und Install-/Cleanup-Aktionen. */
$demoActive = (bool)($_['demoActive'] ?? false);
?>
<section class="section" aria-labelledby="brsprech-demo-title">
    <h2 id="brsprech-demo-title"><?php p($l->t('Demo-Inhalt')); ?></h2>
    <p><?php p($l->t('Das Demo-Pack legt zwei synthetische Sprechstunden mit Einträgen und einem Einzelfall für das Demokonto flz-demo-sprechstunde-br in der Demo-Gruppe flz-demo-sprechstunde an. Es wird ausschließlich nach ausdrücklicher Bestätigung installiert.')); ?></p>
    <p><?php p($l->t('Fremde Konten und schreibgeschützte Gruppen werden vor der ersten Änderung abgewiesen.')); ?></p>
    <p id="brsprech-demo-status" role="status" aria-live="polite"><?php p($demoActive ? $l->t('Demo-Pack ist aktiv.') : $l->t('Demo-Pack ist nicht aktiv.')); ?></p>
    <p id="brsprech-demo-notice" role="status" aria-live="polite" hidden></p>
    <label for="brsprech-demo-confirm"><input id="brsprech-demo-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Installation synthetischer Demodaten.')); ?></label>
    <button id="brsprech-demo-install" type="button" class="primary" disabled><?php p($l->t('Demo-Pack installieren')); ?></button>
    <br>
    <label for="brsprech-demo-cleanup-confirm"><input id="brsprech-demo-cleanup-confirm" type="checkbox"> <?php p($l->t('Ich bestätige die Entfernung der synthetischen Demodaten.')); ?></label>
    <button id="brsprech-demo-cleanup" type="button" disabled><?php p($l->t('Demo-Pack entfernen')); ?></button>
</section>
