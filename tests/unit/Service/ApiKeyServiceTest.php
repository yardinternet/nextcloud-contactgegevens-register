<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Service;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

final class ApiKeyServiceTest extends TestCase {
	private const string KEY = 'Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abc123Abcd';

	/** The stored hash, as the app config would hold it. */
	private string $stored = '';

	private ApiKeyService $service;

	#[\Override]
	protected function setUp(): void {
		$this->stored = '';

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')
			->with(Application::APP_ID, ApiKeyService::CONFIG_KEY, '', true)
			->willReturnCallback(fn (): string => $this->stored);
		$appConfig->method('setValueString')
			->with(Application::APP_ID, ApiKeyService::CONFIG_KEY, $this->anything(), true, true)
			->willReturnCallback(function (string $app, string $key, string $value): bool {
				$this->stored = $value;
				return true;
			});
		$appConfig->method('deleteKey')
			->with(Application::APP_ID, ApiKeyService::CONFIG_KEY)
			->willReturnCallback(function (): void {
				$this->stored = '';
			});

		$secureRandom = $this->createMock(ISecureRandom::class);
		$secureRandom->method('generate')
			->with(64, ISecureRandom::CHAR_ALPHANUMERIC)
			->willReturn(self::KEY);

		$this->service = new ApiKeyService($appConfig, $secureRandom);
	}

	public function testGenerateReturnsTheKeyAndStoresOnlyItsHash(): void {
		$this->assertSame(self::KEY, $this->service->generate());
		$this->assertSame(hash('sha256', self::KEY), $this->stored);
	}

	public function testExistsOnlyAfterGenerate(): void {
		$this->assertFalse($this->service->exists());
		$this->service->generate();
		$this->assertTrue($this->service->exists());
	}

	public function testIsValidAcceptsTheGeneratedKey(): void {
		$this->service->generate();
		$this->assertTrue($this->service->isValid(self::KEY));
	}

	public function testIsValidRejectsAnotherKey(): void {
		$this->service->generate();
		$this->assertFalse($this->service->isValid(strrev(self::KEY)));
	}

	public function testIsValidRejectsAnEmptyKey(): void {
		$this->service->generate();
		$this->assertFalse($this->service->isValid(''));
	}

	public function testIsValidRejectsEverythingWithoutAConfiguredKey(): void {
		$this->assertFalse($this->service->isValid(self::KEY));
		// The hash of an empty string must not open the API either.
		$this->assertFalse($this->service->isValid(''));
	}

	public function testRevokeInvalidatesTheKey(): void {
		$this->service->generate();
		$this->service->revoke();

		$this->assertFalse($this->service->exists());
		$this->assertFalse($this->service->isValid(self::KEY));
	}
}
