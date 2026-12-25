<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Console\Command;

use Furman\ProductDocuments\Model\DocumentType;
use Furman\ProductDocuments\Model\Import\Importer;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ImportMageplaza extends Command
{
    public function __construct(
        private readonly Importer $importer,
        private readonly State $appState
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('furman:documents:import-mageplaza')
            ->setDescription('Import documents from Mageplaza_ProductAttachments')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print what would happen')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'Two-letter language of the documents')
            ->addOption(
                'type',
                null,
                InputOption::VALUE_REQUIRED,
                'Code of a configured document type',
                DocumentType::SDS
            );

        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (LocalizedException $e) {
            // The area code is already set.
        }

        $dryRun = (bool)$input->getOption('dry-run');
        $report = $this->importer->run(
            $dryRun,
            (string)$input->getOption('language'),
            (string)$input->getOption('type')
        );

        foreach ($report['actions'] as $action) {
            $output->writeln(OutputFormatter::escape($action));
        }
        foreach ($report['warnings'] as $warning) {
            $output->writeln('<fg=yellow>Warning: ' . OutputFormatter::escape($warning) . '</>');
        }
        foreach ($report['errors'] as $error) {
            $output->writeln('<error>Error: ' . OutputFormatter::escape($error) . '</error>');
        }

        $output->writeln(sprintf(
            '%s: %d, skipped existing: %d, errors: %d, warnings: %d',
            $dryRun ? 'Would import' : 'Imported',
            $report['imported'],
            $report['skipped'],
            count($report['errors']),
            count($report['warnings'])
        ));
        if (!$dryRun) {
            $output->writeln('Run bin/magento cache:flush to apply the settings.');
        }

        return $report['errors'] ? Command::FAILURE : Command::SUCCESS;
    }
}
