<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$template = (string)file_get_contents($root . '/templates/index.php');
$messages = [
    'BR-Sprechstundenbuch',
    'Sprechstundenbuch wird geladen …',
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

echo "TemplateLocalizationContractTest: OK\n";
