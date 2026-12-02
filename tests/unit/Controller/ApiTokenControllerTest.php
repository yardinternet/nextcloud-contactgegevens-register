<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Controller;

use OCA\ContactgegevensRegister\Controller\ApiTokenController;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ApiTokenControllerTest extends TestCase {
	private const string TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwczovL2Nsb3VkLmV4YW1wbGUuY29tIn0.c2lnbmF0dXJl';
	private const string IP_ADDRESS = '203.0.113.7';

	private ApiKeyService&MockObject $apiKeyService;
	private ApiTokenController $controller;

	#[\Override]
	protected function setUp(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn(self::IP_ADDRESS);

		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->controller = new ApiTokenController($request, $this->apiKeyService);
	}

	public function testReturnsAnAccessTokenForTheCallersIpAddress(): void {
		$this->apiKeyService->expects($this->once())
			->method('generate')
			->with(self::IP_ADDRESS, JwtTokenType::ACCESS_TOKEN)
			->willReturn(self::TOKEN);

		$response = $this->controller->getAccessToken();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['token' => self::TOKEN], $response->getData());
	}

	public function testNeverHandsOutARefreshToken(): void {
		$this->apiKeyService->expects($this->once())
			->method('generate')
			->with($this->anything(), $this->logicalNot($this->identicalTo(JwtTokenType::REFRESH_TOKEN)))
			->willReturn(self::TOKEN);

		$this->controller->getAccessToken();
	}

	public function testDoesNotTouchTheSecretKeys(): void {
		$this->apiKeyService->expects($this->never())->method('generateSecretKeys');
		$this->apiKeyService->method('generate')->willReturn(self::TOKEN);

		$this->controller->getAccessToken();
	}
}

