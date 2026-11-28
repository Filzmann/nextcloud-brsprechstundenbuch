<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000001Date202611280001 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if (!$schema->hasTable('brsprech_sp'))
        {
            $table = $schema->createTable('brsprech_sp');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('member_uid', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('sprechstunde_date', Types::STRING, [
                'length' => 10,
                'notnull' => true,
            ]);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['member_uid', 'sprechstunde_date'], 'brsprech_sp_member_date');
        }
        return $schema;
    }
}
