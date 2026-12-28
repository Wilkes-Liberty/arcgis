# ArcGIS changes

## 1.0.0-rc1 (candidate)

The catalog still defaults to public ArcGIS Online. Administrators can
allowlist explicit HTTPS Enterprise portal roots. Unapproved hosts, tokens
and credentials are refused. Clearing the list isolates those items and
leaves the author's text. Feature layers remain off until opted in, then
require public fields, query-only access, a record bound and attribution.
Dashboards and applications stay refused. Interactive views still apply
only to public Web Maps and Web Scenes.

Rebuild caches after updating. No new permissions are required. Sites
upgrading from 1.0.0-alpha1, alpha2, alpha3 or beta1 should run database
updates so the new portal and type defaults are stored. See issues
[#1](https://git.drupalcode.org/project/arcgis/-/work_items/1) through
[#9](https://git.drupalcode.org/project/arcgis/-/work_items/9) for the live SDK,
physical devices and access checks with the
[Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector)
and [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel).

## 1.0.0-beta1 (candidate)

Catalog and block pickers now show the full ArcGIS Online ID so a Web Map
and a Web Scene that share a name stay distinct. The public catalog still
accepts only maps and scenes. Extra fields, tokens and Enterprise origins
are ignored. This version excludes feature layers. Inspecting a staged
shapefile does not publish a layer.

Press Escape in the active viewer to close it and return focus
to its button. Authoring Help and the placement guide
cover loading consent, source credits and replacements. Rebuild caches
after updating. No new permissions are required. See issues
[#1](https://git.drupalcode.org/project/arcgis/-/work_items/1) through
[#9](https://git.drupalcode.org/project/arcgis/-/work_items/9) for the
remaining checks on physical devices, with the live SDK and with the
[Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector)
under [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) governance.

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
