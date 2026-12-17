# AGENTS.md — TigerRevSlider

Module-specific rules. For the shared Tiger conventions read tiger-core's `AGENTS.md` (`/api/docs`).

## What it is

A **thin wrapper** for ThemePunch's Slider Revolution Anywhere. It only places a module's embed line:
`[revslider key="ek_…"]` in CMS content, `$this->revSlider('ek_…')` in views. Modules are built and
published in the **site owner's own** SR Anywhere account — not here.

## Hard rules

1. **Never get between the owner and ThemePunch.** No shared/WebTigers SR account, no proxying or
   caching of `embed.js` or module assets, no relaying the owner's token, no plan/billing logic. Links to
   SR Anywhere's signup/pricing/portal open in a new tab; that is all.
2. **The delivery host is a constant** (`Revslider_Embed::DELIVERY`). Never make it a setting; never print
   a src built from anything but a key that matches `Revslider_Embed::KEY_PATTERN`. A bad key prints `''`.
3. **The connection is read-only** (`modules:read offline_access`). Tokens are sealed with `Tiger_Crypto`
   in one config row at the caller's org tier (`Tiger_Model_Config::settingScope`). No crypto key → refuse.
   Never send a token to the browser; never follow redirects with it.
4. **Every URL from SR's API is checked** before it reaches the page: links only to
   `https://anywhere.sliderrevolution.com`, thumbnails only from `https://embed.sliderrevolution.com`.
5. **Placing a module must never depend on the connection.** The shortcode works on a site that never
   connected.

## Map

| Piece | File |
|---|---|
| Key parsing + the embed line | `lib/Revslider/Embed.php` |
| Connection (OAuth 2.1 PKCE / connection key), account + module reads | `lib/Revslider/Anywhere.php` |
| `/api` (admin-only): `status`, `modules`, `parse`, `connectKey`, `disconnect` | `services/Anywhere.php` |
| OAuth redirect legs `connect` / `callback`, the page | `controllers/AdminController.php` |
| View helper registration (routeStartup, order-independent) | `lib/Revslider/Plugin/View.php` |

SR Anywhere's connector API (as used by their own WordPress/Drupal plugins): `GET /api/connect/account`,
`GET /api/connect/modules`, `GET /api/connect/modules/{id}`; OAuth at `/api/oauth/{register,authorize,token,revoke}`
with `resource=https://anywhere.sliderrevolution.com/api/connect`. It is not publicly documented — keep
every read fail-soft.

## Tests

`tests/Unit` (no DB): key parsing, embed line, item/URL sanitising, OAuth/connection flows against a fake
transport. `tests/Integration` (DB): connection storage at the org tier, sealed. Mutation-check the
host/key guards when you touch them.
