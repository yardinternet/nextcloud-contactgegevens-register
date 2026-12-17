<?php

declare(strict_types=1);

namespace OCA\ContactgegevensRegister\Enums;

/**
 * A refresh token only buys an access token; an access token opens every other endpoint (ADR 0012).
 */
enum JwtTokenType: string {
	case REFRESH_TOKEN = 'refresh_token';
	case ACCESS_TOKEN = 'access_token';
}
