<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Achte Migration (06.12.2026): Betreff (Titel) eines Termins am Eintrag
 * (termin_titel), damit die Lese-Ansicht Termine als "dd.mm.YY HH:ii <Titel>"
 * darstellen kann, ohne den Kalender abzufragen. Additiv und idempotent.
 */
final class Version000008Date202612060008 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->getTable('brsprech_eintraege');
            if (!$table->hasColumn('termin_titel'))
            {
                $table->addColumn('termin_titel', Types::STRING, [
                    'length' => 255,
                    'notnull' => false,
                ]);
            }
        }
        return $schema;
    }
}
