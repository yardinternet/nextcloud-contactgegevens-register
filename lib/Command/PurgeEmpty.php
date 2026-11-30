<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Service\PurgeService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class PurgeEmpty extends Command {
	public function __construct(
		private readonly PurgeService $purgeService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:purge-empty')
			->setDescription('Delete the identiteiten without contactgegevens whose hmac was set more than 24 hours ago')
			->addOption(
				'dry-run',
				null,
				InputOption::VALUE_NONE,
				'Only report how many identiteiten would be deleted',
			);
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$isDryRun = $input->getOption('dry-run') === true;
		$count = $this->purgeService->purgeEmpty($isDryRun);
		$message = sprintf(
			$isDryRun ? '%d identiteiten would be deleted.' : '%d identiteiten deleted.',
			$count,
		);
		$output->writeln($message);

		return self::SUCCESS;
	}
}
