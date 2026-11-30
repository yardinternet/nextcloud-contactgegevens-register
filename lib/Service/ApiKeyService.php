<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Service;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/**
 * The one API key of the Mijn Omgeving (ADR 0012). Only the SHA-256 hash of the key is stored; a random key this long
 * can't be found from its hash, so no slow password hash is needed.
 */
class ApiKeyService {
	public const string CONFIG_KEY = 'api_key_hash';
	private const int KEY_LENGTH = 64;

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ISecureRandom $secureRandom,
	) {
	}

	public function exists(): bool {
		return $this->storedHash() !== '';
	}

	/**
	 * Generate a new key and store its hash. A key that existed stops working at once.
	 *
	 * @return string The key itself, which is not stored and can't be shown again
	 */
	public function generate(): string {
		$key = $this->secureRandom->generate(self::KEY_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
		$this->appConfig->setValueString(
			Application::APP_ID,
			self::CONFIG_KEY,
			hash('sha256', $key),
			lazy: true,
			sensitive: true,
		);

		return $key;
	}

	public function revoke(): void {
		$this->appConfig->deleteKey(Application::APP_ID, self::CONFIG_KEY);
	}

	/**
	 * Whether the key is the configured one. Without a configured key, no key is valid.
	 */
	public function isValid(string $key): bool {
		$storedHash = $this->storedHash();
		if ($storedHash === '' || $key === '') {
			return false;
		}

		return hash_equals($storedHash, hash('sha256', $key));
	}

	private function storedHash(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::CONFIG_KEY, '', lazy: true);
	}
}
