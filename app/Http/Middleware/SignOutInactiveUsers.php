<?php

namespace App\Http\Middleware;

use App\Livewire\Actions\Logout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a deactivated account at its next request, however it signed in.
 */
class SignOutInactiveUsers
{
    public function __construct(private readonly Logout $logout) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_active !== false) {
            return $next($request);
        }

        ($this->logout)();

        // Livewire answers a 419 by offering to reload the page, which then leads to the login page.
        abort_if($request->expectsJson() || $request->hasHeader('X-Livewire'), 419);

        return redirect()->route('login')->withErrors(['email' => 'This account is switched off. Ask the owner.']);
    }
}
