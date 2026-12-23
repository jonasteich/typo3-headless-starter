<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Mistakes in the files of all packages that TYPO3 does not report, or only with an unrelated error.
 */
final class ConfigurationTest extends TestCase
{
    private const string PACKAGES = __DIR__ . '/../../../';

    #[Test]
    public function noSiteSetHasTheNameOfAContentBlock(): void
    {
        $sets = $this->readNames('*/Configuration/Sets/*/config.yaml');
        $contentBlocks = $this->readNames('*/ContentBlocks/*/*/config.yaml');
        self::assertNotEmpty($sets);

        foreach (array_intersect($sets, $contentBlocks) as $file => $name) {
            self::fail(sprintf(
                'The site set %s and the content block %s are both called "%s". Content Blocks takes such a set for a list of allowed elements: every other element turns into the first type of the list when an editor saves it. Rename the set, and its name in "dependencies" of config/sites/*/config.yaml.',
                $file,
                array_search($name, $contentBlocks, true),
                $name,
            ));
        }
    }

    #[Test]
    public function settingsOfSiteSetsHaveLabels(): void
    {
        $problems = [];
        foreach ($this->findFiles('*/Configuration/Sets/*/settings.definitions.yaml') as $name => $file) {
            $definitions = Yaml::parseFile($file);
            $labels = dirname($file) . '/labels.xlf';
            $texts = is_file($labels) ? (string)file_get_contents($labels) : '';
            foreach (['settings' => 'settings', 'categories' => 'categories'] as $key => $prefix) {
                foreach ($definitions[$key] ?? [] as $identifier => $definition) {
                    if (!isset($definition['label']) && !str_contains($texts, '"' . $prefix . '.' . $identifier . '"')) {
                        $problems[] = sprintf('%s: add <trans-unit id="%s.%s"> to labels.xlf next to it', $name, $prefix, $identifier);
                    }
                }
            }
        }
        self::assertSame([], $problems, "Without labels.xlf every page of the website answers with 500:\n- " . implode("\n- ", $problems));
    }

    /**
     * @return array<string, string> name by file
     */
    private function readNames(string $pattern): array
    {
        return array_map(static fn(string $file): string => (string)(Yaml::parseFile($file)['name'] ?? ''), $this->findFiles($pattern));
    }

    /**
     * @return array<string, string> full path by path in packages/
     */
    private function findFiles(string $pattern): array
    {
        $files = glob(self::PACKAGES . $pattern) ?: [];
        return array_combine(array_map(static fn(string $file): string => 'packages/' . substr($file, strlen(self::PACKAGES)), $files), $files);
    }
}
