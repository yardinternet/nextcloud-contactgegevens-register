<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Service\ApiTokenService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class GenerateSecretToken extends Command {
	public function __construct(
		private readonly ApiTokenService $apiTokenService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-token:generate:secret')
			->setDescription('Replace the secrets that sign the API tokens, which makes every issued token invalid');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$this->apiTokenService->generateSecrets();

		$output->writeln('The secrets are replaced. Every refresh and access token issued before is now invalid.');
		return self::SUCCESS;
	}
}
