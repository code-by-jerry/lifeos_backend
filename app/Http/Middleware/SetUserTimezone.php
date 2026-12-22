<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use DateTimeZone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetUserTimezone
{
    public const string DEFAULT_TIMEZONE = 'Asia/Kolkata';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userTimezone = $request->user()?->getAttribute('timezone');
        $timezone = is_string($userTimezone) ? $userTimezone : self::DEFAULT_TIMEZONE;

        if (! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = self::DEFAULT_TIMEZONE;
        }

        $request->attributes->set('timezone', $timezone);

        return $next($request);
    }
}
