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

namespace Middag\Demo\Helpdesk\Tests\Architecture;

use Middag\Demo\Helpdesk\Persistence\HelpdeskModelSlotBinder;
use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Framework\Persistence\Contract\QueryBuilderInterface;
use Middag\Framework\Persistence\Model;
use Middag\Framework\Persistence\ModelQuery;
use Middag\Framework\Persistence\Query\QueryBuilder;
use PhpToken;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The domain reaches storage only through domain/Persistence/Repository/
 * (DEMO-001, "The architecture tests"). From the tokens of every PHP file of
 * domain/ and shells/, the test fails when:
 *
 * - a file under domain/ references the framework Model, ModelQuery, a
 *   class under Persistence\Query\ or Database\, or a model of
 *   domain/Persistence/Model/, outside the storage layer: the repositories,
 *   the models and the mappers of domain/Persistence/, and the slot binder
 *   class named by HelpdeskModelSlotBinder; the schema attributes in
 *   domain/Schema/ are the one other exception;
 * - a file anywhere under domain/, the storage layer included, references
 *   \PDO, \PDOStatement, \PDOException, a class under Pdo\ (the PHP 8.4
 *   driver subclasses) or a class under Doctrine\DBAL\, in any letter
 *   case: storage goes through the framework connection adapter;
 * - a class under domain/Entity/, or anywhere in domain/ outside
 *   domain/Persistence/Model/, extends Model;
 * - a class under domain/Persistence/Model/ lacks #[Exclude];
 * - a file under shells/ references a model, except the product Kernel of a
 *   host shell, which may name the abstract HelpdeskModel only;
 * - a public method of a repository declares a Model, a ModelQuery or a
 *   builder as its return type;
 * - a class outside domain/Seed/ references a class of domain/Seed/; a shell
 *   class whose DEMO-002 row says "Shipped: no" (the seed command) may.
 *
 * Each clause has a fixture under Fixtures/Storage that fails.
 *
 * @internal
 */
#[CoversNothing]
final class DomainReachesStorageThroughRepositoriesTest extends TestCase
{
    private const string MODELS = 'Middag\Demo\Helpdesk\Persistence\Model\\';

    private const string SEEDS = 'Middag\Demo\Helpdesk\Seed\\';

    private const string MODEL_BASE = HelpdeskModel::class;

    /** The folders of domain/ that form the storage layer. */
    private const array STORAGE_LAYER = ['Persistence/Repository/', 'Persistence/Model/', 'Persistence/Mapper/'];

    /**
     * Names refused anywhere in domain/, lowercase, with their category: a
     * prefix ends in a backslash, any other entry is an exact class name.
     * Class names are case-insensitive in PHP, so the match is too.
     */
    private const array DRIVER_NAMES = [
        'pdo' => 'the PDO driver',
        'pdostatement' => 'the PDO driver',
        'pdoexception' => 'the PDO driver',
        'pdo\\' => 'the PDO driver',
        'doctrine\dbal\\' => 'Doctrine DBAL',
    ];

    /** Name prefixes refused outside the storage layer, with their category. */
    private const array STORAGE_NAMES = [
        Model::class => 'the framework Model',
        ModelQuery::class => 'ModelQuery',
        'Middag\Framework\Persistence\Query\\' => 'the query builder layer',
        'Middag\Framework\Database\\' => 'the database layer',
        self::MODELS => 'a model of domain/Persistence/Model/',
    ];

    private const string SCHEMA_ATTRIBUTES = 'Middag\Framework\Database\Attribute\\';

