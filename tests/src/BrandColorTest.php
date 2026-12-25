<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\BrandColor;
use Uploady\Tests\Support\TestCase;

final class BrandColorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The tests do not load the classes of Uploady
        require_once $this->app->path('src/Uploady/BrandColor.php');
        $this->guest()->get('login.php');
        $this->setting('brand_color', '');
    }

    protected function tearDown(): void
    {
        $this->setting('brand_color', '');

        parent::tearDown();
    }

    private function save(string $color): string
    {
        return $this->admin()->submit('admin/settings/actions/edit.php', ['brand_color' => $color], 'admin/settings/view.php')->location;
    }

    private function stored(): string
    {
        return $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'brand_color'");
    }

    public function testColorIsUsedEverywhere(): void
    {
        self::assertStringNotContainsString('<style>', $this->guest()->get('login.php')->body);
        self::assertStringContainsString('msg=settings_updated', $this->save('#7B2FBE'));

        foreach ([$this->guest()->get('login.php'), $this->guest()->get('page.php'), $this->admin()->get('admin/index.php'), $this->admin()->get('profile/account.php')] as $response) {
            if ($response->status === 200) {
                self::assertStringContainsString('--brand:#7b2fbe;', $response->body);
                // The own code of the website is stronger
                self::assertLessThan(strpos($response->body, 'custom.css') ?: PHP_INT_MAX, strpos($response->body, '--brand:'));
            }
        }

        self::assertStringContainsString('value="#7b2fbe"', $this->admin()->get('admin/settings/view.php')->body);
        self::assertStringContainsString('#7b2fbe', $this->app->value("SELECT changes FROM activity_log WHERE action = 'settings_updated' ORDER BY id DESC LIMIT 1"));
    }

    public function testDefaultColorIsNotStored(): void
    {
        $this->save('#7b2fbe');
        $this->save(strtoupper(BrandColor::DEFAULT));

        self::assertSame('', $this->stored());
        self::assertStringNotContainsString('<style>', $this->guest()->get('login.php')->body);
        self::assertStringContainsString('value="' . BrandColor::DEFAULT . '"', $this->admin()->get('admin/settings/view.php')->body);
    }

    public function testOnlyColorsAreAccepted(): void
    {
        $this->save('#7b2fbe');

        foreach (['red', '#fff', '#12345g', '', "#123456\n", '#123456;}</style><script>alert(1)</script>'] as $color) {
            self::assertStringContainsString('msg=error', $this->save($color), $color);
            self::assertSame('#7b2fbe', $this->stored());
        }

        // Also if someone changes the database
        $this->setting('brand_color', '</style><script>alert(1)</script>');
        self::assertStringNotContainsString('alert(1)', $this->guest()->get('login.php')->body);
    }

    /**
     * Every color must be readable, also yellow, white and black
     */
    #[DataProvider('colors')]
    public function testEveryShadeHasEnoughContrast(string $color): void
    {
        $rgb = fn($hex) => sscanf($hex, '#%2x%2x%2x');
        $backgrounds = ['light' => ['#ffffff', '#f5f7f9'], 'dark' => ['#0f1419', '#161c23', '#1e262f']];

        foreach (BrandColor::shades($color) as $theme => $shades) {
            $pairs = [
                'button' => [$shades['brand'], $shades['brand-text'], 4.5],
                'button hover' => [$shades['brand-hover'], $shades['brand-text'], 4.5],
                'button active' => [$shades['brand-active'], $shades['brand-text'], 4.5],
                'link on a selected item' => [$shades['bs-link-color'], $shades['brand-soft'], 4.5],
                'heading' => ['#ffffff', $shades['night-end'], 4.5],
                'heading, dark side' => ['#ffffff', $shades['night'], 4.5],
                'text below the heading' => [$shades['night-muted'], $shades['night-end'], 4.5],
                'body text on a selected item' => [$theme === 'light' ? '#1f2933' : '#e3e8ed', $shades['brand-soft'], 4.5],
                'icon in the heading' => [$shades['night-accent'], $shades['night-end'], 3],
            ];

            foreach ($backgrounds[$theme] as $background) {
                $pairs["link on {$background}"] = [$shades['bs-link-color'], $background, 4.5];
                $pairs["hovered link on {$background}"] = [$shades['bs-link-hover-color'], $background, 4.5];
                $pairs["icon on {$background}"] = [$shades['brand'], $background, 3];
            }

            foreach ($pairs as $name => [$first, $second, $contrast]) {
                self::assertGreaterThanOrEqual($contrast, BrandColor::contrast($rgb($first), $rgb($second)), "{$color} {$theme}: {$name} ({$first} on {$second})");
            }
        }
    }

    public static function colors(): array
    {
        $colors = ['#000000', '#ffffff', '#808080', '#ffff00', '#ffcc00', '#00ff00', '#ff0000', '#0000ff', '#00ffff', '#ff00ff', '#7b2fbe', '#0b6fae', '#e4572e', '#16a34a'];

        foreach (['00', '55', 'aa', 'ff'] as $red) {
            foreach (['00', '55', 'aa', 'ff'] as $green) {
                foreach (['00', '55', 'aa', 'ff'] as $blue) {
                    $colors[] = "#{$red}{$green}{$blue}";
                }
            }
        }

        return array_combine($colors, array_map(fn($color) => [$color], $colors));
    }
}
