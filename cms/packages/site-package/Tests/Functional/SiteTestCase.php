<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use Composer\InstalledVersions;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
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
    protected const string CMS = 'https://cms.example.com';
    protected const string WEBSITE = 'https://www.example.com';
    /** A Wednesday. Always the same, so a date in a fixture does not make the tests fail tomorrow. */
    protected const string NOW = '2030-05-15 12:00:00';

    protected array $configurationToUseInTestInstance = [
        'FE' => ['cacheHash' => ['enforceValidation' => true]],
        'GFX' => ['processor_enabled' => true, 'processor' => 'ImageMagick', 'processor_path' => '/usr/bin/'],
        // Otherwise a test would start the mail program of the computer.
        'MAIL' => ['transport' => 'null'],
        'SYS' => ['features' => ['headless.storageProxy' => true]],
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
}
