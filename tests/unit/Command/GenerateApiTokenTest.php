<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\GenerateApiToken;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateApiTokenTest extends TestCase {
	private const string TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwczovL2Nsb3VkLmV4YW1wbGUuY29tIn0.c2lnbmF0dXJl';
	private const string IP_ADDRESS = '203.0.113.7';

	private ApiKeyService&MockObject $apiKeyService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->tester = new CommandTester(new GenerateApiToken($this->apiKeyService));
	}

	public function testPrintsARefreshTokenForTheIpAddress(): void {
		$this->apiKeyService->method('areSecretKeysSet')->willReturn(true);
		$this->apiKeyService->expects($this->once())
			->method('generate')
			->with(self::IP_ADDRESS, JwtTokenType::REFRESH_TOKEN)
			->willReturn(self::TOKEN);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
		$this->assertStringContainsString(self::TOKEN, $this->tester->getDisplay());
	}

	public function testKeepsExistingSecretKeys(): void {
		$this->apiKeyService->method('areSecretKeysSet')->willReturn(true);
		$this->apiKeyService->expects($this->never())->method('generateSecretKeys');
		$this->apiKeyService->method('generate')->willReturn(self::TOKEN);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
	}

	public function testGeneratesTheSecretKeysBeforeTheFirstToken(): void {
		$keysGenerated = false;
		$this->apiKeyService->method('areSecretKeysSet')->willReturn(false);
		$this->apiKeyService->expects($this->once())
			->method('generateSecretKeys')
			->willReturnCallback(function () use (&$keysGenerated): void {
				$keysGenerated = true;
			});
		$this->apiKeyService->expects($this->once())
			->method('generate')
			->willReturnCallback(function () use (&$keysGenerated): string {
				$this->assertTrue($keysGenerated, 'The secret keys must exist before a token is signed.');
				return self::TOKEN;
			});

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
		$this->assertStringContainsString(self::TOKEN, $this->tester->getDisplay());
	}

	public function testFailsWithoutAnIpAddress(): void {
		$this->apiKeyService->expects($this->never())->method('generateSecretKeys');
		$this->apiKeyService->expects($this->never())->method('generate');

		$this->assertSame(Command::FAILURE, $this->tester->execute([]));
		$this->assertStringNotContainsString(self::TOKEN, $this->tester->getDisplay());
	}
}

