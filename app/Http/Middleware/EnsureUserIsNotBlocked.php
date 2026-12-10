<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $request->user('web');
        $sessionUserId = $request->session()->get($guard->getName());
        $pendingTwoFactorUserId = $request->session()->get('login.id');
        $sessionAccountId = $sessionUserId ?? $pendingTwoFactorUserId;

        $isBlocked = $user instanceof User
            ? $user->is_blocked
            : ($sessionAccountId !== null && User::query()->whereKey($sessionAccountId)->where('is_blocked', true)->exists());

        if (! $isBlocked) {
            return $next($request);
        }

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => __('Your account has been blocked. Please contact an administrator.'),
        ]);
    }
}
