<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\ContentBlocks\Definition\ContentType\ContentType;
use TYPO3\CMS\ContentBlocks\Definition\TableDefinitionCollection;
use TYPO3\CMS\ContentBlocks\Registry\ContentBlockRegistry;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * What editors may use. Elements and page types made with Content Blocks, together with their collections,
 * are content and need no decision. A table of its own may hold personal data, so Configuration/Editors.yaml
 * of any package has to list it, either in "tables" or in "restrictedTables".
 */
final readonly class EditorAccess
{
    /** @var array{tables: list<string>, restrictedTables: list<string>, contentTypes: list<string>} */
    private array $decisions;

    public function __construct(
        private ContentBlockRegistry $contentBlocks,
        private TableDefinitionCollection $definitions,
        private PackageManager $packageManager,
        private SiteFinder $siteFinder,
        private TcaSchemaFactory $schemaFactory,
    ) {
        $this->decisions = $this->loadDecisions();
    }

    /**
     * @return array<string, list<string>> values by field of "be_groups"
     */
    public function getPermissions(): array
    {
        $tables = $this->findTables();
        $permissions = [
            'explicit_allowdeny' => array_map(static fn(string $type): string => 'tt_content:CType:' . $type, $this->findContentTypes()),
            'pagetypes_select' => $this->findTypes(ContentType::PAGE_TYPE),
            'non_exclude_fields' => $this->findExcludeFields($tables),
            'tables_select' => $tables,
            'tables_modify' => $tables,
        ];
        // With EXT:workspaces the Core allows no group to edit the live website.
        if ($this->packageManager->isPackageActive('workspaces')) {
            $permissions['workspace_perms'] = ['1'];
        }
        return $permissions;
    }

    /**
     * @param list<string> $accessibleTables
     * @param list<string> $allowedTypes
     * @return list<string>
     */
    public function findOpenDecisions(array $accessibleTables, array $allowedTypes): array
    {
        $decided = [...$this->decisions['tables'], ...$this->decisions['restrictedTables']];
        $messages = [];
        foreach (array_diff($this->findRecordTables(), $decided) as $table) {
            $messages[] = sprintf('Editors have no access to table "%s". Add it to Configuration/Editors.yaml of its package: to "tables" if every editor may read and change it, otherwise (personal data, other role) to "restrictedTables".', $table);
        }
        foreach (array_intersect($this->decisions['restrictedTables'], $accessibleTables) as $table) {
            $messages[] = sprintf('Table "%s" is restricted, but the group "%s" has access to it. Remove the permission in the backend.', $table, EditorPermissions::GROUP);
        }
        foreach ($decided as $table) {
            if (!$this->schemaFactory->has($table)) {
                $messages[] = sprintf('Table "%s" in Configuration/Editors.yaml does not exist.', $table);
            }
        }
        foreach (array_diff($this->findSelectableTypes(), $this->findContentTypes()) as $type) {
            if (!in_array('tt_content:CType:' . $type, $allowedTypes, true)) {
                $messages[] = sprintf('Editors cannot use the element "%s". Add it to "contentTypes" in Configuration/Editors.yaml, or remove it for everyone in content-types.tsconfig.', $type);
            }
        }
        return $messages;
    }

    /**
     * @return array{tables: list<string>, restrictedTables: list<string>, contentTypes: list<string>}
     */
    private function loadDecisions(): array
    {
        $decisions = ['tables' => [], 'restrictedTables' => [], 'contentTypes' => []];
        foreach ($this->packageManager->getActivePackages() as $package) {
            $file = $package->getPackagePath() . 'Configuration/Editors.yaml';
            if (!is_file($file)) {
                continue;
            }
            foreach ((array)Yaml::parseFile($file) as $key => $values) {
                if (!isset($decisions[$key])) {
                    throw new \InvalidArgumentException(sprintf('Unknown key "%s" in %s, use: %s', $key, $file, implode(', ', array_keys($decisions))), 1798000007);
                }
                $decisions[$key] = [...$decisions[$key], ...array_map(strval(...), array_values((array)$values))];
            }
        }
        return $decisions;
    }

    /**
     * @return list<string> elements of this project, and those of the Core it adds for editors
     */
    private function findContentTypes(): array
    {
        return [...$this->findTypes(ContentType::CONTENT_ELEMENT), ...$this->decisions['contentTypes']];
    }

    /**
     * @return list<string>
     */
    private function findTypes(ContentType $contentType): array
    {
        $types = [];
        foreach ($this->contentBlocks->getAll() as $contentBlock) {
            if ($contentBlock->getContentType() === $contentType) {
                $types[] = (string)$contentBlock->getYaml()['typeName'];
            }
        }
        return $types;
    }

    /**
     * @return list<string> released tables and the collections in them, in elements and in page types
     */
    private function findTables(): array
    {
        $tables = array_values(array_filter(
            array_diff($this->decisions['tables'], $this->decisions['restrictedTables']),
            $this->schemaFactory->has(...),
        ));
        $excluded = [...$this->findRecordTables(), ...$this->decisions['restrictedTables']];
        // Collections can contain further ones, so the list grows while it is read.
        $queue = ['tt_content', 'pages', ...$tables];
        while ($queue !== []) {
            $table = array_shift($queue);
            foreach ($this->findOwnFields($table) as $field) {
                $collection = $field->isType(TableColumnType::INLINE) ? (string)($field->getConfiguration()['foreign_table'] ?? '') : '';
                if ($this->definitions->hasTable($collection) && !in_array($collection, [...$tables, ...$excluded], true)) {
                    $tables[] = $queue[] = $collection;
                }
            }
        }
        return $tables;
    }

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    private function findExcludeFields(array $tables): array
    {
        $names = [];
        foreach (['tt_content', 'pages', ...$tables] as $table) {
            foreach ($this->findOwnFields($table) as $field) {
                if ($field->supportsAccessControl()) {
                    $names[] = $table . ':' . $field->getName();
                }
            }
        }
        return $names;
    }

    /**
     * @return list<FieldTypeInterface> of tables of the Core only what the YAML of a content block names
     */
    private function findOwnFields(string $table): array
    {
        $isShared = in_array($table, ['tt_content', 'pages'], true);
        $names = $isShared && $this->definitions->hasTable($table) ? $this->definitions->getTable($table)->tcaFieldDefinitionCollection->getKeys() : [];
        $fields = [];
        foreach ($this->schemaFactory->get($table)->getFields() as $name => $field) {
            if (!$isShared || in_array($name, $names, true)) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * @return list<string> tables with records of their own: record types and handwritten TCA of this project
     */
    private function findRecordTables(): array
    {
        $tables = [];
        foreach ($this->contentBlocks->getAll() as $contentBlock) {
            if ($contentBlock->getContentType() === ContentType::RECORD_TYPE) {
                $tables[] = (string)$contentBlock->getYaml()['table'];
            }
        }
        foreach ($this->packageManager->getActivePackages() as $package) {
            // Composer links packages/* into vendor, everything else is a real folder there.
            if (str_contains((string)realpath($package->getPackagePath()), '/vendor/')) {
                continue;
            }
            foreach (glob($package->getPackagePath() . 'Configuration/TCA/*.php') ?: [] as $file) {
                $tables[] = basename($file, '.php');
            }
        }
        return array_values(array_unique($tables));
    }

    /**
     * @return list<string>
     */
    private function findSelectableTypes(): array
    {
        $rootPageId = $this->siteFinder->getSiteByIdentifier('main')->getRootPageId();
        $removed = BackendUtility::getPagesTSconfig($rootPageId)['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? '';
        return array_values(array_diff(
            array_map(strval(...), array_column($GLOBALS['TCA']['tt_content']['columns']['CType']['config']['items'], 'value')),
            GeneralUtility::trimExplode(',', $removed, true),
        ));
    }
}