    #[Test]
    public function theDomainAndTheShellsKeepTheBoundary(): void
    {
        $root = \dirname(__DIR__, 2);
        $problems = [];

        $domain = PhpFacts::phpFiles($root . '/domain');
        self::assertNotSame([], $domain, 'domain/ was read');
        foreach ($domain as $relative => $path) {
            array_push($problems, ...$this->domainProblems(substr($relative, \strlen('domain/')), $path));
        }

        $unshipped = $this->unshippedShellClasses($root);
        foreach (glob($root . '/shells/*', GLOB_ONLYDIR) ?: [] as $shell) {
            foreach (PhpFacts::phpFiles($shell) as $relative => $path) {
                array_push($problems, ...$this->shellProblems($relative, $path, $unshipped));
            }
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function theRepositoriesAreRead(): void
    {
        // The return-type clause is not vacuous: it reads the public methods of every repository.
        $methods = 0;
        foreach (PhpFacts::phpFiles(\dirname(__DIR__, 2) . '/domain/Persistence/Repository') as $path) {
            $methods += \count($this->publicReturnTypes($path));
        }

        self::assertGreaterThan(10, $methods);
    }

    #[Test]
    #[DataProvider('domainFixtures')]
    public function domainFixturesFail(string $fixture, string $location, string $expected): void
    {
        $problems = $this->domainProblems($location, __DIR__ . '/Fixtures/Storage/' . $fixture . '.php');

        self::assertStringContainsString($expected, implode("\n", $problems), $fixture . ' must fail');
    }

    /**
     * @return iterable<string, array{string, string, string}> fixture, its place under domain/, the expected problem
     */
    public static function domainFixtures(): iterable
    {
        yield 'model outside Persistence' => ['ReferencesAHelpdeskModel', 'Http/ReferencesAHelpdeskModel.php', 'references a model of domain/Persistence/Model/'];

        yield 'ModelQuery outside Persistence' => ['ReferencesModelQuery', 'Command/ReferencesModelQuery.php', 'references ModelQuery'];

        yield 'query builder outside Persistence' => ['ReferencesTheQueryBuilder', 'Http/ReferencesTheQueryBuilder.php', 'references the query builder layer'];

        yield 'connection outside Persistence' => ['ReferencesTheConnection', 'Seed/ReferencesTheConnection.php', 'references the database layer'];

        yield 'schema attribute outside Schema' => ['UsesASchemaAttributeOutsideSchema', 'Form/UsesASchemaAttributeOutsideSchema.php', 'references the database layer'];

        yield 'entity extends Model' => ['EntityExtendsModel', 'Entity/EntityExtendsModel.php', 'extends Model'];

        yield 'class extends a model outside Model/' => ['ExtendsAModelOutsideModels', 'Persistence/Repository/ExtendsAModelOutsideModels.php', 'extends Model'];

        yield 'model without Exclude' => ['ModelWithoutExclude', 'Persistence/Model/ModelWithoutExclude.php', 'lacks #[Exclude]'];

        yield 'repository returns a model' => ['RepositoryReturnsAModel', 'Persistence/Repository/RepositoryReturnsAModel.php', 'returns a model or a builder'];

        yield 'repository returns a builder' => ['RepositoryReturnsABuilder', 'Persistence/Repository/RepositoryReturnsABuilder.php', 'returns a model or a builder'];

        yield 'connection elsewhere in Persistence' => ['ReferencesTheConnectionInPersistence', 'Persistence/Cache/ReferencesTheConnectionInPersistence.php', 'references the database layer'];

        yield 'PDO in a repository' => ['RepositoryReferencesPdo', 'Persistence/Repository/RepositoryReferencesPdo.php', 'references the PDO driver'];

        yield 'Pdo\Sqlite in lower case in a repository' => ['RepositoryReferencesPdoSqlite', 'Persistence/Repository/RepositoryReferencesPdoSqlite.php', 'references the PDO driver'];

        yield 'Doctrine DBAL in a mapper' => ['MapperReferencesDoctrineDbal', 'Persistence/Mapper/MapperReferencesDoctrineDbal.php', 'references Doctrine DBAL'];

        yield 'seed outside Seed' => ['ReferencesASeeder', 'Http/ReferencesASeeder.php', 'references a seed'];
    }

    #[Test]
    #[DataProvider('shellFixtures')]
    public function shellFixturesFail(string $fixture, string $location, string $expected): void
    {
        $problems = $this->shellProblems($location, __DIR__ . '/Fixtures/Storage/' . $fixture . '.php', []);

        self::assertStringContainsString($expected, implode("\n", $problems), $fixture . ' must fail');
    }

    /**
     * @return iterable<string, array{string, string, string}> fixture, its place under shells/, the expected problem
     */
    public static function shellFixtures(): iterable
    {
        yield 'shell imports a model' => ['ShellImportsAModel', 'moodle/src/ShellImportsAModel.php', 'references a model of domain/Persistence/Model/'];

        yield 'Kernel names a concrete model' => ['KernelNamesAConcreteModel', 'wordpress/src/Kernel.php', 'references a model of domain/Persistence/Model/'];

        yield 'shipped shell class references a seed' => ['ShellReferencesASeeder', 'standalone/src/ShellReferencesASeeder.php', 'references a seed'];
    }

    #[Test]
    public function aHostKernelMayNameTheModelBase(): void
    {
        $fixture = __DIR__ . '/Fixtures/Storage/KernelNamesTheModelBase.php';

        self::assertSame([], $this->shellProblems('moodle/src/Kernel.php', $fixture, []));
        self::assertNotSame([], $this->shellProblems('moodle/src/Other.php', $fixture, []), 'only the Kernel');
        self::assertNotSame([], $this->shellProblems('standalone/src/Kernel.php', $fixture, []), 'only a host shell');
    }

    #[Test]
    public function onlyTheSlotBinderMayReachTheConnectionOutsideTheStorageFolders(): void
    {
        $fixture = __DIR__ . '/Fixtures/Storage/ReferencesTheConnectionInPersistence.php';

        self::assertSame([], $this->domainProblems('Persistence/HelpdeskModelSlotBinder.php', $fixture));
        self::assertSame([], $this->domainProblems('Persistence/Repository/ReferencesTheConnectionInPersistence.php', $fixture));
        self::assertNotSame([], $this->domainProblems('Persistence/OtherBinder.php', $fixture), 'only the slot binder');
    }

    #[Test]
    public function everyFixtureIsListed(): void
    {
        $listed = array_map(static fn (array $row): string => $row[0], [...iterator_to_array(self::domainFixtures(), false), ...iterator_to_array(self::shellFixtures(), false)]);
        $listed[] = 'KernelNamesTheModelBase';
        $files = array_map(static fn (string $path): string => basename($path, '.php'), glob(__DIR__ . '/Fixtures/Storage/*.php') ?: []);
        sort($listed);
        sort($files);

        self::assertSame($files, $listed);
    }

    /**
     * @return list<string> the problems of one file at $relative under domain/
     */
    private function domainProblems(string $relative, string $path): array
    {
        $facts = PhpFacts::of($path);
        $where = 'domain/' . $relative;
        $problems = [];
        $inStorageLayer = $this->inStorageLayer($relative);
        $inModels = str_starts_with($relative, 'Persistence/Model/');

        foreach ($facts->names as $name) {
            $category = $this->category(strtolower(ltrim($name, '\\')), self::DRIVER_NAMES);
            if ($category !== null) {
                $problems[] = \sprintf('%s references %s (%s)', $where, $category, $name);
            }
        }

        if (!$inStorageLayer) {
            foreach ($facts->names as $name) {
                if (str_starts_with($relative, 'Schema/') && str_starts_with($name, self::SCHEMA_ATTRIBUTES)) {
                    continue;
                }
                $category = $this->category($name, self::STORAGE_NAMES);
                if ($category !== null) {
                    $problems[] = \sprintf('%s references %s (%s)', $where, $category, $name);
                }
            }
        }

        if (!$inModels) {
            foreach ($facts->extends as $parent) {
                if (is_a($parent, Model::class, true)) {
                    $problems[] = \sprintf('%s extends Model (%s)', $where, $parent);
                }
            }
        }

        if ($inModels && $this->declaresAClass($path) && !\in_array(Exclude::class, array_column($facts->attributes, 'name'), true)) {
            $problems[] = $where . ' lacks #[Exclude]';
        }

        if (str_starts_with($relative, 'Persistence/Repository/')) {
            foreach ($this->publicReturnTypes($path) as $method => $types) {
                foreach ($types as $type) {
                    if ($this->isModelOrBuilder($type)) {
                        $problems[] = \sprintf('%s::%s() returns a model or a builder (%s)', $where, $method, $type);
                    }
                }
            }
        }

        if (!str_starts_with($relative, 'Seed/')) {
            array_push($problems, ...$this->seedProblems($where, $facts));
        }

        return $problems;
    }

    /**
     * @param list<string> $unshipped classes of the shells whose DEMO-002 row says "Shipped: no"
     *
     * @return list<string> the problems of one file at $relative under shells/
     */
    private function shellProblems(string $relative, string $path, array $unshipped): array
    {
        $facts = PhpFacts::of($path);
        $where = 'shells/' . $relative;
        $problems = [];
        $hostKernel = preg_match('#^(moodle|wordpress)/src/Kernel\.php$#', $relative) === 1;

        foreach ($facts->names as $name) {
            if (str_starts_with($name, self::MODELS) && (!$hostKernel || $name !== self::MODEL_BASE)) {
                $problems[] = \sprintf('%s references a model of domain/Persistence/Model/ (%s)', $where, $name);
            }
        }

        if (array_intersect($this->declaredClasses($path), $unshipped) === []) {
            array_push($problems, ...$this->seedProblems($where, $facts));
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function seedProblems(string $where, PhpFacts $facts): array
    {
        $problems = [];
        foreach ($facts->names as $name) {
            if (str_starts_with($name, self::SEEDS)) {
                $problems[] = \sprintf('%s references a seed (%s)', $where, $name);
            }
        }

        return $problems;
    }

    /**
     * Whether a file at $relative under domain/ belongs to the storage layer:
     * a repository, a model, a mapper, or the slot binder class.
     */
    private function inStorageLayer(string $relative): bool
    {
        foreach (self::STORAGE_LAYER as $folder) {
            if (str_starts_with($relative, $folder)) {
                return true;
            }
        }

        $binder = str_replace('\\', '/', substr(HelpdeskModelSlotBinder::class, \strlen('Middag\Demo\Helpdesk\\'))) . '.php';

        return $relative === $binder;
    }

    /**
     * @param array<string, string> $names name prefixes (ending in a backslash) or exact names, with their category
     */
    private function category(string $name, array $names): ?string
    {
        foreach ($names as $prefix => $category) {
            $match = str_ends_with($prefix, '\\') ? str_starts_with($name, $prefix) : $name === $prefix;
            if ($match) {
                return $category;
            }
        }

        return null;
    }

    private function isModelOrBuilder(string $type): bool
    {
        foreach ([Model::class, ModelQuery::class, QueryBuilder::class, QueryBuilderInterface::class] as $refused) {
            if (is_a($type, $refused, true)) {
                return true;
            }
        }

        return str_ends_with($type, 'Builder') || str_ends_with($type, 'BuilderInterface');
    }

    /**
     * @return list<string> classes of the shells whose DEMO-002 row says "Shipped: no"
     */
    private function unshippedShellClasses(string $root): array
    {
        $record = (string) file_get_contents($root . '/docs/decisions/DEMO-002-shell-boundary.md');
        $classes = [];
        foreach (array_keys(ShellTable::TARGETS) as $target) {
            foreach (ShellTable::classRows($record, $target) as $class => $row) {
                if (trim($row['shipped']) === 'no') {
                    $classes[] = $class;
                }
            }
        }

        return $classes;
    }

    /**
     * @return list<string> fully qualified classes the file declares
     */
    private function declaredClasses(string $path): array
    {
        $tokens = $this->tokens($path);
        $namespace = '';
        $classes = [];
        foreach ($tokens as $i => $token) {
            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1])) {
                $namespace = $tokens[$i + 1]->text;
            } elseif ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && isset($tokens[$i + 1]) && $tokens[$i + 1]->is(T_STRING) && !($tokens[$i - 1] ?? null)?->is(T_DOUBLE_COLON)) {
                $classes[] = ltrim($namespace . '\\' . $tokens[$i + 1]->text, '\\');
            }
        }

        return $classes;
    }

