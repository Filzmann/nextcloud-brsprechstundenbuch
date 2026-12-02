<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Sechste Migration (Entscheidung Simon, 02.12.2026: Gremiendaten gehören dem
 * Gremium): Fallakten werden von ihrer Ursprungssprechstunde entkoppelt, statt
 * mit ihr gelöscht zu werden (sprechstunden_id/eintrag_id werden NULL statt
 * NOT NULL). Neue JSON-Spalten: Tags und Statusverlauf der Fallakte sowie
 * verknüpfte Eintrags-IDs (eintrag_ids); Korrekturen (ergaenzungen) am Eintrag;
 * Abschlussstatus der Sprechstunde (status, abgeschlossen_am).
 */
final class Version000006Date202612020006 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_sp'))
        {
            $table = $schema->getTable('brsprech_sp');
            if (!$table->hasColumn('status'))
            {
                $table->addColumn('status', Types::STRING, [
                    'length' => 32,
                    'notnull' => true,
                    'default' => 'offen',
                ]);
            }
            if (!$table->hasColumn('abgeschlossen_am'))
            {
                $table->addColumn('abgeschlossen_am', Types::STRING, [
                    'length' => 10,
                    'notnull' => false,
                ]);
            }
        }
        if ($schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->getTable('brsprech_eintraege');
            if (!$table->hasColumn('ergaenzungen'))
            {
                $table->addColumn('ergaenzungen', Types::TEXT, [
                    'notnull' => false,
                ]);
            }
        }
        if ($schema->hasTable('brsprech_faelle'))
        {
            $table = $schema->getTable('brsprech_faelle');
            if ($table->hasColumn('sprechstunden_id'))
            {
                $table->changeColumn('sprechstunden_id', [
                    'notnull' => false,
                ]);
            }
            foreach (['tags', 'statusverlauf', 'eintrag_ids'] as $column)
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
