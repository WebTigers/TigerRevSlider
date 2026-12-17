<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace TigerRevSlider\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Revslider_Anywhere as Anywhere;

/**
 * What SR Anywhere's API returns reaches an admin's page only after it is checked: links only to SR's
 * portal, thumbnails only from SR's delivery host, a key only when well-formed, a plain-text name.
 */
final class ItemTest extends TestCase
{
    public function testAGoodEntryIsKept(): void
    {
        $item = Anywhere::item([
            'id' => 'm_abc123', 'name' => 'Hero <b>one</b>', 'kind' => 'module', 'status' => 'published',
            'thumb' => 'https://embed.sliderrevolution.com/t/abc.webp', 'embedKey' => 'ek_abc12345',
            'updatedAt' => 1765000000,
            'links' => ['edit' => 'https://anywhere.sliderrevolution.com/portal/m/abc', 'preview' => 'https://anywhere.sliderrevolution.com/p/abc'],
        ]);
        $this->assertSame('Hero one', $item['name']);
        $this->assertSame('[revslider key="ek_abc12345"]', $item['shortcode']);
        $this->assertSame('https://embed.sliderrevolution.com/t/abc.webp', $item['thumb']);
        $this->assertSame(['preview', 'edit'], array_keys($item['links']));
    }

    public function testForeignUrlsAndBadKeysAreDropped(): void
    {
        $item = Anywhere::item([
            'id' => 'm_abc123', 'name' => 'x', 'status' => 'weird',
            'thumb' => 'https://evil.example/t.webp', 'embedKey' => 'ek_"><script>',
            'links' => ['edit' => 'javascript:alert(1)', 'preview' => 'http://anywhere.sliderrevolution.com/p', 'publish' => 'https://anywhere.sliderrevolution.com.evil.example/'],
        ]);
        $this->assertSame('', $item['thumb']);
        $this->assertSame('', $item['embedKey']);
        $this->assertSame('', $item['shortcode']);
        $this->assertSame([], $item['links']);
        $this->assertSame('draft', $item['status']);
    }

    public function testAnEntryWithoutAValidIdIsSkipped(): void
    {
        $this->assertNull(Anywhere::item(['id' => '../../etc', 'name' => 'x']));
        $this->assertNull(Anywhere::item('nope'));
    }

    public function testOauthNeedsHttpsOrLoopback(): void
    {
        $this->assertTrue(Anywhere::oauthAvailable('https://site.example/revslider/admin/callback'));
        $this->assertTrue(Anywhere::oauthAvailable('http://localhost/revslider/admin/callback'));
        $this->assertFalse(Anywhere::oauthAvailable('http://site.example/revslider/admin/callback'));
    }
}
