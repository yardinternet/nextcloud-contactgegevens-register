<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Service;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;

final class ApiKeyServiceTest extends TestCase {
	private const string BASE_URL = 'https://cloud.example.com';
	// The middleware uses the caller's IP address as the audience.
	private const string AUDIENCE = '192.0.2.10';
	private const string OTHER_AUDIENCE = '198.51.100.20';
	private const int DAY_IN_SECONDS = 86400;
	private const int TWO_YEARS_IN_SECONDS = 2 * 31536000;

	/** @var array<string, string> The app config values, keyed by config key. */
	private array $stored = [];

	/** @var list<string> The random keys handed out, in order. */
	private array $generatedKeys = [];

	private string $baseUrl = self::BASE_URL;

	private ApiKeyService $service;

	#[\Override]
	protected function setUp(): void {
		$this->stored = [];
		$this->generatedKeys = [];
		$this->baseUrl = self::BASE_URL;

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getAllValues')
			->willReturnCallback(function (string $app, string $prefix = ''): array {
				$this->assertSame(Application::APP_ID, $app);
				return array_filter(
					$this->stored,
					static fn (string $key): bool => str_starts_with($key, $prefix),
					ARRAY_FILTER_USE_KEY,
				);
			});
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
			->with(256, ISecureRandom::CHAR_ALPHANUMERIC)
			->willReturnCallback(function (): string {
				$key = str_pad('key' . count($this->generatedKeys), 256, 'x');
				$this->generatedKeys[] = $key;
				return $key;
			});

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')
			->willReturnCallback(fn (): string => $this->baseUrl);

		$this->service = new ApiKeyService($appConfig, $secureRandom, $urlGenerator);
	}

	public function testSecretKeysAreOnlySetAfterGenerating(): void {
		$this->assertFalse($this->service->areSecretKeysSet());
		$this->service->generateSecretKeys();
		$this->assertTrue($this->service->areSecretKeysSet());
	}

	public function testSecretKeysAreNotSetWhenOneIsMissing(): void {
		$this->service->generateSecretKeys();
		unset($this->stored[$this->configKey(JwtTokenType::REFRESH_TOKEN)]);

		$this->assertFalse($this->service->areSecretKeysSet());
	}

	public function testGenerateSecretKeysStoresTheHashOfAFreshKeyPerTokenType(): void {
		$this->service->generateSecretKeys();

		$cases = JwtTokenType::cases();
		$this->assertCount(count($cases), $this->generatedKeys);
		foreach ($cases as $i => $type) {
			$this->assertSame(hash('sha256', $this->generatedKeys[$i]), $this->stored[$this->configKey($type)]);
		}
		$this->assertCount(count($cases), array_unique($this->stored), 'Every token type gets its own secret.');
	}

	public function testGenerateSecretKeysReplacesTheOldSecrets(): void {
		$this->service->generateSecretKeys();
		$old = $this->stored;
		$this->service->generateSecretKeys();

		foreach ($old as $key => $value) {
			$this->assertNotSame($value, $this->stored[$key]);
		}
	}

	public function testGenerateSignsTheClaimsWithTheSecretOfTheTokenType(): void {
		$this->service->generateSecretKeys();

		foreach (JwtTokenType::cases() as $type) {
			$token = $this->service->generate(self::AUDIENCE, $type);
			$claims = JWT::decode($token, new Key($this->stored[$this->configKey($type)], ApiKeyService::JWT_ALGORITHM));

			$this->assertSame(self::BASE_URL, $claims->iss);
			$this->assertSame(self::AUDIENCE, $claims->aud);
			$this->assertEqualsWithDelta(time(), $claims->iat, 2);
			$expectedLifetime = JwtTokenType::REFRESH_TOKEN === $type ? self::TWO_YEARS_IN_SECONDS : self::DAY_IN_SECONDS;
			$this->assertEqualsWithDelta($expectedLifetime, $claims->exp - $claims->iat, 1, "Lifetime of a {$type->value} token");
		}
	}

