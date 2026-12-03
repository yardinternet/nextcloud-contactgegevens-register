<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Service;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

final class ApiTokenServiceTest extends TestCase {
	private const string INSTANCE_ID = 'oc1a2b3c4d5e';
	// The middleware uses the caller's IP address as the audience.
	private const string AUDIENCE = '192.0.2.10';
	private const int HOUR_IN_SECONDS = 3600;
	private const int TWO_YEARS_IN_SECONDS = 2 * 365 * 86400;

	/** @var array<string, string> The app config values, keyed by config key. */
	private array $stored = [];

	/** @var list<string> The random secrets handed out, in order. */
	private array $generatedSecrets = [];

	private string $instanceId = self::INSTANCE_ID;

	private ApiTokenService $service;

	#[\Override]
	protected function setUp(): void {
		$this->stored = [];
		$this->generatedSecrets = [];
		$this->instanceId = self::INSTANCE_ID;

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')
			->willReturnCallback(function (string $app, string $key, string $default = '', bool $lazy = false): string {
				$this->assertSame(Application::APP_ID, $app);
				$this->assertTrue($lazy, 'The secrets are stored lazily, so they must be read lazily.');
				return $this->stored[$key] ?? $default;
			});
		$appConfig->method('setValueString')
			->willReturnCallback(function (string $app, string $key, string $value, bool $lazy = false, bool $sensitive = false): bool {
				$this->assertSame(Application::APP_ID, $app);
				$this->assertTrue($lazy);
				$this->assertTrue($sensitive);
				$this->stored[$key] = $value;
				return true;
			});

		$secureRandom = $this->createMock(ISecureRandom::class);
		$secureRandom->method('generate')
			->with(64, ISecureRandom::CHAR_ALPHANUMERIC)
			->willReturnCallback(function (): string {
				$secret = str_pad('secret' . count($this->generatedSecrets), 64, 'x');
				$this->generatedSecrets[] = $secret;
				return $secret;
			});

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')
			->with('instanceid')
			->willReturnCallback(fn (): string => $this->instanceId);

		$this->service = new ApiTokenService($appConfig, $secureRandom, $config);
	}

	public function testSecretsAreOnlySetAfterGenerating(): void {
		$this->assertFalse($this->service->areSecretsSet());
		$this->service->generateSecrets();
		$this->assertTrue($this->service->areSecretsSet());
	}

	public function testSecretsAreNotSetWhenOneIsMissing(): void {
		$this->service->generateSecrets();
		unset($this->stored[$this->configKey(JwtTokenType::REFRESH_TOKEN)]);

		$this->assertFalse($this->service->areSecretsSet());
	}

	public function testGenerateSecretsStoresAFreshSecretPerTokenType(): void {
		$this->service->generateSecrets();

		$cases = JwtTokenType::cases();
		$this->assertCount(count($cases), $this->generatedSecrets);
		foreach ($cases as $i => $type) {
			$this->assertSame($this->generatedSecrets[$i], $this->stored[$this->configKey($type)]);
		}
		$this->assertCount(count($cases), array_unique($this->stored), 'Every token type gets its own secret.');
	}

	public function testGenerateSecretsReplacesTheOldSecrets(): void {
		$this->service->generateSecrets();
		$old = $this->stored;
		$this->service->generateSecrets();

		foreach ($old as $key => $value) {
			$this->assertNotSame($value, $this->stored[$key]);
		}
	}

	public function testGenerateSignsTheClaimsWithTheSecretOfTheTokenType(): void {
		$this->service->generateSecrets();

		foreach (JwtTokenType::cases() as $type) {
			$token = $this->service->generate(self::AUDIENCE, $type);
			$claims = JWT::decode($token, new Key($this->stored[$this->configKey($type)], ApiTokenService::JWT_ALGORITHM));

			$this->assertSame(self::INSTANCE_ID, $claims->iss);
			$this->assertSame(self::AUDIENCE, $claims->aud);
			$this->assertEqualsWithDelta(time(), $claims->iat, 2);
			$expectedLifetime = $type === JwtTokenType::REFRESH_TOKEN ? self::TWO_YEARS_IN_SECONDS : self::HOUR_IN_SECONDS;
			$this->assertSame($expectedLifetime, $claims->exp - $claims->iat, "Lifetime of a {$type->value} token");
		}
	}

	private function configKey(JwtTokenType $type): string {
		return ApiTokenService::CONFIG_KEY_PREFIX . '_' . $type->value;
	}
}
