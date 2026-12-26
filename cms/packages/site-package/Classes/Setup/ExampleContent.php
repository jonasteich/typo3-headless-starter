<?php

declare(strict_types=1);

namespace Starter\SitePackage\Setup;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * What "project:setup --example" creates. Every package can have such a class for its own content. The tests use
 * it too. #[AsTaggedItem(priority: …)] changes the order.
 */
#[AutoconfigureTag(self::TAG)]
interface ExampleContent
{
    public const string TAG = 'site_package.example_content';

    /**
     * @return bool false if the content already exists
     */
    public function create(): bool;
}
