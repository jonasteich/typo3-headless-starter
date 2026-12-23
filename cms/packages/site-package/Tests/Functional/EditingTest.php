<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Exception\AccessDeniedException;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\ContentBlocks\Definition\ContentType\ContentType;
use TYPO3\CMS\ContentBlocks\Definition\TableDefinitionCollection;
use TYPO3\CMS\ContentBlocks\Registry\ContentBlockRegistry;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * What editors do in the backend with every type of element, page and record. Example pages do not show
 * errors there: they are written without a form.
 */
// The forms contain deprecated labels of the Core and of Content Blocks.
#[IgnoreDeprecations]
final class EditingTest extends SiteTestCase
{
    private const int FOLDER = 254;

    /** What one save changes without being asked. */
    private const array FIELDS_THAT_CHANGE = ['tstamp', 'SYS_LASTCHANGED', 'l10n_diffsource', 'l18n_diffsource', 'l10n_state'];

    /** @var list<string> */
    private array $problems = [];
    private int $counter = 0;

    /**
     * @return iterable<string, array{bool}>
     */
    public static function users(): iterable
    {
        yield 'editor' => [false];
        yield 'admin' => [true];
    }

    #[Test]
    #[DataProvider('users')]
    public function savingKeepsTypeAndValues(bool $isAdmin): void
    {
        $this->logIn($isAdmin);
        $places = $this->createPlaces();
        foreach ($this->findElementTypes() as $type) {
            $this->tryRecord('tt_content', $type, $places);
        }
        foreach ($this->findPageTypes() as $type) {
            $this->tryRecord('pages', $type, [[1, []]]);
        }
        $folder = $this->createPage(['doktype' => self::FOLDER]);
        foreach ($this->findRecordTables() as $table) {
            if (!$isAdmin && !$GLOBALS['BE_USER']->check('tables_modify', $table)) {
                continue;
            }
            foreach ($this->findTypes($table) as $type) {
                $this->tryRecord($table, $type, [[($GLOBALS['TCA'][$table]['ctrl']['rootLevel'] ?? 0) === 1 ? 0 : $folder, []]]);
            }
        }
        $this->assertNoProblems('Editors lose data when they save in the backend');
    }

    #[Test]
    public function editorsCanChangeEverythingInTheExamples(): void
    {
        $this->logIn(false);
        foreach (['pages', 'tt_content', ...$this->findRecordTables()] as $table) {
            foreach ($this->getConnectionPool()->getConnectionForTable($table)->select(['*'], $table)->fetchAllAssociative() as $row) {
                // The form of a translation shows fields without translation as text.
                if (($row[$GLOBALS['TCA'][$table]['ctrl']['languageField'] ?? ''] ?? 0) > 0) {
                    continue;
                }
                try {
                    $form = $this->open($table, (int)$row['uid']);
                } catch (AccessDeniedException $error) {
                    $this->problems[] = $table . ': ' . $error->getMessage();
                    continue;
                }
                foreach (array_diff($this->findFilledFields($table, $row), array_keys($form->values)) as $field) {
                    $this->problems[] = sprintf('%s "%s": "%s"', $table, $form->type, $field);
                }
            }
        }
        $this->problems = array_values(array_unique($this->problems));
        $this->assertNoProblems('The examples fill fields that are not in the form of editors, so nobody can create such content. Add them to config.yaml of the content block, or to the permissions of the group "Editor"');
    }

    #[Test]
    public function elementsWithoutAnyInputDoNotBreakThePage(): void
    {
        $this->logIn(true);
        $places = $this->createPlaces();
        foreach ($this->findElementTypes() as $type) {
            $form = $this->openNew('tt_content', $type, $places);
            if ($form === null) {
                continue;
            }
            $uid = $this->save(['tt_content' => [$form->uid => $form->values]])[$form->uid];
            $row = $this->fetchRow('tt_content', $uid);
            $path = $this->fetchRow('pages', (int)$row['pid'])['slug'];
            try {
                $elements = array_merge(...array_values($this->fetchJson($path)['content']));
                self::assertContains([$uid, $type], array_map(static fn(array $element): array => [$element['id'], $element['type']], $elements), 'The element is missing in the JSON');
            } catch (\Throwable $error) {
                $this->problems[] = sprintf('"%s": %s', $type, $error->getMessage());
            }
            $this->process([], ['tt_content' => [$uid => ['delete' => 1]]]);
        }
        $this->assertNoProblems('Editors break a page when they add an element and save it without filling anything');
    }

