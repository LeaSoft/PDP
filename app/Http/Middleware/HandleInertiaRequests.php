<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    /** A secure context in the browser: production (always HTTPS), an HTTPS request or localhost. */
    private function browserCanEncrypt(Request $request): bool
    {
        $host = $request->getHost();

        return app()->isProduction()
            || $request->secure()
            || in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)
            || str_ends_with($host, '.localhost');
    }

    public function share(Request $request): array
    {
        // History encryption (config/inertia.php) needs the browser's crypto.subtle: HTTPS or
        // localhost. Over plain HTTP elsewhere (a phone on the LAN IP) Inertia can't make a key
        // and every visit hangs, so there the history stays plain
        if (config('inertia.history.encrypt')) {
            Inertia::encryptHistory($this->browserCanEncrypt($request));
        }

        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                // google_id itself is hidden from serialization
                'googleLinked' => $request->user()?->google_id !== null,
                // "Login as": the super admin behind this session (a banner offers the way back)
                'impersonator' => ($admin = Impersonation::impersonator($request))
                    ? ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email]
                    : null,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
