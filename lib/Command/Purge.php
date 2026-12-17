<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use DateTimeImmutable;
use DateTimeZone;
use OCA\ContactgegevensRegister\Service\PurgeService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class Purge extends Command {
	public function __construct(
		private readonly PurgeService $purgeService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:purge')
			->setDescription('Delete the identiteiten whose hmac was set on a date or earlier, with their contactgegevens')
			->addArgument(
				'date',
				InputArgument::REQUIRED,
				'The last date (Y-m-d, UTC) to delete. After a key rotation: the last day before the overlap window',
			)
			->addOption(
				'dry-run',
				null,
				InputOption::VALUE_NONE,
				'Only report how many identiteiten would be deleted',
			);
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		/** @var string $argument */
		$argument = $input->getArgument('date');
		$datum = DateTimeImmutable::createFromFormat('!Y-m-d', $argument, new DateTimeZone('UTC'));
		// The round trip rejects dates that PHP would roll over, such as 2026-02-31.
		if ($datum === false || $datum->format('Y-m-d') !== $argument) {
			$output->writeln('<error>The date must be a valid date in the format Y-m-d, e.g. 2026-11-30.</error>');
			return self::INVALID;
		}

		if ($input->getOption('dry-run') === true) {
			$count = $this->purgeService->purgeByHmacGezetOp($datum, true);
			$output->writeln(sprintf('%d identiteiten would be deleted.', $count));
			return self::SUCCESS;
		}

		$count = $this->purgeService->purgeByHmacGezetOp($datum);
		$output->writeln(sprintf('%d identiteiten deleted.', $count));
		return self::SUCCESS;
	}
}
