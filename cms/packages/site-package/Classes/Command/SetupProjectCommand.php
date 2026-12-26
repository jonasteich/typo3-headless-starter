<?php

declare(strict_types=1);

namespace Starter\SitePackage\Command;

use Starter\SitePackage\Setup\EditorPermissions;
use Starter\SitePackage\Setup\Examples;
use Starter\SitePackage\Setup\RootPage;
use Starter\SitePackage\Setup\SetupStep;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Core\Bootstrap;

/**
 * Everything a new installation needs besides the schema. Runs with every deployment, so each step
 * leaves alone what already exists.
 */
#[AsCommand('project:setup', 'Creates the homepage and grants editors access to the content blocks of the project.')]
final class SetupProjectCommand extends Command
{
    /**
     * @param iterable<SetupStep> $steps
     */
    public function __construct(
        private readonly RootPage $rootPage,
        private readonly EditorPermissions $editorPermissions,
        private readonly Examples $examples,
        #[AutowireIterator(SetupStep::TAG)]
        private readonly iterable $steps,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('example', null, InputOption::VALUE_NONE, 'Also create the example pages the tests use');
        $this->addOption('renew-example', null, InputOption::VALUE_NONE, 'Delete the example pages of all packages, with all changes to them, and create them again');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        Bootstrap::initializeBackendAuthentication();
        $io = new SymfonyStyle($input, $output);

        $io->writeln($this->rootPage->create() ? 'Homepage created' : 'Homepage exists');
        $added = $this->editorPermissions->grant();
        if ($added !== null) {
            $io->writeln(sprintf('Group "%s": %d permissions added', EditorPermissions::GROUP, $added));
        }
        foreach ($this->steps as $step) {
            $io->writeln($step->run());
        }
        if ($input->getOption('renew-example')) {
            foreach ($this->examples->renew() as $class => $created) {
                $io->writeln($created ? 'Created again: ' . $class : '<comment>TODO</comment> The pages of ' . $class . ' are from an older version. Delete them in the backend and repeat this');
            }
        } elseif ($input->getOption('example')) {
            foreach ($this->examples->create() as $class => $created) {
                $io->writeln(($created ? 'Created: ' : 'Exists: ') . $class);
            }
        }
        // No reason to stop a deployment, but nobody would notice otherwise.
        foreach ($this->editorPermissions->findOpenDecisions() as $message) {
            $io->writeln('<comment>TODO</comment> ' . $message);
        }
        return Command::SUCCESS;
    }
}
