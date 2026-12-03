<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\AppInfo;

use OCA\ContactgegevensRegister\Middleware\ApiTokenMiddleware;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/** @psalm-suppress UnusedClass */
final class Application extends App implements IBootstrap {
	public const string APP_ID = 'contactgegevensregister';

	/** @psalm-suppress PossiblyUnusedMethod */
	public function __construct() {
		parent::__construct(self::APP_ID);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		$context->registerMiddleware(ApiTokenMiddleware::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
