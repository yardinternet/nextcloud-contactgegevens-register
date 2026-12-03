<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Controller;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The only controller that takes a refresh token instead of an access token, or the request gets a 401 (ADR 0012).
 * The endpoint is a public page because the caller is not a Nextcloud user; ApiTokenMiddleware checks the token.
 *
 * @psalm-api Entry point: called through its routes
 */
final class ApiTokenController extends OCSController {
	public function __construct(
		IRequest $request,
		private readonly ApiTokenService $apiTokenService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Exchange the refresh token for an access token
	 *
	 * The access token is valid for one hour, and only from the IP address that asked for it.
	 *
	 * @return DataResponse<Http::STATUS_OK, array{token: string}, array{}>
	 *
	 * 200: Access token issued
	 */
	#[PublicPage]
	#[RequestHeader(name: 'authorization', description: 'Bearer refresh token, checked by ApiTokenMiddleware', indirect: true)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/auth/access-token')]
	public function createAccessToken(): DataResponse {
		// Nextcloud sends `Cache-Control: no-store` with every response, so the token is not kept by a cache.
		return new DataResponse([
			'token' => $this->apiTokenService->generate($this->request->getRemoteAddress(), JwtTokenType::ACCESS_TOKEN),
		]);
	}
}
