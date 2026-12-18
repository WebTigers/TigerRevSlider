<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace TigerRevSlider\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Revslider_Embed as Embed;

/**
 * The embed line is the only thing this module prints, so its guards are the module's security:
 * only a well-formed `ek_`/`gk_` key, only on embed.sliderrevolution.com, only https, and the route must
 * match the key's kind. Anything else prints nothing.
 */
final class EmbedTest extends TestCase
{
    public function testAModuleKeyBecomesItsLine(): void
    {
        $this->assertSame(
            '<script src="https://embed.sliderrevolution.com/i/ek_h4mqz7kxp2vt6wnra3ce/embed.js" async></script>',
            Embed::tag('ek_h4mqz7kxp2vt6wnra3ce')
        );
    }

    public function testAPageKeyUsesTheGroupRoute(): void
    {
        $this->assertSame('https://embed.sliderrevolution.com/g/gk_abc123def/embed.js', Embed::src('gk_abc123def'));
    }

    public function testAPastedLineIsReducedToItsKey(): void
    {
        $line = '<script src=https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js async></script>';
        $this->assertSame('ek_m4q8kz2vx', Embed::keyFrom($line));
        $this->assertSame('ek_m4q8kz2vx', Embed::keyFrom('<script src="https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js" async></script>'));
        $this->assertSame('ek_m4q8kz2vx', Embed::keyFrom('https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js'));
        // The CMS editor stores the quotes HTML-encoded.
        $this->assertSame('ek_m4q8kz2vx', Embed::keyFrom('&lt;script src=&quot;https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js&quot; async&gt;&lt;/script&gt;'));
    }

    /** @return array<string, array{0:string}> */
    public static function refused(): array
    {
        return [
            'another host'           => ['<script src="https://evil.example/i/ek_m4q8kz2vx/embed.js" async></script>'],
            'lookalike host'         => ['https://embed.sliderrevolution.com.evil.example/i/ek_m4q8kz2vx/embed.js'],
            'http'                   => ['http://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js'],
            'userinfo'               => ['https://x@embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js'],
            'port'                   => ['https://embed.sliderrevolution.com:8443/i/ek_m4q8kz2vx/embed.js'],
            'other file'             => ['https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/evil.js'],
            'traversal'              => ['https://embed.sliderrevolution.com/i/../x/ek_m4q8kz2vx/embed.js'],
            'module key on /g/'      => ['https://embed.sliderrevolution.com/g/ek_m4q8kz2vx/embed.js'],
            'page key on /i/'        => ['https://embed.sliderrevolution.com/i/gk_m4q8kz2vx/embed.js'],
            'too short'              => ['ek_abc'],
            'bad characters'         => ['ek_abc"><script>alert(1)</script>'],
            'unknown prefix'         => ['xk_abcdefgh'],
            'empty'                  => [''],
            'backslash'              => ['https://embed.sliderrevolution.com\\@evil.example/i/ek_m4q8kz2vx/embed.js'],
        ];
    }

    #[DataProvider('refused')]
    public function testAnythingElsePrintsNothing(string $input): void
    {
        $this->assertNull(Embed::keyFrom($input));
        $this->assertSame('', Embed::tag($input));
    }

    public function testShortcodeOnlyForAKey(): void
    {
        $this->assertSame('[revslider key="ek_m4q8kz2vx"]', Embed::shortcode('ek_m4q8kz2vx'));
        $this->assertSame('', Embed::shortcode('nope'));
    }

    public function testTheShortcodeRendersThroughTheCmsRenderer(): void
    {
        // Register through the real Bootstrap method (no application needed for this one seam).
        $boot = (new \ReflectionClass(\Revslider_Bootstrap::class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod($boot, '_initRevsliderShortcode'))->invoke($boot);
        $html = (new \Tiger_Cms_Renderer())->renderBody('<p>Hi</p>[revslider key="ek_m4q8kz2vx"]', 'html');
        $this->assertSame('<p>Hi</p><script src="https://embed.sliderrevolution.com/i/ek_m4q8kz2vx/embed.js" async></script>', $html);
        $this->assertSame('<p>Hi</p>', (new \Tiger_Cms_Renderer())->renderBody('<p>Hi</p>[revslider key="javascript:alert(1)"]', 'html'));
    }

    public function testTheViewHelperTakesAKeyOrALine(): void
    {
        $helper = new \Revslider_View_Helper_RevSlider();
        $this->assertStringContainsString('/i/ek_m4q8kz2vx/embed.js', $helper->revSlider('ek_m4q8kz2vx'));
        $this->assertSame('', $helper->revSlider('https://evil.example/i/ek_m4q8kz2vx/embed.js'));
    }
    /** The builder rule accepts exactly SR Anywhere's own lines and yields the key the shortcode takes. */
    #[DataProvider('ruleCases')]
    public function testTheBuilderRuleCapturesTheKey(string $src, ?string $key): void
    {
        $ok = preg_match('~' . Embed::SRC_RULE . '~i', $src, $m) === 1;
        if ($key === null) { $this->assertFalse($ok, $src); return; }
        $this->assertTrue($ok, $src);
        $this->assertSame($key, ($m[1] ?? '') . ($m[2] ?? ''));
        $this->assertSame($key, Embed::keyFrom($src), 'the shortcode accepts what the rule captured');
    }

    public static function ruleCases(): array
    {
        return [
            'module'          => ['https://embed.sliderrevolution.com/i/ek_abc123def/embed.js', 'ek_abc123def'],
            'page'            => ['https://embed.sliderrevolution.com/g/gk_nxsiv46krwhv2hkblnm6/embed.js', 'gk_nxsiv46krwhv2hkblnm6'],
            'wrong route'     => ['https://embed.sliderrevolution.com/i/gk_abc123def/embed.js', null],
            'other host'      => ['https://embed.sliderrevolution.com.evil.example/i/ek_abc123def/embed.js', null],
            'http'            => ['http://embed.sliderrevolution.com/i/ek_abc123def/embed.js', null],
            'trailing junk'   => ['https://embed.sliderrevolution.com/i/ek_abc123def/embed.js?x=1', null],
        ];
    }
}
