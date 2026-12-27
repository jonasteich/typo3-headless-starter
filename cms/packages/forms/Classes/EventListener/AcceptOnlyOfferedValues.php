<?php

declare(strict_types=1);

namespace Starter\Forms\EventListener;

use Starter\Forms\Validation\OfferedValuesValidator;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Extbase\Validation\ValidatorResolver;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;

final readonly class AcceptOnlyOfferedValues
{
    public function __construct(private ValidatorResolver $validatorResolver) {}

    #[AsEventListener('starter-forms/accept-only-offered-values')]
    public function __invoke(AfterFormIsBuiltEvent $event): void
    {
        foreach ($event->form->getRenderablesRecursively() as $element) {
            if (!$element instanceof FormElementInterface) {
                continue;
            }
            $properties = $element->getProperties();
            $values = match (true) {
                is_array($properties['options'] ?? null) => array_keys($properties['options']),
                $element->getType() === 'Checkbox' => [$properties['value'] ?? 1],
                default => null,
            };
            $validator = $values === null ? null : $this->validatorResolver->createValidator(OfferedValuesValidator::class, ['values' => array_map(strval(...), $values)]);
            if ($validator !== null) {
                $element->addValidator($validator);
            }
        }
    }
}
