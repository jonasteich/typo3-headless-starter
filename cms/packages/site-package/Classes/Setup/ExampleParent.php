<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Where a class with example content creates its pages.
 */
final readonly class ExampleParent
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private SiteFinder $siteFinder,
    ) {}

    /**
     * @return int|null uid of the homepage, or null if the page already exists
     */
    public function findForNewPage(string $slug): ?int
    {
        $pages = $this->connectionPool->getConnectionForTable('pages')->count('*', 'pages', ['slug' => $slug, 'deleted' => 0]);
        return $pages > 0 ? null : $this->siteFinder->getSiteByIdentifier('main')->getRootPageId();
    }
}
