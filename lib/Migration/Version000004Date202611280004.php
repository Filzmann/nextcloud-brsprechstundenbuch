<?php

declare(strict_types=1);

namespace OCA\BrSprechstundenbuch\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Vierte Migration: Sprechstunde um Anlass (regel/br_sitzung/sonstiges), Zeiten
 * und Vor-/Nachbereitung ergänzt; eingeladene Bearbeiter (brsprech_sp_editoren);
 * Einträge um optionalen Termin und Kalender-Event-UID ergänzt; Anhänge
 * (brsprech_anhaenge, Binärdaten liegen in der AppData-Ablage).
 */
final class Version000004Date202611280004 extends SimpleMigrationStep
{
    public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper
    {
        $schema = $schemaClosure();
        if ($schema->hasTable('brsprech_sp'))
        {
            $table = $schema->getTable('brsprech_sp');
            if (!$table->hasColumn('anlass'))
            {
                $table->addColumn('anlass', Types::STRING, [
                    'length' => 16,
                    'notnull' => true,
                    'default' => 'sonstiges',
                ]);
            }
            if (!$table->hasColumn('start_time'))
            {
                $table->addColumn('start_time', Types::STRING, [
                    'length' => 8,
                    'notnull' => false,
                ]);
            }
            if (!$table->hasColumn('end_time'))
            {
                $table->addColumn('end_time', Types::STRING, [
                    'length' => 8,
                    'notnull' => false,
                ]);
            }
            if (!$table->hasColumn('vorbereitung'))
            {
                $table->addColumn('vorbereitung', Types::BOOLEAN, [
                    'notnull' => true,
                    'default' => false,
                ]);
            }
            if (!$table->hasColumn('nachbereitung'))
            {
                $table->addColumn('nachbereitung', Types::BOOLEAN, [
                    'notnull' => true,
                    'default' => false,
                ]);
            }
        }
        if ($schema->hasTable('brsprech_eintraege'))
        {
            $table = $schema->getTable('brsprech_eintraege');
            if (!$table->hasColumn('termin_start'))
            {
                $table->addColumn('termin_start', Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]);
            }
            if (!$table->hasColumn('termin_ende'))
            {
                $table->addColumn('termin_ende', Types::DATETIME_IMMUTABLE, [
                    'notnull' => false,
                ]);
            }
            if (!$table->hasColumn('kalender_event_uid'))
            {
                $table->addColumn('kalender_event_uid', Types::STRING, [
                    'length' => 64,
                    'notnull' => false,
                ]);
            }
        }
        if (!$schema->hasTable('brsprech_sp_editoren'))
        {
            $table = $schema->createTable('brsprech_sp_editoren');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('sprechstunden_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('member_uid', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('invited_by', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('invited_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addUniqueIndex(['sprechstunden_id', 'member_uid'], 'brsprech_sp_editoren_sp_member');
        }
        if (!$schema->hasTable('brsprech_anhaenge'))
        {
            $table = $schema->createTable('brsprech_anhaenge');
            $table->addColumn('id', Types::BIGINT, [
                'autoincrement' => true,
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('eintrag_id', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
            ]);
            $table->addColumn('file_name', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('mime_type', Types::STRING, [
                'length' => 128,
                'notnull' => true,
                'default' => 'application/octet-stream',
            ]);
            $table->addColumn('size', Types::BIGINT, [
                'notnull' => true,
                'unsigned' => true,
                'default' => 0,
            ]);
            $table->addColumn('uploaded_by', Types::STRING, [
                'length' => 255,
                'notnull' => true,
            ]);
            $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, [
                'notnull' => true,
            ]);
            $table->setPrimaryKey(['id']);
            $table->addIndex(['eintrag_id'], 'brsprech_anhaenge_eintrag');
        }
        return $schema;
    }
}
