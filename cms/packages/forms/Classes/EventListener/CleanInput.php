<?php

declare(strict_types=1);

namespace Starter\Forms\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Event\BeforeRenderableIsValidatedEvent;

/**
 * "NotEmpty" accepts spaces, and a list instead of a text would break the mail.
 */
final readonly class CleanInput
{
    private const array SEVERAL_VALUES = ['MultiCheckbox', 'MultiSelect'];

    #[AsEventListener('starter-forms/clean-input')]
    public function __invoke(BeforeRenderableIsValidatedEvent $event): void
    {
        if (is_string($event->value)) {
            $event->value = trim($event->value);
        } elseif (is_array($event->value) && !in_array($event->renderable->getType(), self::SEVERAL_VALUES, true)) {
            $event->value = null;
        }
    }
}
