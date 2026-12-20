<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locales = array_keys(config('app.available_locales', ['es' => 'Español']));
        $locale = null;
        if (Auth::check() && Auth::user()->locale) {
            $locale = Auth::user()->locale;
        } elseif ($request->session()->has('locale')) {
            $locale = $request->session()->get('locale');
        }
        if ($locale && in_array($locale, $locales, true)) {
            App::setLocale($locale);
        }
        return $next($request);
    }
}
