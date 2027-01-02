<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Command;

use Sritterkh\OidcAuthentication\Backend\ProviderAssessment;
use Sritterkh\OidcAuthentication\Backend\RedirectUris;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tests the connection to providers and assesses their security, e.g. in deployment pipelines:
 * "vendor/bin/typo3 oidcauthentication:assess --min-grade=B".
 */
#[AsCommand(name: 'oidcauthentication:assess', description: 'Test OpenID Connect providers and assess their security configuration.')]
final class AssessCommand extends Command
{
    private const GRADES = ['A', 'B', 'C', 'D', 'E', 'F'];

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly RedirectUris $redirectUris,
        private readonly ProviderAssessment $assessment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('provider', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Identifiers of the providers (default: all enabled providers)')
            ->addOption('min-grade', null, InputOption::VALUE_REQUIRED, 'Fail if a provider is graded worse (A–F)', 'F')
            ->addOption('details', 'd', InputOption::VALUE_NONE, 'Show all findings');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $minGrade = strtoupper(\is_string($input->getOption('min-grade')) ? $input->getOption('min-grade') : 'F');
        if (!\in_array($minGrade, self::GRADES, true)) {
            $io->error('--min-grade must be one of A–F.');

            return Command::INVALID;
        }

        $requested = $input->getArgument('provider');
        $requested = \is_array($requested) ? array_values(array_filter($requested, \is_string(...))) : [];
        $failed = false;
        foreach ($this->providers->errors() as $identifier => $error) {
            if ($requested === [] || \in_array($identifier, $requested, true)) {
                $io->error(\sprintf('%s: invalid configuration: %s', $identifier, $error));
                $failed = true;
            }
        }

        $rows = [];
        foreach ($this->providers->all() as $provider) {
            if (($requested !== [] && !\in_array($provider->identifier, $requested, true)) || ($requested === [] && !$provider->enabled)) {
                continue;
            }
            $redirectUris = $this->redirectUris->forProvider($provider, null);
            if ($redirectUris === []) {
                $rows[] = [$provider->identifier, '–', 'not offered on any site or in the backend'];
                continue;
            }

            $result = $this->assessment->assess($provider, $redirectUris[0]['uri']);
            $report = $result['report'];
            if ($report === null) {
                $rows[] = [$provider->identifier, '–', 'connection failed: ' . $result['error']];
                $failed = true;
                continue;
            }

            $grade = $report->grade();
            $failed = $failed || array_search($grade, self::GRADES, true) > array_search($minGrade, self::GRADES, true);
            $rows[] = [$provider->identifier, $grade . ' (' . $report->score . ')', \count($report->issues()) . ' issue(s)'];
            if ($output->isVerbose() || $input->getOption('details') === true) {
                foreach ($report->findings as $finding) {
                    $io->writeln(\sprintf('  [%s] %s: %s', $finding->rating->value, $provider->identifier, $finding->message));
                }
            }
        }

        $io->table(['Provider', 'Grade', 'Result'], $rows);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
