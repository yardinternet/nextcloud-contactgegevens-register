<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Controller;

use OCA\ContactgegevensRegister\Controller\ApiTokenController;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiTokenService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ApiTokenControllerTest extends TestCase {
	private const string TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwczovL2Nsb3VkLmV4YW1wbGUuY29tIn0.c2lnbmF0dXJl';
	private const string IP_ADDRESS = '203.0.113.7';

	private ApiTokenService&MockObject $apiTokenService;
	private ApiTokenController $controller;

	#[\Override]
	protected function setUp(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn(self::IP_ADDRESS);

		$this->apiTokenService = $this->createMock(ApiTokenService::class);
		$this->controller = new ApiTokenController($request, $this->apiTokenService);
	}

	public function testReturnsAnAccessTokenForTheCallersIpAddress(): void {
		// Never a refresh token: that would let a client extend its own access forever.
		$this->apiTokenService->expects($this->once())
			->method('generate')
			->with(self::IP_ADDRESS, JwtTokenType::ACCESS_TOKEN)
			->willReturn(self::TOKEN);

		$response = $this->controller->createAccessToken();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['token' => self::TOKEN], $response->getData());
	}

	public function testDoesNotTouchTheSecrets(): void {
		$this->apiTokenService->expects($this->never())->method('generateSecrets');
		$this->apiTokenService->method('generate')->willReturn(self::TOKEN);

		$this->controller->createAccessToken();
	}
}
