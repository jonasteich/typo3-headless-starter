<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Starter\SitePackage\Tests\Functional\Fixtures\Failure;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The JSON the website relies on. Its tests render the same fixtures, so a change on one side fails until
 * the other side knows about it. After an intended change: UPDATE_FIXTURES=1 composer test:functional
 */
final class ContractTest extends SiteTestCase
{
    /**
     * The status is mandatory: without it, an error page becomes the fixture and every test is green.
     *
     * @return iterable<string, array{string, int, string}>
     */
    public static function answers(): iterable
    {
        yield 'content blocks' => ['/beispiele', 200, 'beispiele'];
        yield 'content blocks in English' => ['/en/examples', 200, 'en-examples'];
        yield 'elements of the Core' => ['/text-und-medien', 200, 'text-und-medien'];
        yield 'navigation' => ['/?type=834', 200, 'initial-data'];
        yield 'navigation in English' => ['/en/?type=834', 200, 'en-initial-data'];
        yield 'missing page' => ['/gibt-es-nicht', 404, 'not-found'];
    }

    #[Test]
    #[DataProvider('answers')]
    public function answerIsWhatTheWebsiteExpects(string $path, int $status, string $fixture): void
    {
        $response = $this->request($path);
        $body = (string)$response->getBody();

        self::assertSame($status, $response->getStatusCode(), $path . ' answers ' . mb_substr($body, 0, 500));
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

    #[Test]
    public function failingElementDoesNotCostThePage(): void
    {
        $setup = 'tt_content.bullets.fields.content.fields.broken = USER' . "\n"
            . 'tt_content.bullets.fields.content.fields.broken.userFunc = ' . Failure::class . '->render';
        $this->getConnectionPool()->getConnectionForTable('sys_template')->insert('sys_template', ['pid' => 1, 'title' => 'Failure', 'config' => $setup]);

        $types = array_column($this->fetchJson('/text-und-medien')['content']['colPos0'], 'type');

        self::assertNotContains('bullets', $types);
        self::assertContains('textmedia', $types, 'The element before it');
        self::assertContains('table', $types, 'The element after it');
    }
}
