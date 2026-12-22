<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * The Core creates the group "Editor", but does not know the content blocks of this project. Without
 * these permissions a new element works for administrators only.
 */
final readonly class EditorPermissions
{
    public const string GROUP = 'Editor';
    private const string PREFIX = 'starter_';

    public function __construct(
        private ConnectionPool $connectionPool,
        private RecordWriter $writer,
        private TcaSchemaFactory $schemaFactory,
    ) {}

    /**
     * Only adds: permissions administrators set in the backend stay.
     *
     * @return int number of new permissions
     */
    public function grant(): int
    {
        $group = $this->connectionPool->getConnectionForTable('be_groups')
            ->select(['uid', 'explicit_allowdeny', 'non_exclude_fields', 'tables_select', 'tables_modify'], 'be_groups', ['title' => self::GROUP, 'deleted' => 0])
            ->fetchAssociative();
        if ($group === false) {
            throw new \RuntimeException('Run "typo3 setup:begroups:default --groups=Editor" first', 1798000004);
        }

        $tables = $this->findTables();
        $wanted = [
            'explicit_allowdeny' => $this->findContentTypes(),
            'non_exclude_fields' => $this->findFields(['tt_content', ...$tables]),
            'tables_select' => $tables,
            'tables_modify' => $tables,
        ];
        $update = [];
        $added = 0;
        foreach ($wanted as $field => $values) {
            $existing = array_filter(explode(',', (string)$group[$field]));
            $missing = array_diff($values, $existing);
            if ($missing !== []) {
                $update[$field] = implode(',', [...$existing, ...$missing]);
                $added += count($missing);
            }
        }
        if ($update !== []) {
            $this->writer->write(['be_groups' => [(int)$group['uid'] => $update]]);
        }
        return $added;
    }

    /**
     * @return list<string>
     */
    private function findContentTypes(): array
    {
        $types = [];
        foreach ($this->schemaFactory->get('tt_content')->getSubSchemata() as $name => $schema) {
            if (str_starts_with((string)$name, self::PREFIX)) {
                $types[] = 'tt_content:CType:' . $name;
            }
        }
        return $types;
    }

    /**
     * @return list<string> tables of collections and record types
     */
    private function findTables(): array
    {
        return array_values(array_filter($this->schemaFactory->all()->getNames(), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
    }

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    private function findFields(array $tables): array
    {
        $fields = [];
        foreach ($tables as $table) {
            foreach ($this->schemaFactory->get($table)->getFields() as $name => $field) {
                $isOwn = $table !== 'tt_content' || str_starts_with($name, self::PREFIX);
                if ($isOwn && $field->supportsAccessControl()) {
                    $fields[] = $table . ':' . $name;
                }
            }
        }
        return $fields;
    }
}
