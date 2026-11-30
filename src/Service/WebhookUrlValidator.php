<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use GopayGateway\Http\HttpException;

/**
 * Blocks webhook targets that point back at the server or internal network
 * (SSRF). Only public http/https hosts on standard ports are accepted.
 *
 * Limitation: DNS rebinding between validation and delivery is still possible;
 * the validator is therefore called again immediately before each delivery.
 */
final class WebhookUrlValidator
{
    /** @param null|callable(string): list<string> $resolver Injectable for tests. */
    public function __construct(private readonly mixed $resolver = null)
    {
    }

    private const IPV4_BLOCKS = [
        ['0.0.0.0', 8],       // "this network"
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],   // CGNAT
        ['127.0.0.0', 8],     // loopback
        ['169.254.0.0', 16],  // link-local / cloud metadata
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],    // IETF protocol assignments
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],   // benchmarking
        ['224.0.0.0', 4],     // multicast
        ['240.0.0.0', 4],     // reserved
    ];

    public function validate(string $url): void
    {
        if ($url === '') {
            throw HttpException::badRequest('URL webhook wajib diisi.');
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw HttpException::badRequest('URL webhook tidak valid.');
        }
        if (!in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) {
            throw HttpException::badRequest('Webhook hanya mendukung http/https.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw HttpException::badRequest('URL webhook tidak boleh mengandung kredensial.');
        }
        if (isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], true)) {
            throw HttpException::badRequest('Port webhook hanya boleh 80 atau 443.');
        }

        $host = (string) $parts['host'];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $this->assertPublicIp($host);

            return;
        }

        if (!preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            throw HttpException::badRequest('Host webhook tidak valid.');
        }
        $resolve = $this->resolver ?? static fn (string $name): array => gethostbynamel($name) ?: [];
        $addresses = $resolve($host) ?: [];
        if ($addresses === []) {
            throw HttpException::badRequest('Host webhook tidak dapat di-resolve.');
        }
        foreach ($addresses as $address) {
            $this->assertPublicIp($address);
        }
    }

    private function assertPublicIp(string $ip): void
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $value = ip2long($ip);
            if ($value === false) {
                throw HttpException::badRequest('Alamat IP webhook tidak valid.');
            }
            foreach (self::IPV4_BLOCKS as [$network, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($value & $mask) === (ip2long($network) & $mask)) {
                    throw HttpException::badRequest('Webhook tidak boleh mengarah ke alamat internal/pribadi.');
                }
            }

            return;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = inet_pton($ip);
            if ($packed === false || strlen($packed) !== 16) {
                throw HttpException::badRequest('Alamat IP webhook tidak valid.');
            }
            // Only global unicast 2000::/3 is accepted.
            if ((ord($packed[0]) & 0xE0) !== 0x20) {
                throw HttpException::badRequest('Webhook tidak boleh mengarah ke alamat internal/pribadi.');
            }
            // IPv4-mapped addresses must satisfy the IPv4 rules too.
            if (substr($packed, 0, 10) === str_repeat("\0", 8) . "\xff\xff") {
                $mapped = inet_ntop(substr($packed, 12, 4));
                if (is_string($mapped)) {
                    $this->assertPublicIp($mapped);
                }
            }

            return;
        }

        throw HttpException::badRequest('Alamat IP webhook tidak valid.');
    }
}
