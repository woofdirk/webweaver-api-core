<?php

namespace Webweaver\Core\Libraries\Http;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Negotiate;

/**
 * The language of this request's messages, from `Accept-Language` among the app's `Config\App::$supportedLocales`
 * (Cask & Label: en, nl; English is the fallback). Done by the core itself, also before a controller runs (errors
 * from filters), and independent of `negotiateLocale` in the app's config.
 */
final class Locale
{
    public static function apply(): string
    {
        $request = service('request');
        if (! $request instanceof IncomingRequest) {
            return service('language')->getLocale();
        }
        $supported = config('App')->supportedLocales;
        $locale    = $request->getHeaderLine('Accept-Language') !== ''
            // A negotiator of its own: CodeIgniter's shared one stays bound to the first request of the process.
            ? (new Negotiate($request))->language($supported)
            : config('App')->defaultLocale;
        $request->setLocale($locale);
        service('language')->setLocale($locale);

        return $locale;
    }
}
