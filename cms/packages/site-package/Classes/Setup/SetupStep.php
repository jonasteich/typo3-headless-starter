<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * What the package of a feature adds to "project:setup", such as a scheduled task, a storage or a role. Implementing it
 * is enough. Runs with every deployment, so it leaves alone what already exists, also what administrators switched off.
 */
#[AutoconfigureTag(self::TAG)]
interface SetupStep
{
    public const string TAG = 'site_package.setup_step';

    /**
     * @return string what it has done, for the console
     */
    public function run(): string;
}
