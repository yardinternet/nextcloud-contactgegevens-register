<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\BackgroundJob;

use OCA\ContactgegevensRegister\BackgroundJob\PurgeEmptyIdentiteiten;
use OCA\ContactgegevensRegister\Service\PurgeService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class PurgeEmptyIdentiteitenTest extends TestCase {
	private PurgeService&MockObject $purgeService;
	private LoggerInterface&MockObject $logger;
	private PurgeEmptyIdentiteiten $job;

	#[\Override]
	protected function setUp(): void {
		$this->purgeService = $this->createMock(PurgeService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(1_000_000);
		$this->job = new PurgeEmptyIdentiteiten($timeFactory, $this->purgeService, $this->logger);
	}

	public function testRunsHourlyAndTimeSensitive(): void {
		$this->assertSame(3600, $this->job->getInterval());
		$this->assertTrue($this->job->isTimeSensitive());
	}

	public function testPurgesTheEmptyIdentiteitenAndLogsTheCount(): void {
		$this->purgeService->expects($this->once())->method('purgeEmpty')->with()->willReturn(2);
		$this->logger->expects($this->once())->method('info')->with($this->anything(), ['count' => 2]);

		$this->job->start($this->createMock(IJobList::class));
	}

	public function testLogsNothingWhenNothingWasPurged(): void {
		$this->purgeService->method('purgeEmpty')->willReturn(0);
		$this->logger->expects($this->never())->method('info');

		$this->job->start($this->createMock(IJobList::class));
	}
}