	public function testIsValidAcceptsAGeneratedToken(): void {
		$this->service->generateSecretKeys();

		foreach (JwtTokenType::cases() as $type) {
			$this->assertTrue($this->service->isValid($this->service->generate(self::AUDIENCE, $type), $type, self::AUDIENCE));
		}
	}

	public function testIsValidRejectsATokenOfAnotherType(): void {
		$cases = JwtTokenType::cases();
		if (count($cases) < 2) {
			$this->markTestSkipped('There is only one token type.');
		}
		$this->service->generateSecretKeys();

		foreach ($cases as $i => $type) {
			$otherType = $cases[($i + 1) % count($cases)];
			$this->assertFalse($this->service->isValid($this->service->generate(self::AUDIENCE, $type), $otherType, self::AUDIENCE));
		}
	}

	public function testIsValidRejectsATokenAfterTheSecretsAreRegenerated(): void {
		$this->service->generateSecretKeys();
		$token = $this->service->generate(self::AUDIENCE, JwtTokenType::REFRESH_TOKEN);
		$this->service->generateSecretKeys();

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsATokenSignedWithAnotherSecret(): void {
		$this->service->generateSecretKeys();
		$token = JWT::encode($this->claims(), hash('sha256', 'another secret'), ApiKeyService::JWT_ALGORITHM);

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsATokenForAnotherAudience(): void {
		$this->service->generateSecretKeys();

		foreach (JwtTokenType::cases() as $type) {
			$token = $this->service->generate(self::OTHER_AUDIENCE, $type);
			$this->assertFalse($this->service->isValid($token, $type, self::AUDIENCE));
		}
	}

	public function testIsValidRejectsATokenWithoutAnAudience(): void {
		$this->service->generateSecretKeys();
		$secret = $this->stored[$this->configKey(JwtTokenType::REFRESH_TOKEN)];
		$claims = $this->claims();
		unset($claims['aud']);
		$token = JWT::encode($claims, $secret, ApiKeyService::JWT_ALGORITHM);

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsAnEmptyAudience(): void {
		$this->service->generateSecretKeys();
		$token = $this->service->generate(self::AUDIENCE, JwtTokenType::REFRESH_TOKEN);

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, ''));
	}

	public function testIsValidRejectsATokenFromAnotherIssuer(): void {
		$this->service->generateSecretKeys();
		$token = $this->service->generate(self::AUDIENCE, JwtTokenType::REFRESH_TOKEN);
		$this->baseUrl = 'https://other-cloud.example.com';

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsAnExpiredToken(): void {
		$this->service->generateSecretKeys();
		$secret = $this->stored[$this->configKey(JwtTokenType::REFRESH_TOKEN)];
		$token = JWT::encode($this->claims(exp: time() - 60), $secret, ApiKeyService::JWT_ALGORITHM);

		$this->assertFalse($this->service->isValid($token, JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsMalformedTokens(): void {
		$this->service->generateSecretKeys();
		$token = $this->service->generate(self::AUDIENCE, JwtTokenType::REFRESH_TOKEN);

		$this->assertFalse($this->service->isValid('', JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
		$this->assertFalse($this->service->isValid('not.a.jwt', JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
		$this->assertFalse($this->service->isValid($token . 'x', JwtTokenType::REFRESH_TOKEN, self::AUDIENCE));
	}

	public function testIsValidRejectsEverythingWithoutConfiguredSecrets(): void {
		$token = JWT::encode($this->claims(), hash('sha256', 'any secret'), ApiKeyService::JWT_ALGORITHM);

		foreach (JwtTokenType::cases() as $type) {
			$this->assertFalse($this->service->isValid($token, $type, self::AUDIENCE));
			$this->assertFalse($this->service->isValid('', $type, self::AUDIENCE));
		}
	}

	private function configKey(JwtTokenType $type): string {
		return ApiKeyService::CONFIG_KEY_PREFIX . '_' . $type->value;
	}

	/** @return array<string, int|string> */
	private function claims(?int $exp = null): array {
		return [
			'iss' => self::BASE_URL,
			'aud' => self::AUDIENCE,
			'iat' => time() - 120,
			'exp' => $exp ?? time() + self::DAY_IN_SECONDS,
		];
	}
}

