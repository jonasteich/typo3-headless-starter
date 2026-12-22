<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The JSON the website relies on. Its tests render the same fixtures, so a change on one side fails until
 * the other side knows about it. After an intended change: UPDATE_FIXTURES=1 composer test:functional
 */
final class ContractTest extends SiteTestCase
{
    private const string FIXTURES = __DIR__ . '/../../../../../frontend/tests/fixtures/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->runCommand('project:setup', ['--example' => true]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function answers(): iterable
    {
        yield 'content blocks' => ['/beispiele', 'beispiele'];
        yield 'content blocks in English' => ['/en/examples', 'en-examples'];
        yield 'elements of the Core' => ['/text-und-medien', 'text-und-medien'];
        yield 'navigation' => ['/?type=834', 'initial-data'];
        yield 'navigation in English' => ['/en/?type=834', 'en-initial-data'];
        yield 'missing page' => ['/gibt-es-nicht', 'not-found'];
    }

    #[Test]
    #[DataProvider('answers')]
    public function answerIsWhatTheWebsiteExpects(string $path, string $fixture): void
    {
        $response = $this->request($path);
        $body = (string)$response->getBody();

        self::assertStringNotContainsString('cms.example.com', $body, 'Visitors must not see the address of TYPO3');
        self::assertStringNotContainsString('max-age', $response->getHeaderLine('Cache-Control'));
        $json = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
        $this->assertMatchesFixture($fixture, $json);
    }

    #[Test]
    public function websiteKnowsWhichElementsEditorsCanChoose(): void
    {
        $removed = BackendUtility::getPagesTSconfig(1)['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? '';
        $types = array_diff(
            array_column($GLOBALS['TCA']['tt_content']['columns']['CType']['config']['items'], 'value'),
            GeneralUtility::trimExplode(',', $removed, true),
        );
        sort($types);

        $this->assertMatchesFixture('content-types', $types);
    }

    #[Test]
    public function sitemapListsPagesOfTheWebsite(): void
    {
        $sitemap = (string)$this->request('/sitemap-type/pages/sitemap.xml')->getBody();

        self::assertStringContainsString('<loc>' . self::WEBSITE . '/beispiele</loc>', $sitemap);
        self::assertStringNotContainsString('cms.example.com', $sitemap);
    }

    #[Test]
    public function visitorsDoNotReceiveHiddenPages(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['slug' => '/beispiele']);

        $this->fetchJson('/beispiele', 404);
    }

    private function assertMatchesFixture(string $name, mixed $value): void
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
        // The names of processed files depend on the installation.
        $json = (string)preg_replace('/(csm_\w+?)_[0-9a-f]{10}\./', '$1_hash.', $json);
        $file = self::FIXTURES . $name . '.json';
        if (getenv('UPDATE_FIXTURES')) {
            file_put_contents($file, $json);
        }
        self::assertStringEqualsFile($file, $json, 'If intended: UPDATE_FIXTURES=1 composer test:functional, then adapt the website');
    }
}
