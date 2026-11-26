<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Controller;

use OCA\ContactgegevensRegister\Controller\ContactgegevenController;
use OCA\ContactgegevensRegister\Exception\DubbelContactgegevenException;
use OCA\ContactgegevensRegister\Exception\NietGevondenException;
use OCA\ContactgegevensRegister\Exception\OngeldigeInvoerException;
use OCA\ContactgegevensRegister\Service\ContactgegevenService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ContactgegevenControllerTest extends TestCase {
	private const string IDENTITEIT_UUID = '0b5b2d8e-6a43-4c1f-9a51-2a3c1f1e7d10';
	private const array CONTACTGEGEVEN = [
		'uuid' => '5d1f6c55-3f0e-4e8a-9a0e-6a8f5b8a2c11',
		'identiteit' => self::IDENTITEIT_UUID,
		'soort' => 'email',
		'waarde' => 'jan@example.org',
		'geverifieerdOp' => '2026-11-26',
		'isPrimair' => true,
	];

	private ContactgegevenService&MockObject $contactgegevenService;
	private ContactgegevenController $controller;

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->contactgegevenService = $this->createMock(ContactgegevenService::class);
		$this->controller = new ContactgegevenController($this->createMock(IRequest::class), $this->contactgegevenService);
	}

	public function testIndexReturnsTheContactgegevens(): void {
		$this->contactgegevenService->expects($this->once())
			->method('findByIdentiteit')
			->with(self::IDENTITEIT_UUID, true)
			->willReturn([self::CONTACTGEGEVEN]);

		$response = $this->controller->index(self::IDENTITEIT_UUID, true);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([self::CONTACTGEGEVEN], $response->getData());
	}

	public function testIndexReturns404ForUnknownIdentiteit(): void {
		$this->contactgegevenService->method('findByIdentiteit')->willThrowException(new NietGevondenException('Identiteit not found'));

		$response = $this->controller->index(self::IDENTITEIT_UUID);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Identiteit not found'], $response->getData());
	}

	public function testCreateReturns201(): void {
		$this->contactgegevenService->expects($this->once())
			->method('add')
			->with(self::IDENTITEIT_UUID, 'email', 'jan@example.org')
			->willReturn(self::CONTACTGEGEVEN);

		$response = $this->controller->create(self::IDENTITEIT_UUID, 'email', 'jan@example.org');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(self::CONTACTGEGEVEN, $response->getData());
	}

	/**
	 * @return array<string, array{\Exception, int}>
	 */
	public static function createErrors(): array {
		return [
			'invalid input' => [new OngeldigeInvoerException('waarde must be a valid email address'), Http::STATUS_BAD_REQUEST],
			'unknown identiteit' => [new NietGevondenException('Identiteit not found'), Http::STATUS_NOT_FOUND],
			'duplicate' => [new DubbelContactgegevenException('The identiteit already has this email'), Http::STATUS_CONFLICT],
		];
	}

	#[DataProvider('createErrors')]
	public function testCreateMapsErrors(\Exception $exception, int $status): void {
		$this->contactgegevenService->method('add')->willThrowException($exception);

		$response = $this->controller->create(self::IDENTITEIT_UUID, 'email', 'jan@example.org');

		$this->assertSame($status, $response->getStatus());
		$this->assertSame(['message' => $exception->getMessage()], $response->getData());
	}

	public function testVerifyReturnsTheContactgegeven(): void {
		$this->contactgegevenService->expects($this->once())
			->method('verify')
			->with(self::CONTACTGEGEVEN['uuid'])
			->willReturn(self::CONTACTGEGEVEN);

		$response = $this->controller->verify(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(self::CONTACTGEGEVEN, $response->getData());
	}

	public function testVerifyReturns404ForUnknownContactgegeven(): void {
		$this->contactgegevenService->method('verify')->willThrowException(new NietGevondenException('Contactgegeven not found'));

		$response = $this->controller->verify(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Contactgegeven not found'], $response->getData());
	}

	public function testMakePrimairReturnsTheContactgegeven(): void {
		$this->contactgegevenService->expects($this->once())
			->method('makePrimair')
			->with(self::CONTACTGEGEVEN['uuid'])
			->willReturn(self::CONTACTGEGEVEN);

		$response = $this->controller->makePrimair(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(self::CONTACTGEGEVEN, $response->getData());
	}

	public function testMakePrimairReturns404ForUnknownContactgegeven(): void {
		$this->contactgegevenService->method('makePrimair')->willThrowException(new NietGevondenException('Contactgegeven not found'));

		$response = $this->controller->makePrimair(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Contactgegeven not found'], $response->getData());
	}

	public function testDestroyReturns204(): void {
		$this->contactgegevenService->expects($this->once())->method('delete')->with(self::CONTACTGEGEVEN['uuid']);

		$response = $this->controller->destroy(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testDestroyReturns404ForUnknownContactgegeven(): void {
		$this->contactgegevenService->method('delete')->willThrowException(new NietGevondenException('Contactgegeven not found'));

		$response = $this->controller->destroy(self::CONTACTGEGEVEN['uuid']);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertInstanceOf(DataResponse::class, $response);
		$this->assertSame(['message' => 'Contactgegeven not found'], $response->getData());
	}
}
