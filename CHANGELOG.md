# ArcGIS changes

## 1.0.1

Maps and scenes placed through Block layout or Layout Builder now keep
their controls and **How to explore this view** instructions with the
description and source link. Rebuild caches after updating. Existing
placements need no configuration changes.

See [issue #11](https://git.drupalcode.org/project/arcgis/-/work_items/11).

The catalog form now explains the allowed range when an administrator
enters a maximum outside 1 to 2,000 records.

## 1.0.0

Place approved public [ArcGIS Online](https://www.arcgis.com/) maps and
scenes in Drupal blocks. Each placement keeps its text alternative and
source link when the viewer cannot load. The viewer waits for activation
by default. Sites can opt into automatic loading. Enterprise items and
feature layers remain link-only.

The source link and help summary now have a minimum height of 24 pixels
so they are easier to tap on small screens. The legend and layer list
buttons announce which panel they open or close. With focus inside a
panel, Escape closes it and returns focus to its button. Press Escape
again to close the viewer.

Run database updates and rebuild caches. Sites upgrading from beta4 need
no new configuration or permissions. On earlier versions, review the
catalog and [SDK settings](README.md#external-services-and-scope).
The module still uses the 5.1.27 SDK by default and does not bundle it.
Review each item's data, access, [licensing and attribution](docs/SITE_HOSTED_SDK.md)
before enabling interactive views.

## [1.0.0-beta4](https://www.drupal.org/project/arcgis/releases/1.0.0-beta4)

Released 2026-12-29.

Administrators can check the active viewer settings and open the placement
guide from the catalog. Inactive Enterprise items no longer link to the
public portal. Clearing every item type prompts the administrator to choose
one. Settings managed outside the form remain read-only.

## [1.0.0-beta3](https://www.drupal.org/project/arcgis/releases/1.0.0-beta3)

Released 2026-12-29.

The placement guide now explains when to use a static Media display or
an interactive block. Editors with access can open the Media collection
and review embedded frames in
[Content Doctor](https://www.drupal.org/project/content_doctor). Both
integrations are optional.

Static items retain their approved links and credits without requesting
the interactive viewer. The data endpoint respects the configured SDK
location. The optional lookup tool returns only public Web Maps and Web
Scenes.

## 1.0.0-beta2

Released 2026-12-29.

Run database updates and rebuild caches after updating.

### SDK integrity and Content Security Policy

The viewer now loads the exact release 5.1.27 from js.arcgis.com. Esri's
`/5.1/` address changes with each patch release. Browsers verify the three
SDK files the viewer requests by name. If one has changed, the interactive
view stays closed and the text alternative and source link remain. Modules
that those files import are not verified. Sites that need control of every
SDK file can host the SDK.

On sites that use the [Content Security Policy](https://www.drupal.org/project/csp)
module, pages with a viewer now add the other sources it needs, such as
WebAssembly, workers and Esri services. Rebuild caches after updating.
Interactive views stay closed on cached pages that lack the new hashes. See
[docs/SITE_HOSTED_SDK.md](docs/SITE_HOSTED_SDK.md).

### Site-hosted Maps SDK

Administrators may point interactive views at a site-hosted ArcGIS Maps SDK
for JavaScript 5.1 copy. The field defaults to empty, which keeps the public
CDN. A configured path never falls back to js.arcgis.com if the files are
missing. The module still does not redistribute the SDK. Rebuild caches and
run database updates so the empty default is stored. See
[docs/SITE_HOSTED_SDK.md](docs/SITE_HOSTED_SDK.md). Each site must review its license before
hosting an SDK copy.

The `arcgis/viewer` library publishes the resolved source so sibling modules
such as [3D Models](https://www.drupal.org/project/models_3d) can share
one SDK per page. Decoupled clients read the
same payload from `GET /arcgis/items/{identifier}` under `viewer.sdk`.

### Settings form and Help

Settings and block fields have visible labels and descriptions, and errors
name the field to correct. The settings form opens when its configuration is
missing. The Help page at `/admin/help/arcgis` and the ArcGIS guide tab under
Content work again. The SDK row on the status report no longer uses a hook
that Drupal 11.3 deprecates.

## 1.0.0-beta1

The catalog uses public ArcGIS Online maps and scenes by default.
Administrators can approve specific HTTPS Enterprise portals. Removing
a portal leaves the author’s description in place. Feature layers require
explicit approval, public fields, query-only access, a record limit and
attribution. Only maps and scenes have interactive views.

The catalog and block picker show full item IDs to distinguish items with
the same name. Press Escape in an active viewer to close it and return
focus to its button. Other viewers stay open.

Run database updates to store the new portal and item type defaults.
Rebuild caches and review the catalog. No new permissions are required.
See [issue #8](https://git.drupalcode.org/project/arcgis/-/work_items/8)
for remaining device, SDK and integration checks.

## 1.0.0-alpha3

The approved items table now shows the full ArcGIS Online ID for each
map or scene. The source link and **Remove approval** checkbox include
that ID in their accessible names so you can tell same-name items apart.

Rebuild Drupal caches after updating. No new permissions or configuration
are required. See [issue #1](https://git.drupalcode.org/project/arcgis/-/work_items/1)
for the remaining checks.

## 1.0.0-alpha2

Place approved public ArcGIS Online maps and scenes, choose when each
viewer loads and provide an accessible alternative. Reuse items through
Media with [Visualizations](https://www.drupal.org/project/visualizations).
Authorized clients can read an approved catalog entry through a JSON
endpoint. You can also check staged shapefile components locally.

On compatible Drupal 11.4 sites, you can enable a read-only tool with
[MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) or record
changes independently with [Audit Chain](https://www.drupal.org/project/audit_chain).
Both integrations are off by default. See the [setup instructions](README.md).

### Upgrading from alpha1

Back up the site and test the upgrade on a copy. Run the normal Drupal
database updates and rebuild caches. Review any new permissions before
assigning them. No additional feature needs to be enabled on upgrade.

Review display and loading defaults and verify approval and withdrawal on a test item. Install ArcGIS Media only on sites with Visualizations.

This is a prerelease for testing. Keep a matching database and code
snapshot for rollback. Remove new feature configuration and references
before removing supporting code.
