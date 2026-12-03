<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Command;

use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class GenerateApiToken extends Command {
	public function __construct(
		private readonly ApiTokenService $apiTokenService,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this
			->setName('contactgegevensregister:api-token:generate')
			->setDescription('Generate a refresh token, which a client exchanges for access tokens')
			->addOption(
				'user-ip-address',
				null,
				InputOption::VALUE_REQUIRED,
				'IP address of the client; the token only works from this address',
			);
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$ipAddress = $input->getOption('user-ip-address');

		if (!is_string($ipAddress)) {
			$output->writeln('<error>The --user-ip-address option is required.</error>');
			return self::FAILURE;
		}

		// A token for an address that no request can come from would never work, without telling why.
		if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
			$output->writeln('<error>The --user-ip-address option is not a valid IP address.</error>');
			return self::FAILURE;
		}

		if (!$this->apiTokenService->areSecretsSet()) {
			$this->apiTokenService->generateSecrets();
		}

		$output->writeln('New refresh token. It is shown only once, so store it now:');
		$output->writeln('');
		$output->writeln($this->apiTokenService->generate($ipAddress, JwtTokenType::REFRESH_TOKEN));
		return self::SUCCESS;
	}
}
