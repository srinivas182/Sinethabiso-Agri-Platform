<?php

namespace Modules\PlatformHq;

use Illuminate\Http\Response;

/** The script for a fresh server. It asks nothing, and holds the public keys, so that from now on only a signature counts. */
class InstallController
{
    public function __invoke(string $code, Releases $releases): Response
    {
        $customer = Customers::byCode($code);
        $text = fn (string $one, int $status): Response => new Response($one, $status, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        if ($customer === null) {
            return $text("echo 'This code was used already, or is older than seven days. Ask for a new one.'; exit 1\n", 410);
        }
        $trust = '';
        foreach ($releases->keys() as $id => $key) {
            $trust .= "cat > \"\$home/trust/{$id}.pem\" <<'KEY'\n{$key['pem']}KEY\n";
        }
        $values = ['ADDRESS' => $customer->address, 'CUSTOMER' => $customer->name, 'COUNTRY' => $customer->country, 'HQ' => rtrim((string) config('app.url'), '/'), 'CODE' => $code];
        $head = implode("\n", array_map(fn (string $key, string $value): string => $key.'='.escapeshellarg($value), array_keys($values), $values));

        return $text(strtr((string) file_get_contents(__DIR__.'/../install.sh'), ["#@VALUES@\n" => $head."\n", "#@TRUST@\n" => $trust]), 200);
    }
}
