# ArcGIS

Place public ArcGIS Online Web Maps and Web Scenes in Drupal. A site
administrator approves the items editors can choose from the catalog.
Editors need only an approved item and a description. Drupal renders the text alternative and
source link before JavaScript runs.

## Core compatibility and upgrades

Use a supported Drupal 11 release for new sites. The base module still
declares compatibility with Drupal 10.3 and later 10.x releases for sites
in transition. [Drupal 10 has reached end of life](https://www.drupal.org/project/drupal/releases/10.6.24).
A fresh install on that branch can fail dependency resolution.

Back up the site, run database updates and rebuild caches. Check catalog
approvals and test a map and a scene as a signed-out visitor. Check the
description and source link with the viewer disabled. See the [change history](CHANGELOG.md).

## Site builder walkthrough

With core Help enabled, open **Help → Adding an interactive map or scene**
(`/admin/help/topic/arcgis.setup`). The walkthrough explains setup,
access and verification. The instructions below also work without Help.

## Installation

Install the module under `modules/contrib/arcgis` and enable **ArcGIS**.
For a local checkout, run `drush en arcgis` and `drush cr`. For Composer
installations, check the [project page](https://www.drupal.org/project/arcgis)
for available versions. No PHP libraries beyond Drupal core are required.
Enable core Block for site regions or Layout Builder for page placements.

## Approve an item

1. Grant **Manage ArcGIS items and viewer settings** only to trusted site
   administrators. The module adds no permissions to existing roles.
2. Open the ArcGIS Online item and verify its owner, terms, attribution,
   public access, layers and data alternatives in a signed-out browser.
   A public item can reference restricted layers. Approval is an editorial
   decision. Drupal checks ID syntax without contacting the portal.
3. Go to **Configuration → Media → ArcGIS**. Enter the 32-character item ID,
   name and type, then save. The catalog starts empty. Leave the Enterprise
   portal list empty unless you need a specific HTTPS portal root. Feature
   layers stay disabled until you opt in and record public fields, a query
   bound and attribution.
4. Choose whether to enable the viewer, open it automatically and show the
   legend and layer list. By default, the viewer waits for the visitor to open it.
5. Export the site configuration if approvals are managed through deployment.

### Check the active settings

Open **Configuration → Media → ArcGIS** (`/admin/config/media/arcgis`)
or choose **Configure** on **Extend**. The summary describes the current
default for public maps and scenes. A block can override the loading
preference. Clearing **Enable interactive views** turns off the interactive
viewer site-wide while keeping approved source links and descriptions.
The legend and layer list are on by default. Test the result while signed
out, including any layer providers that the browser contacts.

Save a new HTTPS portal root before selecting it for an item. At least
one item type must stay selected. Removing a portal or clearing a type
marks affected items **Inactive**. They keep their descriptions and lose
their source links. Adding the portal or type again can reactivate those
items. Remove an approval to keep an item off the site.

Enterprise items and feature layers use descriptions and links only.
For a feature layer, verify the public fields, query-only access, limit
of 1 to 2,000 records per query and attribution at the source. Drupal
records those decisions and leaves enforcement to the provider.

Deployment overrides take precedence. The form marks managed viewer
and portal settings as read-only. Saving other settings preserves the
underlying configuration. Recheck the summary after deployment.

### Remove an approval

Compare the **Item ID** in the approved items table with the ID on the
ArcGIS Online item page. Each source link and each **Remove approval**
checkbox includes the name and ID in its accessible label. If two items
share a name, use the ID to choose the right row.

Select **Remove approval** for that row and save. Check an existing
placement as a visitor. The description should remain visible, and the
source link and viewer should disappear. Reapproving the same ID restores
the link. The viewer returns if the site allows interactive views.

## Place a map or scene

Editors with permission to configure a page layout can place approved
items without managing the catalog. If the site restricts which blocks
appear in Layout Builder, allow **ArcGIS map or scene** (`arcgis_item`)
in the **Maps** category for the relevant content type.

In **Layout Builder**, select **Add block**. For a site region, go to
**Structure → Block layout** and select **Place block**. Choose **ArcGIS
map or scene** and select the approved item. Explain the main patterns in
plain language and provide an equivalent table or download nearby. Keep
the item name meaningful when several maps appear on one page.

Choose the site default, automatic loading or loading on request. Disabling
the viewer at site level overrides all three choices. For a 2D map, enter
optional west, south, east and north bounds in decimal degrees. The extent
must not cross the antimeridian. Scenes use the saved camera. The item
picker shows the full ArcGIS Online ID so two items with the same name stay
distinct.

Save and check the public page. The layout editor keeps the text and link
without loading an interactive view. On the published page, check that
**How to explore this view** appears with the description for each
interactive item. Use Enter or Space to open or close a view. Use the
arrow keys to pan and plus or minus to zoom. **Show legend** explains
the symbols and **Show layers** lists the layers you can switch on or off.
Inside a panel, Escape closes the panel and returns focus to its button.
Outside the panel, Escape closes the viewer. Check the original item when
a layer is unavailable.

## Reuse a map or scene in Media

Install [Visualizations](https://www.drupal.org/project/visualizations) and
create a Media type with the Visualization source. The Media form lists
current ArcGIS approvals alongside other installed providers. Use the shared
Visualization formatter for the interactive display. Review Media access and
the site's existing moderation and translation workflow before publishing.

For a static view, enable the optional **ArcGIS Media** module, enable the
**ArcGIS text and source** view mode under the Media type's display settings and
choose the formatter with the same name for its source field. The formatter
shows the description and current approved source link without loading the
SDK. When the catalog administrator removes approval, only the text remains.

For CKEditor 5, use Drupal core's Media Library button and **Embed media**
filter in the approved text format. Set the static view mode as the embed default, or allow it and at least one other
mode so editors can choose it in the media dialog. Drupal controls media
entity access and its selected view mode. If the static mode is selected,
visitors also see the static version of the embedded Media. No custom
CKEditor JavaScript or extra text format is installed.

In the placement guide, **Browse Media** opens the collection when ArcGIS
Media is enabled and you have access. If you can review findings with
[Content Doctor](https://www.drupal.org/project/content_doctor), choose
**Review embedded frames**. The report includes frames from other providers.
Check the source, layers, controls and credits before replacing a viewer.
Opening the report leaves the page unchanged.

## Placement report and client data

Open **Content → ArcGIS placement guide**. The guide links to the [Visualizations](https://www.drupal.org/project/visualizations)
placement report when the module is enabled and you can access the report.
The link filters the results to ArcGIS. It covers current page layout overrides. Shared
layout defaults, Media embeds, and references inside other components are not
counted by that report. Grant **View the ArcGIS author guide** to authors who
need it. Enable [Tour](https://www.drupal.org/project/tour) for a walkthrough of the guide.

Decoupled clients can request `GET /arcgis/items/{identifier}` after
receiving **View approved ArcGIS item data**. The endpoint returns one
currently approved item's ID, name, kind and source link, plus site viewer
policy and the resolved Maps SDK source. For approved Enterprise items
and feature layers, both interactive loading and automatic loading are off.
An approved feature layer includes its plain-text attribution in the response
and in the Drupal caption. Removing approval hides the credit and source link.
The response does not include draft Media,
page or layer attributes, and does not fetch content from ArcGIS. Responses
are invalidated when the catalog or site settings change. Unknown and
withdrawn items return 404. Clients still need to provide the editorial
text and data alternatives for their placement.

## Inspect a staged shapefile dataset

Import integrations can use `Drupal\arcgis\ShapefilePackage::inspect()` with
an array of relative entry names mapped to immutable local staging files.
Pass one dataset with the same basename and directory for the `.shp`, `.shx`,
`.dbf` and `.prj` files. The inspector checks file sizes, index offsets,
geometry record structure, finite coordinates, attribute record alignment and
the named WKT projection. It supports standard shape types and dBASE III
attribute tables without memo fields. The inspection limit is 128 MiB per
component and 100,000 feature records. The count includes null shapes and
rows marked deleted. An optional text `.cpg` sidecar is accepted here, though
a package workflow can require the four core files only.

The caller must extract and scan files in private staging before inspection,
enforce archive limits and clean up afterward. Do not give this method paths
chosen by visitors. It reports the declared CRS name and feature record count.
It does not qualify the projection, geometry topology, field values, data
rights or accessibility of the dataset. A dataset is independent of the
approved hosted item catalog. Inspection makes no portal requests and never
publishes files or changes the catalog.

## External services and scope

The browser imports Esri's 5.1.27 SDK and theme from `https://js.arcgis.com`
unless a site administrator sets **Site-hosted Maps SDK** to a path or HTTPS
base the site already hosts. This module never redistributes the SDK. When
that setting is empty, behavior matches the current CDN release. When it is
set, library definitions and the viewer load `core.js`, map components,
workers and assets from that base only. A missing local copy leaves the
text alternative and source link visible and does not fall back to the CDN.
Map items, tiles, fonts, workers and layer data can still involve other
providers. Review network requests, CSP, privacy, licensing and attribution
for every approved item. Browsers verify the SDK files that the viewer
requests by name from the public CDN. The optional
[Content Security Policy](https://www.drupal.org/project/csp) module receives
the viewer's sources. Loading on request delays those connections.
Handle any required consent separately. The SDK runs in the page's JavaScript context.
Avoid loading a second ArcGIS SDK on the same page. The viewer
disables SDK credential prompts and falls back to the item link when it
detects a conflicting SDK session. The optional [3D Models](https://www.drupal.org/project/models_3d)
integration, `models_3d_arcgis`, should read the `arcgis.sdk_source` service or
`arcgis.settings:sdk_base` so a page loads one SDK. See
[site-hosted SDK notes](docs/SITE_HOSTED_SDK.md) for license review, CSP,
workers and assets. The Status report lists the active source.

This release defaults to public ArcGIS Online items. Administrators may
allowlist explicit HTTPS Enterprise portal roots. Unapproved hosts, tokens
and credentials are refused. Allowlisted Enterprise items and opted-in
feature layers keep the description and source link; they do not load the
public SDK. Dashboards, StoryMaps and custom applications stay refused.
Staged shapefile inspection is local and does not publish a layer. Media
and CKEditor placement use Drupal core and the optional
[Visualizations](https://www.drupal.org/project/visualizations) integration. Decoupled clients can read approved metadata and
build their own accessible presentation.
Automated checks alone cannot establish accessibility of a map or dataset.

- [Esri SDK documentation](https://developers.arcgis.com/javascript/latest/)
- [Esri licensing](https://developers.arcgis.com/javascript/latest/licensing/)
- [Esri attribution requirements](https://developers.arcgis.com/javascript/latest/attribution/)
- [Third-party SDK license](https://js.arcgis.com/5.1/LICENSE.txt)
- [Site-hosted SDK and license review](docs/SITE_HOSTED_SDK.md)
- [Issue queue](https://git.drupalcode.org/project/arcgis/-/work_items)
- [Testing instructions](TESTING.md)
- [Public item approval and portal boundaries](PUBLIC-ITEMS.md)

## Optional Media policies

When using ArcGIS Media, set view access on the source field to restrict
both the embedded alternative and the link. Drupal enforces this field
access before the summary formatter runs. Sites using [Field Guard](https://www.drupal.org/project/field_guard) can
apply their normal bundle and field policy. Check the rendered embed with
an ordinary reader before and after changing that policy. The public
catalog is independent. Withdrawing a public item removes its source link
and interactive viewer while retaining the author's accessible description
for readers who can still view the field.

## Optional audit logging and governed reads

The base module works without the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector), [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) or [Audit Chain](https://www.drupal.org/project/audit_chain).
Both integrations are off by default. Check your site’s requirements
for access, privacy and retention before enabling either one.

- Use [Audit Chain](modules/arcgis_audit_chain/README.md) to record catalog and display policy changes.
  You can enable logging in Drupal without MCP.
- Use the [read-only MCP tool](modules/arcgis_mcp/README.md) to check an approved item’s display options.
  Enable this only on approved sites with [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) governance, a
  verified identity, explicit read permissions and a site-specific tool mapping.

Neither integration grants permissions to existing roles.

## Maintainers

- [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda)
- [Wilkes & Liberty, LLC](https://wilkesliberty.com)

Drupal module code is licensed under GPL-2.0-or-later. The external SDK is
not redistributed. ArcGIS is a trademark of Esri. This independent project
is not endorsed by Esri.
