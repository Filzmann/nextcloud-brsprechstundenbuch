<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000003Date202611290003 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if (!$schema->hasTable('brsprech_faelle'))
        {
            $table = $schema->createTable('brsprech_faelle');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('sprechstunden_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('eintrag_id', Types::BIGINT, [
                'notnull' => false,
                'unsigned' => true,
            ]);
            $table->addColumn('status', Types::STRING, [
                'length' => 32,
                'notnull' => true,
                'default' => 'offen',
            ]);
            foreach (['kontakt_name' => 255, 'kontakt_tel' => 64, 'kontakt_email' => 255, 'betriebszugehoerigkeit' => 64, 'einsaetze' => 255, 'buero' => 64, 'einsatzbegleitung' => 255, 'thema' => 500, 'weiterleiten_an' => 255, 'uebergeben_an' => 255] as $name => $length)
            {
                $table->addColumn($name, Types::STRING, [
                    'length' => $length,
                    'notnull' => true,
                    'default' => '',
                ]);
            }
            foreach (['notiz', 'information', 'bisherige_massnahmen', 'massnahmen'] as $name)
            {
                $table->addColumn($name, Types::TEXT, [
                    'notnull' => true,
                    'default' => '',
                ]);
            }
            $table->addColumn('bookmarks', Types::TEXT, [
                'notnull' => true,
                'default' => '',
            ]);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['sprechstunden_id'], 'brsprech_faelle_sp');
            $table->addIndex(['eintrag_id'], 'brsprech_faelle_eintrag');
            $table->addIndex(['status'], 'brsprech_faelle_status');
        }
        return $schema;
    }
}
