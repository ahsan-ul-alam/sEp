<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forces users holding a temporary password to choose a new one before using the system.
 */
class EnsurePasswordIsChanged
{
    /**
     * @var array<int, string>
     */
    private array $allowedRoutes = ['password.change', 'password.change.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs(...$this->allowedRoutes)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('You must change your temporary password first.')], 403);
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
