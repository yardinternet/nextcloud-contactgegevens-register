<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Middleware;

use Exception;
use OCA\ContactgegevensRegister\Controller\ApiTokenController;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Exception\NietGeauthenticeerdException;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;

/**
 * Denies every request to the app's controllers that lacks a valid Bearer token (ADR 0012).
 *
 * A refusal counts as a failed attempt for Nextcloud's brute force protection. Once an IP address has made too many,
 * `sleepDelayOrThrowOnMax()` throws, and core's BruteForceMiddleware turns that into a 429.
 */
final class ApiTokenMiddleware extends Middleware {
	public const string HEADER = 'Authorization';
	private const string THROTTLE_ACTION = 'contactgegevensregister_api_token';

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IRequest $request,
		private readonly ApiTokenService $apiTokenService,
		private readonly IThrottler $throttler,
	) {
	}

	/**
	 * @throws MaxDelayReached when the IP address made too many failed attempts
	 * @throws NietGeauthenticeerdException when the token is missing or invalid
	 */
	#[\Override]
	public function beforeController(Controller $controller, string $methodName): void {
		$ip = $this->request->getRemoteAddress();
		$this->throttler->sleepDelayOrThrowOnMax($ip, self::THROTTLE_ACTION);

		// ApiTokenController hands out the access tokens, so it is the one controller that takes a refresh token.
		$type = $controller instanceof ApiTokenController ? JwtTokenType::REFRESH_TOKEN : JwtTokenType::ACCESS_TOKEN;

		// The IP address is the audience of the token, so a token only works from the address it was issued for.
		if (!$this->apiTokenService->isValid($this->getBearerToken(), $type, $ip)) {
			$this->throttler->registerAttempt(self::THROTTLE_ACTION, $ip);
			throw new NietGeauthenticeerdException('Missing or invalid Bearer token');
		}

		$this->throttler->resetDelay($ip, self::THROTTLE_ACTION, []);
	}

	/**
	 * Core's OCSMiddleware wraps a 401 from an OCS controller in the OCS envelope, with the message in `ocs.meta`.
	 */
	#[\Override]
	public function afterException(Controller $controller, string $methodName, Exception $exception): Response {
		if ($exception instanceof NietGeauthenticeerdException) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_UNAUTHORIZED);
		}

		throw $exception;
	}

	/**
	 * @return string the token, or an empty string when the header is missing or is not a Bearer header
	 */
	private function getBearerToken(): string {
		if (preg_match('/^Bearer\s+(\S+)$/i', $this->request->getHeader(self::HEADER), $matches) !== 1) {
			return '';
		}

		return $matches[1];
	}
}
