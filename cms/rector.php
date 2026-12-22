<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Ssch\TYPO3Rector\Notifications\Christmas2026;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;
use Ssch\TYPO3Rector\TYPO313\v4\MigratePluginContentElementAndPluginSubtypesRector;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/packages'])
    ->withPhpSets(php84: true)
    ->withSets([Typo3LevelSetList::UP_TO_TYPO3_14])
    ->withSkip([
        // Would generate a migration for list_type plugins, which never existed in this project.
        MigratePluginContentElementAndPluginSubtypesRector::class,
        // Donation notice of the maintainer (https://github.com/sponsors/simonschaufi). It ends the
        // process with exit code 1 before any file is checked, so it has to be skipped in CI.
        Christmas2026::class,
    ]);
