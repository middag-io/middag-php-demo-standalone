<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Domain;

use Middag\Demo\Helpdesk\Shell\WordPress\Kernel as WordPressKernel;
use Middag\Framework\Database\Schema\SchemaAttributeReader;
use Middag\WordPress\Bus\WpFailureTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * The domain schema and the host schemas agree (DEMO-001, "Table names";
 * DEMO-002, "Moodle host files without a class"). The Moodle part reads the
 * `#[Table]` descriptors of domain/Schema and the plugin's db/install.xml,
 * kept with the XMLDB editor: every descriptor is a table of the file under
 * its frankenstyle name, with the same columns in the same order (type,
 * length, null, default, sequence), a primary key on the sequence column and
 * the same indexes; the file holds one table more, the Messenger failure
 * table of MDL-027; every table name fits Moodle 4.5 and every column 30
 * characters. The WordPress part reads the same descriptors and the list the
 * plugin's Kernel hands the adapter's schema step: the two are equal, and every
 * table is `<site prefix>middag_helpdesk_<logical name>`, a MySQL identifier,
 * beside the failure table of WP-010.
 *
 * @internal
 */
#[CoversNothing]
final class SchemaParityTest extends TestCase
{
    /** The logical names carry no prefix; the Moodle dialect puts the plugin's table prefix before them. */
    private const string LOGICAL_NAME = '/^(?!helpdesk_)[a-z][a-z0-9_]*$/';

    private const string MOODLE_PREFIX = 'local_middaghelpdesk_';

    /** The one table of install.xml without a descriptor: the failure table, with its MDL-027 columns. */
    private const array MOODLE_ONLY = ['local_middaghelpdesk_failed' => ['id', 'body', 'headers', 'transport', 'timecreated', 'availableat']];

    /** Moodle 4.5 table names have at most 53 characters; the demo keeps columns to 30. */
    private const int MOODLE_TABLE_MAX = 53;

    private const int COLUMN_MAX = 30;

    /** MySQL's limit of a table name. */
    private const int MYSQL_NAME_MAX = 64;

    #[Test]
    public function moodleInstallXmlHasEveryDescriptorAndTheFailureTable(): void
    {
        $expected = [...array_keys($this->moodleDescriptors()), ...array_keys(self::MOODLE_ONLY)];
        $actual = array_keys($this->installXml());
        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);

