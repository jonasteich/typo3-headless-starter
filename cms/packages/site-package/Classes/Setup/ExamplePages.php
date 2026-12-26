<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * One page with every content block and one with the elements of the Core. The tests on both sides use
 * them: they show what the website has to be able to display.
 */
// Before the examples of other packages
#[AsTaggedItem(priority: 10)]
final readonly class ExamplePages implements ExampleContent
{
    private const int ENGLISH = 1;
    private const string SLUG = '/beispiele';

    public function __construct(
        private ConnectionPool $connectionPool,
        private RecordWriter $writer,
        private SiteFinder $siteFinder,
        private ExampleImage $image,
    ) {}

    public function create(): bool
    {
        if ($this->connectionPool->getConnectionForTable('pages')->count('*', 'pages', ['slug' => self::SLUG, 'deleted' => 0]) > 0) {
            return false;
        }
        $rootPageId = $this->siteFinder->getSiteByIdentifier('main')->getRootPageId();
        $this->createCoreElements($this->createContentBlocks($rootPageId));
        return true;
    }

    /**
     * @return array<string, int> uids by placeholder
     */
    private function createContentBlocks(int $rootPageId): array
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
                'NEWcardsMinimal' => [
                    'pid' => '-NEWfull',
                    'CType' => 'starter_cards',
                    'header' => 'Karten nur mit Pflichtfeldern',
                    'starter_cards_items' => 'NEWcardMinimal',
                ],
                'NEWcardsFull' => [
                    'pid' => '-NEWcardsMinimal',
                    'CType' => 'starter_cards',
                    'header' => 'Karten mit allen Feldern',
                    'starter_cards_items' => 'NEWcard,NEWcardWithoutImage',
                ],
            ],
            // The entries of a collection are records. The element names them by their placeholders.
            'starter_cards_items' => [
                'NEWcardMinimal' => ['pid' => 'NEWpage', 'title' => 'Karte nur mit Titel'],
                'NEWcard' => [
                    'pid' => 'NEWpage',
                    'title' => 'Karte mit Bild & Link',
                    'text' => "Erste Zeile\nZweite Zeile",
                    'image' => 'NEWcardImage',
                    'link' => 't3://page?uid=' . $rootPageId,
                ],
                'NEWcardWithoutImage' => ['pid' => 'NEWpage', 'title' => 'Karte ohne Bild', 'text' => 'Nur Text'],
            ],
            'sys_file_reference' => [
                'NEWimage' => $this->image->createReference('NEWpage'),
                'NEWcardImage' => $this->image->createReference('NEWpage', 'Bild der Karte'),
            ],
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
        $translate = fn(string $id): int => $this->writer->localize('tt_content', $uids[$id], self::ENGLISH);
        $this->writer->write(['tt_content' => [
            $translate('NEWminimal') => ['header' => 'Teaser with required fields only', 'hidden' => 0],
            $translate('NEWfull') => [
                'header' => 'Teaser with all fields',
                'bodytext' => '<p>Text with <strong>emphasis</strong>.</p>',
                'starter_teaser_link_text' => 'To the homepage',
                'hidden' => 0,
            ],
            $translate('NEWcardsMinimal') => ['header' => 'Cards with required fields only', 'hidden' => 0],
            $translate('NEWcardsFull') => ['header' => 'Cards with all fields', 'hidden' => 0],
        ]]);
        // Images and cards were translated together with their element.
        $find = fn(string $table, string $id): int => $this->writer->findTranslation($table, $uids[$id], self::ENGLISH);
        $this->writer->write([
            'starter_cards_items' => [
                $find('starter_cards_items', 'NEWcardMinimal') => ['title' => 'Card with a title only'],
                $find('starter_cards_items', 'NEWcard') => ['title' => 'Card with image & link', 'text' => "First line\nSecond line"],
                $find('starter_cards_items', 'NEWcardWithoutImage') => ['title' => 'Card without image', 'text' => 'Text only'],
            ],
            'sys_file_reference' => [
                $find('sys_file_reference', 'NEWimage') => ['alternative' => 'Coloured areas as a placeholder'],
                $find('sys_file_reference', 'NEWcardImage') => ['alternative' => 'Image of the card'],
            ],
        ]);
        return $uids;
    }

    /**
     * The elements of the Core editors can choose. Not translated, to show a page without translation.
     *
     * @param array<string, int> $examples
     */
    private function createCoreElements(array $examples): void
    {
        $elements = [
            ['CType' => 'header', 'header' => 'Überschrift', 'subheader' => 'Unterzeile'],
            [
                'CType' => 'text',
                'header' => 'Text',
                'bodytext' => sprintf(
                    '<p><a href="t3://page?uid=%d">Seite „Beispiele“</a>, <a href="t3://file?uid=%d">Datei</a>, <a href="https://typo3.org">TYPO3</a></p>',
                    $examples['NEWpage'],
                    $this->image->import(),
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
                'NEWassets' => $this->image->createReference('NEWcore'),
                'NEWmedia' => ['pid' => 'NEWcore', 'uid_local' => 'sys_file_' . $this->image->import(), 'title' => 'Beispieldatei'],
            ],
        ]);
    }
}
