<?php

declare(strict_types=1);

namespace Starter\Forms\EventListener;

use Psr\Http\Message\ServerRequestInterface;
use Starter\Forms\Json\WebsiteForm;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

/**
 * EXT:headless reads its decorator from the definition of the form. Forms built in the backend cannot set it.
 * The backend must not see it either, the form editor would save it.
 */
final readonly class UseWebsiteForm
{
    #[AsEventListener('starter-forms/use-website-form')]
    public function __invoke(AfterFormDefinitionLoadedEvent $event): void
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        if ($request instanceof ServerRequestInterface && ApplicationType::fromRequest($request)->isFrontend()) {
            $form = $event->getFormDefinition();
            $form['renderingOptions']['formDecorator'] = WebsiteForm::class;
            $event->setFormDefinition($form);
        }
    }
}
