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
    $source = file_get_contents(__FILE__);
    require_once dirname(__DIR__) . '/bootstrap.php';

    use OCA\BrSprechstundenbuch\Migration\Version000001Date202611280001;
    use OCP\DB\ISchemaWrapper;

    final class RecordedTable {
        public array $columns = [];
        public array $primaryKey = [];
        public array $indices = [];
        public function __construct(public string $name) {}
        public function hasColumn(string $name): bool { return isset($this->columns[$name]); }
        public function addColumn(string $name, string $type, array $options): void {
            if (isset($this->columns[$name])) throw new RuntimeException('Spalte doppelt: ' . $name);
            $this->columns[$name] = ['type' => $type, 'options' => $options];
        }
        public function setPrimaryKey(array $columns): void { $this->primaryKey = $columns; }
        public function changeColumn(string $name, array $options): void {
            if (!isset($this->columns[$name])) throw new RuntimeException('Spalte fehlt: ' . $name);
            $this->columns[$name]['options'] = array_merge($this->columns[$name]['options'], $options);
        }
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
        public function getTable(string $name): object {
            return $this->tables[$name] ?? throw new RuntimeException('Tabelle fehlt: ' . $name);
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

    // Vierte Migration: Anlass/Zeiten der Sprechstunde, Bearbeiter, Termin-/Kalenderfelder, Anhänge
    $migration4 = new \OCA\BrSprechstundenbuch\Migration\Version000004Date202611280004();
    $migration4->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    $sp = $schema->tables['brsprech_sp'];
    foreach (['anlass', 'start_time', 'end_time', 'vorbereitung', 'nachbereitung'] as $column) {
        if (!isset($sp->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_sp: ' . $column);
    }
    if (($sp->columns['anlass']['options']['default'] ?? null) !== 'sonstiges') throw new RuntimeException('anlass default muss sonstiges sein.');
    if (($sp->columns['anlass']['options']['length'] ?? 0) !== 16) throw new RuntimeException('anlass muss 16 Zeichen aufnehmen.');
    if (($sp->columns['start_time']['options']['notnull'] ?? true) === true) throw new RuntimeException('start_time muss NULL erlauben.');
    if (($sp->columns['vorbereitung']['options']['default'] ?? null) !== false) throw new RuntimeException('vorbereitung default muss false sein.');
    if (($sp->columns['nachbereitung']['options']['default'] ?? null) !== false) throw new RuntimeException('nachbereitung default muss false sein.');
    foreach (['termin_start', 'termin_ende', 'kalender_event_uid'] as $column) {
        if (!isset($entries->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_eintraege: ' . $column);
    }
    if (($entries->columns['termin_start']['options']['notnull'] ?? true) === true) throw new RuntimeException('termin_start muss NULL erlauben (Eintrag ohne Termin).');
    if (($entries->columns['kalender_event_uid']['options']['notnull'] ?? true) === true) throw new RuntimeException('kalender_event_uid muss NULL erlauben.');
    $editoren = $schema->tables['brsprech_sp_editoren'] ?? throw new RuntimeException('Tabelle brsprech_sp_editoren fehlt.');
    foreach (['id', 'sprechstunden_id', 'member_uid', 'invited_by', 'invited_at'] as $column) {
        if (!isset($editoren->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_sp_editoren: ' . $column);
    }
    $uniqueEd = $editoren->indices['brsprech_sp_editoren_sp_member'] ?? throw new RuntimeException('Unique-Index auf (sprechstunden_id, member_uid) fehlt.');
    if (($uniqueEd['unique'] ?? false) !== true || $uniqueEd['columns'] !== ['sprechstunden_id', 'member_uid']) {
        throw new RuntimeException('Unique-Index muss genau (sprechstunden_id, member_uid) sein.');
    }
    $anhaenge = $schema->tables['brsprech_anhaenge'] ?? throw new RuntimeException('Tabelle brsprech_anhaenge fehlt.');
    foreach (['id', 'eintrag_id', 'file_name', 'mime_type', 'size', 'uploaded_by', 'created_at'] as $column) {
        if (!isset($anhaenge->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_anhaenge: ' . $column);
    }
    if (($anhaenge->columns['file_name']['options']['length'] ?? 0) !== 255) throw new RuntimeException('file_name muss 255 Zeichen aufnehmen.');
    if (($anhaenge->indices['brsprech_anhaenge_eintrag'] ?? null) === null) throw new RuntimeException('Index auf eintrag_id fehlt.');
    $spaltenVorher = count($sp->columns);
    $migration4->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($sp->columns) !== $spaltenVorher || count($schema->tables) !== 5) throw new RuntimeException('Vierte Migration ist nicht idempotent.');

    // Fünfte Migration: Beteiligte und Tags als JSON-Listen am Eintrag
    $migration5 = new \OCA\BrSprechstundenbuch\Migration\Version000005Date202611280005();
    $migration5->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    foreach (['beteiligte', 'tags'] as $column) {
        if (!isset($entries->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_eintraege: ' . $column);
        if (($entries->columns[$column]['options']['notnull'] ?? true) === true) throw new RuntimeException($column . ' muss NULL erlauben (leere Liste).');
    }
    $eintragSpaltenVorher = count($entries->columns);
    $migration5->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($entries->columns) !== $eintragSpaltenVorher || count($schema->tables) !== 5) throw new RuntimeException('Fünfte Migration ist nicht idempotent.');

    // Sechste Migration: Gremiendaten gehören dem Gremium — Fallakte entkoppelt (sprechstunden_id NULL erlaubt),
    // JSON-Spalten tags/statusverlauf/eintrag_ids an der Fallakte, ergaenzungen am Eintrag, status/abgeschlossen_am an der Sprechstunde
    $migration6 = new \OCA\BrSprechstundenbuch\Migration\Version000006Date202612020006();
    $migration6->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    foreach (['status', 'abgeschlossen_am'] as $column) {
        if (!isset($sp->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_sp: ' . $column);
    }
    if (($sp->columns['status']['options']['default'] ?? null) !== 'offen') throw new RuntimeException('status default muss offen sein.');
    if (!isset($entries->columns['ergaenzungen'])) throw new RuntimeException('Spalte ergaenzungen fehlt in brsprech_eintraege.');
    foreach (['tags', 'statusverlauf', 'eintrag_ids'] as $column) {
        if (!isset($faelle->columns[$column])) throw new RuntimeException('Spalte fehlt in brsprech_faelle: ' . $column);
        if (($faelle->columns[$column]['options']['notnull'] ?? true) === true) throw new RuntimeException($column . ' muss NULL erlauben (leere JSON-Liste).');
    }
    if (($faelle->columns['sprechstunden_id']['options']['notnull'] ?? true) === true) throw new RuntimeException('sprechstunden_id der Fallakte muss NULL erlauben (Entkopplung vom Gremium).');
    $spaltenVorher = count($sp->columns);
    $eintragSpaltenVorher = count($entries->columns);
    $fallSpaltenVorher = count($faelle->columns);
    $migration6->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($sp->columns) !== $spaltenVorher || count($entries->columns) !== $eintragSpaltenVorher || count($faelle->columns) !== $fallSpaltenVorher) throw new RuntimeException('Sechste Migration ist nicht idempotent.');

    // Siebte Migration: chronologischer Eintragsverlauf der Fallakte (eintrag_verlauf als JSON-Liste, NULL erlaubt)
    $migration7 = new \OCA\BrSprechstundenbuch\Migration\Version000007Date202612030007();
    $migration7->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (!isset($faelle->columns['eintrag_verlauf'])) throw new RuntimeException('Spalte eintrag_verlauf fehlt in brsprech_faelle.');
    if (($faelle->columns['eintrag_verlauf']['options']['notnull'] ?? true) === true) throw new RuntimeException('eintrag_verlauf muss NULL erlauben.');
    $fallSpaltenVorher = count($faelle->columns);
    $migration7->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($faelle->columns) !== $fallSpaltenVorher) throw new RuntimeException('Siebte Migration ist nicht idempotent.');

    // Achte Migration: Termin-Titel (termin_titel) am Eintrag, NULL erlaubt, 255 Zeichen
    $migration8 = new \OCA\BrSprechstundenbuch\Migration\Version000008Date202612060008();
    $migration8->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (!isset($entries->columns['termin_titel'])) throw new RuntimeException('Spalte termin_titel fehlt in brsprech_eintraege.');
    if (($entries->columns['termin_titel']['options']['notnull'] ?? true) === true) throw new RuntimeException('termin_titel muss NULL erlauben (Eintrag ohne Termin-Titel).');
    if (($entries->columns['termin_titel']['options']['length'] ?? 0) !== 255) throw new RuntimeException('termin_titel muss 255 Zeichen aufnehmen.');
    $eintragSpaltenVorher = count($entries->columns);
    $migration8->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($entries->columns) !== $eintragSpaltenVorher) throw new RuntimeException('Achte Migration ist nicht idempotent.');

    // Neunte Migration: Verknüpfungsliste sprechstunden_ids je Fall (JSON-Liste, NULL erlaubt)
    $migration9 = new \OCA\BrSprechstundenbuch\Migration\Version000009Date202612090009();
    $migration9->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (!isset($faelle->columns['sprechstunden_ids'])) throw new RuntimeException('Spalte sprechstunden_ids fehlt in brsprech_faelle.');
    if (($faelle->columns['sprechstunden_ids']['options']['notnull'] ?? true) === true) throw new RuntimeException('sprechstunden_ids muss NULL erlauben (Altbestand leitet sich leseseitig aus sprechstunden_id ab).');
    $faelleSpaltenVorher = count($faelle->columns);
    $migration9->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($faelle->columns) !== $faelleSpaltenVorher) throw new RuntimeException('Neunte Migration ist nicht idempotent.');

    // Zehnte Migration: MoG-Markierung (mog) an Eintrag und Fall, BOOLEAN NULL erlaubt
    $migration10 = new \OCA\BrSprechstundenbuch\Migration\Version000010Date202612220010();
    $migration10->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    foreach ([[$entries, 'mog'], [$faelle, 'mog']] as [$tabelle, $spalte]) {
        if (!isset($tabelle->columns[$spalte])) throw new RuntimeException('Spalte ' . $spalte . ' fehlt.');
        if (($tabelle->columns[$spalte]['options']['notnull'] ?? false) !== true || ($tabelle->columns[$spalte]['options']['default'] ?? true) !== false) throw new RuntimeException($spalte . ' muss NOT NULL DEFAULT false sein (false = nicht markiert).');
    }
    $eintragSpaltenVorher = count($entries->columns);
    $fallSpaltenVorher = count($faelle->columns);
    $migration10->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($entries->columns) !== $eintragSpaltenVorher || count($faelle->columns) !== $fallSpaltenVorher) throw new RuntimeException('Zehnte Migration ist nicht idempotent.');

    // Elfte Migration: optionale Eintragsart „art" (z. B. dpa_veraengerung), STRING NULL erlaubt
    $migration11 = new \OCA\BrSprechstundenbuch\Migration\Version000011Date202612220011();
    $migration11->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (!isset($entries->columns['art'])) throw new RuntimeException('Spalte art fehlt in brsprech_eintraege.');
    if (($entries->columns['art']['options']['notnull'] ?? true) === true) throw new RuntimeException('art muss NULL erlauben (regulärer Eintrag).');
    $eintragSpaltenVorher = count($entries->columns);
    $migration11->changeSchema(new class implements \OCP\Migration\IOutput {}, static fn() => $schema, []);
    if (count($entries->columns) !== $eintragSpaltenVorher) throw new RuntimeException('Elfte Migration ist nicht idempotent.');

    // Alle Migrationen aus lib/Migration müssen im Schema-Test verankert sein (Regression: ungeprüfte/fehlende Migration caused Prod-1054).
    foreach (glob(dirname(__DIR__, 2) . '/lib/Migration/Version*.php') ?: [] as $migrationFile) {
        $class = 'Version' . substr(basename($migrationFile, '.php'), 7);
        if (strpos($source, $class) === false) throw new RuntimeException('Migration nicht im InitialSchemaTest verankert: ' . $class);
    }

    echo "InitialSchemaTest: OK\n";
}
