<?php

namespace Webweaver\Core;

use CodeIgniter\Router\RouteCollection;

/**
 * The core's routes, added by the app inside its own `/v1` group:
 *
 * ```php
 * $routes->group('v1', static function ($routes) {
 *     \Webweaver\Core\Routes::auth($routes);
 *     \Webweaver\Core\Routes::apple($routes);
 *     \Webweaver\Core\Routes::google($routes);
 *     \Webweaver\Core\Routes::account($routes);
 *     \Webweaver\Core\Routes::system($routes);
 *     // the app's own routes …
 * });
 * ```
 *
 * Explicit on purpose (not module auto-discovery), so an app sees in its own Routes.php what it serves.
 */
final class Routes
{
    private const AUTH = '\Webweaver\Core\Controllers\AuthController::';
    private const APPLE = '\Webweaver\Core\Controllers\AppleController::';
    private const GOOGLE = '\Webweaver\Core\Controllers\GoogleController::';
    private const ACCOUNT = '\Webweaver\Core\Controllers\AccountController::';
    private const SYSTEM = '\Webweaver\Core\Controllers\SystemController::';

    /** Email and password. Limits as WoofPilot (spec 09). */
    public static function auth(RouteCollection $routes): void
    {
        $routes->post('auth/register', self::AUTH . 'register', ['filter' => 'throttle:5,60']);
        $routes->post('auth/login', self::AUTH . 'login', ['filter' => 'throttle:10,60']);
        $routes->post('auth/logout', self::AUTH . 'logout');
        $routes->post('auth/verify/send', self::AUTH . 'sendVerification', ['filter' => ['bearerAuth', 'throttle:5,60']]);
        $routes->post('auth/verify', self::AUTH . 'verify', ['filter' => ['bearerAuth', 'throttle:10,60']]);
        $routes->post('auth/password/forgot', self::AUTH . 'forgotPassword', ['filter' => 'throttle:5,60']);
        $routes->post('auth/password/reset', self::AUTH . 'resetPassword', ['filter' => 'throttle:10,60']);
        $routes->put('auth/password', self::AUTH . 'changePassword', ['filter' => ['bearerAuth', 'throttle:5,60']]);
    }

    /** Sign in with Apple (Cask & Label spec 02 §2): 10 per minute per address. */
    public static function apple(RouteCollection $routes): void
    {
        $routes->post('auth/apple', self::APPLE . 'signIn', ['filter' => 'throttle:10,60']);
    }

    /** Sign in with Google (Cask & Label spec 02 §2): 10 per minute per address. */
    public static function google(RouteCollection $routes): void
    {
        $routes->post('auth/google', self::GOOGLE . 'signIn', ['filter' => 'throttle:10,60']);
    }

    /** `DELETE /account` (no confirmed address needed: deleting must always be possible). 5 per minute. */
    public static function account(RouteCollection $routes): void
    {
        $routes->delete('account', self::ACCOUNT . 'delete', ['filter' => ['bearerAuth', 'throttle:5,60']]);
    }

    /** `GET /version` (public) and `POST /system/migrate` (migrate secret). */
    public static function system(RouteCollection $routes): void
    {
        $routes->get('version', self::SYSTEM . 'version', ['filter' => 'throttle:60,60']);
        $routes->post('system/migrate', self::SYSTEM . 'migrate', ['filter' => 'migrateAuth']);
    }
}