    #[Test]
    public function settingsOfTranslationsFollowTheOriginal(): void
    {
        $definitions = $this->get(TableDefinitionCollection::class);
        foreach (['tt_content', 'pages', ...$this->findRecordTables()] as $table) {
            if (!isset($GLOBALS['TCA'][$table]['ctrl']['languageField'])) {
                continue;
            }
            $fields = $GLOBALS['TCA'][$table]['columns'];
            if (in_array($table, ['tt_content', 'pages'], true)) {
                // Fields of the Core are not a decision of this project.
                $fields = !$definitions->hasTable($table) ? [] : array_filter(
                    $fields,
                    static fn(string $name): bool => $definitions->getTable($table)->tcaFieldDefinitionCollection->hasField($name)
                        && !$definitions->getTable($table)->tcaFieldDefinitionCollection->getField($name)->useExistingField,
                    ARRAY_FILTER_USE_KEY,
                );
            }
            foreach (array_diff_key($fields, array_flip($this->findSystemFields($table))) as $name => $column) {
                $isSetting = in_array($column['config']['type'], ['select', 'radio', 'check', 'number', 'datetime', 'file'], true);
                if ($isSetting && empty($column['l10n_mode']) && empty($column['config']['behaviour']['allowLanguageSynchronization'])) {
                    $this->problems[] = $table . ': ' . $name;
                }
            }
        }
        $this->assertNoProblems('Translations keep the old value of these fields when somebody changes the original. Add "l10n_mode: exclude" if the value is the same in every language, or "behaviour: { allowLanguageSynchronization: true }" if a translation can have its own');
    }

    private function assertNoProblems(string $message): void
    {
        if ($this->problems !== []) {
            self::fail($message . ":\n- " . implode("\n- ", $this->problems));
        }
    }

    /**
     * Creates a record, saves it again without a change, and does the same with its translations.
     *
     * @param list<array{int, array<string, int>}> $places page and default values
     */
    private function tryRecord(string $table, string $type, array $places): void
    {
        $name = $table . (isset($GLOBALS['TCA'][$table]['ctrl']['type']) ? ' "' . $type . '"' : '');
        try {
            $form = $this->openNew($table, $type, $places);
            if ($form === null) {
                $this->problems[] = $name . ': the form for a new record does not offer this type. The browser sends the first one of the list, and the record becomes something else. Look for what shortens the list: TSconfig, a backend layout, or a site set with the name of a content block';
                return;
            }
            $data = [];
            $samples = $this->fillForm($table, $form, $data);
            $uids = $this->save($data);
            $uid = $uids[$form->uid];
            $row = $this->fetchRow($table, $uid);
            foreach ($samples as $field => $sample) {
                if (!$this->isStored($sample, $row[$field], $form->columns[$field]['config'])) {
                    $this->problems[] = sprintf('%s: "%s" was saved as "%s" in field "%s"', $name, $sample, $row[$field], $field);
                }
            }
            foreach ($data as $savedTable => $records) {
                foreach ($savedTable === 'sys_file_reference' ? [] : array_keys($records) as $id) {
                    $this->saveAgain($savedTable, $uids[$id], $savedTable === $table ? $name : $name . ' > ' . $savedTable);
                }
            }
            if (!isset($GLOBALS['TCA'][$table]['ctrl']['languageField'])) {
                return;
            }
            foreach ($this->findTranslations() as $language) {
                $translation = $this->localize($table, $uid, $language);
                $translated = $this->fetchRow($table, $translation);
                foreach (array_keys($samples) as $field) {
                    // The Core leaves fields of translated pages empty unless their "l10n_mode" says something else.
                    $isCopied = $table !== 'pages' || !empty($GLOBALS['TCA'][$table]['columns'][$field]['l10n_mode']);
                    if ($isCopied && in_array($translated[$field], [null, '', 0, '0'], true)) {
                        $this->problems[] = sprintf('%s: field "%s" is empty in the translation to language %d', $name, $field, $language);
                    }
                }
                $this->saveAgain($table, $translation, $name . ' in language ' . $language);
            }
        } catch (AccessDeniedException|AssertionFailedError $error) {
            $this->problems[] = $name . ': ' . $error->getMessage();
        }
    }

