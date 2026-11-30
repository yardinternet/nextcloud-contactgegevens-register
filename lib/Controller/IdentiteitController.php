<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Controller;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Exception\NietGevondenException;
use OCA\ContactgegevensRegister\Exception\OngeldigeInvoerException;
use OCA\ContactgegevensRegister\ResponseDefinitions;
use OCA\ContactgegevensRegister\Service\IdentiteitService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\RequestHeader;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Every request needs the API key of the Mijn Omgeving in the X-Api-Key header, or it gets a 401 (ADR 0012). The
 * endpoints are public pages because the caller is not a Nextcloud user; ApiKeyMiddleware checks the key.
 *
 * @psalm-import-type ContactgegevensRegisterIdentiteit from ResponseDefinitions
 * @psalm-import-type ContactgegevensRegisterFout from ResponseDefinitions
 * @psalm-api Entry point: called through its routes
 */
final class IdentiteitController extends OCSController {
	public function __construct(
		IRequest $request,
		private readonly IdentiteitService $identiteitService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Find or create the identiteit of an HMAC
	 *
	 * During a key rotation the client also sends the HMAC of the previous key. An identiteit that only has
	 * that HMAC is re-keyed and keeps its UUID.
	 *
	 * @param string $hmac HMAC-SHA256 of the login identifier, 64 lowercase hexadecimal characters
	 * @param string|null $vorigeHmac HMAC of the login identifier with the previous key, only during a key rotation
	 * @return DataResponse<Http::STATUS_OK, ContactgegevensRegisterIdentiteit, array{}>|DataResponse<Http::STATUS_CREATED, ContactgegevensRegisterIdentiteit, array{}>|DataResponse<Http::STATUS_BAD_REQUEST, ContactgegevensRegisterFout, array{}>
	 *
	 * 200: Existing identiteit found or re-keyed
	 * 201: Identiteit created
	 * 400: Invalid HMAC, or vorigeHmac equals hmac
	 */
	#[PublicPage]
	#[RequestHeader(name: 'x-api-key', description: 'API key of the Mijn Omgeving, checked by ApiKeyMiddleware', indirect: true)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/identiteiten')]
	public function create(string $hmac, ?string $vorigeHmac = null): DataResponse {
		try {
			$result = $this->identiteitService->findOrCreate($hmac, $vorigeHmac);
		} catch (OngeldigeInvoerException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new DataResponse(
			$result['identiteit']->jsonSerialize(),
			$result['aangemaakt'] ? Http::STATUS_CREATED : Http::STATUS_OK,
		);
	}

	/**
	 * Delete an identiteit and its contactgegevens
	 *
	 * @param string $uuid UUID of the identiteit
	 * @return DataResponse<Http::STATUS_NO_CONTENT, list<empty>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, ContactgegevensRegisterFout, array{}>
	 *
	 * 204: Identiteit deleted
	 * 404: Identiteit not found
	 */
	#[PublicPage]
	#[RequestHeader(name: 'x-api-key', description: 'API key of the Mijn Omgeving, checked by ApiKeyMiddleware', indirect: true)]
	#[ApiRoute(verb: 'DELETE', url: '/api/v1/identiteiten/{uuid}')]
	public function destroy(string $uuid): DataResponse {
		try {
			$this->identiteitService->delete($uuid);
		} catch (NietGevondenException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return new DataResponse([], Http::STATUS_NO_CONTENT);
	}
}
