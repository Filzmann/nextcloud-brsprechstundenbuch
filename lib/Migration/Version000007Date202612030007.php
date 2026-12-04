<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Siebte Migration (03.12.2026): chronologischer Eintragsverlauf der Fallakte
 * (eintrag_verlauf als JSON-Liste). Damit sind die Textinhalte aller verknüpften
 * UND ehemals verknüpften Sprechstundenbucheinträge mit Datum in der Fallakte
 * vorhanden, auch nachdem die Ursprungssprechstunde gelöscht wurde.
 * Additiv und idempotent.
 */
final class Version000007Date202612030007 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_faelle'))
        {
            $table = $schema->getTable('brsprech_faelle');
            if (!$table->hasColumn('eintrag_verlauf'))
            {
                $table->addColumn('eintrag_verlauf', Types::TEXT, [
                    'notnull' => false,
                ]);
            }
        }
        return $schema;
    }
}