    /**
     * Opens the form, sends it without a change, and compares the records.
     */
    private function saveAgain(string $table, int $uid, string $name): void
    {
        $before = $this->fetchRow($table, $uid);
        $form = $this->open($table, $uid);
        $this->save([$table => [$uid => $form->values]]);
        $after = $this->fetchRow($table, $uid);
        foreach (array_diff_key($before, array_flip(self::FIELDS_THAT_CHANGE)) as $field => $value) {
            if ((string)$value !== (string)$after[$field]) {
                $this->problems[] = sprintf('%s: opening and saving the form turns "%s" into "%s" in field "%s"', $name, $value, $after[$field], $field);
            }
        }
    }

    /**
     * Adds a value for every field of the form, and new records for its collections and files.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @return array<string, string>
     */
    private function fillForm(string $table, BackendForm $form, array &$data): array
    {
        $samples = [];
        $data[$table][$form->uid] = $form->values;
        foreach (array_diff(array_keys($form->values), $this->findSystemFields($table)) as $field) {
            $config = $form->columns[$field]['config'];
            $sample = match ($config['type']) {
                'inline' => $this->createChild($config['foreign_table'], (int)$form->values['pid'], $data),
                'file' => $this->createFileReference($config, (int)$form->values['pid'], $data),
                default => $this->createSample($config),
            };
            if ($sample !== null) {
                $samples[$field] = $data[$table][$form->uid][$field] = $sample;
            }
        }
        return $samples;
    }

