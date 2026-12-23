<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * One page with every content block and one with the elements of the Core. The tests on both sides use
 * them: they show what the website has to be able to display.
 */
final readonly class ExamplePages
{
    private const int ENGLISH = 1;
    private const string SLUG = '/beispiele';

    public function __construct(
        private ConnectionPool $connectionPool,
        private RecordWriter $writer,
        private SiteFinder $siteFinder,
        private StorageRepository $storageRepository,
    ) {}

    public function create(): bool
    {
        if ($this->connectionPool->getConnectionForTable('pages')->count('*', 'pages', ['slug' => self::SLUG, 'deleted' => 0]) > 0) {
            return false;
        }
        $rootPageId = $this->siteFinder->getSiteByIdentifier('main')->getRootPageId();
        // All or nothing: the next run would take half of the pages for all of them.
        $this->connectionPool->getConnectionForTable('pages')->transactional(function () use ($rootPageId): void {
            $image = $this->importImage();
            $examples = $this->createContentBlocks($rootPageId, $image);
            $this->createCoreElements($examples, $image);
        });
        return true;
    }

    /**
     * Every content block with only the required and with all fields, in both languages.
     *
     * @return array<string, int>
     */
    private function createContentBlocks(int $rootPageId, int $image): array
    {
        $uids = $this->writer->write([
            'pages' => ['NEWpage' => [
                'pid' => $rootPageId,
                'title' => 'Beispiele',
                'slug' => self::SLUG,
                // The special characters show whether something is escaped twice.
                'description' => 'Elemente & "Varianten"',
                'hidden' => 0,
            ]],
            'tt_content' => [
                'NEWminimal' => [
                    'pid' => 'NEWpage',
                    'CType' => 'starter_teaser',
                    'header' => 'Teaser nur mit Pflichtfeldern',
                ],
                'NEWfull' => [
                    // Below the previous element, a page uid would put it on top.
                    'pid' => '-NEWminimal',
                    'CType' => 'starter_teaser',
                    'header' => 'Teaser mit allen Feldern',
                    'bodytext' => '<p>Text mit <strong>Hervorhebung</strong>.</p>',
                    'starter_teaser_image' => 'NEWimage',
                    'starter_teaser_link' => 't3://page?uid=' . $rootPageId,
                    'starter_teaser_link_text' => 'Zur Startseite',
                ],
            ],
            'sys_file_reference' => ['NEWimage' => $this->imageReference('NEWpage', $image)],
        ]);

        // Not localized and renamed afterwards: that would leave a redirect for the first slug.
        $this->writer->write(['pages' => ['NEW1' => [
            'pid' => $rootPageId,
            'l10n_parent' => $uids['NEWpage'],
            'sys_language_uid' => self::ENGLISH,
            'title' => 'Examples',
            'slug' => '/examples',
            'hidden' => 0,
        ]]]);
        $minimal = $this->writer->localize('tt_content', $uids['NEWminimal'], self::ENGLISH);
        $full = $this->writer->localize('tt_content', $uids['NEWfull'], self::ENGLISH);
        $translatedImage = $this->connectionPool->getConnectionForTable('sys_file_reference')
            ->select(['uid'], 'sys_file_reference', ['tablenames' => 'tt_content', 'uid_foreign' => $full, 'deleted' => 0])
            ->fetchOne();
        $this->writer->write([
            'tt_content' => [
                $minimal => ['header' => 'Teaser with required fields only', 'hidden' => 0],
                $full => [
                    'header' => 'Teaser with all fields',
                    'bodytext' => '<p>Text with <strong>emphasis</strong>.</p>',
                    'starter_teaser_link_text' => 'To the homepage',
                    'hidden' => 0,
                ],
            ],
            'sys_file_reference' => [(int)$translatedImage => ['alternative' => 'Coloured areas as a placeholder']],
        ]);
        return $uids;
    }

    /**
     * The elements of the Core editors can choose. Not translated, to show a page without translation.
     *
     * @param array<string, int> $examples
     */
    private function createCoreElements(array $examples, int $image): void
    {
        $elements = [
            ['CType' => 'header', 'header' => 'Überschrift', 'subheader' => 'Unterzeile'],
            [
                'CType' => 'text',
                'header' => 'Text',
                'bodytext' => sprintf(
                    '<p><a href="t3://page?uid=%d">Seite „Beispiele“</a>, <a href="t3://file?uid=%d">Datei</a>, <a href="https://typo3.org">TYPO3</a></p>',
                    $examples['NEWpage'],
                    $image,
                ),
            ],
            ['CType' => 'textmedia', 'header' => 'Text und Medien', 'bodytext' => '<p>Neben einem Bild.</p>', 'assets' => 'NEWassets'],
            ['CType' => 'bullets', 'header' => 'Liste', 'bodytext' => "Eins\nZwei"],
            ['CType' => 'table', 'header' => 'Tabelle', 'bodytext' => "Tag|Zeit\nMontag|9 Uhr", 'table_caption' => 'Öffnungszeiten', 'table_header_position' => 1],
            ['CType' => 'uploads', 'header' => 'Downloads', 'media' => 'NEWmedia', 'filelink_size' => 1],
            ['CType' => 'menu_subpages', 'header' => 'Unterseiten', 'pages' => (string)$this->siteFinder->getSiteByIdentifier('main')->getRootPageId()],
            ['CType' => 'shortcut', 'records' => 'tt_content_' . $examples['NEWfull']],
        ];
        $content = [];
        $previous = 'NEWcore';
        foreach ($elements as $index => $element) {
            $content['NEWelement' . $index] = ['pid' => $previous] + $element;
            $previous = '-NEWelement' . $index;
        }
        $this->writer->write([
            'pages' => ['NEWcore' => ['pid' => -$examples['NEWpage'], 'title' => 'Text & Medien', 'slug' => '/text-und-medien', 'hidden' => 0]],
            'tt_content' => $content,
            'sys_file_reference' => [
                'NEWassets' => $this->imageReference('NEWcore', $image),
                'NEWmedia' => ['pid' => 'NEWcore', 'uid_local' => 'sys_file_' . $image, 'title' => 'Beispieldatei'],
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function imageReference(string $page, int $image): array
    {
        return ['pid' => $page, 'uid_local' => 'sys_file_' . $image, 'alternative' => 'Farbige Flächen als Platzhalter'];
    }

    private function importImage(): int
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
}
