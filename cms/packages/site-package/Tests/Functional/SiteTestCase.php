<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * An installation with the real site configuration, set up by the same command as a server.
 */
abstract class SiteTestCase extends FunctionalTestCase
{
    protected const string CMS = 'https://cms.example.com';
    protected const string WEBSITE = 'https://www.example.com';

    protected array $coreExtensionsToLoad = ['typo3/cms-install', 'typo3/cms-redirects', 'typo3/cms-rte-ckeditor', 'typo3/cms-seo'];
    protected array $testExtensionsToLoad = ['friendsoftypo3/content-blocks', 'friendsoftypo3/headless', 'starter/site-package'];
    protected array $configurationToUseInTestInstance = [
        'FE' => ['cacheHash' => ['enforceValidation' => true]],
        'GFX' => ['processor_enabled' => true, 'processor' => 'ImageMagick', 'processor_path' => '/usr/bin/'],
        'SYS' => ['features' => ['headless.storageProxy' => true]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $site = Yaml::parseFile(dirname(__DIR__, 4) . '/config/sites/main/config.yaml');
        self::assertIsArray($site);
        // Otherwise the addresses of the computer running the tests would apply.
        unset($site['baseVariants']);
        $this->get(SiteWriter::class)->write('main', $site);
        // The console does this before it starts a command.
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('en');
        // Created by "typo3 setup:begroups:default", which only exists in a real application.
        $this->getConnectionPool()->getConnectionForTable('be_groups')->insert('be_groups', ['title' => 'Editor']);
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
