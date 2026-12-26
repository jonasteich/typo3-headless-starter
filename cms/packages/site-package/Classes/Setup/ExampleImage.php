<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The image every package can use in its example content.
 */
final readonly class ExampleImage
{
    public function __construct(private StorageRepository $storageRepository) {}

    /**
     * @return int uid of the file, the same for every call
     */
    public function import(): int
    {
        $storage = $this->storageRepository->getDefaultStorage() ?? throw new \RuntimeException('No default file storage', 1798000005);
        $folder = $storage->hasFolder('user_upload') ? $storage->getFolder('user_upload') : $storage->createFolder('user_upload');
        $file = $storage->addFile(
            GeneralUtility::getFileAbsFileName('EXT:site_package/Resources/Private/Example/example.png'),
            $folder,
            'example.png',
            DuplicationBehavior::REPLACE,
            false,
        );
        return $file->getUid();
    }

    /**
     * @param int|string $page uid or placeholder of the page the record with the image is on
     * @return array<string, int|string> a record for sys_file_reference
     */
    public function createReference(int|string $page, string $alternative = 'Farbige Flächen als Platzhalter'): array
    {
        return ['pid' => $page, 'uid_local' => 'sys_file_' . $this->import(), 'alternative' => $alternative];
    }
}
