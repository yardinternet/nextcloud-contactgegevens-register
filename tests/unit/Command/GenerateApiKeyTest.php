<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\GenerateApiKey;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateApiKeyTest extends TestCase {
	private const string KEY = 'Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abcd';

	private ApiKeyService&MockObject $apiKeyService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->tester = new CommandTester(new GenerateApiKey($this->apiKeyService));
	}

	public function testPrintsANewKey(): void {
		$this->apiKeyService->method('exists')->willReturn(false);
		$this->apiKeyService->expects($this->once())->method('generate')->willReturn(self::KEY);

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
		$this->assertStringContainsString(self::KEY, $this->tester->getDisplay());
	}

	public function testRefusesToReplaceAnExistingKey(): void {
		$this->apiKeyService->method('exists')->willReturn(true);
		$this->apiKeyService->expects($this->never())->method('generate');

		$this->assertSame(Command::FAILURE, $this->tester->execute([]));
		$this->assertStringContainsString('--replace', $this->tester->getDisplay());
	}

	public function testReplacesAnExistingKeyWithTheReplaceOption(): void {
		$this->apiKeyService->method('exists')->willReturn(true);
		$this->apiKeyService->expects($this->once())->method('generate')->willReturn(self::KEY);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--replace' => true]));
		$this->assertStringContainsString(self::KEY, $this->tester->getDisplay());
	}
}
