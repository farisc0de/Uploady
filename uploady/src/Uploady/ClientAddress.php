<?php

namespace Uploady;

/**
 * Find the IP address of a visitor
 *
 * A proxy in front of the website sends the address in a header, but visitors can send the
 * same header with any address. So a header is only used if it comes from a trusted proxy.
 *
 * Proxies with a private address and Cloudflare are trusted. UPLOADY_TRUSTED_PROXIES
 * replaces this with a list of addresses and networks, or with "none".
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class ClientAddress
{
    /**
     * The proxies that are trusted without any configuration
     *
     * The networks of Cloudflare are from https://www.cloudflare.com/ips/
     */
    private const NETWORKS_FILE = __DIR__ . '/../trusted-proxies.json';

    /**
     * Get the address of the visitor
     *
     * @param array $server
     *  The values of $_SERVER
     * @param string|null $trusted_proxies
     *  The proxies from the configuration, or null for the normal ones
     * @return string
     */
    public static function find(array $server, ?string $trusted_proxies = null): string
    {
        $address = self::parse($server['REMOTE_ADDR'] ?? '') ?? '127.0.0.1';
        $networks = self::getKnownNetworks();
        $trusted = self::getTrustedNetworks($trusted_proxies, $networks);

        // Every proxy adds the address of its visitor to the end, so only the last entries
        // are from trusted proxies. The visitor can choose the first ones
        $hops = explode(',', $server['HTTP_X_FORWARDED_FOR'] ?? $server['HTTP_X_REAL_IP'] ?? '');

        while (self::isIn($address, $trusted)) {
            // Cloudflare replaces this header, so visitors can't choose its value
            if (self::isIn($address, $networks['cloudflare'])) {
                $visitor = self::parse($server['HTTP_CF_CONNECTING_IP'] ?? '');

                if ($visitor !== null) {
                    return $visitor;
                }
            }

            $previous = self::parse(array_pop($hops) ?? '');

            if ($previous === null) {
                break;
            }

            $address = $previous;
        }

        return $address;
    }

    /**
     * Read the networks that Uploady knows
     *
     * @return array
     *  Return private and cloudflare. No proxy is trusted if the file is missing
     */
    private static function getKnownNetworks(): array
    {
        $networks = json_decode((string) file_get_contents(self::NETWORKS_FILE), true);

        return (is_array($networks) ? $networks : []) + ['private' => [], 'cloudflare' => []];
    }

    /**
     * Get the networks of the trusted proxies
     *
     * @param string|null $proxies
     *  Addresses and networks with commas, "none", or null for the normal ones
     * @param array $known
     *  The networks that Uploady knows
     * @return array
     */
    private static function getTrustedNetworks(?string $proxies, array $known): array
    {
        if ($proxies === null || trim($proxies) === '') {
            return [...$known['private'], ...$known['cloudflare']];
        }

        return array_filter(array_map('trim', explode(',', $proxies)), fn($network) => $network !== '' && $network !== 'none');
    }

    /**
     * Read an address from a header
     *
     * @param string $value
     *  The value. It can have a port, for example 192.0.2.1:1234 or [2001:db8::1]:1234
     * @return string|null
     *  Return null if it is not an address
     */
    private static function parse($value): ?string
    {
        $value = trim((string) $value);

        if (preg_match('/^\[([^\]]+)\](:\d+)?$/D', $value, $match) || preg_match('/^(\d+\.\d+\.\d+\.\d+):\d+$/D', $value, $match)) {
            $value = $match[1];
        }

        // Some servers write IPv4 addresses like ::ffff:192.0.2.1
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/Di', $value, $match)) {
            $value = $match[1];
        }

        return filter_var($value, FILTER_VALIDATE_IP) ?: null;
    }

    /**
     * Check if an address is in one of some networks
     *
     * @param string $address
     *  The address
     * @param array $networks
     *  Addresses and networks like 10.0.0.0/8
     * @return bool
     */
    private static function isIn($address, array $networks): bool
    {
        $address = inet_pton($address);

        foreach ($networks as $network) {
            [$start, $bits] = explode('/', $network) + [1 => null];
            $start = @inet_pton($start);

            // An IPv4 address is never in an IPv6 network
            if ($start === false || strlen($start) !== strlen($address)) {
                continue;
            }

            $bits = $bits === null ? strlen($start) * 8 : (int) $bits;
            $bytes = intdiv($bits, 8);
            $mask = 0xFF << (8 - $bits % 8) & 0xFF;

            if (
                substr($address, 0, $bytes) === substr($start, 0, $bytes)
                && ($bits % 8 === 0 || (ord($address[$bytes]) & $mask) === (ord($start[$bytes]) & $mask))
            ) {
                return true;
            }
        }

        return false;
    }
}
