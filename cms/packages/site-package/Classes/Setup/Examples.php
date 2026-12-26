<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Registry;

/**
 * The example content of all packages. Remembers which pages it has created, so it can renew them.
 */
final readonly class Examples
{
    private const string REGISTRY_NAMESPACE = 'site_package';
    private const string REGISTRY_KEY = 'examplePages';

    /**
     * @param iterable<ExampleContent> $contents
     */
    public function __construct(
        #[AutowireIterator(ExampleContent::TAG)]
        private iterable $contents,
        private ConnectionPool $connectionPool,
        private Registry $registry,
        private RecordWriter $writer,
    ) {}

    /**
     * @return array<class-string<ExampleContent>, bool> whether it was created, false if it already exists
     */
    public function create(): array
    {
        $created = [];
        foreach ($this->contents as $content) {
            $before = $this->findPages();
            // All or nothing: the next run would take half of the pages for all of them.
            $created[$content::class] = $this->connectionPool->getConnectionForTable('pages')->transactional($content->create(...));
            $this->registry->set(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, [...$this->findCreatedPages(), ...array_diff($this->findPages(), $before)]);
        }
        return $created;
    }

    /**
     * Creates the examples again after a change in their class. Only deletes the pages create() has made, with
     * everything on them, and no page of an editor.
     *
     * @return array<class-string<ExampleContent>, bool> false if the content exists, but is older than this list of pages
     */
    public function renew(): array
    {
        // Pages below others come first, they are newer.
        foreach (array_reverse($this->findCreatedPages()) as $uid) {
            $this->writer->delete('pages', $uid);
        }
        return $this->create();
    }

    /**
     * @return list<int>
     */
    private function findCreatedPages(): array
    {
        return array_values(array_intersect($this->findPages(), $this->registry->get(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, [])));
    }

    /**
     * @return list<int> without translations, which the DataHandler deletes together with their page
     */
    private function findPages(): array
    {
        $query = $this->connectionPool->getQueryBuilderForTable('pages');
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        return array_map(intval(...), $query->select('uid')->from('pages')
            ->where($query->expr()->eq('sys_language_uid', 0))
            ->orderBy('uid')
            ->executeQuery()->fetchFirstColumn());
    }
}
