<?php

declare(strict_types=1);

$config = \TYPO3\CodingStandards\CsFixerConfig::create();
$config->setCacheFile(__DIR__ . '/var/cache/.php-cs-fixer.cache');
$config->getFinder()->in([__DIR__ . '/packages', __DIR__ . '/config/system'])->notPath('settings.php')->append([__DIR__ . '/deploy.php']);
$config->addRules(['declare_strict_types' => true]);
return $config;
