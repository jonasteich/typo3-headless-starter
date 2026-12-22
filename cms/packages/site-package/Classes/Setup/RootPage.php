<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;

final readonly class RootPage
{
    private const int ENGLISH = 1;

    public function __construct(
        private ConnectionPool $connectionPool,
        private RecordWriter $writer,
        private SiteFinder $siteFinder,
    ) {}

    public function create(): bool
    {
        if ($this->connectionPool->getConnectionForTable('pages')->count('*', 'pages', []) > 0) {
            return false;
        }
        $uid = $this->writer->write(['pages' => ['NEW1' => [
            'pid' => 0,
            'title' => 'Startseite',
            'slug' => '/',
            'doktype' => 1,
            'is_siteroot' => 1,
            'hidden' => 0,
            'backend_layout' => 'pagets__default',
            'backend_layout_next_level' => 'pagets__default',
            // Page TSconfig of the site set does not apply yet, because the site has no page.
            'perms_groupid' => 1,
            'perms_group' => 27,
        ]]])['NEW1'];
        if ($uid !== $this->siteFinder->getSiteByIdentifier('main')->getRootPageId()) {
            throw new \RuntimeException(sprintf('The homepage got uid %d, adjust rootPageId in config/sites/main/config.yaml', $uid), 1798000003);
        }
        $this->writer->write(['pages' => ['NEW1' => [
            'pid' => 0,
            'l10n_parent' => $uid,
            'sys_language_uid' => self::ENGLISH,
            'title' => 'Home',
            'slug' => '/',
            'hidden' => 0,
        ]]]);
        return true;
    }
}
