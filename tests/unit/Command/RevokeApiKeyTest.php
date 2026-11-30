<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\RevokeApiKey;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class RevokeApiKeyTest extends TestCase {
	private ApiKeyService&MockObject $apiKeyService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->tester = new CommandTester(new RevokeApiKey($this->apiKeyService));
	}

	public function testRevokesTheKey(): void {
		$this->apiKeyService->method('exists')->willReturn(true);
		$this->apiKeyService->expects($this->once())->method('revoke');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
		$this->assertStringContainsString('revoked', $this->tester->getDisplay());
	}

	public function testSucceedsWithoutAKey(): void {
		$this->apiKeyService->method('exists')->willReturn(false);
		$this->apiKeyService->expects($this->never())->method('revoke');

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
		$this->assertStringContainsString('No API key', $this->tester->getDisplay());
	}
}
