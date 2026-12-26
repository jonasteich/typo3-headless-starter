<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use Starter\SitePackage\Setup\EditorPermissions;
use Starter\SitePackage\Tests\Functional\Fixtures\Failure;
use TYPO3\CMS\ContentBlocks\Loader\LoadedContentBlock;
use TYPO3\CMS\ContentBlocks\Registry\ContentBlockRegistry;

final class SetupProjectCommandTest extends SiteTestCase
{
    protected function prepareDatabase(): void {}

    #[Test]
    public function siteWorksWithoutExampleContent(): void
    {
        $this->runCommand('project:setup');

        self::assertSame('Startseite', $this->fetchJson('/')['title']);
        self::assertSame('Home', $this->fetchJson('/en/')['title']);
        $this->fetchJson('/gibt-es-nicht', 404);
    }

    #[Test]
    public function repeatedRunChangesNothing(): void
    {
        $this->runCommand('project:setup', ['--example' => true]);
        $count = fn(string $table): int => $this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, []);
        $before = [$count('pages'), $count('tt_content'), $count('be_groups')];

        $output = $this->runCommand('project:setup', ['--example' => true]);

        self::assertStringContainsString('0 permissions added', $output);
        self::assertSame($before, [$count('pages'), $count('tt_content'), $count('be_groups')]);
    }

    #[Test]
    public function renewedExamplesReplaceTheOldOnesOnly(): void
    {
        $this->runCommand('project:setup', ['--example' => true]);
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $content = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $count = static fn(): array => [$pages->count('*', 'pages', ['deleted' => 0]), $content->count('*', 'tt_content', ['deleted' => 0])];
        $this->write(['pages' => ['NEW1' => ['pid' => 1, 'title' => 'Page of an editor', 'slug' => '/editor', 'hidden' => 0]]]);
        $before = $count();
        $content->update('tt_content', ['header' => 'Older example'], ['header' => 'Teaser mit allen Feldern']);

        $output = $this->runCommand('project:setup', ['--renew-example' => true]);

        self::assertStringContainsString('Created again: ', $output);
        self::assertSame($before, $count());
        self::assertSame(0, $content->count('*', 'tt_content', ['header' => 'Older example', 'deleted' => 0]));
        self::assertStringContainsString('Teaser mit allen Feldern', json_encode($this->fetchJson('/beispiele'), JSON_THROW_ON_ERROR));
        $this->fetchJson('/editor');
    }

    #[Test]
    public function editorsMayUseEveryElementTheWebsiteKnows(): void
    {
        $this->runCommand('project:setup');

        self::assertSame([], $this->get(EditorPermissions::class)->findOpenDecisions());
        $group = $this->fetchGroup();
        foreach (['image', 'link', 'link_text'] as $field) {
            self::assertStringContainsString('tt_content:starter_teaser_' . $field, $group['non_exclude_fields']);
        }
    }

    #[Test]
    public function permissionsAdministratorsChangeStayAsTheyAre(): void
    {
        $this->runCommand('project:setup');
        $this->getConnectionPool()->getConnectionForTable('be_groups')
            ->update('be_groups', ['title' => 'Redaktion', 'explicit_allowdeny' => 'tt_content:CType:text,tt_content:CType:html'], ['title' => 'Editor']);

        $output = $this->runCommand('project:setup');

        self::assertStringContainsString('0 permissions added', $output, 'The group was not found after somebody renamed it');
        self::assertSame('tt_content:CType:text,tt_content:CType:html', $this->fetchGroup('Redaktion')['explicit_allowdeny']);
        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable('be_groups')->count('*', 'be_groups', []));
    }

    #[Test]
    public function tableWithoutDecisionIsNamed(): void
    {
        $this->runCommand('project:setup');
        // As if somebody had added this record type to a package.
        $this->get(ContentBlockRegistry::class)->register(LoadedContentBlock::fromArray([
            'name' => 'starter/customer',
            'yaml' => ['table' => 'starter_customer', 'typeName' => '1'],
        ]));

        $output = $this->runCommand('project:setup');

        self::assertStringContainsString('TODO Editors have no access to table "starter_customer"', $output);
        self::assertStringNotContainsString('starter_customer', $this->fetchGroup()['tables_select']);
    }

    #[Test]
    public function failedImportLeavesNothingBehind(): void
    {
        $this->runCommand('project:setup');
        $count = fn(string $table): int => $this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, []);
        $before = [$count('pages'), $count('tt_content'), $count('sys_file_reference')];
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = Failure::class;

        try {
            $this->runCommand('project:setup', ['--example' => true]);
            self::fail('The import must report the error');
        } catch (\RuntimeException $error) {
            self::assertSame('This element cannot be saved', $error->getMessage());
        } finally {
            array_pop($GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']);
        }

        self::assertSame($before, [$count('pages'), $count('tt_content'), $count('sys_file_reference')]);
        self::assertStringContainsString('Created: ', $this->runCommand('project:setup', ['--example' => true]));
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchGroup(string $title = 'Editor'): array
    {
        $group = $this->getConnectionPool()->getConnectionForTable('be_groups')->select(['*'], 'be_groups', ['title' => $title])->fetchAssociative();
        self::assertIsArray($group);
        return $group;
    }
}
