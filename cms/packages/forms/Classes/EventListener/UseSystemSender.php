<?php

declare(strict_types=1);

namespace Starter\Forms\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\MailUtility;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;

/**
 * The sender of a form that names none is TYPO3_MAIL_FROM_ADDRESS, as of every other mail. It differs per server.
 */
final readonly class UseSystemSender
{
    #[AsEventListener('starter-forms/use-system-sender')]
    public function __invoke(BeforeEmailFinisherInitializedEvent $event): void
    {
        $options = $event->getOptions();
        if (($options['senderAddress'] ?? '') === '') {
            $options['senderAddress'] = MailUtility::getSystemFromAddress();
            $options['senderName'] = ($options['senderName'] ?? '') ?: (string)MailUtility::getSystemFromName();
            $event->setOptions($options);
        }
    }
}
