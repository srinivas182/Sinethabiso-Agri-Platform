<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // A word that is new on each page. A style that somebody slipped in does not know it.
        $word = Vite::useCspNonce();
        $response = $next($request);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(self), geolocation=(self)',
        ];
        // The development server of Vite needs its own address and inline code.
        if (! file_exists(public_path('hot'))) {
            $headers['Content-Security-Policy'] = "default-src 'self'; script-src 'self'; style-src 'self' 'nonce-{$word}'; style-src-attr 'unsafe-inline'; "
                ."img-src 'self' data: blob:; font-src 'self' data:; media-src 'self' blob:{$this->store()}; connect-src 'self'; "
                ."object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
        }
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    /** Videos of lessons may come straight from the storage of files, when there is one beside the servers. */
    private function store(): string
    {
        $address = config('filesystems.default') === 's3' ? (string) config('filesystems.disks.s3.endpoint') : '';
        $host = parse_url($address, PHP_URL_HOST);

        return is_string($host) ? ' https://'.$host.' https://'.config('filesystems.disks.s3.bucket').'.'.$host : '';
    }
}
