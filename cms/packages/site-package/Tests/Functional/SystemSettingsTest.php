<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Core\Log\Writer\RotatingFileWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The files in config/system, which the other tests do not load.
 */
final class SystemSettingsTest extends FunctionalTestCase
{
    private const string DIRECTORY = __DIR__ . '/../../../../config/system/';
    private const array VARIABLES = ['TYPO3_BASE_URL', 'TYPO3_ENCRYPTION_KEY', 'TYPO3_WARNING_EMAIL'];

    protected bool $initializeDatabase = false;
    /** @var array<string, string|false> */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::VARIABLES as $name) {
            $this->environment[$name] = getenv($name);
        }
        putenv('TYPO3_ENCRYPTION_KEY=' . str_repeat('a', 96));
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
        parent::tearDown();
    }

    #[Test]
    #[TestWith(['https://cms.example.com', true])]
    #[TestWith(['', true])]
    #[TestWith(['http://localhost:8080', false])]
    public function backendNeedsHttpsUnlessTheAddressHasNone(string $address, bool $isLocked): void
    {
        putenv('TYPO3_BASE_URL=' . $address);

        self::assertSame($isLocked, $this->loadSettings()['BE']['lockSSL']);
    }

    #[Test]
    public function failedLoginsAreReportedToTheAddressOfTheEnvironment(): void
    {
        putenv('TYPO3_WARNING_EMAIL=admin@example.com');

        self::assertSame('admin@example.com', $this->loadSettings()['BE']['warning_email_addr']);
    }

    #[Test]
    public function onlyTheRotatingLogIsWritten(): void
    {
        $writers = $this->loadSettings()['LOG']['writerConfiguration']['warning'];

        $active = array_filter($writers, static fn(array $options): bool => !($options['disabled'] ?? false));
        self::assertSame([RotatingFileWriter::class], array_keys($active));
        self::assertArrayHasKey(FileWriter::class, $writers, 'The Core has another default now, so check whether it still has to be disabled');
    }

    /**
     * @return array<string, mixed> as TYPO3 puts them together: default, settings.php, additional.php
     */
    private function loadSettings(): array
    {
        $before = $GLOBALS['TYPO3_CONF_VARS'];
        try {
            $default = require dirname(__DIR__, 4) . '/vendor/typo3/cms-core/Configuration/DefaultConfiguration.php';
            $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($default, require self::DIRECTORY . 'settings.php');
            require self::DIRECTORY . 'additional.php';
            return $GLOBALS['TYPO3_CONF_VARS'];
        } finally {
            $GLOBALS['TYPO3_CONF_VARS'] = $before;
        }
    }
}
