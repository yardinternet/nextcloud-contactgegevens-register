<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Middleware;

use Exception;
use OCA\ContactgegevensRegister\Controller\ApiTokenController;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Exception\NietGeauthenticeerdException;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;

/**
 * Denies every request to the app's controllers that lacks the Bearer token.
 *
 * A refusal counts as a failed attempt for Nextcloud's brute force protection. Once an IP address has made too many,
 * `sleepDelayOrThrowOnMax()` throws, and core's BruteForceMiddleware turns that into a 429.
 */
final class ApiKeyMiddleware extends Middleware {
	public const string HEADER = 'authorization';
	private const string THROTTLE_ACTION = 'contactgegevensregister_api_key';

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IRequest $request,
		private readonly ApiKeyService $apiKeyService,
		private readonly IThrottler $throttler,
	) {
	}

	/**
	 * @throws MaxDelayReached when the IP address made too many failed attempts
	 * @throws NietGeauthenticeerdException when the key is missing or wrong
	 */
	#[\Override]
	public function beforeController(Controller $controller, string $methodName): void {
		$ip = $this->request->getRemoteAddress();
		$this->throttler->sleepDelayOrThrowOnMax($ip, self::THROTTLE_ACTION);

		// ApiTokenController generates the access tokes, so access to this controller depends on the validity of the refresh token
		$jwtTokenType = $controller::class === ApiTokenController::class ? JwtTokenType::REFRESH_TOKEN : JwtTokenType::ACCESS_TOKEN;

		$token = $this->getBearerToken();

		// using the IP as the audience value makes sure that only the IP that created the token, can use the token.
		if ('' === $token && false === $this->apiKeyService->isValid($token, $jwtTokenType, $this->request->getRemoteAddress())) {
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

	private function getBearerToken(): string
	{
		$bearerToken = $this->request->getHeader(self::HEADER);
		$token = preg_match('/^Bearer\s+(\S+)$/i', $bearerToken, $matches);
		return $matches[1] ?? '';
	}
}
