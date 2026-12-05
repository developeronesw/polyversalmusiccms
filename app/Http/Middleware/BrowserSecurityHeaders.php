<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
final class BrowserSecurityHeaders{
    public function handle(Request $request,Closure $next):Response{
        $response=$next($request);
        $headers=$response->headers;
        $headers->set('X-Content-Type-Options','nosniff');
        $headers->set('X-Frame-Options','DENY');
        if(!$headers->has('Referrer-Policy'))$headers->set('Referrer-Policy','strict-origin-when-cross-origin');
        // Frame restrictions do not prevent the site from embedding authorized
        // YouTube players. A full source CSP needs separate script/style QA.
        if(!$headers->has('Content-Security-Policy'))$headers->set('Content-Security-Policy',"frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
        $headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        return $response;
    }
}
