<?php
$membership = $_['membership'];
$groupOptions = $_['groupOptions'] ?? [];
script('brsprechstundenbuch', 'shared/l10n');
script('brsprechstundenbuch', 'admin-demo');
?>
<section class="section" aria-labelledby="brsprech-membership-title">
    <h2 id="brsprech-membership-title"><?php p($l->t('Gremiengruppe')); ?></h2>
    <p><?php p($l->t('Eine vorhandene Nextcloud-Gruppe bestimmt den fachlichen Zugriff. Die Berechtigungsmatrix ist optional. Technische Administration allein gewährt keinen Zugriff auf die Sprechstunden.')); ?></p>
    <?php if ($membership['active_group_id'] === null): ?>
    <p role="status"><?php p($l->t('Noch keine Gremiengruppe konfiguriert. Bis zur Auswahl einer vorhandenen Gruppe bleibt der Fachzugriff gesperrt.')); ?></p>
    <?php endif; ?>
    <?php if ($membership['retention_paused'] && $membership['group_id'] !== ''): ?>
    <p role="status"><strong><?php p($l->t('Gremiendaten erhalten')); ?></strong> <?php p($l->t('Gremiendaten bleiben beim Gremium. Ausscheiden oder Wiedereintritt eines Mitglieds lösen keine automatische Löschung aus.')); ?></p>
    <?php endif; ?>
    <?php if ($_['membership_status'] === 'saved'): ?>
    <p role="status"><?php p($l->t('Gremiengruppe gespeichert.')); ?></p>
    <?php elseif ($_['membership_status'] === 'invalid'): ?>
    <p role="alert"><?php p($l->t('Bitte eine vorhandene Nextcloud-Gruppe auswählen.')); ?></p>
    <?php endif; ?>
    <?php $retentionStatus = $_['retention_status'] ?? ''; ?>
    <?php if (in_array($retentionStatus, ['resumed', 'blocked'], true)): ?>
    <p role="alert"><?php p($l->t('Die frühere automatische Austrittslöschung ist aufgehoben und kann nicht wieder aufgenommen werden.')); ?></p>
    <?php elseif ($retentionStatus === 'forbidden'): ?>
    <p role="alert"><?php p($l->t('Nur Nextcloud-Admins dürfen die Aufbewahrung wieder aufnehmen.')); ?></p>
    <?php elseif ($retentionStatus === 'unauthorized'): ?>
    <p role="alert"><?php p($l->t('Nicht angemeldet.')); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php p($_['save_url']); ?>">
        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
        <label for="brsprech-member-group"><?php p($l->t('Nextcloud-Gruppe')); ?></label>
        <select id="brsprech-member-group" name="member_group_id" required aria-describedby="brsprech-membership-help">
            <option value=""><?php p($l->t('Bitte Gruppe wählen …')); ?></option>
            <?php foreach (($groupOptions ?? []) as $option): ?>
                <option value="<?php p(empty($option['exists']) ? 'new:' . (string)$option['groupId'] : (string)$option['groupId']); ?>"<?php if ((string)$membership['group_id'] === (string)$option['groupId']): ?> selected<?php endif; ?>><?php p((string)$option['label']); ?><?php if (empty($option['exists'])): ?> (<?php p($l->t('Gruppe fehlt in Nextcloud – wird beim Speichern neu angelegt')); ?>)<?php endif; ?></option>
            <?php endforeach; ?>
        </select>
        <p id="brsprech-membership-help"><?php p($l->t('Die Gruppe wird in der Nextcloud-Benutzerverwaltung gepflegt. Ein Wechsel ändert den fachlichen Zugriff; bestehende Gremiendaten bleiben erhalten.')); ?></p>
        <button type="submit" class="primary"><?php p($l->t('Gremiengruppe speichern')); ?></button>
    </form>
</section>
<section class="section" aria-labelledby="brsprech-retention-title">
    <h2 id="brsprech-retention-title"><?php p($l->t('Gremiendaten-Aufbewahrung')); ?></h2>
    <p><?php p($l->t('Gremiendaten bleiben beim Gremium. Standard ist eine Frist von einem Jahr ab Gremiumsende; nach Fristablauf werden persönliche Referenzen (Mitglieds-UIDs, Absender, Kontaktdaten) automatisch pseudonymisiert, sofern aktiviert. Fachliche Inhalte der Einträge und Fälle bleiben als Gremiumdatensatz erhalten.')); ?></p>
    <?php $retention = $_['retention']; ?>
    <?php $retentionConfigStatus = $_['retention_config_status'] ?? ''; ?>
    <?php if ($retentionConfigStatus === 'saved'): ?>
    <p role="status"><?php p($l->t('Aufbewahrungseinstellungen gespeichert.')); ?></p>
    <?php elseif ($retentionConfigStatus === 'invalid'): ?>
    <p role="alert"><?php p($l->t('Die Aufbewahrungseinstellungen sind ungültig. Bitte Modus und Datum prüfen.')); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php p($_['retention_save_url']); ?>">
        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
        <label for="brsprech-retention-mode"><?php p($l->t('Aufbewahrungsmodus')); ?></label>
        <select id="brsprech-retention-mode" name="retention_mode">
            <option value="frist"<?php $retention['mode'] === 'frist' ? print(' selected') : print(''); ?>><?php p($l->t('Frist ab Gremiumsende (Standard: ein Jahr)')); ?></option>
            <option value="unbegrenzt"<?php $retention['mode'] === 'unbegrenzt' ? print(' selected') : print(''); ?>><?php p($l->t('Unbegrenzte Speicherung')); ?></option>
        </select>
        <label for="brsprech-gremiumsende"><?php p($l->t('Gremiumsende (JJJJ-MM-TT)')); ?></label>
        <input id="brsprech-gremiumsende" name="gremiumsende" type="date" value="<?php p($retention['gremiumsende']); ?>" aria-describedby="brsprech-retention-help">
        <p id="brsprech-retention-help"><?php p($l->t('Ohne Gremiumsende im Modus „Frist“ wird nichts pseudonymisiert. Im Modus „Unbegrenzte Speicherung“ ist das Datum optional.')); ?></p>
        <label for="brsprech-pseudonymisieren">
            <input id="brsprech-pseudonymisieren" name="pseudonymisieren" type="checkbox" value="1"<?php $retention['pseudonymisieren'] ? print(' checked') : print(''); ?>>
            <?php p($l->t('Persönliche Referenzen nach Fristablauf automatisch pseudonymisieren')); ?>
        </label>
        <button type="submit" class="primary"><?php p($l->t('Aufbewahrungseinstellungen speichern')); ?></button>
    </form>
</section>
<?php require __DIR__ . '/settings-demo.php'; ?>
