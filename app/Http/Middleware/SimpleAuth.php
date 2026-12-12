<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SimpleAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->session()->get('authenticated')) {
            return redirect('/login');
        }

        return $next($request);
    }
}
