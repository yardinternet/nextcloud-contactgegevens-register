<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Controller;

use OCA\ContactgegevensRegister\AppInfo\Application;
use OCA\ContactgegevensRegister\Exception\NietGevondenException;
use OCA\ContactgegevensRegister\ResponseDefinitions;
use OCA\ContactgegevensRegister\Service\ContactgegevenService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * The endpoints are public until the token system is added (ADR 0001 requires access to be denied by default).
 *
 * @psalm-import-type ContactgegevensRegisterContactgegeven from ResponseDefinitions
 * @psalm-import-type ContactgegevensRegisterFout from ResponseDefinitions
 * @psalm-api Entry point: called through its routes
 */
final class ContactgegevenController extends OCSController {
	public function __construct(
		IRequest $request,
		private readonly ContactgegevenService $contactgegevenService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * List the contactgegevens of an identiteit
	 *
	 * @param string $uuid UUID of the identiteit
	 * @param bool $isGeverifieerd Only return verified contactgegevens
	 * @return DataResponse<Http::STATUS_OK, list<ContactgegevensRegisterContactgegeven>, array{}>|DataResponse<Http::STATUS_NOT_FOUND, ContactgegevensRegisterFout, array{}>
	 *
	 * 200: Contactgegevens returned, oldest first
	 * 404: Identiteit not found
	 */
	#[PublicPage]
	#[ApiRoute(verb: 'GET', url: '/api/v1/identiteiten/{uuid}/contactgegevens')]
	public function index(string $uuid, bool $isGeverifieerd = false): DataResponse {
		try {
			return new DataResponse($this->contactgegevenService->findByIdentiteit($uuid, $isGeverifieerd));
		} catch (NietGevondenException $e) {
			return new DataResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}
}
