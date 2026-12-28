# Public item approval

The catalog identifies an ArcGIS Online Web Map or Web Scene by its lowercase
item ID. The only entry fields are name and kind. Reject other kinds and
extra fields even if the ID looks valid. The same identifier on a different
portal does not establish approval on ArcGIS Online. Never paste a token,
portal address, query expression or field list into the catalog.

## Feature layers

Use an approved public map only when the entire backing dataset is cleared
for public use. Hiding a popup column cannot limit the data a browser can
request. Check related tables, attachments, timestamps, exact locations,
download and query capabilities as well as visible attributes. Record the
owner, source version and tested public fields in the site review record.
For example, a trails map with a public route name and a restricted contact
address needs a separate public dataset that omits the address. Verify the
public service independently of the map styling. Withhold approval if any
field or operation is unknown or if the service requires identity.

Do not accept a raw feature layer, editing service, application or uploaded
dataset as a map. A future read-only layer provider would need a separate
approval per service and layer, explicit field and geometry limits, bounded
queries and a public equivalent. Recheck the service when its schema changes.
Withdraw approval if the public fields or capabilities change or the review expires. A local shapefile
review does not create a hosted item or authorize publication.
`LayerContract::evaluate()` records that refusal, keeps attribution as
plain text and points authors at an approved map or scene.

## Enterprise decision

Keep authenticated portals outside the public SDK session. A separate
integration would need an administrator-managed HTTPS origin and portal ID,
a distinct approval namespace, server-side secret storage and per-request
authorization. Credentials must stay out of configuration exports, URLs,
browser settings, logs and shared caches. End access as soon as either the grant
or the credential expires. On revocation, expiry or an unavailable
identity service, stop requests, discard restricted results and retain only
the approved public equivalent. Do not retry against the public portal.

Before approving an integration, exercise two accounts with different
grants, a repeated identifier across portals, a warm cache after revocation,
expired credentials and an unavailable identity provider. Confirm the
second account cannot retrieve the first account's results. The current
module does not contact Enterprise or manage credentials. `PortalBoundary`
enforces that split in lookup, JSON responses and configuration writes.
A public payload contains only the item ID, name, kind, source link and
viewer flags. Extra keys void the approval.
