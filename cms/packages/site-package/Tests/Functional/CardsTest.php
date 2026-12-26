<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;

/**
 * What editors do with the entries of a collection after they were created. The page cache is active, so this
 * also shows that saving a card reaches visitors.
 */
final class CardsTest extends SiteTestCase
{
    private const string TABLE = 'starter_cards_items';

    #[Test]
    public function visitorsSeeTheOrderOfTheEditorsWithoutHiddenCards(): void
    {
        self::assertSame(['Karte mit Bild & Link', 'Karte ohne Bild'], $this->fetchTitles('/beispiele'));
        $first = $this->findUid(self::TABLE, ['title' => 'Karte mit Bild & Link']);
        $second = $this->findUid(self::TABLE, ['title' => 'Karte ohne Bild']);

        $this->write(['tt_content' => [$this->findUid('tt_content', ['header' => 'Karten mit allen Feldern']) => ['starter_cards_items' => $second . ',' . $first]]]);
        self::assertSame(['Karte ohne Bild', 'Karte mit Bild & Link'], $this->fetchTitles('/beispiele'));

        $this->write([self::TABLE => [$second => ['hidden' => 1]]]);
        self::assertSame(['Karte mit Bild & Link'], $this->fetchTitles('/beispiele'));
    }

    #[Test]
    public function translationKeepsItsTitleButFollowsTheLink(): void
    {
        self::assertSame(['Card with image & link', 'Card without image'], $this->fetchTitles('/en/examples'));

        $this->write([self::TABLE => [$this->findUid(self::TABLE, ['title' => 'Karte ohne Bild']) => ['title' => 'Neuer Titel', 'link' => 'https://example.org/']]]);

        $card = $this->fetchCards('/en/examples')[1];
        self::assertSame(['Card without image', 'https://example.org/'], [$card['title'], $card['link']['href']]);

        // The translated element has cards of its own, so their order can differ.
        $cards = array_map(fn(string $title): int => $this->findUid(self::TABLE, ['title' => $title]), ['Card without image', 'Card with image & link']);
        $this->write(['tt_content' => [$this->findUid('tt_content', ['header' => 'Cards with all fields']) => [
            // Without another change the Core does not flush the page of a translation.
            'header' => 'Cards in another order',
            'starter_cards_items' => implode(',', $cards),
        ]]]);
        self::assertSame(['Card without image', 'Card with image & link'], $this->fetchTitles('/en/examples'));
    }

    /**
     * @return list<string>
     */
    private function fetchTitles(string $path): array
    {
        return array_column($this->fetchCards($path), 'title');
    }

    /**
     * @return list<array<string, mixed>> of the element with all fields
     */
    private function fetchCards(string $path): array
    {
        $elements = array_filter($this->fetchJson($path)['content']['colPos0'], static fn(array $element): bool => $element['type'] === 'starter_cards');
        return end($elements)['content']['items'] ?? [];
    }
}
