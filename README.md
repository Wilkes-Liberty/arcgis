# ArcGIS

I use this module to place approved public ArcGIS Online Web Maps and Web
Scenes in Drupal. Editors choose a catalog entry instead of pasting scripts,
tokens, iframe markup or service URLs. Drupal renders the text alternative and
source link before JavaScript runs.

## Site builder walkthrough

With core Help enabled, open **Help → Adding an interactive map or scene**
(`/admin/help/topic/arcgis.setup`). The walkthrough explains setup,
access and verification. The instructions below also work without Help.

## Installation

Install the module under `modules/contrib/arcgis` and enable **ArcGIS**.
For a local checkout, I use `drush en arcgis` and `drush cr`. For Composer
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
   name and type, then save. The catalog starts empty. If names are
   similar, compare the full **Item ID** in the approved items table with
   the portal URL before selecting **Remove approval**. Each checkbox
   label includes the name and ID.
4. Choose whether to enable the viewer, open it automatically and show the
   legend and layer list. By default the visitor initiates loading.
5. Export the site configuration if approvals are managed through deployment.
   Removing approval suppresses the source and viewer, leaving the descriptive
   text in existing placements. Reapproving the ID restores those placements.

## Place a map or scene

In **Structure → Block layout** or **Layout Builder**, choose **ArcGIS map
or scene**. Select the approved item. Explain the main patterns in plain
language and provide an equivalent table or download nearby. Keep the item
name meaningful when several maps appear on one page.

Choose the site default, automatic loading or loading on request. Disabling
the viewer at site level overrides all three choices. For a 2D map, enter
optional west, south, east and north bounds in decimal degrees. The extent
must not cross the antimeridian. Scenes use the saved camera.

Save and check the public page. The layout editor keeps the text and link
without instantiating an interactive view. On the published page use Enter
or Space to open or close a view. Use arrow keys to pan and plus or minus
to zoom. Check the original item when a layer is unavailable.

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

## Placement report and client data

Open **Content → ArcGIS placement guide**. The guide links to the [Visualizations](https://www.drupal.org/project/visualizations)
placement report filtered to ArcGIS when [Visualizations](https://www.drupal.org/project/visualizations) is enabled and the
account may use its report. It covers current page layout overrides. Shared
layout defaults, Media embeds, and references inside other components are not
counted by that report. Grant **View the ArcGIS author guide** to authors who
need it. The optional Tour is available on the guide when Tour is installed.

Decoupled clients can request `GET /arcgis/items/{identifier}` after
receiving **View approved ArcGIS item data**. The endpoint returns one
currently approved item's ID, title, kind and source link, plus site viewer
policy. It does not include draft Media, page or layer attributes, and does
not fetch content from ArcGIS. Responses are invalidated when the catalog or
site settings change. Unknown and withdrawn items return 404. Clients still
need to provide the editorial text and data alternatives for their placement.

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

The browser imports Esri's 5.1 SDK and theme from `https://js.arcgis.com`.
Map items, tiles, fonts, workers and layer data can involve other providers.
Review network requests, CSP, privacy, licensing and attribution for every
approved item. Loading on request is a performance and privacy choice, not
a consent management system. The SDK runs in the page's JavaScript context.
I use the module on pages without other ArcGIS SDK integrations. The viewer
disables SDK credential prompts and falls back to the item link when it
detects a conflicting SDK session.

This release targets public ArcGIS Online items. Authenticated resources,
Enterprise portals, dashboards, StoryMaps and custom applications are outside
its scope. Media and CKEditor placement use Drupal core and the optional
[Visualizations](https://www.drupal.org/project/visualizations) integration. Decoupled clients can read approved metadata and
build their own accessible presentation.
Automated checks alone cannot establish accessibility of a map or dataset.

- [Esri SDK documentation](https://developers.arcgis.com/javascript/latest/)
- [Third-party SDK license](https://js.arcgis.com/5.1/LICENSE.txt)
- [Issue queue](https://git.drupalcode.org/project/arcgis/-/work_items)
- [Testing instructions](TESTING.md)
- [Public item approval and portal boundaries](PUBLIC-ITEMS.md)

## Maintainers

- [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda)
- [Wilkes & Liberty, LLC](https://wilkesliberty.com)

Drupal module code is licensed under GPL-2.0-or-later. The external SDK is
not redistributed. ArcGIS is a trademark of Esri. This independent project
is not endorsed by Esri.

## Optional Media policies

When using ArcGIS Media, set view access on the source field to restrict
both the embedded alternative and the link. Drupal enforces this field
access before the summary formatter runs. Sites using Field Guard can
apply their normal bundle and field policy. Check the rendered embed with
an ordinary reader before and after changing that policy. The public
catalog is independent. Withdrawing a public item removes its source link
and interactive viewer while retaining the author's accessible description
for readers who can still view the field.

## Optional audit logging and governed reads

The base module works without the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector), [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) or [Audit Chain](https://www.drupal.org/project/audit_chain).
Both features below are off by default. Leave them disabled on sites that
have no approval for the corresponding integration.

- Use [Audit Chain](modules/arcgis_audit_chain/README.md) to record catalog and display policy changes.
  This operates within Drupal and works without MCP.
- Use the [read-only MCP tool](modules/arcgis_mcp/README.md) to check an approved item’s display options.
  Enable this only on approved sites with [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) governance, a
  verified identity, explicit read permissions and a site-specific tool mapping.

Neither feature grants roles automatically. Review the requirements and
privacy settings for each feature separately before enabling it.
