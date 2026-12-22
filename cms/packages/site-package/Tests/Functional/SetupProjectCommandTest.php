<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;

final class SetupProjectCommandTest extends SiteTestCase
{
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
    public function editorsMayUseEveryContentBlockAndKeepOtherPermissions(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('be_groups');
        $connection->update('be_groups', ['explicit_allowdeny' => 'tt_content:CType:text'], ['title' => 'Editor']);

        $this->runCommand('project:setup');

        $group = $connection->select(['*'], 'be_groups', ['title' => 'Editor'])->fetchAssociative();
        self::assertIsArray($group);
        self::assertSame('tt_content:CType:text,tt_content:CType:starter_teaser', $group['explicit_allowdeny']);
        foreach (['image', 'link', 'link_text'] as $field) {
            self::assertStringContainsString('tt_content:starter_teaser_' . $field, $group['non_exclude_fields']);
        }
    }
}
