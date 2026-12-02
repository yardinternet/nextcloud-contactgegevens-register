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
final class GenerateSecretToken extends Command {
	public function __construct(
		private readonly ApiKeyService $apiKeyService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-token:generate:secret')
			->setDescription('Generate or regenerate secret tokens');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$this->apiKeyService->generateSecretKeys();
		return self::SUCCESS;
	}
}
