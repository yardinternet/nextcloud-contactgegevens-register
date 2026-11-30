<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use DateTimeImmutable;
use OCA\ContactgegevensRegister\Command\Purge;
use OCA\ContactgegevensRegister\Service\PurgeService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeTest extends TestCase {
	private PurgeService&MockObject $purgeService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->purgeService = $this->createMock(PurgeService::class);
		$this->tester = new CommandTester(new Purge($this->purgeService));
	}

	public function testDeletesUpToTheDateInUtc(): void {
		$this->purgeService->expects($this->once())
			->method('purgeByHmacGezetOp')
			->with(
				$this->callback(fn (DateTimeImmutable $datum): bool => $datum->format('Y-m-d H:i:s e') === '2026-11-26 00:00:00 UTC'),
				false,
			)
			->willReturn(3);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['date' => '2026-11-26']));
		$this->assertStringContainsString('3 identiteiten deleted', $this->tester->getDisplay());
	}

	public function testDryRunOnlyCounts(): void {
		$this->purgeService->expects($this->once())
			->method('purgeByHmacGezetOp')
			->with($this->anything(), true)
			->willReturn(2);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['date' => '2026-11-26', '--dry-run' => true]));
		$this->assertStringContainsString('2 identiteiten would be deleted', $this->tester->getDisplay());
	}

	#[DataProvider('invalidDates')]
	public function testRejectsAnInvalidDate(string $date): void {
		$this->purgeService->expects($this->never())->method('purgeByHmacGezetOp');

		$this->assertSame(Command::INVALID, $this->tester->execute(['date' => $date]));
		$this->assertStringContainsString('Y-m-d', $this->tester->getDisplay());
	}

	/** @return array<string, array{string}> */
	public static function invalidDates(): array {
		return [
			'other format' => ['26-11-2026'],
			'non-existent day' => ['2026-02-31'],
			'with time' => ['2026-11-26 12:00'],
			'not a date' => ['yesterday'],
		];
	}
}
