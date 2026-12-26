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
            foreach (['settings', 'categories'] as $key) {
                foreach ($definitions[$key] ?? [] as $identifier => $definition) {
                    if (!isset($definition['label']) && !str_contains($texts, '"' . $key . '.' . $identifier . '"')) {
                        $problems[] = sprintf('%s: add <trans-unit id="%s.%s"> to labels.xlf next to it', $name, $key, $identifier);
                    }
                }
            }
        }
        self::assertSame([], $problems, "Without labels.xlf every page of the website answers with 500:\n- " . implode("\n- ", $problems));
    }

    #[Test]
    public function packagesAreKnownToComposerAndTheContainer(): void
    {
        $project = $this->readJson(self::PACKAGES . '../composer.json');
        $problems = [];
        foreach ($this->findFiles('*/composer.json') as $name => $file) {
            $directory = dirname($file);
            $package = (string)$this->readJson($file)['name'];
            if (!isset($project['require'][$package])) {
                $problems[] = sprintf('%s: TYPO3 does not load the package. Run: composer require %s:@dev', $name, $package);
            }
            if (is_dir($directory . '/Classes') && !is_file($directory . '/Configuration/Services.yaml')) {
                $problems[] = sprintf('%s: add Configuration/Services.yaml, as in the site package. Commands, listeners, setup steps and examples are ignored without it', $name);
            }
            $tests = 'packages/' . basename($directory) . '/Tests/';
            if (is_dir($directory . '/Tests') && !in_array($tests, $project['autoload-dev']['psr-4'], true)) {
                $problems[] = sprintf('%s: add "%s" to "autoload-dev" in cms/composer.json, then run: composer dump-autoload', $name, $tests);
            }
        }
        self::assertSame([], $problems, "Parts of a package do not work, and nothing else reports it:\n- " . implode("\n- ", $problems));
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        $json = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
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
