<?php

namespace App\Http\Controllers;

use App\Models\Appearance;
use App\Models\Shortlink;
use App\Services\ShortlinkService;
use Illuminate\Http\Request;

class PublicShortlinkController extends Controller
{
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

    public function passwordForm($slug)
    {
        $shortlink = Shortlink::where('slug', $slug)->firstOrFail();

        if ($this->isExpired($shortlink)) {
            return $this->expiredResponse($shortlink);
        }

        return response()
            ->view('public.shortlinks.password', compact('shortlink'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function verifyPassword(Request $request, $slug)
    {
        $shortlink = Shortlink::where('slug', $slug)->firstOrFail();

        if ($this->isExpired($shortlink)) {
            return $this->expiredResponse($shortlink);
        }

        $validated = $request->validate([
            'password' => 'required|string|max:128',
        ]);

        if ($shortlink->matchesPassword($validated['password'])) {
            if (! $shortlink->isPasswordHashed()) {
                $shortlink->forceFill([
                    'password' => \Illuminate\Support\Facades\Hash::make($validated['password']),
                ])->save();
            }

            $request->session()->regenerate();
            $request->session()->put('unlocked_shortlink_'.$shortlink->id, $shortlink->unlockToken());

            return redirect('/'.$shortlink->slug)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        }

        return back()->withErrors(['password' => 'Kata sandi salah.']);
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
}
