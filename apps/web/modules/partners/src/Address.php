<?php

namespace Modules\Partners;

/**
 * We only send to the open internet. Otherwise somebody could make our server knock at doors inside our own network.
 */
class Address
{
    /** @var (\Closure(string): list<string>)|null For tests */
    public static ?\Closure $looks = null;

    /** @return array{host: string, port: int, ip: string} The address that was looked at is the one that we use */
    public function mustBePublic(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new Wrong('Write an address that starts with https://');
        }
        $port = $parts['port'] ?? 443;
        if (! in_array($port, [443, 8443], true)) {
            throw new Wrong('Only the ports 443 and 8443 are possible.');
        }
        $all = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->look($host);
        if ($all === []) {
            throw new Wrong('This address does not exist. Look at it again.');
        }
        foreach ($all as $ip) {
            if (! $this->isPublic($ip)) {
                throw new Wrong('This address is not on the open internet.');
            }
        }

        return ['host' => $host, 'port' => $port, 'ip' => $all[0]];
    }

    private function isPublic(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        // Shared addresses of networks (100.64.0.0/10) and v4 addresses dressed as v6.
        if (str_contains($ip, ':')) {
            return ! preg_match('/^(::|64:ff9b:|2002:|2001:0?:|fc|fd|fe[89a-f])/i', $ip);
        }
        $n = (int) ip2long($ip);

        return ($n & 0xFFC00000) !== 0x64400000 && ($n & 0xFFFFFF00) !== 0xC0000000 && ($n & 0xFFFE0000) !== 0xC6120000 && $n < 0xE0000000;
    }

    /** @return list<string> */
    private function look(string $host): array
    {
        if (self::$looks !== null) {
            return (self::$looks)($host);
        }
        $all = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $one) {
            $all[] = (string) ($one['ip'] ?? $one['ipv6'] ?? '');
        }

        return array_values(array_filter($all));
    }
}
