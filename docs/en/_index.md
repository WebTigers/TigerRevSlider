<!-- tiger:doc
title: Slider Revolution
order: 48
visibility: admin
-->

# Slider Revolution

Put animated heroes, sliders, carousels and one-page sections from **Slider Revolution Anywhere** on any
page of your site. You design them in SR Anywhere, ThemePunch's online editor; this site places them.

## 1. Get an SR Anywhere account

Open **Slider Revolution** in the admin sidebar and choose **Create a free SR Anywhere account**. The free
plan shows a small "Made with Slider Revolution" link on each module; paid plans remove it and allow more
modules and domains. The account and any billing are between you and ThemePunch.

## 2. Build and publish a module

In SR Anywhere, start from a template or the Studio, edit the words and pictures, and **Publish**. Every
published module has an embed line that never changes — publish again and your pages update on their next
load.

## 3. Put it on a page

**Easiest — connect this site.** On the Slider Revolution page, choose **Connect with SR Anywhere** (or
paste a connection key from SR Anywhere → Settings → Connections). Your modules appear with a **Copy**
button next to each shortcode. The connection only reads your module list; you can disconnect at any time
and modules already on your pages keep playing.

**Without connecting** — paste the embed line from SR Anywhere's Publish screen into **Place a module by
its embed line** and choose **Get shortcode**.

Then paste the shortcode where the module should appear in a page, layout or partial:

```
[revslider key="ek_h4mqz7kxp2vt6wnra3ce"]
```

Theme and module developers can use the view helper instead: `<?= $this->revSlider('ek_…') ?>`.

## Good to know

- A module's text is drawn by its script, so keep your page's important words in the page itself for
  search engines.
- If your site sends a Content-Security-Policy, allow `https://embed.sliderrevolution.com`.
- Pasting a raw `<script>` tag into the page editor doesn't work — the editor removes scripts. Use the
  shortcode.
