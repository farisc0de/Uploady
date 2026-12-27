<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\ClientAddress;
use Uploady\Tests\Support\TestCase;

/**
 * Visitors must not be able to choose their IP address
 */
final class ClientAddressTest extends TestCase
{
    private const VISITOR = '203.0.113.7';
    private const FAKE = '198.51.100.9';

    #[DataProvider('connections')]
    public function testAddress(string $expected, array $server, ?string $proxies = null): void
    {
        require_once $this->app->path('vendor/autoload.php');

        self::assertSame($expected, ClientAddress::find($server, $proxies));
    }

    public static function connections(): array
    {
        $cloudflare = '172.70.1.2';

        return [
            'no proxy' => [self::VISITOR, ['REMOTE_ADDR' => self::VISITOR]],
            'faked headers without a proxy' => [self::VISITOR, [
                'REMOTE_ADDR' => self::VISITOR, 'HTTP_X_FORWARDED_FOR' => self::FAKE, 'HTTP_X_REAL_IP' => self::FAKE,
                'HTTP_CF_CONNECTING_IP' => self::FAKE, 'HTTP_CLIENT_IP' => self::FAKE,
            ]],
            'local proxy' => [self::VISITOR, ['REMOTE_ADDR' => '172.18.0.5', 'HTTP_X_FORWARDED_FOR' => self::VISITOR]],
            'local proxy with a faked entry' => [self::VISITOR, ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::FAKE . ', ' . self::VISITOR]],
            'faked local entry' => [self::VISITOR, ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '10.0.0.9, ' . self::VISITOR]],
            'two local proxies' => [self::VISITOR, ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => self::FAKE . ',' . self::VISITOR . ',192.168.1.4']],
            'only X-Real-IP' => [self::VISITOR, ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => self::VISITOR]],
            'local proxy that passes a faked Cloudflare header' => [self::VISITOR, [
                'REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => self::VISITOR, 'HTTP_CF_CONNECTING_IP' => self::FAKE,
            ]],
            'Cloudflare' => [self::VISITOR, [
                'REMOTE_ADDR' => $cloudflare, 'HTTP_CF_CONNECTING_IP' => self::VISITOR, 'HTTP_X_FORWARDED_FOR' => self::FAKE . ', ' . self::VISITOR,
            ]],
            'Cloudflare and a local proxy' => [self::VISITOR, [
                'REMOTE_ADDR' => '172.18.0.5', 'HTTP_CF_CONNECTING_IP' => self::VISITOR, 'HTTP_X_FORWARDED_FOR' => self::FAKE . ', ' . self::VISITOR . ", {$cloudflare}",
            ]],
            'Cloudflare with IPv6' => ['2001:db8::7', ['REMOTE_ADDR' => '2606:4700::1111', 'HTTP_CF_CONNECTING_IP' => '2001:db8::7']],
            'next to the network of Cloudflare' => ['172.72.0.1', ['REMOTE_ADDR' => '172.72.0.1', 'HTTP_CF_CONNECTING_IP' => self::FAKE]],
            'end of a private network' => ['192.0.2.1', ['REMOTE_ADDR' => '172.31.255.255', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1']],
            'behind a private network' => ['172.32.0.0', ['REMOTE_ADDR' => '172.32.0.0', 'HTTP_X_FORWARDED_FOR' => self::FAKE]],
            'visitor in the same network' => ['192.168.1.20', ['REMOTE_ADDR' => '192.168.1.1', 'HTTP_X_FORWARDED_FOR' => '192.168.1.20']],
            'no header from the proxy' => ['127.0.0.1', ['REMOTE_ADDR' => '127.0.0.1']],
            'header that is not an address' => ['10.0.0.2', ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::FAKE . ', <script>']],
            'port' => [self::VISITOR, ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::VISITOR . ':4711']],
            'IPv6 with a port' => ['2001:db8::7', ['REMOTE_ADDR' => '::1', 'HTTP_X_FORWARDED_FOR' => '[2001:db8::7]:4711']],
            'IPv4 as IPv6' => [self::VISITOR, ['REMOTE_ADDR' => '::ffff:10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '::ffff:' . self::VISITOR]],
            'own list' => [self::VISITOR, ['REMOTE_ADDR' => '192.0.2.50', 'HTTP_X_FORWARDED_FOR' => self::FAKE . ', ' . self::VISITOR], '192.0.2.50, 2001:db8::/32'],
            'own network' => [self::VISITOR, ['REMOTE_ADDR' => '192.0.2.50', 'HTTP_X_FORWARDED_FOR' => self::VISITOR], '192.0.2.0/24'],
            'own list replaces the normal one' => ['10.0.0.2', ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::FAKE], '192.0.2.50'],
            'none' => ['127.0.0.1', ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => self::FAKE], 'none'],
            'mistake in the list' => [self::VISITOR, ['REMOTE_ADDR' => self::VISITOR, 'HTTP_X_FORWARDED_FOR' => self::FAKE], 'proxy.example.com'],
            'empty setting' => [self::VISITOR, ['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => self::VISITOR], ''],
            'command line' => ['127.0.0.1', []],
        ];
    }

    public function testKnownNetworksAreValid(): void
    {
        $networks = json_decode(file_get_contents($this->app->path('src/trusted-proxies.json')), true);
        self::assertSame(['private', 'cloudflare'], array_keys($networks));

        foreach (array_merge(...array_values($networks)) as $network) {
            [$address, $bits] = explode('/', $network);
            self::assertNotFalse(filter_var($address, FILTER_VALIDATE_IP), $network);
            // A mistake like /0 would trust everybody
            self::assertGreaterThanOrEqual(7, (int) $bits, $network);
            self::assertLessThanOrEqual(str_contains($address, ':') ? 128 : 32, (int) $bits, $network);
        }
    }

    /**
     * The limits for a visitor count the same person, also with another header every time
     */
    public function testVisitorCannotAvoidTheLimits(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $guest = $this->guest();
        $token = $guest->token("reportabuse.php?file_id={$id}");
        $places = [];

        for ($i = 1; $i <= 7; $i++) {
            $this->app->query('UPDATE files SET file_id = ?', ["file-{$i}"]);
            // The proxy of the test adds the last address, the visitor the first one
            $places[] = $guest->post('actions/reportabuse.php', [
                'csrf' => $token, 'fileid' => "file-{$i}", 'emailaddress' => 'someone@example.com', 'abusetype' => 'illegal', 'fileabusenote' => 'x', 'website' => '',
            ], ["X-Forwarded-For: 198.51.100.{$i}, " . self::VISITOR])->location;
        }

        self::assertStringContainsString('msg=report_sent', $places[4]);
        self::assertStringContainsString('msg=too_many', $places[5]);
        self::assertStringContainsString('msg=too_many', $places[6]);
        $this->app->query('DELETE FROM reports');
    }
}
