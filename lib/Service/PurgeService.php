<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\ContactgegevensRegister\Db\IdentiteitMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;

class PurgeService {
	/** How long an identiteit without contactgegevens is kept, counted from its hmac_gezet_op (ADR 0011). */
	private const int EMPTY_MAX_AGE_SECONDS = 24 * 60 * 60;

	/** @psalm-suppress PossiblyUnusedMethod Instantiated by the DI container */
	public function __construct(
		private readonly IdentiteitMapper $identiteitMapper,
		private readonly ITimeFactory $timeFactory,
	) {
	}

	/**
	 * Deletes the identiteiten whose hmac was set on this day (UTC) or earlier, with their contactgegevens.
	 * Run after a key rotation with the last day before the overlap window (ADR 0009).
	 *
	 * @param DateTimeImmutable $datum only its date in UTC counts
	 * @return int the number of deleted identiteiten, or with $dryRun the number that would be deleted
	 * @throws Exception
	 */
	public function purgeByHmacGezetOp(DateTimeImmutable $datum, bool $dryRun = false): int {
		$nextDay = $datum->setTimezone(new DateTimeZone('UTC'))->setTime(0, 0)->modify('+1 day');
		$ids = $this->identiteitMapper->findIdsWithHmacGezetOpBefore($nextDay);

		return $dryRun ? count($ids) : $this->identiteitMapper->deleteByIds($ids);
	}

	/**
	 * Deletes the identiteiten without contactgegevens whose hmac was set more than 24 hours ago (ADR 0011).
	 *
	 * @return int the number of deleted identiteiten, or with $dryRun the number that would be deleted
	 * @throws Exception
	 */
	public function purgeEmpty(bool $dryRun = false): int {
		$moment = $this->timeFactory->now()
			->setTimezone(new DateTimeZone('UTC'))
			->modify(sprintf('-%d seconds', self::EMPTY_MAX_AGE_SECONDS));
		$ids = $this->identiteitMapper->findIdsWithoutContactgegevensBefore($moment);

		return $dryRun ? count($ids) : $this->identiteitMapper->deleteByIds($ids);
	}
}
