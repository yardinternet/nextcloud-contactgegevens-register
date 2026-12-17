<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Unit\Command;

use OCA\ContactgegevensRegister\Command\PurgeEmpty;
use OCA\ContactgegevensRegister\Service\PurgeService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeEmptyTest extends TestCase {
	private PurgeService&MockObject $purgeService;
	private CommandTester $tester;

	#[\Override]
	protected function setUp(): void {
		$this->purgeService = $this->createMock(PurgeService::class);
		$this->tester = new CommandTester(new PurgeEmpty($this->purgeService));
	}

	public function testDeletesTheEmptyIdentiteiten(): void {
		$this->purgeService->expects($this->once())->method('purgeEmpty')->with(false)->willReturn(4);

		$this->assertSame(Command::SUCCESS, $this->tester->execute([]));
		$this->assertStringContainsString('4 identiteiten deleted', $this->tester->getDisplay());
	}

	public function testDryRunOnlyCounts(): void {
		$this->purgeService->expects($this->once())->method('purgeEmpty')->with(true)->willReturn(1);

		$this->assertSame(Command::SUCCESS, $this->tester->execute(['--dry-run' => true]));
		$this->assertStringContainsString('1 identiteiten would be deleted', $this->tester->getDisplay());
	}
}
