<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\BackgroundJob;

use OCA\ContactgegevensRegister\Service\PurgeService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Deletes the identiteiten without contactgegevens whose hmac was set more than 24 hours ago (ADR 0011).
 *
 * @psalm-api Entry point: registered in appinfo/info.xml
 */
final class PurgeEmptyIdentiteiten extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private readonly PurgeService $purgeService,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(60 * 60);
		// Time sensitive, so a maintenance window can't hold the job back: empty identiteiten are kept 24 hours at most.
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
	}

	/** @param mixed $argument unused */
	#[\Override]
	protected function run($argument): void {
		$deleted = $this->purgeService->purgeEmpty();
		if ($deleted > 0) {
			$this->logger->info('Purged {count} identiteiten without contactgegevens', ['count' => $deleted]);
		}
	}
}