    private function declaresAClass(string $path): bool
    {
        return $this->declaredClasses($path) !== [];
    }

    /**
     * The declared return types of the public methods of a file, resolved
     * against its namespace and imports.
     *
     * @return array<string, list<string>> method => fully qualified types
     */
    private function publicReturnTypes(string $path): array
    {
        $tokens = $this->tokens($path);
        $namespace = '';
        $uses = [];
        $types = [];
        $depth = 0;

        foreach ($tokens as $i => $token) {
            if ($token->text === '{' || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                ++$depth;
            } elseif ($token->text === '}') {
                --$depth;
            }

            if ($token->is(T_NAMESPACE) && isset($tokens[$i + 1])) {
                $namespace = $tokens[$i + 1]->text;
            } elseif ($token->is(T_USE) && $depth === 0 && isset($tokens[$i + 1]) && $tokens[$i + 1]->is([T_NAME_QUALIFIED, T_STRING])) {
                $name = $tokens[$i + 1]->text;
                $alias = ($tokens[$i + 2] ?? null)?->is(T_AS) ? $tokens[$i + 3]->text : substr((string) strrchr('\\' . $name, '\\'), 1);
                $uses[$alias] = $name;
            }

            if (!$token->is(T_FUNCTION) || $depth !== 1 || !($tokens[$i + 1] ?? null)?->is(T_STRING)) {
                continue;
            }

            $public = true;
            for ($j = $i - 1; isset($tokens[$j]) && $tokens[$j]->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT]); --$j) {
                if ($tokens[$j]->is([T_PROTECTED, T_PRIVATE])) {
                    $public = false;
                }
            }
            if (!$public) {
                continue;
            }

