<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\GenerateSecretToken;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateSecretTokenTest extends TestCase {
	private ApiKeyService&MockObject $apiKeyService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->tester = new CommandTester(new GenerateSecretToken($this->apiKeyService));
	}

	public function testGeneratesTheSecretKeys(): void {
		$this->apiKeyService->expects($this->once())->method('generateSecretKeys');
		$this->apiKeyService->expects($this->never())->method('generate');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
	}

	public function testRegeneratesExistingSecretKeys(): void {
		// Regenerating is the point of the command, so existing keys must not stop it.
		$this->apiKeyService->method('areSecretKeysSet')->willReturn(true);
		$this->apiKeyService->expects($this->once())->method('generateSecretKeys');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
	}

	public function testDoesNotPrintTheSecrets(): void {
		$this->apiKeyService->method('generateSecretKeys');

		$this->tester->execute([]);

		$this->assertSame('', $this->tester->getDisplay());
	}
}

