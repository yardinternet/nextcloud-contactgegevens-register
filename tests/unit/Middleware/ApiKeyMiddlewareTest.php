<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Middleware;

use Exception;
use OCA\ContactgegevensRegister\Controller\ApiTokenController;
use OCA\ContactgegevensRegister\Enums\JwtTokenType;
use OCA\ContactgegevensRegister\Exception\NietGeauthenticeerdException;
use OCA\ContactgegevensRegister\Middleware\ApiKeyMiddleware;
use OCA\ContactgegevensRegister\Service\ApiKeyService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\Bruteforce\MaxDelayReached;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ApiKeyMiddlewareTest extends TestCase {
	private const string IP = '192.0.2.10';
	private const string ACTION = 'contactgegevensregister_api_key';
	private const string TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwczovL2Nsb3VkLmV4YW1wbGUuY29tIn0.c2lnbmF0dXJl';

	private IRequest&MockObject $request;
	private ApiKeyService&MockObject $apiKeyService;
	private IThrottler&MockObject $throttler;
	private OCSController&MockObject $controller;
	private ApiKeyMiddleware $middleware;

	#[\Override]
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getRemoteAddress')->willReturn(self::IP);
		$this->apiKeyService = $this->createMock(ApiKeyService::class);
		$this->throttler = $this->createMock(IThrottler::class);
		// Any controller other than ApiTokenController takes an access token.
		$this->controller = $this->createMock(OCSController::class);

		$this->middleware = new ApiKeyMiddleware($this->request, $this->apiKeyService, $this->throttler);
	}

	public function testLetsAValidAccessTokenThroughAndResetsTheDelay(): void {
		$this->sendAuthorizationHeader('Bearer ' . self::TOKEN);
		$this->apiKeyService->expects($this->once())
			->method('isValid')
			->with(self::TOKEN, JwtTokenType::ACCESS_TOKEN, self::IP)
			->willReturn(true);
		$this->throttler->expects($this->never())->method('registerAttempt');
		$this->throttler->expects($this->once())->method('resetDelay')->with(self::IP, self::ACTION, []);

		$this->middleware->beforeController($this->controller, 'create');
	}

	public function testTheTokenControllerTakesARefreshToken(): void {
		$this->sendAuthorizationHeader('Bearer ' . self::TOKEN);
		$this->apiKeyService->expects($this->once())
			->method('isValid')
			->with(self::TOKEN, JwtTokenType::REFRESH_TOKEN, self::IP)
			->willReturn(true);
		$this->throttler->expects($this->once())->method('resetDelay')->with(self::IP, self::ACTION, []);

		$tokenController = new ApiTokenController($this->request, $this->apiKeyService);
		$this->middleware->beforeController($tokenController, 'getAccessToken');
	}

	public function testRefusesAnInvalidTokenAndRegistersAnAttempt(): void {
		$this->sendAuthorizationHeader('Bearer fout');
		$this->apiKeyService->method('isValid')
			->with('fout', JwtTokenType::ACCESS_TOKEN, self::IP)
			->willReturn(false);
		$this->throttler->expects($this->once())->method('registerAttempt')->with(self::ACTION, self::IP);
		$this->throttler->expects($this->never())->method('resetDelay');

		$this->expectException(NietGeauthenticeerdException::class);
		$this->middleware->beforeController($this->controller, 'create');
	}

	public function testRefusesAMissingToken(): void {
		// IRequest::getHeader() returns an empty string for a header that wasn't sent.
		$this->sendAuthorizationHeader('');
		$this->apiKeyService->method('isValid')
			->with('', JwtTokenType::ACCESS_TOKEN, self::IP)
			->willReturn(false);
		$this->throttler->expects($this->once())->method('registerAttempt')->with(self::ACTION, self::IP);
		$this->throttler->expects($this->never())->method('resetDelay');

		$this->expectException(NietGeauthenticeerdException::class);
		$this->middleware->beforeController($this->controller, 'create');
	}

	public function testChecksTheThrottleBeforeTheToken(): void {
		$this->throttler->expects($this->once())
			->method('sleepDelayOrThrowOnMax')
			->with(self::IP, self::ACTION)
			->willThrowException(new MaxDelayReached());
		$this->apiKeyService->expects($this->never())->method('isValid');

		$this->expectException(MaxDelayReached::class);
		$this->middleware->beforeController($this->controller, 'create');
	}

	public function testTurnsARefusalInto401(): void {
		$response = $this->middleware->afterException(
			$this->controller,
			'create',
			new NietGeauthenticeerdException('Missing or invalid Bearer token'),
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['message' => 'Missing or invalid Bearer token'], $response->getData());
	}

	public function testLeavesOtherExceptionsAlone(): void {
		$exception = new Exception('iets anders');

		$this->expectExceptionObject($exception);
		$this->middleware->afterException($this->controller, 'create', $exception);
	}

	private function sendAuthorizationHeader(string $value): void {
		$this->request->method('getHeader')->with(ApiKeyMiddleware::HEADER)->willReturn($value);
	}
}
