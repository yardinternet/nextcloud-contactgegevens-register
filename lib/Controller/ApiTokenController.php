<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Controller;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

final class ApiTokenController extends OCSController {
	public function __construct(
		IRequest $request,
		private readonly ApiKeyService $apiKeyService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Get access token
	 *
	 * @return DataResponse<Http::STATUS_OK, array<string, string>, array{}> list containing access token
	 *
	 * 200: Contactgegeven verified
	 */
	#[PublicPage]
	#[RequestHeader(name: 'authorization', description: 'Bearer Token, containing refresh token', indirect: true)]
	#[ApiRoute(verb: 'GET', url: '/api/v1/auth/access-token')]
	public function getAccessToken(): DataResponse {
		return new DataResponse([
			'token' => $this->apiKeyService->generate($this->request->getRemoteAddress(), JwtTokenType::ACCESS_TOKEN), // using the IP as the audience value makes sure that only the IP that created the token, can use the token.
		]);
	}

}
