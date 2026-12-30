<?php

declare(strict_types=1);

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Repository\DbSprechstundenStore;

    // Zeitzone/Sommerzeit: In der DB liegen naive UTC-Walltimes (Y-m-d H:i:s). Beim Lesen müssen
    // sie als UTC interpretiert und als UTC-ISO (mit Z) ausgegeben werden — sonst verschiebt sich
    // die Terminzeit beim Speichern/Anzeigen um den UTC-Offset (Sommerzeit +2h, Winter +1h).
    $cases = [
        // naive DB-Strings -> UTC-ISO
        ['2026-07-15 13:00:00', '2026-07-15T13:00:00+00:00'],
        ['2026-01-15 13:00:00', '2026-01-15T13:00:00+00:00'],
        ['2026-07-15T13:00:00', '2026-07-15T13:00:00+00:00'],
        // bereits timezone-behaftet -> gleiche Instant in UTC
        ['2026-07-15T13:00:00.000Z', '2026-07-15T13:00:00+00:00'],
        ['2026-07-15T15:00:00+02:00', '2026-07-15T13:00:00+00:00'],
        ['2026-01-15T14:00:00+01:00', '2026-01-15T13:00:00+00:00'],
        // leer -> null
        [null, null],
        ['', null],
    ];
    foreach ($cases as [$in, $expected]) {
        $got = DbSprechstundenStore::storedDateTimeToUtcIso($in);
        if ($got !== $expected) {
            throw new RuntimeException('storedDateTimeToUtcIso(' . var_export($in, true) . ') = ' . var_export($got, true) . ', erwartet ' . var_export($expected, true));
        }
    }
    echo "DbSprechstundenStoreDateTimeTest: OK\n";
}