        foreach (self::MOODLE_ONLY as $table => $columns) {
            self::assertSame($columns, array_keys($this->installXml()[$table]['fields']), $table);
        }
    }

    #[Test]
    public function moodleInstallXmlMatchesTheDescriptors(): void
    {
        $tables = $this->installXml();

        foreach ($this->moodleDescriptors() as $name => $descriptor) {
            self::assertArrayHasKey($name, $tables);
            self::assertSame($descriptor, $tables[$name], $name . ' differs between domain/Schema and db/install.xml');
        }
    }

    #[Test]
    public function moodleNamesAreFrankenstyleAndFit(): void
    {
        foreach ($this->installXml() as $table => $definition) {
            self::assertStringStartsWith(self::MOODLE_PREFIX, $table);
            self::assertLessThanOrEqual(self::MOODLE_TABLE_MAX, \strlen($table), $table);

            foreach (array_keys($definition['fields']) as $column) {
                self::assertLessThanOrEqual(self::COLUMN_MAX, \strlen((string) $column), $table . '.' . $column);
            }
        }
    }

    #[Test]
    public function wordPressNamesCarryTheProductPrefix(): void
    {
        $reader = new SchemaAttributeReader();
        $domain = [];

        foreach (glob(\dirname(__DIR__, 2) . '/domain/Schema/*.php') ?: [] as $path) {
            $domain[] = 'Middag\Demo\Helpdesk\Schema\\' . basename($path, '.php');
        }

        $installed = WordPressKernel::SCHEMA;
        sort($domain);
        sort($installed);
        self::assertSame($domain, $installed, 'the WordPress schema step installs every #[Table] class of domain/Schema, and only those');
        self::assertSame('middag_helpdesk_', WordPressKernel::TABLE_PREFIX);

        foreach ($installed as $class) {
            $physical = 'wp_' . WordPressKernel::TABLE_PREFIX . $reader->read($class)['name'];
            self::assertMatchesRegularExpression('/^wp_middag_helpdesk_[a-z][a-z0-9_]*$/', $physical, $class);
            self::assertLessThanOrEqual(self::MYSQL_NAME_MAX, \strlen($physical), $physical);
        }

        self::assertMatchesRegularExpression(WpFailureTable::PATTERN, WordPressKernel::TABLE_PREFIX . WpFailureTable::SUFFIX, 'the failure table of WP-010');
    }

    /**
     * The descriptors of domain/Schema in the shape read from install.xml,
     * under their Moodle names.
     *
     * @return array<string, array{fields: array<string, array{type: string, length: null|string, notnull: bool, default: null|string, sequence: bool}>, primary: list<string>, indexes: list<string>}>
     */
    private function moodleDescriptors(): array
    {
        $reader = new SchemaAttributeReader();
        $tables = [];

        foreach (glob(\dirname(__DIR__, 2) . '/domain/Schema/*.php') ?: [] as $path) {
            /** @var class-string $class */
            $class = 'Middag\Demo\Helpdesk\Schema\\' . basename($path, '.php');
            $descriptor = $reader->read($class);
            $name = (string) $descriptor['name'];
            self::assertMatchesRegularExpression(self::LOGICAL_NAME, $name, $class);

            $fields = [];
            $primary = [];
            foreach ((array) $descriptor['columns'] as $column) {
                [$type, $length] = $this->xmldbType((string) $column['type'], isset($column['length']) ? (int) $column['length'] : null);
                $fields[(string) $column['name']] = [
                    'type' => $type,
                    'length' => $length,
                    'notnull' => (bool) $column['notnull'],
                    'default' => isset($column['default']) ? (string) $column['default'] : null,
                    'sequence' => (bool) $column['sequence'],
                ];
                if ((bool) $column['sequence']) {
                    $primary[] = (string) $column['name'];
                }
            }

            $indexes = [];
            foreach ((array) $descriptor['indexes'] as $index) {
                $indexes[] = $this->index((array) $index['fields'], (bool) ($index['unique'] ?? false));
            }
            sort($indexes);

            $tables[self::MOODLE_PREFIX . $name] = ['fields' => $fields, 'primary' => $primary, 'indexes' => $indexes];
        }

        self::assertNotSame([], $tables);
        ksort($tables);

        return $tables;
    }

    /**
     * @return array<string, array{fields: array<string, array{type: string, length: null|string, notnull: bool, default: null|string, sequence: bool}>, primary: list<string>, indexes: list<string>}>
     */
    private function installXml(): array
    {
        $xml = new SimpleXMLElement((string) file_get_contents(\dirname(__DIR__, 2) . '/shells/moodle/db/install.xml'));
        $tables = [];

        foreach ($xml->TABLES->TABLE as $table) {
            $fields = [];
            foreach ($table->FIELDS->FIELD as $field) {
                $fields[(string) $field['NAME']] = [
                    'type' => (string) $field['TYPE'],
                    'length' => isset($field['LENGTH']) ? (string) $field['LENGTH'] : null,
                    'notnull' => (string) $field['NOTNULL'] === 'true',
                    'default' => isset($field['DEFAULT']) ? (string) $field['DEFAULT'] : null,
                    'sequence' => (string) $field['SEQUENCE'] === 'true',
                ];
            }

            $primary = [];
            foreach ($table->KEYS->KEY ?? [] as $key) {
                if ((string) $key['TYPE'] === 'primary') {
                    $primary = $this->fields((string) $key['FIELDS']);
                }
            }

            $indexes = [];
            foreach ($table->INDEXES->INDEX ?? [] as $index) {
                $indexes[] = $this->index($this->fields((string) $index['FIELDS']), (string) $index['UNIQUE'] === 'true');
            }
            sort($indexes);

            $tables[(string) $table['NAME']] = ['fields' => $fields, 'primary' => $primary, 'indexes' => $indexes];
        }

        ksort($tables);

        return $tables;
    }

    /**
     * The XMLDB type and length of a descriptor type.
     *
     * @return array{string, null|string}
     */
    private function xmldbType(string $type, ?int $length): array
    {
        return match ($type) {
            'bigint' => ['int', '10'],
            'boolean' => ['int', '1'],
            'varchar' => ['char', (string) $length],
            'text' => ['text', null],
            default => self::fail('domain/Schema uses the type ' . $type . ', which this test does not map to XMLDB'),
        };
    }

    /**
     * @return list<string>
     */
    private function fields(string $list): array
    {
        return array_values(array_map(trim(...), explode(',', $list)));
    }

    /**
     * @param array<mixed> $columns
     */
    private function index(array $columns, bool $unique): string
    {
        return ($unique ? 'unique ' : '') . implode(',', array_map(strval(...), $columns));
    }
}
