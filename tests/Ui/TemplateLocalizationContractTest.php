<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$template = brsprechstundenbuch_template_source($root);
$messages = [
    'BR-Sprechstundenbuch',
];
foreach ($messages as $message) {
    if (preg_match('/\$l->t\(\'' . preg_quote($message, '/') . '\'/', $template) !== 1) {
        throw new RuntimeException("templates/index.php lokalisiert den sichtbaren Quelltext nicht: {$message}");
    }
}
// Rohtext-Gate: sichtbare Texte stehen nur innerhalb von t()-Aufrufen, nicht als reines HTML
$stripped = (string)preg_replace('/<\?php.*?\?>/s', '', $template);
if (preg_match('/>[^<]*[ÄÖÜäöüß][^<]*</u', $stripped) === 1) {
    throw new RuntimeException('templates/index.php enthält sichtbaren Rohtext außerhalb von t().');
}
if (!str_contains($template, "script('brsprechstundenbuch','shared/l10n')") || strpos($template, "script('brsprechstundenbuch','shared/l10n')") > strpos($template, "script('brsprechstundenbuch','app')")) {
    throw new RuntimeException('js/shared/l10n.js muss vor js/app.js in templates/index.php geladen werden.');
}
if (!str_contains($template, "script('brsprechstundenbuch','shared/app-shell')") || strpos($template, "script('brsprechstundenbuch','shared/app-shell')") > strpos($template, "script('brsprechstundenbuch','app')")) {
    throw new RuntimeException('js/shared/app-shell.js muss vor js/app.js in templates/index.php geladen werden.');
}
if (!str_contains($template, 'class="flz-app-shell"')) {
    throw new RuntimeException('App-Root-Element traegt nicht die Klasse flz-app-shell.');
}
if (!str_contains($template, 'role="tablist" class="flz-tabs"')) {
    throw new RuntimeException('Tablist traegt nicht die Klasse flz-tabs.');
}

echo "TemplateLocalizationContractTest: OK\n";
