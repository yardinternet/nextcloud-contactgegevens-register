<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\GenerateSecretToken;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateSecretTokenTest extends TestCase {
	private ApiTokenService&MockObject $apiTokenService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiTokenService = $this->createMock(ApiTokenService::class);
		$this->tester = new CommandTester(new GenerateSecretToken($this->apiTokenService));
	}

	public function testGeneratesTheSecrets(): void {
		$this->apiTokenService->expects($this->once())->method('generateSecrets');
		$this->apiTokenService->expects($this->never())->method('generate');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
	}

	public function testReplacesExistingSecrets(): void {
		// Replacing is the point of the command, so existing secrets must not stop it.
		$this->apiTokenService->method('areSecretsSet')->willReturn(true);
		$this->apiTokenService->expects($this->once())->method('generateSecrets');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
	}

	public function testTellsThatIssuedTokensAreInvalid(): void {
		$this->tester->execute([]);

		$this->assertStringContainsString('now invalid', $this->tester->getDisplay());
	}
}
