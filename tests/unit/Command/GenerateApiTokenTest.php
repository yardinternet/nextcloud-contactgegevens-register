<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\GenerateApiToken;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class GenerateApiTokenTest extends TestCase {
	private const string TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwczovL2Nsb3VkLmV4YW1wbGUuY29tIn0.c2lnbmF0dXJl';
	private const string IP_ADDRESS = '203.0.113.7';

	private ApiTokenService&MockObject $apiTokenService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->apiTokenService = $this->createMock(ApiTokenService::class);
		$this->tester = new CommandTester(new GenerateApiToken($this->apiTokenService));
	}

	public function testPrintsARefreshTokenForTheIpAddress(): void {
		$this->apiTokenService->method('areSecretsSet')->willReturn(true);
		$this->apiTokenService->expects($this->once())
			->method('generate')
			->with(self::IP_ADDRESS, JwtTokenType::REFRESH_TOKEN)
			->willReturn(self::TOKEN);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
		$this->assertStringContainsString(self::TOKEN, $this->tester->getDisplay());
	}

	public function testAcceptsAnIpv6Address(): void {
		$this->apiTokenService->method('areSecretsSet')->willReturn(true);
		$this->apiTokenService->expects($this->once())
			->method('generate')
			->with('2001:db8::7', JwtTokenType::REFRESH_TOKEN)
			->willReturn(self::TOKEN);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => '2001:db8::7']));
	}

	public function testKeepsExistingSecrets(): void {
		$this->apiTokenService->method('areSecretsSet')->willReturn(true);
		$this->apiTokenService->expects($this->never())->method('generateSecrets');
		$this->apiTokenService->method('generate')->willReturn(self::TOKEN);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
	}

	public function testGeneratesTheSecretsBeforeTheFirstToken(): void {
		$keysGenerated = false;
		$this->apiTokenService->method('areSecretsSet')->willReturn(false);
		$this->apiTokenService->expects($this->once())
			->method('generateSecrets')
			->willReturnCallback(function () use (&$keysGenerated): void {
				$keysGenerated = true;
			});
		$this->apiTokenService->expects($this->once())
			->method('generate')
			->willReturnCallback(function () use (&$keysGenerated): string {
				$this->assertTrue($keysGenerated, 'The secrets must exist before a token is signed.');
				return self::TOKEN;
			});

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--user-ip-address' => self::IP_ADDRESS]));
		$this->assertStringContainsString(self::TOKEN, $this->tester->getDisplay());
	}

	public function testFailsWithoutAnIpAddress(): void {
		$this->apiTokenService->expects($this->never())->method('generateSecrets');
		$this->apiTokenService->expects($this->never())->method('generate');

		$this->assertSame(Command::FAILURE, $this->tester->execute([]));
		$this->assertStringNotContainsString(self::TOKEN, $this->tester->getDisplay());
	}

	public function testFailsForAnInvalidIpAddress(): void {
		$this->apiTokenService->expects($this->never())->method('generateSecrets');
		$this->apiTokenService->expects($this->never())->method('generate');

		$this->assertSame(Command::FAILURE, $this->tester->execute(['--user-ip-address' => '203.0.113.']));
		$this->assertStringNotContainsString(self::TOKEN, $this->tester->getDisplay());
	}
}
