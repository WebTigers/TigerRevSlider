# TigerRevSlider

Place [Slider Revolution Anywhere](https://anywhere.sliderrevolution.com/) modules on any
[Tiger](https://github.com/WebTigers/TigerCore) page — by shortcode or straight from a view.

SR Anywhere is ThemePunch's hosted, non-WordPress edition of Slider Revolution: you build animated heroes,
sliders and carousels in their editor, publish, and each module is placed with one async script tag. This
module is a thin wrapper around that line. **It never sits between the site owner and ThemePunch** — the
owner signs up and pays ThemePunch directly, and visitors load modules from `embed.sliderrevolution.com`.

## Install

Free and public: **Admin → Modules → Add**, search "TigerRevSlider", install, activate. A **Slider
Revolution** item appears in the admin sidebar.

## Use

| Where | How |
|---|---|
| CMS page, layout or partial (html, markdown, builder) | `[revslider key="ek_h4mqz7kxp2vt6wnra3ce"]` |
| Theme or module `.phtml` view | `<?= $this->revSlider('ek_h4mqz7kxp2vt6wnra3ce') ?>` |

Both take a module key (`ek_…`) or a page key (`gk_…`); the view helper also accepts the pasted embed line.
Anything that isn't a well-formed key on `embed.sliderrevolution.com` prints nothing. Place the tag where
the module should appear — SR Anywhere draws it right after its script tag.

## The admin page

- **Create a free SR Anywhere account** — opens SR Anywhere's signup in a new tab.
- **Connect this site (optional)** — one-click OAuth (needs https) or a pasted connection key
  (`sra_con_…`, made in SR Anywhere → Settings → Connections). Read-only (`modules:read`). Lists your
  modules and pages with thumbnails, status and a copyable shortcode, plus edit/preview links into SR
  Anywhere. The token is sealed with `Tiger_Crypto`; without a crypto key the module refuses to connect.
- **Place a module by its embed line** — paste the line from SR Anywhere's Publish screen, get the
  shortcode. Works without connecting.

## Content-Security-Policy

If your site sends a CSP, allow `https://embed.sliderrevolution.com` in `script-src`, `connect-src`,
`img-src`, `media-src` and `font-src`, and in `style-src` with `'unsafe-inline'` (the embed adds a small
style element). See SR Anywhere's own CSP notes.

## SEO

A module's words are drawn by its script, so keep the page's important text in the page itself.

## Development

```
../tiger-core/vendor/bin/phpunit -c phpunit.xml
```

Tests resolve Tiger/Zend/PHPUnit from a sibling `tiger-core` checkout. The integration suite needs a
MySQL/MariaDB fixture (`TIGER_TEST_DB_NAME`) and self-skips without one.

## License

BSD-3-Clause. Slider Revolution and SR Anywhere are ThemePunch products; this module is an independent
integration and is not affiliated with ThemePunch.
