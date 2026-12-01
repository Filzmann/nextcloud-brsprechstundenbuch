<?php
$membership = $_['membership'];
?>
<section class="section" aria-labelledby="brsprech-membership-title">
    <h2 id="brsprech-membership-title"><?php p($l->t('Gremiengruppe')); ?></h2>
    <p><?php p($l->t('Eine vorhandene Nextcloud-Gruppe bestimmt den fachlichen Zugriff. Die Berechtigungsmatrix ist optional. Technische Administration allein gewährt keinen Zugriff auf die Sprechstunden.')); ?></p>
    <?php if ($membership['active_group_id'] === null): ?>
    <p role="status"><?php p($l->t('Noch keine Gremiengruppe konfiguriert. Bis zur Auswahl einer vorhandenen Gruppe bleiben Zugriff und automatische Aufbewahrung gesperrt.')); ?></p>
    <?php endif; ?>
    <?php if ($membership['retention_paused'] && $membership['group_id'] !== ''): ?>
    <p role="status"><strong><?php p($l->t('Aufbewahrung angehalten')); ?></strong> <?php p($l->t('Automatische Aufbewahrung ist bis zur geprüften Synchronisierung mit Gruppenänderungen ausgesetzt. Amtszeitmarker und Fachdaten bleiben unverändert. Ein geprüftes Wiederaufnahmeverfahren steht noch aus.')); ?></p>
    <?php endif; ?>
    <?php if ($_['membership_status'] === 'saved'): ?>
    <p role="status"><?php p($l->t('Gremiengruppe gespeichert.')); ?></p>
    <?php elseif ($_['membership_status'] === 'invalid'): ?>
    <p role="alert"><?php p($l->t('Bitte eine vorhandene Nextcloud-Gruppe auswählen.')); ?></p>
    <?php endif; ?>
    <?php $retentionStatus = $_['retention_status'] ?? ''; ?>
    <?php if ($retentionStatus === 'resumed'): ?>
    <p role="status"><?php p($l->t('Aufbewahrung wieder aufgenommen. Die automatische Löschung läuft wieder nach der fachlich entschiedenen Frist.')); ?></p>
    <?php elseif ($retentionStatus === 'invalid'): ?>
    <p role="alert"><?php p($l->t('Wiederaufnahme abgelehnt: Es ist keine vorhandene Gremiengruppe konfiguriert.')); ?></p>
    <?php elseif ($retentionStatus === 'forbidden'): ?>
    <p role="alert"><?php p($l->t('Nur Nextcloud-Admins dürfen die Aufbewahrung wieder aufnehmen.')); ?></p>
    <?php elseif ($retentionStatus === 'unauthorized'): ?>
    <p role="alert"><?php p($l->t('Nicht angemeldet.')); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php p($_['save_url']); ?>">
        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
        <label for="brsprech-member-group"><?php p($l->t('Kennung der Nextcloud-Gruppe')); ?></label>
        <input id="brsprech-member-group" name="member_group_id" type="text" maxlength="255" required value="<?php p($membership['group_id']); ?>" aria-describedby="brsprech-membership-help">
        <p id="brsprech-membership-help"><?php p($l->t('Die Gruppe wird in der Nextcloud-Benutzerverwaltung gepflegt. Ein Wechsel hält die automatische Aufbewahrung dauerhaft an; erneutes Speichern hebt diese Pause nicht auf.')); ?></p>
        <button type="submit" class="primary"><?php p($l->t('Gremiengruppe speichern')); ?></button>
    </form>
    <?php if ($membership['retention_paused'] && $membership['group_id'] !== ''): ?>
    <form method="post" action="<?php p($_['resume_url']); ?>">
        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
        <p><?php p($l->t('Die automatische Aufbewahrung ist angehalten. Die Wiederaufnahme ist eine explizite Admin-Aktion und wird protokolliert.')); ?></p>
        <button type="submit"><?php p($l->t('Aufbewahrung wieder aufnehmen')); ?></button>
    </form>
    <?php endif; ?>
</section>
