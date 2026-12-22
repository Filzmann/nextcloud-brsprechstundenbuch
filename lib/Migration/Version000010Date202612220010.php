<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Zehnte Migration (22.12.2026): MoG-Markierung (Monatsgespräch) für
 * Sprechstundeneinträge und Einzelfälle. Additiv und idempotent; bestehende
 * Zeilen erhalten den Default false.
 */
final class Version000010Date202612220010 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        foreach (['brsprech_eintraege', 'brsprech_faelle'] as $tableName)
        {
            if ($schema->hasTable($tableName))
            {
                $table = $schema->getTable($tableName);
                if (!$table->hasColumn('mog'))
                {
                    $table->addColumn('mog', Types::BOOLEAN, [
                        'notnull' => true,
                        'default' => false,
                    ]);
                }
            }
        }
        return $schema;
    }
}