    /**
     * @param array<string, mixed> $config
     * @return string|null null if only the project knows a valid value
     */
    private function createSample(array $config): ?string
    {
        $items = array_diff(array_map(strval(...), array_column($config['items'] ?? [], 'value')), ['', '0', '-1', '--div--']);
        return match ($config['type']) {
            'input', 'text' => $this->createText($config),
            'number' => (string)($config['range']['upper'] ?? max(1, (int)($config['range']['lower'] ?? 1))),
            'check' => '1',
            'select', 'radio', 'category' => $items === [] ? null : end($items),
            'link' => $this->createLink($config['allowedTypes'] ?? ['*']),
            'datetime' => '2030-01-02T03:04:00',
            'email' => 'editor@example.com',
            'color' => '#00ff00',
            'group' => $this->findRecord($config['allowed'] ?? ''),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createText(array $config): ?string
    {
        $checks = GeneralUtility::trimExplode(',', $config['eval'] ?? '', true);
        if (array_diff($checks, ['trim', 'nospace', 'lower', 'null', 'unique', 'uniqueInPid', 'uniqueInSite']) !== []) {
            return null;
        }
        $text = str_pad('test' . ++$this->counter, (int)($config['min'] ?? 0), 'x');
        if (!empty($config['enableRichtext'])) {
            return '<p>' . $text . '</p>';
        }
        return isset($config['max']) ? substr($text, 0, (int)$config['max']) : $text;
    }

    /**
     * @param list<string> $types
     */
    private function createLink(array $types): ?string
    {
        $links = ['page' => 't3://page?uid=1', 'url' => 'https://example.com', 'email' => 'mailto:editor@example.com', 'telephone' => 'tel:+49123456', 'file' => 't3://file?uid=1'];
        return in_array('*', $types, true) ? $links['page'] : (array_values(array_intersect_key($links, array_flip($types)))[0] ?? null);
    }

    private function findRecord(string $tables): ?string
    {
        $table = $tables === '*' ? 'pages' : GeneralUtility::trimExplode(',', $tables)[0];
        if (!isset($GLOBALS['TCA'][$table])) {
            return null;
        }
        $uid = $this->getConnectionPool()->getConnectionForTable($table)->select(['uid'], $table, [], [], ['uid' => 'ASC'], 1)->fetchOne();
        return $uid === false ? null : $table . '_' . $uid;
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function createChild(string $table, int $pid, array &$data): ?string
    {
        // Collections can contain themselves.
        if (isset($data[$table])) {
            return null;
        }
        $form = $this->open($table, $pid, []);
        $this->fillForm($table, $form, $data);
        return (string)$form->uid;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function createFileReference(array $config, int $pid, array &$data): ?string
    {
        $allowed = is_array($config['allowed'] ?? '') ? $config['allowed'] : GeneralUtility::trimExplode(',', $config['allowed'] ?? '', true);
        if ($allowed !== [] && array_intersect($allowed, ['png', '*', 'common-image-types', 'common-media-types']) === []) {
            return null;
        }
        $id = 'NEWfile' . ++$this->counter;
        // The image of the examples.
        $data['sys_file_reference'][$id] = ['pid' => $pid, 'uid_local' => 'sys_file_1'];
        return $id;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function isStored(string $sample, mixed $stored, array $config): bool
    {
        return match ($config['type']) {
            'inline', 'file', 'category', 'group', 'datetime' => !in_array($stored, [null, '', 0, '0'], true),
            'select' => isset($config['MM']) ? (int)$stored > 0 : (string)$stored === $sample,
            'number' => (float)$stored === (float)$sample,
            default => (string)$stored === $sample,
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private function findFilledFields(string $table, array $row): array
    {
        $fields = [];
        foreach (array_diff_key($GLOBALS['TCA'][$table]['columns'], array_flip($this->findSystemFields($table))) as $field => $column) {
            $isDefault = in_array($row[$field] ?? null, [null, '', 0, '0', $column['config']['default'] ?? null], false);
            if (!$isDefault && !in_array($column['config']['type'], ['none', 'passthrough', 'language'], true) && empty($column['config']['readOnly'])) {
                $fields[] = $field;
            }
        }
        return $fields;
    }

    /**
     * @return list<string> fields with a meaning for TYPO3 itself
     */
    private function findSystemFields(string $table): array
    {
        $control = $GLOBALS['TCA'][$table]['ctrl'];
        $names = array_map(static fn(string $key): string => (string)($control[$key] ?? ''), ['type', 'languageField', 'transOrigPointerField', 'translationSource', 'editlock', 'sortby']);
        return ['pid', 'colPos', 'is_siteroot', 'TSconfig', ...$names, ...array_values($control['enablecolumns'] ?? [])];
    }

    /**
     * @param list<array{int, array<string, int>}> $places
     */
    private function openNew(string $table, string $type, array $places): ?BackendForm
    {
        $typeField = $GLOBALS['TCA'][$table]['ctrl']['type'] ?? null;
        foreach ($places as [$pid, $defaults]) {
            $form = $this->open($table, $pid, $typeField === null ? $defaults : [$typeField => $type] + $defaults);
            if ($typeField === null || (string)($form->values[$typeField] ?? $type) === $type) {
                return $form;
            }
        }
        return null;
    }

    /**
     * @param array<string, int|string>|null $defaults for a new record on the page $uid
     */
    private function open(string $table, int $uid, ?array $defaults = null): BackendForm
    {
        $request = (new ServerRequest(self::CMS . '/typo3/record/edit', 'GET'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/record/edit', ['_identifier' => 'record_edit', 'packageName' => 'typo3/cms-backend']));
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        try {
            return BackendForm::open($this->get(FormDataCompiler::class), $this->get(TcaDatabaseRecord::class), $this->get(NodeFactory::class), $request, $table, $uid, $defaults);
        } finally {
            unset($GLOBALS['TYPO3_REQUEST']);
        }
    }

    /**
     * As "typo3 backend:user:create" does it: the DataHandler adds the default permissions for files.
     */
    private function logIn(bool $isAdmin): void
    {
        Bootstrap::initializeBackendAuthentication();
        $user = $this->save(['be_users' => ['NEW1' => ['pid' => 0, 'disable' => 0, 'username' => 'tester', 'password' => 'Test-1234', 'admin' => (int)$isAdmin, 'usergroup' => $isAdmin ? '' : '1']]])['NEW1'];
        $this->setUpBackendUser($user);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @return array<int|string, int>
     */
    private function save(array $data): array
    {
        return array_map(intval(...), $this->process($data, [])->substNEWwithIDs);
    }

    private function localize(string $table, int $uid, int $language): int
    {
        return (int)$this->process([], [$table => [$uid => ['localize' => $language]]])->copyMappingArray_merged[$table][$uid];
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int, array<string, mixed>>> $commands
     */
    private function process(array $data, array $commands): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        if ($dataHandler->errorLog !== []) {
            self::fail(implode('; ', $dataHandler->errorLog));
        }
        return $dataHandler;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchRow(string $table, int $uid): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        // New pages and translations are hidden.
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('uid', $uid))->executeQuery()->fetchAssociative();
        self::assertIsArray($row, sprintf('Record %d in table "%s"', $uid, $table));
        return $row;
    }

    /**
     * @param array<string, int|string> $values
     */
    private function createPage(array $values): int
    {
        $uid = $this->save(['pages' => ['NEW1' => ['pid' => 1, 'title' => 'Page ' . ++$this->counter, 'hidden' => 0] + $values]])['NEW1'];
        foreach ($this->findTranslations() as $language) {
            $this->localize('pages', $uid, $language);
        }
        return $uid;
    }

    /**
     * @return list<int>
     */
    private function findTranslations(): array
    {
        $languages = array_keys($this->get(SiteFinder::class)->getSiteByPageId(1)->getAllLanguages());
        return array_values(array_filter($languages));
    }

    /**
     * Every column of every backend layout, because each one can restrict the elements.
     *
     * @return list<array{int, array<string, int>}>
     */
    private function createPlaces(): array
    {
        $places = [];
        foreach (array_keys(BackendUtility::getPagesTSconfig(1)['mod.']['web_layout.']['BackendLayouts.'] ?? []) as $layout) {
            $page = $this->createPage(['backend_layout' => 'pagets__' . rtrim((string)$layout, '.')]);
            foreach ($this->get(BackendLayoutView::class)->getSelectedBackendLayout($page)['__colPosList'] ?? [] as $column) {
                $places[] = [$page, ['colPos' => (int)$column]];
            }
        }
        self::assertNotEmpty($places);
        return $places;
    }

    /**
     * @return list<string>
     */
    private function findElementTypes(): array
    {
        $removed = BackendUtility::getPagesTSconfig(1)['TCEFORM.']['tt_content.']['CType.']['removeItems'] ?? '';
        $types = array_diff($this->findTypes('tt_content'), GeneralUtility::trimExplode(',', $removed, true));
        return array_values(array_filter($types, static fn(string $type): bool => $GLOBALS['BE_USER']->checkAuthMode('tt_content', 'CType', $type)));
    }

    /**
     * @return list<string>
     */
    private function findPageTypes(): array
    {
        return array_values(array_filter($this->findTypes('pages'), static fn(string $type): bool => $GLOBALS['BE_USER']->isAdmin() || $GLOBALS['BE_USER']->check('pagetypes_select', $type)));
    }

    /**
     * @return list<string> one without a name if the table has no types
     */
    private function findTypes(string $table): array
    {
        $field = $GLOBALS['TCA'][$table]['ctrl']['type'] ?? '';
        $items = $GLOBALS['TCA'][$table]['columns'][$field]['config']['items'] ?? [];
        return $items === [] ? ['0'] : array_values(array_filter(array_map(strval(...), array_column($items, 'value')), static fn(string $value): bool => $value !== '--div--'));
    }

    /**
     * @return list<string> tables of this project with records of their own
     */
    private function findRecordTables(): array
    {
        $tables = array_map(static fn(string $file): string => basename($file, '.php'), glob(dirname(__DIR__, 3) . '/*/Configuration/TCA/*.php') ?: []);
        foreach ($this->get(ContentBlockRegistry::class)->getAll() as $contentBlock) {
            if ($contentBlock->getContentType() === ContentType::RECORD_TYPE) {
                $tables[] = $contentBlock->getYaml()['table'];
            }
        }
        return array_values(array_unique($tables));
    }
}
