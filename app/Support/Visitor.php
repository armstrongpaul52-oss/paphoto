<?php

namespace App\Support;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * An anonymous identity for visitors who are not signed in, so that they can
 * rate and save images. The id lives in a long-lived cookie, with the session
 * as a fallback for browsers that refuse the cookie. The cookie is only set after the
 * visitor has accepted all cookies in the consent dialog; until then the id lasts for
 * the browser session only.
 */
class Visitor
{
    public const COOKIE = 'visitor_token';

    /**
     * The cookie that remembers the choice made in the cookie consent dialog:
     * "all" or "essential".
     */
    public const CONSENT_COOKIE = 'cookie_consent';

    private const SESSION_KEY = 'visitor_token';

    private const LIFETIME_MINUTES = 60 * 24 * 365 * 2;

    /**
     * The id of this browser, or null when it has not rated or saved anything yet.
     */
    public function existingToken(): ?string
    {
        $token = request()->cookie(self::COOKIE) ?? session()->get(self::SESSION_KEY);

        return $this->isValid($token) ? $token : null;
    }

    /**
     * The id of this browser. A new one is handed out when there is none.
     */
    public function token(): string
    {
        $token = $this->existingToken();

        if ($token === null) {
            $token = (string) Str::uuid();
        }

        session()->put(self::SESSION_KEY, $token);

        if (static::hasAcceptedAllCookies()) {
            Cookie::queue(Cookie::make(self::COOKIE, $token, self::LIFETIME_MINUTES, secure: request()->isSecure(), sameSite: 'lax'));
        } elseif (request()->cookie(self::COOKIE) !== null) {
            Cookie::queue(Cookie::forget(self::COOKIE));
        }

        return $token;
    }

    /**
     * Whether the visitor chose "Accept all" in the cookie consent dialog.
     */
    public static function hasAcceptedAllCookies(): bool
    {
        return request()->cookie(self::CONSENT_COOKIE) === 'all';
    }

    private function isValid(mixed $token): bool
    {
        return is_string($token) && Str::isUuid($token);
    }
}
