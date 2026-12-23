<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Registry;

/**
 * The Core creates the group "Editor", but does not know the content blocks of this project. Without
 * these permissions a new element works for administrators only.
 */
final readonly class EditorPermissions
{
    public const string GROUP = 'Editor';
    private const string REGISTRY_NAMESPACE = 'site_package';
    private const string REGISTRY_KEY = 'editorPermissions';

    public function __construct(
        private ConnectionPool $connectionPool,
        private EditorAccess $access,
        private RecordWriter $writer,
        private Registry $registry,
    ) {}

    /**
     * Grants every permission once and remembers it: what administrators remove later stays removed, what
     * they add stays as well. The group is remembered too, so it can get another name.
     *
     * @return int|null number of new permissions, null without a group
     */
    public function grant(): ?int
    {
        $state = $this->getState();
        $group = $this->findGroup($state['group']);
        if ($group === null) {
            return null;
        }
        $uid = (int)$group['uid'];
        $granted = $uid === $state['group'] ? $state['granted'] : [];

        $update = [];
        $added = 0;
        foreach ($this->access->getPermissions() as $field => $values) {
            $new = array_diff($values, $granted[$field] ?? []);
            if ($new === []) {
                continue;
            }
            $granted[$field] = [...$granted[$field] ?? [], ...array_values($new)];
            $existing = $this->split($group[$field]);
            $missing = array_diff($new, $existing);
            if ($missing !== []) {
                $update[$field] = implode(',', [...$existing, ...$missing]);
                $added += count($missing);
            }
        }
        if ($update !== []) {
            $this->writer->write(['be_groups' => [$uid => $update]]);
        }
        $new = ['group' => $uid, 'granted' => $granted];
        if ($new !== $state) {
            $this->registry->set(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, $new);
        }
        return $added;
    }

    /**
     * @return list<string> what a developer or administrator has to decide
     */
    public function findOpenDecisions(): array
    {
        $group = $this->findGroup($this->getState()['group']);
        if ($group === null) {
            return [sprintf('There is no group "%s", so editors have no permissions. Create it: vendor/bin/typo3 setup:begroups:default --groups=%1$s', self::GROUP)];
        }
        return $this->access->findOpenDecisions(
            $this->split($group['tables_select'] . ',' . $group['tables_modify']),
            $this->split($group['explicit_allowdeny']),
        );
    }

    /**
     * @return array{group: int, granted: array<string, list<string>>}
     */
    private function getState(): array
    {
        return $this->registry->get(self::REGISTRY_NAMESPACE, self::REGISTRY_KEY, ['group' => 0, 'granted' => []]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findGroup(int $uid): ?array
    {
        foreach (['uid' => $uid, 'title' => self::GROUP] as $field => $value) {
            $query = $this->connectionPool->getQueryBuilderForTable('be_groups');
            $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
            $group = $query->select('*')->from('be_groups')
                ->where($query->expr()->eq($field, $query->createNamedParameter($value)))
                ->executeQuery()->fetchAssociative();
            if ($group !== false) {
                return $group;
            }
        }
        return null;
    }

    /**
     * @return list<string>
     */
    private function split(mixed $list): array
    {
        return array_values(array_unique(array_filter(explode(',', (string)$list))));
    }
}
