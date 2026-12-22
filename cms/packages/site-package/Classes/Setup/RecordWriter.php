<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Writes through the DataHandler, so slugs, history and reference index are the same as for editors,
 * and turns what it only logs or ignores into an exception.
 */
final readonly class RecordWriter
{
    private const array FIELDS_WITHOUT_TCA = ['pid', 'perms_userid', 'perms_groupid', 'perms_user', 'perms_group', 'perms_everybody'];

    public function __construct(private TcaSchemaFactory $schemaFactory) {}

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @return array<string, int> uids by placeholder
     */
    public function write(array $data): array
    {
        $this->assertFieldsExist($data);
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
     * The DataHandler skips unknown fields without a word.
     *
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function assertFieldsExist(array $data): void
    {
        foreach ($data as $table => $records) {
            $schema = $this->schemaFactory->get($table);
            foreach ($records as $record) {
                foreach (array_diff(array_keys($record), self::FIELDS_WITHOUT_TCA) as $field) {
                    if (!$schema->hasField($field)) {
                        throw new \InvalidArgumentException(sprintf('Field "%s" does not exist in table "%s"', $field, $table), 1798000006);
                    }
                }
            }
        }
    }
}
