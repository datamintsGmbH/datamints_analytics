<?php

declare(strict_types=1);

namespace Datamints\Analytics\Command;

use Datamints\Analytics\ExportApi\ExportApiAccess;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * CLI command: analytics:api:disable [<site>]
 *
 * Switches the export API off (and thereby invalidates its token) for one
 * site, or for all sites if no identifier is given.
 */
class ApiDisableCommand extends Command
{
    public function __construct(
        private readonly ExportApiAccess $access,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setDescription('Disables the export API (and invalidates its token) for one site or all sites.')
            ->addArgument('site', InputArgument::OPTIONAL, 'Site identifier. Default: all sites.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $known = array_keys($this->siteFinder->getAllSites());
        $site = $input->getArgument('site');
        if ($site !== null && !in_array($site, $known, true)) {
            $output->writeln('<error>Unknown site "' . $site . '".</error>');

            return Command::FAILURE;
        }

        foreach ($site !== null ? [$site] : $known as $identifier) {
            $this->access->disable($identifier);
            $output->writeln('Export API disabled for ' . $identifier . '.');
        }

        return Command::SUCCESS;
    }
}
