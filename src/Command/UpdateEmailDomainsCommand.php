<?php

/**
 * `php bin/console plunkconnect:email-domains:update [--dry-run]`
 * Refreshes data/disposable_domains.txt from the disposable-email-domains
 * project. A suspiciously short download keeps the current list.
 */

namespace PlunkConnect\Command;

use PlunkConnect\Service\EmailDomainGuardService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class UpdateEmailDomainsCommand extends Command
{
    private const MIN_DOMAINS = 1000;

    protected static $defaultName = 'plunkconnect:email-domains:update';

    protected function configure(): void
    {
        $this
            ->setName('plunkconnect:email-domains:update')
            ->setDescription('Refresh the bundled disposable email domain list.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Download and compare only');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $context = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'plunkconnect']]);
        $text = @file_get_contents(EmailDomainGuardService::LIST_URL, false, $context);
        if (!is_string($text)) {
            $output->writeln('<error>download failed</error>');

            return 1;
        }
        $domains = EmailDomainGuardService::parseList($text);
        if (count($domains) < self::MIN_DOMAINS) {
            $output->writeln(sprintf('<error>only %d domains downloaded, keeping the current list</error>', count($domains)));

            return 1;
        }

        $path = EmailDomainGuardService::listPath();
        $current = is_file($path) ? (array) file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $added = count(array_diff($domains, $current));
        $removed = count(array_diff($current, $domains));
        if (!$input->getOption('dry-run')) {
            $tmp = $path . '.tmp';
            if (false === file_put_contents($tmp, implode("\n", $domains) . "\n") || !rename($tmp, $path)) {
                $output->writeln('<error>cannot write ' . $path . '</error>');

                return 1;
            }
        }
        $output->writeln(sprintf('%s%d domains (+%d, -%d)', $input->getOption('dry-run') ? 'would write ' : 'wrote ', count($domains), $added, $removed));

        return 0;
    }
}
