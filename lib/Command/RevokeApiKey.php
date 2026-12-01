<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Service\ApiKeyService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class RevokeApiKey extends Command {
	public function __construct(
		private readonly ApiKeyService $apiKeyService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-key:revoke')
			->setDescription('Revoke the API key, which closes the API until a new key is generated');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if (!$this->apiKeyService->exists()) {
			$output->writeln('No API key to revoke.');
			return self::SUCCESS;
		}

		$this->apiKeyService->revoke();

		$output->writeln('API key revoked. The API refuses every request until a new key is generated.');
		return self::SUCCESS;
	}
}
