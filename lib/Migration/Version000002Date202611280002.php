<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000002Date202611280002 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if (!$schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->createTable('brsprech_eintraege');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('sprechstunden_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('bereich', Types::STRING, [
                'length' => 16,
                'notnull' => true,
            ]);
            $table->addColumn('absender', Types::STRING, [
                'length' => 255,
                'notnull' => true,
                'default' => '',
            ]);
            $table->addColumn('kurzinhalt', Types::TEXT, [
                'notnull' => true,
                'default' => '',
            ]);
            $table->addColumn('aktion', Types::STRING, [
                'length' => 255,
                'notnull' => true,
                'default' => '',
            ]);
            $table->addColumn('digital', Types::BOOLEAN, [
                'notnull' => true,
                'default' => true,
            ]);
            $table->addColumn('wichtig', Types::BOOLEAN, [
                'notnull' => true,
                'default' => false,
            ]);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['sprechstunden_id'], 'brsprech_eintraege_sp');
        }
        return $schema;
    }
}
