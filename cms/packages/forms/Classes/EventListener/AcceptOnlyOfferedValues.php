<?php

declare(strict_types=1);

namespace Starter\Forms\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Form\Domain\Model\FormElements\AbstractFormElement;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;

final readonly class AcceptOnlyOfferedValues
{
    #[AsEventListener('starter-forms/accept-only-offered-values')]
    public function __invoke(AfterFormIsBuiltEvent $event): void
    {
        foreach ($event->form->getRenderablesRecursively() as $element) {
            if (!$element instanceof AbstractFormElement) {
                continue;
            }
            $properties = $element->getProperties();
            $values = match (true) {
                is_array($properties['options'] ?? null) => array_keys($properties['options']),
                $element->getType() === 'Checkbox' => [$properties['value'] ?? 1],
                default => null,
            };
            if ($values !== null) {
                $element->createValidator('OfferedValues', ['values' => array_map(strval(...), $values)]);
            }
        }
    }
}
