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
 * CLI command: analytics:api:status [<site>]
 *
 * Lists the export API state per site. Never prints the token hash.
 */
class ApiStatusCommand extends Command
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
            ->setDescription('Shows the export API state (off / on since, last access) per site.')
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
            $state = $this->access->get($identifier);
            if ($state === null) {
                $output->writeln($identifier . '  off');
                continue;
            }
            $last = $state->lastAccessAt !== null
                ? 'last access ' . date('Y-m-d H:i:s T', $state->lastAccessAt) . ' from ' . $state->lastAccessIp
                : 'never';
            $output->writeln($identifier . '  on since ' . date('Y-m-d H:i:s T', $state->createdAt) . '  ' . $last);
        }

        return Command::SUCCESS;
    }
}
