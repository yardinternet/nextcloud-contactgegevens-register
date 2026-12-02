<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class GenerateApiToken extends Command {
	public function __construct(
		private readonly ApiKeyService $apiKeyService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-token:generate')
			->setDescription('Generate the refresh API, bearer, token used to fetch the access token')
			->addOption(
				'user-ip-address',
				null,
				InputOption::VALUE_REQUIRED,
				'IP address to store in the audience value of JWT',
			);
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$audience = $input->getOption('user-ip-address'); // using the IP as the audience value makes sure that only the IP that created the token, can use the token.

		if (false === is_string($audience)) {
			$output->writeln('It is required to add the \'user-ip-address\' option');
			return self::FAILURE;
		}

		// if secret keys are not set, set them so tokens can be generated
		if (false === $this->apiKeyService->areSecretKeysSet()) {
			$this->apiKeyService->generateSecretKeys();
		}

		$key = $this->apiKeyService->generate($audience, JwtTokenType::REFRESH_TOKEN);

		$output->writeln('New Refresh token. It is shown only once, so store it now:');
		$output->writeln('');
		$output->writeln($key);
		return self::SUCCESS;
	}
}
