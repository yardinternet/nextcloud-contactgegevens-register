<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Service;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;

class ApiKeyService {
	public const string CONFIG_KEY_PREFIX = 'jwt_secret';
	public const string JWT_ALGORITHM = 'HS256';
	private const int KEY_LENGTH = 256;
	private const int DAY_IN_SECONDS = 86400;
	private const int YEAR_IN_SECONDS = 31536000;

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ISecureRandom $secureRandom,
		private readonly IURLGenerator $urlGenerator,
	) {
	}

	public function areSecretKeysSet(): bool {
		$configValues = $this->appConfig->getAllValues(Application::APP_ID, self::CONFIG_KEY_PREFIX);

		foreach (JwtTokenType::cases() as $type) {
			if (null === ($configValues[$this->configKey($type)] ?? null)) {
				return false;
			}
		}

		return true;
	}

	public function generateSecretKeys(): void {
		foreach (JwtTokenType::cases() as $type) {
			$key = $this->secureRandom->generate(self::KEY_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);

			$this->appConfig->setValueString(
				Application::APP_ID,
				$this->configKey($type),
				hash('sha256', $key),
				lazy: true,
				sensitive: true,
			);
		}
	}

	/**
	 * @param string $audience the audience value for the JWT token, a identiefier (like the url) of the user that will use the token
	 * @param JwtTokenType $jwtTokenType which token type to generate, affects witch secret is used
	 * @return string JWT token
	 */
	public function generate(string $audience, JwtTokenType $jwtTokenType): string {
		$payload = [
			"iss" => $this->urlGenerator->getBaseUrl(),     		// Issuer
			"aud" => $audience,         			        		// Audience
			"iat" => time(),            							// Issued at
			"exp" => $this->tokenExpireTimestamp($jwtTokenType),	// Expire timestamp
		];

		return JWT::encode($payload, $this->getSecretKey($jwtTokenType), self::JWT_ALGORITHM);
	}

	public function isValid(string $jwt, JwtTokenType $jwtTokenType, string $audience): bool {
		try {
			$decoded = JWT::decode($jwt, new Key($this->getSecretKey($jwtTokenType), self::JWT_ALGORITHM));
		} catch (\Exception $e) {
			return false;
		}

		return ($decoded->iss ?? null) === $this->urlGenerator->getBaseUrl() && ($decoded->aud ?? null) === $audience;
	}

	/**
	 * @param JwtTokenType $jwtTokenType witch secret key to return, different JWT token types use different secret keys
	 * @return string secret key
	 */
	private function getSecretKey(JwtTokenType $jwtTokenType): string {
		return $this->appConfig->getValueString(Application::APP_ID, $this->configKey($jwtTokenType), '', lazy: true);
	}

	private function configKey(JwtTokenType $jwtTokenType): string {
		return self::CONFIG_KEY_PREFIX . '_' . $jwtTokenType->value;
	}

	private function tokenExpireTimestamp(JwtTokenType $jwtTokenType): int {
		$timeOffset = self::DAY_IN_SECONDS;

		// Refresh token duration is 2 years
		if (JwtTokenType::REFRESH_TOKEN === $jwtTokenType) {
			$timeOffset = self::YEAR_IN_SECONDS * 2;
		}

		return time() + $timeOffset;
	}
}