            // Skip the parameter list to its closing parenthesis.
            $j = $i + 2;
            for ($level = 0; isset($tokens[$j]); ++$j) {
                if ($tokens[$j]->text === '(') {
                    ++$level;
                } elseif ($tokens[$j]->text === ')' && --$level === 0) {
                    break;
                }
            }

            $method = $tokens[$i + 1]->text;
            $types[$method] = [];
            if (($tokens[$j + 1] ?? null)?->text !== ':') {
                continue;
            }

            for ($k = $j + 2; isset($tokens[$k]) && !\in_array($tokens[$k]->text, ['{', ';'], true); ++$k) {
                if ($tokens[$k]->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                    $types[$method][] = $this->resolve($tokens[$k]->text, $namespace, $uses);
                }
            }
        }

        return $types;
    }

    /**
     * @param array<string, string> $uses
     */
    private function resolve(string $name, string $namespace, array $uses): string
    {
        if (str_starts_with($name, '\\')) {
            return substr($name, 1);
        }
        if (\in_array(strtolower($name), ['self', 'static', 'parent', 'array', 'string', 'int', 'float', 'bool', 'mixed', 'void', 'never', 'iterable', 'object', 'callable', 'null', 'true', 'false'], true)) {
            return strtolower($name);
        }
        $first = explode('\\', $name)[0];
        if (isset($uses[$first])) {
            return $uses[$first] . substr($name, \strlen($first));
        }

        return ltrim($namespace . '\\' . $name, '\\');
    }

    /**
     * @return list<PhpToken>
     */
    private function tokens(string $path): array
    {
        return array_values(array_filter(PhpToken::tokenize((string) file_get_contents($path)), static fn (PhpToken $t): bool => !$t->isIgnorable()));
    }
}
