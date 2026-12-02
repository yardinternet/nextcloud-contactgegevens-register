<?php

namespace OCA\ContactgegevensRegister\Enums;

enum JwtTokenType: string
{
	case REFRESH_TOKEN = 'refresh_token';
	case ACCESS_TOKEN = 'access_token';
}
