<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Tests\Integration\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\ContactgegevensRegister\Db\Contactgegeven;
use OCA\ContactgegevensRegister\Db\ContactgegevenMapper;
use OCA\ContactgegevensRegister\Db\Identiteit;
use OCA\ContactgegevensRegister\Db\IdentiteitMapper;
use OCA\ContactgegevensRegister\Service\PurgeService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Server;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Uid\Uuid;
use Test\TestCase;

#[Group('DB')]
final class PurgeServiceTest extends TestCase {
	private PurgeService $purgeService;
	private IdentiteitMapper $identiteitMapper;
	private ContactgegevenMapper $contactgegevenMapper;
	/** @var list<int> */
	private array $createdIds = [];

	#[\Override]
	protected function setUp(): void {
		parent::setUp();
		$this->purgeService = Server::get(PurgeService::class);
		$this->identiteitMapper = Server::get(IdentiteitMapper::class);
		$this->contactgegevenMapper = Server::get(ContactgegevenMapper::class);
	}

	#[\Override]
	protected function tearDown(): void {
		$this->identiteitMapper->deleteByIds($this->createdIds);
		parent::tearDown();
	}

	public function testPurgesTheIdentiteitenSetOnOrBeforeTheDate(): void {
		$earlier = $this->createIdentiteit('1999-12-31 08:00:00');
		$startOfDay = $this->createIdentiteit('2000-01-01 00:00:00');
		$endOfDay = $this->createIdentiteit('2000-01-01 23:59:59');
		$nextDay = $this->createIdentiteit('2000-01-02 00:00:00');
		$contactgegeven = $this->addContactgegeven($endOfDay);

		$deleted = $this->purgeService->purgeByHmacGezetOp(new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')));

		// Other rows from before 2000-01-02 may exist in the test database, so count at least ours.
		$this->assertGreaterThanOrEqual(3, $deleted);
		$this->assertDeleted($earlier);
		$this->assertDeleted($startOfDay);
		$this->assertDeleted($endOfDay);
		$this->assertSame($nextDay->getId(), $this->identiteitMapper->findById($nextDay->getId())->getId());
		$this->assertSame([], $this->contactgegevenMapper->findByIdentiteit($contactgegeven->getIdentiteitId()));
	}

	public function testTakesTheDateInUtc(): void {
		$identiteit = $this->createIdentiteit('2000-01-01 23:00:00');

		// 2000-01-02 00:30 in Amsterdam is still 2000-01-01 in UTC.
		$this->purgeService->purgeByHmacGezetOp(new DateTimeImmutable('2000-01-02 00:30:00', new DateTimeZone('Europe/Amsterdam')));

		$this->assertDeleted($identiteit);
	}

	public function testDryRunDeletesNothing(): void {
		$identiteit = $this->createIdentiteit('2000-01-01 12:00:00');

		$count = $this->purgeService->purgeByHmacGezetOp(new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')), true);

		$this->assertGreaterThanOrEqual(1, $count);
		$this->assertSame($identiteit->getId(), $this->identiteitMapper->findById($identiteit->getId())->getId());
	}

	public function testPurgesEmptyIdentiteitenOlderThan24Hours(): void {
		$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
		$oldEmpty = $this->createIdentiteit($now->modify('-25 hours')->format('Y-m-d H:i:s'));
		$oldWithContactgegeven = $this->createIdentiteit($now->modify('-25 hours')->format('Y-m-d H:i:s'));
		$this->addContactgegeven($oldWithContactgegeven);
		$recentEmpty = $this->createIdentiteit($now->modify('-23 hours')->format('Y-m-d H:i:s'));

		$deleted = $this->purgeService->purgeEmpty();

		$this->assertGreaterThanOrEqual(1, $deleted);
		$this->assertDeleted($oldEmpty);
		$this->assertSame($oldWithContactgegeven->getId(), $this->identiteitMapper->findById($oldWithContactgegeven->getId())->getId());
		$this->assertSame($recentEmpty->getId(), $this->identiteitMapper->findById($recentEmpty->getId())->getId());
	}

	public function testPurgeEmptyDryRunDeletesNothing(): void {
		$identiteit = $this->createIdentiteit('2000-01-01 00:00:00');

		$this->assertGreaterThanOrEqual(1, $this->purgeService->purgeEmpty(true));
		$this->assertSame($identiteit->getId(), $this->identiteitMapper->findById($identiteit->getId())->getId());
	}

	private function createIdentiteit(string $hmacGezetOp): Identiteit {
		$identiteit = new Identiteit();
		$identiteit->setUuid(Uuid::v4()->toRfc4122());
		$identiteit->setHmac(bin2hex(random_bytes(32)));
		$identiteit->setHmacGezetOp(new DateTimeImmutable($hmacGezetOp, new DateTimeZone('UTC')));
		$this->identiteitMapper->insert($identiteit);
		$this->createdIds[] = $identiteit->getId();

		return $identiteit;
	}

	private function addContactgegeven(Identiteit $identiteit): Contactgegeven {
		$contactgegeven = new Contactgegeven();
		$contactgegeven->setUuid(Uuid::v4()->toRfc4122());
		$contactgegeven->setIdentiteitId($identiteit->getId());
		$contactgegeven->setSoort('email');
		$contactgegeven->setWaarde('a@example.org');
		$this->contactgegevenMapper->insert($contactgegeven);

		return $contactgegeven;
	}

	private function assertDeleted(Identiteit $identiteit): void {
		try {
			$this->identiteitMapper->findById($identiteit->getId());
			$this->fail('Identiteit ' . $identiteit->getId() . ' still exists');
		} catch (DoesNotExistException) {
			$this->addToAssertionCount(1);
		}
	}
}
