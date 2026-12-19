<?php

declare(strict_types=1);

// Gruppenzuweisungen in Adminbereichen müssen Comboboxen (Gruppensuche) sein, nie Freitext.
$root = dirname(__DIR__, 2);
$template = (string)file_get_contents($root . '/templates/partials/frontend/settings-membership.php');

if (preg_match('/<input[^>]*name="member_group_id"[^>]*type="text"/', $template) === 1
    || preg_match('/<input[^>]*type="text"[^>]*name="member_group_id"/', $template) === 1) {
    throw new RuntimeException('Gremiendaten-Gruppe (member_group_id) muss als Combobox (select) gestaltet sein, nicht als Freitext.');
}
if (preg_match('/<select[^>]*name="member_group_id"/', $template) !== 1) {
    throw new RuntimeException('Gremiendaten-Gruppe fehlt als select-Combobox: member_group_id.');
}
if (!str_contains($template, '$groupOptions')) {
    throw new RuntimeException('Die Combobox-Optionen müssen serverseitig aus den Nextcloud-Gruppen befüllt werden (groupOptions).');
}

$settings = (string)file_get_contents($root . '/lib/Settings/MembershipAdmin.php');
if (!str_contains($settings, 'IGroupManager') || !str_contains($settings, 'groupOptions')) {
    throw new RuntimeException('MembershipAdmin muss die Gruppenliste serverseitig über IGroupManager befüllen.');
}

echo "AdminGroupComboboxContractTest: OK\n";
