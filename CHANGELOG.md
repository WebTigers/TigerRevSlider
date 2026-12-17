# Changelog

## [1.0.0] — 2026-12-17

First release (TIGER-582).

- `[revslider key="ek_…"]` shortcode and `$this->revSlider()` view helper place a Slider Revolution
  Anywhere module or page; only a well-formed key on `embed.sliderrevolution.com` ever prints.
- Admin page: link to SR Anywhere's free signup and plans; optional read-only connection to the owner's own
  SR Anywhere account (one-click OAuth 2.1 with PKCE, or a connection key) listing their modules with
  thumbnails, status, edit/preview links and copyable shortcodes; an embed-line → shortcode converter.
- The connection token is sealed with `Tiger_Crypto` at the site's org tier; nothing is proxied.
- Six locales: en, de, es, fr, hi, pt.
