<?php

declare(strict_types=1);

namespace Starter\Forms\Validation;

use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;

/**
 * EXT:form accepts any text for a selection, and it would end up in the mail.
 */
final class OfferedValuesValidator extends AbstractValidator
{
    /** @var array<string, array{mixed, string, string, bool}> */
    protected $supportedOptions = [
        'values' => [[], 'What the field offers', 'array', true],
    ];

    protected function isValid(mixed $value): void
    {
        foreach ((array)$value as $single) {
            if (!is_scalar($single) || !in_array((string)$single, $this->options['values'], true)) {
                $this->addError('Please choose one of the offered values.', 1798000101);
                return;
            }
        }
    }
}
