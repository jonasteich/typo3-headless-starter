<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use Composer\InstalledVersions;
use Psr\Http\Message\ResponseInterface;
use Starter\SitePackage\Setup\RecordWriter;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Configuration\ConfigurationManager;
use TYPO3\CMS\Core\Configuration\Loader\YamlFileLoader;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Package\FailsafePackageManager;
use TYPO3\CMS\Install\Service\SetupService;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * An installation with the real site configuration, set up by the same command as a server.
 */
abstract class SiteTestCase extends FunctionalTestCase
{
    private const string FIXTURES = __DIR__ . '/../../../../../frontend/tests/fixtures/';
    protected const string CMS = 'https://cms.example.com';
    protected const string WEBSITE = 'https://www.example.com';
    /** A Wednesday. Always the same, so a date in a fixture does not make the tests fail tomorrow. */
    protected const string NOW = '2030-05-15 12:00:00';

    protected array $configurationToUseInTestInstance = [
        'FE' => ['cacheHash' => ['enforceValidation' => true]],
        'GFX' => ['processor_enabled' => true, 'processor' => 'ImageMagick', 'processor_path' => '/usr/bin/'],
        // Otherwise a test would start the mail program of the computer.
        'MAIL' => ['transport' => 'null'],
        'SYS' => [
            // The testing framework switches it off. Tests about lifetime and flushing would pass without proving anything.
            'caching' => ['cacheConfigurations' => ['pages' => ['backend' => Typo3DatabaseBackend::class]]],
            'features' => ['headless.storageProxy' => true],
        ],
    ];

    private static bool $isPrepared = false;

    protected function setUp(): void
    {
        // The same extensions as in production, so a new package or requirement is tested without a change here.
        $this->coreExtensionsToLoad = self::findExtensions('typo3-cms-framework');
        $this->testExtensionsToLoad = self::findExtensions('typo3-cms-extension');
        parent::setUp();
        $this->travelTo((int)strtotime(self::NOW));
        foreach (glob(dirname(__DIR__, 4) . '/config/sites/*/config.yaml') ?: [] as $file) {
            $site = Yaml::parseFile($file);
            self::assertIsArray($site);
            // Otherwise the addresses of the computer running the tests would apply.
            unset($site['baseVariants']);
            $identifier = basename(dirname($file));
            $this->get(SiteWriter::class)->write($identifier, $site);
            if (is_file(dirname($file) . '/settings.yaml')) {
                $settings = Yaml::parseFile(dirname($file) . '/settings.yaml');
                self::assertIsArray($settings);
                $this->get(SiteWriter::class)->writeSettings($identifier, $settings);
            }
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        // The console does this before it starts a command.
        $logIn = static fn() => Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        // The tests of a class share the result of the import. Each one starts with the same database.
        $this->withDatabaseSnapshot(function () use ($logIn): void {
            self::$isPrepared = false;
            $logIn();
            // What "typo3 setup:begroups:default --groups=Editor" does in build/setup.sh. The container only
            // builds this service for the install tool.
            (new SetupService(
                $this->get(ConfigurationManager::class),
                $this->get(SiteWriter::class),
                $this->get(YamlFileLoader::class),
                self::createStub(FailsafePackageManager::class),
            ))->createBackendUserGroups(true, false);
            $this->prepareDatabase();
            self::$isPrepared = true;
        }, static function () use ($logIn): void {
            if (!self::$isPrepared) {
                self::markTestSkipped('The import failed, see the error of the first test in this class');
            }
            $logIn();
        });
    }

    /** Everything afterwards happens at this moment, as far as the code asks the Context for the time. */
    protected function travelTo(int $timestamp): void
    {
        foreach (['EXEC_TIME', 'SIM_EXEC_TIME'] as $name) {
            $GLOBALS[$name] = $timestamp;
        }
        foreach (['ACCESS_TIME', 'SIM_ACCESS_TIME'] as $name) {
            $GLOBALS[$name] = $timestamp - $timestamp % 60;
        }
        $this->get(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . $timestamp)));
    }

    protected function prepareDatabase(): void
    {
        $this->runCommand('project:setup', ['--example' => true]);
    }

    /**
     * @return list<non-empty-string>
     */
    private static function findExtensions(string $type): array
    {
        $names = array_unique(InstalledVersions::getInstalledPackagesByType($type));
        return array_values(array_filter($names, static fn(string $name): bool => $name !== '' && InstalledVersions::isInstalled($name, false)));
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function runCommand(string $name, array $input = []): string
    {
        $tester = new CommandTester($this->get(CommandRegistry::class)->get($name));
        $tester->execute($input);
        $tester->assertCommandIsSuccessful();
        return $tester->getDisplay();
    }

    /**
     * As an editor saves it, so it flushes the cache as well. Changes made directly in the database do not.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @return array<string, int> uids by placeholder
     */
    protected function write(array $data): array
    {
        // A request to the website ends the login.
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        Bootstrap::initializeBackendAuthentication();
        return $this->get(RecordWriter::class)->write($data);
    }

    /**
     * @param array<string, int|string> $conditions
     */
    protected function findUid(string $table, array $conditions): int
    {
        $uid = $this->getConnectionPool()->getConnectionForTable($table)->select(['uid'], $table, $conditions)->fetchOne();
        self::assertNotFalse($uid, sprintf('No record in "%s" with %s', $table, json_encode($conditions, JSON_THROW_ON_ERROR)));
        return (int)$uid;
    }

    protected function request(string $path): ResponseInterface
    {
        return $this->executeFrontendSubRequest((new InternalRequest(self::CMS . $path))->withHeader('Accept', 'application/json'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function fetchJson(string $path, int $expectedStatus = 200): array
    {
        $response = $this->request($path);
        self::assertSame($expectedStatus, $response->getStatusCode(), $path);
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        $json = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    /**
     * Compares with the file the tests of the website render, or writes it with UPDATE_FIXTURES=1.
     */
    protected function assertMatchesFixture(string $name, mixed $value): void
    {
        $uids = [];
        $this->renumber($value, $uids);
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        // The names of processed files depend on the installation.
        $json = (string)preg_replace('/(csm_[\w-]+?)_[0-9a-f]{10}\./', '$1_hash.', $json);
        self::assertStringNotContainsString('Oops, an error occurred', $json, 'An element failed, and the rest of the page hides it');
        self::assertStringNotContainsString('[Translate to', $json, 'The Core added this to a text nobody has translated. Set the text of the example after localize()');
        $file = self::FIXTURES . $name . '.json';
        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents($file, $json);
        }
        self::assertStringEqualsFile($file, $json, 'If intended: UPDATE_FIXTURES=1 composer test:functional, then adapt the website');
    }

    /**
     * Counts the uids of each file from 1. Otherwise one new example changes the uids in every fixture, and
     * nobody finds the real changes in the diff.
     *
     * @param array<string, array<int, int>> $uids
     */
    private function renumber(mixed $value, array &$uids): void
    {
        if (!is_iterable($value) && !$value instanceof \stdClass) {
            return;
        }
        foreach (is_iterable($value) ? $value : get_object_vars($value) as $key => $child) {
            if ($value instanceof \stdClass && is_int($child) && in_array($key, ['id', 'uid', 'uidLocal', 'fileReferenceUid'], true)) {
                $kind = isset($value->content) && isset($value->colPos) ? 'element' : $key;
                $value->{$key} = $uids[$kind][$child] ??= count($uids[$kind] ?? []) + 1;
            }
            $this->renumber($child, $uids);
        }
    }
}
