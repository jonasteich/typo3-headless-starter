<?php

declare(strict_types=1);

use FriendsOfTYPO3\Headless\Form\Decorator\FormDefinitionDecorator;
use Starter\Forms\Json\WebsiteForm;

defined('TYPO3') or die();

// EXT:headless only reads another decorator from the definition of each single form. Forms built in the backend cannot set it.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['Objects'][FormDefinitionDecorator::class] = ['className' => WebsiteForm::class];
