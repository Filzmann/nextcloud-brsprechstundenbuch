<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Neunte Migration (09.12.2026): Verknüpfungsliste der Sprechstunden je Einzelfall
 * (sprechstunden_ids als JSON-Liste). Wird ein alter Einzelfall aus einer neuen
 * Sprechstunde geöffnet, wird diese Sprechstunde hier hinzugefügt; sprechstunden_id
 * bleibt die Ursprungs-Sprechstunde. Additiv und idempotent; bestehende Zeilen
 * werden leseseitig aus sprechstunden_id abgeleitet (Fallback in normalizeFall).
 */
final class Version000009Date202612090009 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_faelle'))
        {
            $table = $schema->getTable('brsprech_faelle');
            if (!$table->hasColumn('sprechstunden_ids'))
            {
                $table->addColumn('sprechstunden_ids', Types::TEXT, [
                    'notnull' => false,
                ]);
            }
        }
        return $schema;
    }
}
