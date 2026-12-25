<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;

/**
 * Tests decide what time it is. Otherwise they pass today and fail tomorrow, or on the last day of a month.
 */
final class ClockTest extends SiteTestCase
{
    #[Test]
    public function recordsAreCreatedAtTheTimeOfTheTests(): void
    {
        $created = $this->getConnectionPool()->getConnectionForTable('pages')->select(['crdate'], 'pages', ['slug' => '/beispiele'])->fetchOne();

        self::assertSame(self::NOW, date('Y-m-d H:i:s', (int)$created));
    }

    #[Test]
    public function pageAppearsAndEndsOnTime(): void
    {
        $now = (int)strtotime(self::NOW);
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            ['starttime' => $now + 3600, 'endtime' => $now + 7200],
            ['slug' => '/beispiele'],
        );

        $this->fetchJson('/beispiele', 404);
        $this->travelTo($now + 3660);
        $this->fetchJson('/beispiele');
        $this->travelTo($now + 7260);
        $this->fetchJson('/beispiele', 404);
    }
}
