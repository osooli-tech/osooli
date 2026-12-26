<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes every way into the parcels offered for sale while the feature is off
 * (config/listings.php): an old listing link shows "coming soon", a form goes
 * back to it, and the mobile API answers 404.
 */
class EnsureListingsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('listings.enabled') === true) {
            return $next($request);
        }

        return match (true) {
            $request->is('api/*') => response()->json(['message' => __('listings.soon_text')], Response::HTTP_NOT_FOUND),
            $request->isMethod('GET') => response()->view('portal.listings.coming-soon'),
            default => redirect()->route('portal.listings.index'),
        };
    }
}
