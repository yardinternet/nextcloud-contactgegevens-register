<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Service\ApiKeyService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class GenerateApiKey extends Command {
	public function __construct(
		private readonly ApiKeyService $apiKeyService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-key:generate')
			->setDescription('Generate the API key the Mijn Omgeving sends in the X-Api-Key header')
			->addOption(
				'replace',
				null,
				InputOption::VALUE_NONE,
				'Replace the current key, which stops working at once',
			);
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($this->apiKeyService->exists() && $input->getOption('replace') !== true) {
			$output->writeln('<error>An API key already exists. Use --replace to replace it; the current key stops working at once.</error>');
			return self::FAILURE;
		}

		$key = $this->apiKeyService->generate();

		$output->writeln('New API key. It is shown only once, so store it now:');
		$output->writeln('');
		$output->writeln($key);
		return self::SUCCESS;
	}
}
