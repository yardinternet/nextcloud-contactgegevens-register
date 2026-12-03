<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Service;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\Security\ISecureRandom;
use Throwable;

/**
 * Signs and validates the JWTs that give access to the API (ADR 0012).
 *
 * Each token type is signed with its own secret, so a token of one type is never accepted as the other.
 */
class ApiTokenService {
	public const string CONFIG_KEY_PREFIX = 'jwt_secret';
	public const string JWT_ALGORITHM = 'HS256';
	public const int ACCESS_TOKEN_LIFETIME = 3600;
	public const int REFRESH_TOKEN_LIFETIME = 2 * 365 * 86400;
	private const int SECRET_LENGTH = 64;

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ISecureRandom $secureRandom,
		private readonly IConfig $config,
	) {
	}

	public function areSecretsSet(): bool {
		foreach (JwtTokenType::cases() as $type) {
			if ($this->getSecret($type) === '') {
				return false;
			}
		}

		return true;
	}

	/**
	 * Replaces the secret of every token type, which makes every token issued before invalid.
	 */
	public function generateSecrets(): void {
		foreach (JwtTokenType::cases() as $type) {
			$this->appConfig->setValueString(
				Application::APP_ID,
				$this->configKey($type),
				$this->secureRandom->generate(self::SECRET_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC),
				lazy: true,
				sensitive: true,
			);
		}
	}

	/**
	 * @param string $audience IP address of the client; the token only works from that address
	 */
	public function generate(string $audience, JwtTokenType $type): string {
		$now = time();
		$lifetime = $type === JwtTokenType::REFRESH_TOKEN ? self::REFRESH_TOKEN_LIFETIME : self::ACCESS_TOKEN_LIFETIME;

		return JWT::encode(
			[
				'iss' => $this->issuer(),
				'aud' => $audience,
				'iat' => $now,
				'exp' => $now + $lifetime,
			],
			$this->getSecret($type),
			self::JWT_ALGORITHM,
		);
	}

	/**
	 * @param string $audience IP address the request comes from
	 */
	public function isValid(string $jwt, JwtTokenType $type, string $audience): bool {
		if ($jwt === '' || $audience === '') {
			return false;
		}

		try {
			// Throws for a wrong signature, an expired token, a malformed token and a missing secret.
			$claims = JWT::decode($jwt, new Key($this->getSecret($type), self::JWT_ALGORITHM));
		} catch (Throwable) {
			return false;
		}

		// The library accepts a token without an expiry time; every token of the register has one.
		return isset($claims->exp)
			&& ($claims->iss ?? null) === $this->issuer()
			&& ($claims->aud ?? null) === $audience;
	}

	/**
	 * The id of the Nextcloud instance. Not the base URL: that depends on the host of the request, and `occ` has none.
	 */
	private function issuer(): string {
		return $this->config->getSystemValueString('instanceid');
	}

	private function getSecret(JwtTokenType $type): string {
		return $this->appConfig->getValueString(Application::APP_ID, $this->configKey($type), '', lazy: true);
	}

	private function configKey(JwtTokenType $type): string {
		return self::CONFIG_KEY_PREFIX . '_' . $type->value;
	}
}
