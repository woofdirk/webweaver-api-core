<?php

namespace Webweaver\Core\Config;

use Webweaver\Core\Filters\BearerAuthFilter;
use Webweaver\Core\Filters\MigrateAuthFilter;
use Webweaver\Core\Filters\ThrottleFilter;
use Webweaver\Core\Filters\VerifiedFilter;

/** Adds the core's filter aliases to the app's `Config\Filters` (CodeIgniter registrars, found by discovery). */
class Registrar
{
    public static function Filters(): array
    {
        return [
            'aliases' => [
                'bearerAuth'  => BearerAuthFilter::class,
                'verified'    => VerifiedFilter::class,
                'throttle'    => ThrottleFilter::class,
                'migrateAuth' => MigrateAuthFilter::class,
            ],
        ];
    }
}
