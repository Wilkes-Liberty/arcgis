# Public item approval

The catalog identifies a Web Map, Web Scene or, when opted in, a Feature
layer by its lowercase item ID. Name and kind are required. A portal field
is stored only for an allowlisted Enterprise root. Reject other kinds and
extra fields even if the ID looks valid. The same identifier on a different,
unapproved portal does not establish approval. Never paste a token, query
expression or unlisted portal address into the catalog.

## Portal boundary

Public ArcGIS Online (`https://www.arcgis.com`) is always allowed. Leave the
Enterprise portal list empty to keep that default. Each additional line must
be an HTTPS portal root with no userinfo, query string, fragment or token.
Named org sites, HTTP, IP hosts and the SDK host are refused until they match
this list exactly.

Credentials are never stored in configuration, JSON responses, block markup
or browser settings. Drupal does not contact Enterprise and does not refresh
grants. When a portal grant expires, remove the root from the list. Lookups
for those items stop immediately. The author's text alternative remains. Do
not retry the same ID against ArcGIS Online.

Allowlisted Enterprise items receive a source link on that portal. They never
load the public SDK. Clearing the allowlist isolates them without a cache
rebuild beyond the usual configuration invalidation.

## Feature layers

Feature layers stay disabled until an administrator opts in on the ArcGIS
settings form. An opted-in layer still fails closed unless the review records
a non-empty public field list, query as the only capability, a maximum record
count between 1 and 2000, and plain-text attribution. Contact, credential and
identity fields, editing, downloads and attachments are refused.

Use an approved public map when the entire backing dataset is cleared for
public use. Hiding a popup column cannot limit the data a browser can
request. Check related tables, attachments, timestamps, exact locations,
download and query capabilities as well as visible attributes. Record the
owner, source version and tested public fields in the site review record.
For example, a trails map with a public route name and a restricted contact
address needs a separate public dataset that omits the address. Verify the
public service independently of the map styling. Withhold approval if any
field or operation is unknown or if the service requires identity.

Do not accept an editing service, application or uploaded dataset as a map.
Dashboards, StoryMaps, Experience Builder applications, forms, Insights
workbooks and Hub sites have typed refusals and cannot be enabled. A local
shapefile review does not create a hosted item or authorize publication.
`LayerContract::evaluate()` records that decision, keeps attribution as
plain text and points authors at an approved map or scene. Approved feature
layers keep the description and source link. They do not load the
interactive SDK.

Recheck the service when its schema changes. Withdraw approval if the public
fields or capabilities change or the review expires.
