<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Fünfte Migration: Beteiligte und Tags eines Eintrags als JSON-Listen
 * (brsprech_eintraege.beteiligte / .tags), damit das Ereignis-Overlay
 * Badge-Felder mit bekannten Werten befüllen kann.
 */
final class Version000005Date202611280005 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->getTable('brsprech_eintraege');
            foreach (['beteiligte', 'tags'] as $column)
            {
                if (!$table->hasColumn($column))
                {
                    $table->addColumn($column, Types::TEXT, [
                        'notnull' => false,
                    ]);
                }
            }
        }
        return $schema;
    }
}
