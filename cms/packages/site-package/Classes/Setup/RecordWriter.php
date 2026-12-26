<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Writes through the DataHandler, so slugs, history and reference index are the same as for editors,
 * and turns what it only logs or ignores into an exception.
 */
final readonly class RecordWriter
{
    private const array FIELDS_WITHOUT_TCA = ['pid', 'perms_userid', 'perms_groupid', 'perms_user', 'perms_group', 'perms_everybody'];

    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $schemaFactory,
    ) {}

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @return array<string, int> uids by placeholder
     */
    public function write(array $data): array
    {
        $this->assertFieldsAreInForm($data);
        return array_map(intval(...), $this->process($data, [])->substNEWwithIDs);
    }

    /**
     * @return int uid of the translation
     */
    public function localize(string $table, int $uid, int $languageId): int
    {
        $dataHandler = $this->process([], [$table => [$uid => ['localize' => $languageId]]]);
        return (int)$dataHandler->copyMappingArray_merged[$table][$uid];
    }

    /**
     * localize() also translates the records inside of an element, such as images and the entries of a collection.
     *
     * @return int uid of the translation of one of them
     */
    public function findTranslation(string $table, int $uid, int $languageId): int
    {
        $language = $this->schemaFactory->get($table)->getCapability(TcaSchemaCapability::Language);
        $query = $this->connectionPool->getQueryBuilderForTable($table);
        // Translations start hidden.
        $query->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $translation = $query->select('uid')->from($table)->where(
            $query->expr()->eq($language->getTranslationOriginPointerField()->getName(), $uid),
            $query->expr()->eq($language->getLanguageField()->getName(), $languageId),
        )->executeQuery()->fetchOne();
        return is_numeric($translation) ? (int)$translation : throw new \RuntimeException(sprintf('Record %d of "%s" has no translation', $uid, $table), 1798000009);
    }

    public function delete(string $table, int $uid): void
    {
        $this->process([], [$table => [$uid => ['delete' => 1]]]);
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
            throw new \RuntimeException(implode("\n", $dataHandler->errorLog), 1798000002);
        }
        return $dataHandler;
    }

    /**
     * The DataHandler skips unknown fields without a word, and fills fields the form of this type does not
     * have. Then the website shows something editors can neither create nor change.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function assertFieldsAreInForm(array $data): void
    {
        foreach ($data as $table => $records) {
            $schema = $this->schemaFactory->get($table);
            foreach ($records as $id => $record) {
                $type = $this->findType($schema, $id, $record);
                $form = $type !== null && $schema->hasSubSchema($type) ? $schema->getSubSchema($type) : $schema;
                $ignored = [...self::FIELDS_WITHOUT_TCA, ...$this->getTranslationFields($schema)];
                foreach (array_diff(array_keys($record), $ignored) as $field) {
                    if (!$schema->hasField($field)) {
                        throw new \InvalidArgumentException(sprintf('Field "%s" does not exist in table "%s"', $field, $table), 1798000006);
                    }
                    if (!$form->hasField($field)) {
                        throw new \InvalidArgumentException(sprintf('Field "%s" is not in the form of type "%s" in table "%s", so editors cannot fill it. Add it to the type first: in a content block with "useExistingField: true".', $field, $type, $table), 1798000008);
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $record
     */
    private function findType(TcaSchema $schema, int|string $id, array $record): ?string
    {
        // In sys_file_reference the type of the file decides, which is in another table.
        if (!$schema->supportsSubSchema() || $schema->getSubSchemaTypeInformation()->isPointerToForeignFieldInForeignSchema()) {
            return null;
        }
        $typeField = $schema->getSubSchemaTypeInformation()->getFieldName();
        if (isset($record[$typeField])) {
            return (string)$record[$typeField];
        }
        // A translation has the type of its original.
        $origin = $schema->isLanguageAware() ? $record[$schema->getCapability(TcaSchemaCapability::Language)->getTranslationOriginPointerField()->getName()] ?? 0 : 0;
        $uid = is_int($id) ? $id : (int)$origin;
        $query = $this->connectionPool->getQueryBuilderForTable($schema->getName());
        // The record may be hidden.
        $query->getRestrictions()->removeAll();
        $type = $query->select($typeField)->from($schema->getName())->where($query->expr()->eq('uid', $uid))->executeQuery()->fetchOne();
        return (string)($type === false ? $schema->getField($typeField)->getDefaultValue() : $type);
    }

    /**
     * @return list<string>
     */
    private function getTranslationFields(TcaSchema $schema): array
    {
        if (!$schema->isLanguageAware()) {
            return [];
        }
        $language = $schema->getCapability(TcaSchemaCapability::Language);
        return [$language->getLanguageField()->getName(), $language->getTranslationOriginPointerField()->getName()];
    }
}
