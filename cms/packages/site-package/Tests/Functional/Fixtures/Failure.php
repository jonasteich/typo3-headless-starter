<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional\Fixtures;

use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * Fails while an element is displayed, or while it is written.
 */
final class Failure
{
    #[AsAllowedCallable]
    public function render(): string
    {
        throw new \RuntimeException('This element always fails', 1798000101);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function processDatamap_preProcessFieldArray(array $fields): void
    {
        // The last one of the examples
        if (($fields['CType'] ?? '') === 'shortcut') {
            throw new \RuntimeException('This element cannot be saved', 1798000102);
        }
    }
}
