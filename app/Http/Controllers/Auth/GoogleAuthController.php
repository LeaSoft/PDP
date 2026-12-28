<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\GoogleSignInRejected;
use App\Actions\Auth\ResolveGoogleUser;
use App\Http\Controllers\Controller;
use App\Support\CompanyEmail;
use App\Support\GoogleOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

class GoogleAuthController extends Controller
{
    /** Set by `silent()`, pulled by `callback()`: Google's refusal is then a fallback, not an error. */
    public const SILENT_SESSION_KEY = 'auth.google_silent';

    /** Seconds a silent attempt stays valid: a round trip to Google, not a whole session. */
    private const SILENT_TTL = 120;

    /**
     * Send the person to Google's account picker.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        abort_unless(GoogleOAuth::configured(), 404);

        // A deliberate press: any error from here on is real and must be shown
        $request->session()->forget(self::SILENT_SESSION_KEY);

        return $this->googleRedirect('select_account');
    }

    /**
     * `/signin/auto`, the link Hub's Services page uses when the service has "Auto sign-in".
     *
     * Hub passes nothing: this is the button's Google sign-in with `prompt=none`. If the browser
     * already holds a session for one Workspace account, Google answers without a screen and
     * `callback()` runs every check it runs for the button. Otherwise Google returns `error=…` and
     * the person lands on the plain login page. Takes no parameters, so there is no return address.
     */
    public function silent(Request $request): SymfonyRedirectResponse
    {
        if (Auth::check()) {
            return to_route('dashboard');
        }

        // A Hub link should not end on a 404: the login page explains that Google is not set up
        if (! GoogleOAuth::configured()) {
            return to_route('login');
        }

        $request->session()->put(self::SILENT_SESSION_KEY, now()->addSeconds(self::SILENT_TTL)->getTimestamp());

        return $this->googleRedirect('none');
    }

    /**
     * Google sends the person back here.
     */
    public function callback(Request $request, ResolveGoogleUser $resolveGoogleUser): RedirectResponse
    {
        abort_unless(GoogleOAuth::configured(), 404);

        $silent = self::silentAttemptPending($request);
        $request->session()->forget(self::SILENT_SESSION_KEY);

        if ($request->filled('error')) {
            // Google could not answer without a screen (no session, several accounts, consent):
            // the expected fallback, so the plain login page. Refusals by our own checks below
            // are still shown.
            if ($silent) {
                return to_route('login');
            }

            return $this->failed('Google sign-in was cancelled.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            return $this->failed('Google sign-in expired. Please try again.');
        } catch (Throwable $e) {
            report($e);

            return $this->failed('Could not sign in with Google. Please try again.');
        }

        try {
            $user = $resolveGoogleUser->handle($googleUser);
        } catch (GoogleSignInRejected $e) {
            return $this->failed($e->getMessage());
        }

        // No remember-me: once Google access is closed, the PDP session runs out on its own
        Auth::login($user);

        $request->session()->regenerate();
        // A session that ran out never cleared Back: the previous person's pages must not come back
        Inertia::clearHistory();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Whether this request is the return leg of a `silent()` round trip that has not expired.
     * Also read by the `google-callback` rate limiter, so it must not consume the marker.
     */
    public static function silentAttemptPending(Request $request): bool
    {
        $silentUntil = $request->session()->get(self::SILENT_SESSION_KEY);

        return is_int($silentUntil) && $silentUntil >= now()->getTimestamp();
    }

    private function googleRedirect(string $prompt): SymfonyRedirectResponse
    {
        $parameters = ['prompt' => $prompt];

        // Only a hint for the account picker; the callback checks the domain itself
        $domains = CompanyEmail::domains();
        if (count($domains) === 1) {
            $parameters['hd'] = $domains[0];
        }

        return Socialite::driver('google')->with($parameters)->redirect();
    }

    private function failed(string $message): RedirectResponse
    {
        return to_route('login')->withErrors(['google' => $message]);
    }
}
