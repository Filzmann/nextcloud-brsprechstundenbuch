<?php
script('brsprechstundenbuch','shared/l10n');
script('brsprechstundenbuch','shared/app-shell');
script('brsprechstundenbuch','shared/components');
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
<?php require __DIR__ . '/partials/frontend/header.php'; ?>
  <?php if ($zugriff): ?>
<?php require __DIR__ . '/partials/frontend/tabs.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-sprechstunden.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-faelle.php'; ?>
<?php require __DIR__ . '/partials/frontend/panel-mog.php'; ?>
  <?php if ($isAdmin): ?>
<?php require __DIR__ . '/partials/frontend/panel-einstellungen.php'; ?>
  <?php endif; ?>
  <div id="brsprech-dialogs"></div>
  <?php else: ?>
<?php require __DIR__ . '/partials/frontend/view-denied.php'; ?>
  <?php endif; ?>
</main>
