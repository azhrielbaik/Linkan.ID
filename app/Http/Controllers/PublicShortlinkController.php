<?php

namespace App\Http\Controllers;

use App\Models\Appearance;
use App\Models\Shortlink;
use App\Services\ShortlinkService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PublicShortlinkController extends Controller
{
    private const MAX_USER_TOKEN_ATTEMPTS = 5;

    private const MAX_IP_ATTEMPTS = 10;

    private const ATTEMPT_DECAY_SECONDS = 900;

    private const STRIKE_DECAY_SECONDS = 86400;

    private const LOCKOUT_LADDER = [60, 300, 900, 3600];

    private const MAX_GLOBAL_ATTEMPTS = 30;

    private const GLOBAL_ATTEMPT_DECAY_SECONDS = 900;

    private const GLOBAL_LOCKOUT_SECONDS = 300;

    private const VISITOR_COOKIE_NAME = 'linkan_visitor';

    private const VISITOR_COOKIE_MINUTES = 525600;

    protected ShortlinkService $shortlinkService;

    public function __construct(ShortlinkService $shortlinkService)
    {
        $this->shortlinkService = $shortlinkService;
    }

    public function redirect(Request $request, $slug)
    {
        $shortlink = Shortlink::where('slug', $slug)->first();

        if (! $shortlink) {
            $appearance = Appearance::where('alias', $slug)->first();
            if (! $appearance) {
                $user = \App\Models\User::where('username', $slug)->first();
                if ($user) {
                    $appearance = Appearance::where('user_id', $user->id)->latest()->first();
                }
            }

            if ($appearance) {
                return app(PublicPageController::class)->show($appearance->alias);
            }
            abort(404, 'Tautan tidak ditemukan.');
        }

        if ($this->isExpired($shortlink)) {
            return $this->expiredResponse($shortlink);
        }

        if ($shortlink->hasPassword()) {
            $sessionKey = 'unlocked_shortlink_'.$shortlink->id;
            $storedToken = (string) $request->session()->get($sessionKey, '');
            if (! hash_equals($shortlink->unlockToken(), $storedToken)) {
                return redirect()
                    ->route('shortlink.password.form', ['slug' => $shortlink->slug])
                    ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            }
        }

        return $this->shortlinkService->recordClick($shortlink, $request);
    }

    public function passwordForm(Request $request, $slug)
    {
        $shortlink = Shortlink::where('slug', $slug)->firstOrFail();

        if ($this->isExpired($shortlink)) {
            return $this->expiredResponse($shortlink);
        }

        $lockoutSeconds = $this->activeLockoutSeconds($shortlink, $request);

        $response = response()
            ->view('public.shortlinks.password', compact('shortlink', 'lockoutSeconds'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        if (! $request->user() && ! is_string($request->cookie(self::VISITOR_COOKIE_NAME))) {
            $response->cookie(self::VISITOR_COOKIE_NAME, (string) Str::uuid(), self::VISITOR_COOKIE_MINUTES);
        }

        return $response;
    }

    public function verifyPassword(Request $request, $slug)
    {
        $shortlink = Shortlink::where('slug', $slug)->firstOrFail();

        if ($this->isExpired($shortlink)) {
            return $this->expiredResponse($shortlink);
        }

        $activeLockout = $this->activeLockoutSeconds($shortlink, $request);
        if ($activeLockout > 0) {
            Log::channel('auth')->warning('Shortlink password attempt during active lockout', [
                'shortlink_id' => $shortlink->id,
                'slug' => $shortlink->slug,
                'ip' => $request->ip(),
                'token_ref' => $this->tokenReference($request),
                'lockout_seconds' => $activeLockout,
            ]);

            return $this->lockedOutResponse($shortlink, $activeLockout);
        }

        $validated = $request->validate([
            'password' => 'required|string|max:128',
        ]);

        if ($shortlink->matchesPassword($validated['password'])) {
            if (! $shortlink->isPasswordHashed() && ! $shortlink->isPasswordEncrypted()) {
                $shortlink->forceFill([
                    'password' => Crypt::encryptString($validated['password']),
                ])->save();
            }

            $this->clearPasswordAttemptLimits($shortlink, $request);
            $request->session()->regenerate();
            $request->session()->put('unlocked_shortlink_'.$shortlink->id, $shortlink->unlockToken());

            return redirect('/'.$shortlink->slug)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        }

        $lockoutSeconds = $this->recordFailedPasswordAttempt($shortlink, $request);
        if ($lockoutSeconds > 0) {
            return $this->lockedOutResponse($shortlink, $lockoutSeconds);
        }

        $userRemaining = max(0, self::MAX_USER_TOKEN_ATTEMPTS - RateLimiter::attempts($this->userAttemptKey($shortlink, $request)));
        $ipRemaining = max(0, self::MAX_IP_ATTEMPTS - RateLimiter::attempts($this->ipAttemptKey($shortlink, $request)));
        $remaining = min($userRemaining, $ipRemaining);

        return back()->withErrors([
            'password' => "Kata sandi salah. Sisa percobaan: {$remaining}.",
        ]);
    }

    private function isExpired(Shortlink $shortlink): bool
    {
        return $shortlink->expires_at !== null && now()->greaterThan($shortlink->expires_at);
    }

    private function expiredResponse(Shortlink $shortlink)
    {
        return response()
            ->view('public.shortlinks.expired', compact('shortlink'), 410)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    private function resolveUserToken(Request $request): string
    {
        if ($request->user()) {
            return 'user:'.$request->user()->getAuthIdentifier();
        }

        $visitorCookie = $request->cookie(self::VISITOR_COOKIE_NAME);
        if (is_string($visitorCookie) && $visitorCookie !== '') {
            return 'visitor:'.hash('sha256', $visitorCookie);
        }

        return 'ip:'.$request->ip();
    }

    private function tokenReference(Request $request): string
    {
        return substr(hash('sha256', $this->resolveUserToken($request)), 0, 12);
    }

    private function userAttemptKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_user_attempts|'.$shortlink->id.'|'.$this->resolveUserToken($request);
    }

    private function userLockoutKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_user_lockout|'.$shortlink->id.'|'.$this->resolveUserToken($request);
    }

    private function userStrikeKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_user_strikes|'.$shortlink->id.'|'.$this->resolveUserToken($request);
    }

    private function ipAttemptKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_ip_attempts|'.$shortlink->id.'|'.$request->ip();
    }

    private function ipLockoutKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_ip_lockout|'.$shortlink->id.'|'.$request->ip();
    }

    private function ipStrikeKey(Shortlink $shortlink, Request $request): string
    {
        return 'shortlink_pwd_ip_strikes|'.$shortlink->id.'|'.$request->ip();
    }

    private function globalAttemptKey(Shortlink $shortlink): string
    {
        return 'shortlink_pwd_global_attempts|'.$shortlink->id;
    }

    private function globalLockoutKey(Shortlink $shortlink): string
    {
        return 'shortlink_pwd_global_lockout|'.$shortlink->id;
    }

    private function activeLockoutSeconds(Shortlink $shortlink, Request $request): int
    {
        $userKey = $this->userLockoutKey($shortlink, $request);
        $ipKey = $this->ipLockoutKey($shortlink, $request);
        $globalKey = $this->globalLockoutKey($shortlink);

        $userRemaining = RateLimiter::tooManyAttempts($userKey, 1) ? max(1, RateLimiter::availableIn($userKey)) : 0;
        $ipRemaining = RateLimiter::tooManyAttempts($ipKey, 1) ? max(1, RateLimiter::availableIn($ipKey)) : 0;
        $globalRemaining = RateLimiter::tooManyAttempts($globalKey, 1) ? max(1, RateLimiter::availableIn($globalKey)) : 0;

        return max($userRemaining, $ipRemaining, $globalRemaining);
    }

    private function recordFailedPasswordAttempt(Shortlink $shortlink, Request $request): int
    {
        $userAttemptKey = $this->userAttemptKey($shortlink, $request);
        $ipAttemptKey = $this->ipAttemptKey($shortlink, $request);
        $globalAttemptKey = $this->globalAttemptKey($shortlink);

        RateLimiter::hit($userAttemptKey, self::ATTEMPT_DECAY_SECONDS);
        RateLimiter::hit($ipAttemptKey, self::ATTEMPT_DECAY_SECONDS);
        RateLimiter::hit($globalAttemptKey, self::GLOBAL_ATTEMPT_DECAY_SECONDS);

        $lockoutSeconds = 0;

        if (RateLimiter::attempts($globalAttemptKey) >= self::MAX_GLOBAL_ATTEMPTS) {
            RateLimiter::hit($this->globalLockoutKey($shortlink), self::GLOBAL_LOCKOUT_SECONDS);
            RateLimiter::clear($globalAttemptKey);
            $lockoutSeconds = self::GLOBAL_LOCKOUT_SECONDS;

            Log::channel('auth')->warning('Shortlink global brute-force cooldown triggered', [
                'shortlink_id' => $shortlink->id,
                'slug' => $shortlink->slug,
                'ip' => $request->ip(),
                'token_ref' => $this->tokenReference($request),
                'lockout_seconds' => $lockoutSeconds,
            ]);
        }

        if (RateLimiter::attempts($userAttemptKey) >= self::MAX_USER_TOKEN_ATTEMPTS) {
            $duration = $this->escalateLockout(
                $this->userStrikeKey($shortlink, $request),
                $this->userLockoutKey($shortlink, $request),
                $userAttemptKey,
                $shortlink,
                $request,
                'user_token'
            );
            $lockoutSeconds = max($lockoutSeconds, $duration);
        }

        if (RateLimiter::attempts($ipAttemptKey) >= self::MAX_IP_ATTEMPTS) {
            $duration = $this->escalateLockout(
                $this->ipStrikeKey($shortlink, $request),
                $this->ipLockoutKey($shortlink, $request),
                $ipAttemptKey,
                $shortlink,
                $request,
                'ip'
            );
            $lockoutSeconds = max($lockoutSeconds, $duration);
        }

        return $lockoutSeconds;
    }

    private function escalateLockout(
        string $strikeKey,
        string $lockoutKey,
        string $attemptKey,
        Shortlink $shortlink,
        Request $request,
        string $scope
    ): int {
        RateLimiter::hit($strikeKey, self::STRIKE_DECAY_SECONDS);
        $strike = max(1, RateLimiter::attempts($strikeKey));
        $duration = self::LOCKOUT_LADDER[min($strike - 1, count(self::LOCKOUT_LADDER) - 1)];

        RateLimiter::hit($lockoutKey, $duration);
        RateLimiter::clear($attemptKey);

        Log::channel('auth')->warning('Shortlink progressive lockout triggered', [
            'scope' => $scope,
            'shortlink_id' => $shortlink->id,
            'slug' => $shortlink->slug,
            'ip' => $request->ip(),
            'token_ref' => $this->tokenReference($request),
            'strike' => $strike,
            'lockout_seconds' => $duration,
        ]);

        return $duration;
    }

    private function clearPasswordAttemptLimits(Shortlink $shortlink, Request $request): void
    {
        RateLimiter::clear($this->userAttemptKey($shortlink, $request));
        RateLimiter::clear($this->userLockoutKey($shortlink, $request));
        RateLimiter::clear($this->userStrikeKey($shortlink, $request));
        RateLimiter::clear($this->ipAttemptKey($shortlink, $request));
        RateLimiter::clear($this->ipLockoutKey($shortlink, $request));
        RateLimiter::clear($this->ipStrikeKey($shortlink, $request));
    }

    private function lockedOutResponse(Shortlink $shortlink, int $lockoutSeconds)
    {
        return response()
            ->view('public.shortlinks.password', compact('shortlink', 'lockoutSeconds'), 429)
            ->header('Retry-After', (string) $lockoutSeconds)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }
}
