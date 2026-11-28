<?php

declare(strict_types=1);

namespace OCP\DB {
    interface ISchemaWrapper {
        public function hasTable(string $name): bool;
        public function createTable(string $name): object;
    }
    final class Types {
        public const BIGINT = 'bigint';
        public const STRING = 'string';
        public const DATETIME_IMMUTABLE = 'datetime_immutable';
        public const TEXT = 'text';
        public const BOOLEAN = 'boolean';
    }
}

namespace OCP\Migration {
    interface IOutput {}
    class SimpleMigrationStep {}
}

namespace {
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Migration\Version000001Date202611280001;
    use OCP\DB\ISchemaWrapper;

    final class RecordedTable {
        public array $columns = [];
        public array $primaryKey = [];
        public array $indices = [];
        public function __construct(public string $name) {}
        public function addColumn(string $name, string $type, array $options): void {
            if (isset($this->columns[$name])) throw new RuntimeException('Spalte doppelt: ' . $name);
            $this->columns[$name] = ['type' => $type, 'options' => $options];
        }
        public function setPrimaryKey(array $columns): void { $this->primaryKey = $columns; }
        public function addUniqueIndex(array $columns, string $name): void { $this->indices[$name] = ['columns' => $columns, 'unique' => true]; }
        public function addIndex(array $columns, string $name): void { $this->indices[$name] = ['columns' => $columns, 'unique' => false]; }
    }

    final class RecordedSchema implements ISchemaWrapper {
        /** @var array<string, RecordedTable> */
        public array $tables = [];
        public function hasTable(string $name): bool { return isset($this->tables[$name]); }
        public function createTable(string $name): object {
            return $this->tables[$name] = new RecordedTable($name);
        }
    }

    $schema = new RecordedSchema();
    $migration = new Version000001Date202611280001();
    $result = $migration->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if ($result !== $schema) throw new RuntimeException('Migration muss das Schema zurückgeben.');

    $table = $schema->tables['brsprech_sp'] ?? throw new RuntimeException('Tabelle brsprech_sp fehlt.');
    foreach (['id', 'member_uid', 'sprechstunde_date', 'created_at'] as $column) {
        if (!isset($table->columns[$column])) throw new RuntimeException('Spalte fehlt: ' . $column);
    }
    if (($table->columns['id']['options']['autoincrement'] ?? false) !== true) throw new RuntimeException('id muss autoincrement sein.');
    if (($table->columns['member_uid']['options']['notnull'] ?? false) !== true) throw new RuntimeException('member_uid muss NOT NULL sein.');
    if (($table->columns['sprechstunde_date']['options']['length'] ?? 0) !== 10) throw new RuntimeException('sprechstunde_date muss JJJJ-MM-TT (10 Zeichen) aufnehmen.');
    if ($table->primaryKey !== ['id']) throw new RuntimeException('Primärschlüssel muss id sein.');
    $unique = $table->indices['brsprech_sp_member_date'] ?? throw new RuntimeException('Unique-Index auf (member_uid, sprechstunde_date) fehlt.');
    if (($unique['unique'] ?? false) !== true || $unique['columns'] !== ['member_uid', 'sprechstunde_date']) {
        throw new RuntimeException('Unique-Index muss genau (member_uid, sprechstunde_date) sein.');
    }

    // Idempotenz: erneuter Lauf legt nichts doppelt an
    $migration->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($schema->tables) !== 1 || count($table->columns) !== 4) throw new RuntimeException('Migration ist nicht idempotent.');

    // Zweite Migration: Eintrags-Tabelle
    $migration2 = new \OCA\BrSprechstundenbuch\Migration\Version000002Date202611280002();
    $migration2->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    $entries = $schema->tables['brsprech_eintraege'] ?? throw new RuntimeException('Tabelle brsprech_eintraege fehlt.');
    foreach (['id', 'sprechstunden_id', 'bereich', 'absender', 'kurzinhalt', 'aktion', 'digital', 'wichtig', 'created_at'] as $column) {
        if (!isset($entries->columns[$column])) throw new RuntimeException('Spalte fehlt: ' . $column);
    }
    if (($entries->columns['sprechstunden_id']['options']['notnull'] ?? false) !== true) throw new RuntimeException('sprechstunden_id muss NOT NULL sein.');
    if (($entries->columns['digital']['options']['notnull'] ?? false) !== true) throw new RuntimeException('digital muss NOT NULL mit Default sein.');
    if (($entries->indices['brsprech_eintraege_sp'] ?? null) === null) throw new RuntimeException('Index auf sprechstunden_id fehlt.');
    $migration2->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($entries->columns) !== 9) throw new RuntimeException('Zweite Migration ist nicht idempotent.');

    // Dritte Migration: Einzelfall-Tabelle
    $migration3 = new \OCA\BrSprechstundenbuch\Migration\Version000003Date202611290003();
    $migration3->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    $faelle = $schema->tables['brsprech_faelle'] ?? throw new RuntimeException('Tabelle brsprech_faelle fehlt.');
    foreach (['id', 'sprechstunden_id', 'eintrag_id', 'status', 'kontakt_name', 'thema', 'notiz', 'massnahmen', 'created_at', 'updated_at'] as $column) {
        if (!isset($faelle->columns[$column])) throw new RuntimeException('Spalte fehlt: ' . $column);
    }
    if (($faelle->columns['eintrag_id']['options']['notnull'] ?? true) === true) throw new RuntimeException('eintrag_id muss NULL erlauben (Fall auch ohne Eintrag).');
    if (($faelle->columns['status']['options']['default'] ?? null) !== 'offen') throw new RuntimeException('status default muss offen sein.');
    foreach (['brsprech_faelle_sp', 'brsprech_faelle_eintrag', 'brsprech_faelle_status'] as $idx) {
        if (!isset($faelle->indices[$idx])) throw new RuntimeException('Index fehlt: ' . $idx);
    }
    $migration3->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($faelle->columns) !== 21) throw new RuntimeException('Dritte Migration ist nicht idempotent.');

    echo "InitialSchemaTest: OK\n";
}
