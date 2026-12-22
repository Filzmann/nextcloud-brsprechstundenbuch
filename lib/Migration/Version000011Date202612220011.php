<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Elfte Migration (22.12.2026): optionale Eintragsart „art" für
 * Sprechstundeneinträge (z. B. dpa_veraengerung). Additiv und idempotent;
 * bestehende Zeilen erhalten NULL (regulärer Eintrag).
 */
final class Version000011Date202612220011 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->getTable('brsprech_eintraege');
            if (!$table->hasColumn('art'))
            {
                $table->addColumn('art', Types::STRING, [
                    'notnull' => false,
                    'length' => 32,
                    'default' => null,
                ]);
            }
        }
        return $schema;
    }
}
