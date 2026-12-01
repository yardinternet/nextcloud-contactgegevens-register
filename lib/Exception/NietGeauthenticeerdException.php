<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Exception;

use Exception;

/**
 * The request has no valid API key. The message is safe to return to the client.
 */
final class NietGeauthenticeerdException extends Exception {
}
