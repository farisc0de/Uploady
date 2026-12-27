<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\TestCase;

/**
 * The charts of the dashboard and the lists that they open
 */
final class DashboardTest extends TestCase
{
    /**
     * @param array $files
     *  Name => [days ago, bytes, country]
     */
    private function addFiles(array $files): void
    {
        $bob = $this->loggedInUser('bob');

        foreach ($files as $name => [$days, $bytes, $country]) {
            $id = $bob->upload($name)->json('file_id');
            $this->app->query(
                'UPDATE files SET uploaded_at = ?, size = ?, user_data = ? WHERE file_id = ?',
                [date('Y-m-d', strtotime("-{$days} days")) . ' 23:59:59', $bytes, json_encode(['country' => $country]), $id]
            );
        }
    }

    /**
     * Get the bars of a page: [from, to, values]
     */
    private function bars(string $page): array
    {
        preg_match_all('/<a class="chart-bar" href="[^"]*from=([\d-]+)&amp;to=([\d-]+)" data-dates="[^"]*" data-files="([^"]*)"/', $page, $matches, PREG_SET_ORDER);

        return array_map(fn($match) => array_slice($match, 1), $matches);
    }

    public function testEveryPeriodCountsItsFiles(): void
    {
        $this->addFiles([
            'today.txt' => [0, 1024, 'US'], 'week.txt' => [6, 2048, 'US'], 'month.txt' => [29, 1024, 'EG'],
            'old.txt' => [30, 1024, 'EG'], 'quarter.txt' => [89, 1024, 'ES'], 'year.txt' => [300, 1024, 'IT'], 'ancient.txt' => [500, 1024, 'DE'],
        ]);
        $admin = $this->admin();

        foreach ([7 => [7, 2], 30 => [30, 3], 90 => [13, 5], 365 => [12, 6]] as $days => [$count, $files]) {
            $page = $admin->get("admin/index.php?days={$days}")->body;
            $bars = $this->bars($page);
            self::assertCount($count, $bars, (string) $days);
            self::assertSame($files, array_sum(array_map(fn($bar) => (int) preg_replace('/^Files: (\d+).*/', '$1', $bar[2]), $bars)), (string) $days);
            self::assertStringNotContainsString('Germany', $page);

            // There are no gaps and no overlaps
            for ($i = 1; $i < $count; $i++) {
                self::assertSame($bars[$i][0], date('Y-m-d', strtotime("{$bars[$i - 1][1]} +1 day")));
            }

            self::assertSame(date('Y-m-d'), end($bars)[1]);
        }

        self::assertSame(date('Y-m-d', strtotime('-89 days')), $this->bars($admin->get('admin/index.php?days=90')->body)[0][0]);

        foreach (['', '?days=1', '?days=x', '?days[]=7', '?days=30abc'] as $query) {
            self::assertCount(30, $this->bars($admin->get("admin/index.php{$query}")->body), $query);
        }
    }

    public function testBarsAndCountriesOpenTheirFiles(): void
    {
        $this->addFiles(['new.txt' => [0, 1, 'US'], 'yesterday.txt' => [1, 1, 'EG'], 'older.txt' => [2, 1, 'EG']]);
        $admin = $this->admin();
        $page = $admin->get('admin/index.php?days=7')->body;
        self::assertStringContainsString('67%', $page);

        [$from, $to] = $this->bars($page)[5];
        $list = $admin->get("admin/files/view.php?from={$from}&to={$to}")->body;
        self::assertStringContainsString('yesterday.txt', $list);
        self::assertStringNotContainsString('new.txt', $list);
        self::assertStringNotContainsString('older.txt', $list);

        preg_match('/view\.php\?(country=EG[^"]*)"/', $page, $link);
        $list = $admin->get('admin/files/view.php?' . html_entity_decode($link[1]))->body;
        self::assertStringContainsString('yesterday.txt', $list);
        self::assertStringContainsString('older.txt', $list);
        self::assertStringNotContainsString('new.txt', $list);
        self::assertStringContainsString('Egypt', $list);
        self::assertStringContainsString('name="country" value="EG"', $list, 'A search keeps the filter');

        // Wrong values are ignored
        foreach (['from=2026-02-31', 'to=x', 'from[]=1', 'country=XX', 'country=%22%3E%3Cb%3E'] as $query) {
            self::assertStringContainsString('new.txt', $admin->get("admin/files/view.php?{$query}")->body, $query);
        }
    }

    public function testDashboardWithoutUploads(): void
    {
        $page = $this->admin()->get('admin/index.php')->body;
        self::assertStringContainsString('No uploads in this period', $page);
        self::assertSame([], $this->bars($page));
    }

    #[DataProvider('scales')]
    public function testScaleHasRoundValues(string $metric, int $highest, array $expected): void
    {
        require_once $this->app->path('vendor/autoload.php');

        $upload = new class ($highest) {
            public function __construct(private int $value)
            {
            }

            public function countPerDay(): array
            {
                return [date('Y-m-d') => [$this->value, $this->value]];
            }
        };

        self::assertEquals($expected, (new \Uploady\UploadChart($upload, 7))->getScale($metric));
    }

    public static function scales(): array
    {
        $mb = 1024 ** 2;

        return [
            'nothing' => ['files', 0, [0, 1]],
            'one file' => ['files', 1, [0, 1]],
            'few files' => ['files', 3, [0, 1, 2, 3]],
            'more files' => ['files', 7, [0, 2, 4, 6, 8]],
            'many files' => ['files', 1234, [0, 500, 1000, 1500]],
            'no bytes' => ['bytes', 0, [0, 1]],
            'megabytes' => ['bytes', (int) (3.4 * $mb), [0, $mb, 2 * $mb, 3 * $mb, 4 * $mb]],
        ];
    }
}
