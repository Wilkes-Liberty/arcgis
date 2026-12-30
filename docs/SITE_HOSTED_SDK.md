# Site-hosted Maps SDK

This module never vendors, downloads, or redistributes Esri's ArcGIS Maps
SDK for JavaScript. Interactive views default to Esri's public CDN. A site
administrator may instead point the viewer at a copy the site obtained under
its own Esri license.

**Each site must review its own license.** Before hosting a copy, confirm
that your agreement covers the planned use. Check the current
[Esri terms](https://developers.arcgis.com/javascript/latest/licensing/)
and [attribution requirements](https://developers.arcgis.com/javascript/latest/attribution/).
Keep Esri and data provider credits visible in each map and scene, including
on narrow screens. This guide grants no hosting or redistribution rights.

## What Esri's published terms say

Read the current documents before hosting a copy. The summaries below reflect
the public pages retrieved on 28 December 2026.

### SDK license file

[ArcGIS Maps SDK for JavaScript 5.1 LICENSE.txt](https://js.arcgis.com/5.1/LICENSE.txt)
states that the material is copyright Esri, is licensed under the Esri Master
License Agreement (MLA), and that you may redistribute and use the code
**without modification** if you adhere to the MLA and keep the copyright
notice.

### Master License Agreement

The LICENSE.txt file points to the
[Esri Master License Agreement (PDF)](https://www.esri.com/content/dam/esrisites/en-us/media/legal/ma-full/ma-full.pdf).
The MLA defines Value-Added Applications as applications used in conjunction
with licensed Esri software, data, or Online Services. It restricts embedding
credentials and requires that access through a Value-Added Application stay
within the customer's licensed use.

### Product-specific terms

[E300 Product-Specific Terms of Use (10 November 2026)](https://www.esri.com/content/dam/esrisites/en-us/media/legal/product-specific-terms-of-use/e300.pdf)
lists **ArcGIS Maps SDK for JavaScript** with footnotes 16, 63 and 64:

- **16.** The customer may create Value-Added Applications and distribute and
  license them to end users where export rules allow.
- **63.** A web-deployed Value-Added Application must be used in conjunction
  with other Esri products.
- **64.** Third-party technologies may be used with those applications as long
  as the applications are always used with other Esri product(s).

The same footnotes apply to the legacy name ArcGIS API for JavaScript.

### Local hosting documentation

Esri documents local hosting of the CDN build:

- [Can I host the ArcGIS CDN modules locally?](https://developers.arcgis.com/javascript/latest/faq/)
  Yes, including restricted networks with no internet access. The SDK code
  cannot be modified.
- [Downloads and previous versions](https://developers.arcgis.com/javascript/latest/downloads-and-previous-versions/)
  provides the API download used to host the CDN layout on your own server.
  Version 5.1 includes the component packages. Follow `install/README.md`
  inside that download.
- [Working with assets](https://developers.arcgis.com/javascript/latest/working-with-assets/)
  and [config.assetsPath](https://developers.arcgis.com/javascript/latest/references/core/config/)
  describe pointing workers, wasm, styles and locales at a local assets
  directory so the browser does not request `https://js.arcgis.com`.

## What this module does

The Drupal project remains GPL-2.0-or-later. The SDK is a separate Esri
product. This repository does not include SDK files.

When **Site-hosted Maps SDK** is empty, the viewer keeps the current CDN
behavior (`https://js.arcgis.com/5.1.27/`). When it is set, library definitions
and the viewer script use that base for `core.js`, map components, the theme,
workers and assets. They do not fall back to the CDN if the files are missing.
The text alternative and source link stay visible.

The site operator must:

1. Confirm the MLA, E300 footnotes and any ordering documents with counsel.
2. Download the matching 5.1 CDN build from Esri and host it unmodified.
3. Keep Esri's copyright and license notice with that copy.
4. Use the SDK only with licensed ArcGIS Online or Enterprise items.

## Integration for `models_3d_arcgis`

The [3D Models](https://www.drupal.org/project/models_3d) integration
shares the SDK with maps and scenes on the page. Do not load a second ArcGIS SDK.

- Config key: `arcgis.settings:sdk_base` (empty means the public CDN).
- Service: `arcgis.sdk_source` (`\Drupal\arcgis\SdkSource`).
  - `baseUrl()` — trailing-slash URL the browser should import.
  - `usesCdn()` — TRUE only when the setting is empty.
  - `allowsInteractiveViews()` — FALSE when a local path is set and `core.js`
    is not readable, so callers must not attach a viewer.
  - `clientSettings()` — `sdkBase`, `assetsPath`, `usesCdn`, `available` and
    `integrity` for `drupalSettings.arcgis` and `GET /arcgis/items/{identifier}`.
  - `libraries()` — the `arcgis/sdk` definition (CDN or site path).

Attaching `arcgis/viewer` publishes that payload as `drupalSettings.arcgis`.
`models_3d_arcgis` already depends on `arcgis/viewer` and shares
`window.$arcgis`. Call `allowsInteractiveViews()` before attaching another
scene. Reuse `clientSettings()` instead of hard-coding `js.arcgis.com`.
Attach the viewer library so the script can set `assetsPath` before it
imports `core.js` and map components from `sdkBase`.

## File integrity

With the public CDN, the browser checks `core.js`,
`map-components/index.js` and `esri/themes/light/main.css` against SHA-384
hashes in `SdkSource::INTEGRITY`. A changed file does not run. The visitor
sees the text alternative and source link.

Consider the limits of these checks when choosing where to host the SDK.

- The three files load many more modules, workers, fonts and assets. The
  browser does not verify those.
- Hashes are not applied to a site-hosted copy. The site controls and
  verifies its own files.
- The module uses the exact release 5.1.27, because Esri updates the files at
  `/5.1/` with each patch release. Later Esri fixes arrive with a module update.
  If Esri changes or removes the 5.1.27 files, views on the public CDN stay
  closed until then.

Host the SDK when a site must control every file. Then leave
`https://js.arcgis.com` out of its policy.

## Content Security Policy, workers and assets

The module does not send a policy itself, because a policy applies to the
whole page. With the [Content Security Policy](https://www.drupal.org/project/csp)
module, pages that attach `arcgis/viewer` add the sources below to directives
the site already enables. Sites that set the header elsewhere, such as in a
web server or CDN, need to add them there.

| Directive | Sources for the public CDN |
|---|---|
| `script-src` | `https://js.arcgis.com/5.1.27/ 'wasm-unsafe-eval'` |
| `style-src` | `https://js.arcgis.com/5.1.27/` |
| `style-src-attr` | `'unsafe-inline'` |
| `font-src` | `https://js.arcgis.com/5.1.27/` |
| `worker-src` | `blob:` |
| `connect-src` | `https://js.arcgis.com/5.1.27/ blob: https://*.arcgis.com https://*.arcgisonline.com` |
| `img-src` | `https://js.arcgis.com/5.1.27/ data: blob: https://*.arcgis.com https://*.arcgisonline.com` |

The CSP module also reads every installed library definition. It adds the SDK
host to `script-src` and `style-src` on all pages, including those without a
viewer. The remaining sources appear only with a viewer.

A page sends its policy before BigPipe or AJAX adds later content. If a viewer
arrives that way, attach `arcgis/viewer` to the page itself so the policy
includes these sources.

Models from `models_3d_arcgis` need `blob:` in `connect-src`.

Include `'self'` where the site's own files need it. For a site-hosted copy,
replace the js.arcgis.com address with `'self'` or the host you use. The
`https://*.arcgis.com` wildcard in `connect-src` and `img-src` also matches
js.arcgis.com, but does not allow scripts from it.

The sample map and scene in TESTING.md work with this policy in Chromium. The
SDK does not need `'unsafe-eval'`. The browser may report one blocked `eval`
while the view still works. An approved item can use layers from other hosts.
Test each item and add those hosts to `connect-src` and `img-src`.

Esri lists its requirements in the
[CSP FAQ](https://developers.arcgis.com/javascript/latest/faq/). For a
site-hosted copy, register MIME types for `.wasm`, `.woff2`, `.ttf` and
`.pbf`.

This module sets `esriConfig.assetsPath` to the configured base before
importing `core.js`, so workers and assets resolve from that host. Confirm
the extracted download still contains `core.js`, `map-components/index.js`
and `esri/themes/light/main.css` at that base, as described in Esri's
`install/README.md`.

Labels and some layer fonts may still request `static.arcgis.com` unless the
operator also sets `esriConfig.fontsUrl` (for example an Enterprise
`/portal/apps/fonts/` directory). Basemaps and item data hosted on ArcGIS
Online remain separate from the SDK host. A disconnected site still needs
local or Enterprise data.

The Status report (**Reports → Status report**) shows whether the active
source is the public CDN or a site path, and whether `core.js` is readable
when the path is local.
