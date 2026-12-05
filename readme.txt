=== Spotter Net Manager for SKYWARN ===
Contributors: einsteine77
Tags: skywarn, amateur radio, ham radio, weather, spotter
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a SKYWARN weather spotter net from your club's site: activation banner with check-in countdown, live spotter-report card, fast logging, net logs.

== Description ==

When net control activates the net, a banner with a countdown to the next check-in runs across the top of every page, and a live SKYWARN card appears first on the front page. The card shows net control, the reporting window, active NWS alerts and every station's current conditions.

* Activation banner on every page with a live check-in countdown; standby mode in amber.
* SKYWARN card: net details, NWS alerts, summary tiles and a check-in chart with temperature, pressure, conditions, wind, snowfall total and rate. Placed automatically on the front page or with [skywarn_net].
* Separate net control sign-in page at /skywarn-admin (configurable).
* SKYWARN Admin user category with Allowed / Paused / No access per user, from the Users screen, profiles or the Team tab.
* Time conditions: collection window, check-ins every N minutes or at set times, round length, auto-secure.
* Check-in form with call sign lookup (QRZ XML, FCC via callook.info, HamDB) and instant county from a bundled Census ZIP table.
* NWS criteria flags, Email NWS / Copy storm report, Mark relayed.
* Fill current conditions from any NWS station.
* Net log with print view and CSV export.

SKYWARN® is a registered service mark of NOAA. This plugin is not affiliated with or endorsed by NOAA or the National Weather Service.

== External services ==

This plugin connects to the services below. Each one is off until you turn it on or fill in its setting under SKYWARN → Settings, and only the data listed is sent.

* **National Weather Service API (api.weather.gov)**: active alerts for the county or zone codes you enter in Settings, and the latest observation from the optional weather station ID. Sent: those codes or the station ID, when the SKYWARN card, banner or report form loads (results are cached). [API documentation](https://www.weather.gov/documentation/services-web-api), [disclaimer and terms](https://www.weather.gov/disclaimer).
* **callook.info**: call sign lookups (FCC license data) on the report form. Sent: the call sign net control types. [callook.info](https://callook.info/).
* **HamDB (api.hamdb.org)**: call sign lookups when callook.info has no result (also covers Canada). Sent: the call sign. [hamdb.org](https://hamdb.org/).
* **QRZ XML data service (xmldata.qrz.com)**: only if you enter a QRZ XML subscription login in Settings. Sent: your QRZ username and password (to start a session) and the call sign. [QRZ XML terms](https://www.qrz.com/page/xml_data.html).
* **U.S. Census Bureau Geocoder (geocoding.geo.census.gov)**: county lookup from license coordinates, only when the license ZIP code isn't in the bundled table. Sent: latitude and longitude. [Terms of service](https://www.census.gov/data/developers/about/terms-of-service.html).
* **FCC Area API (geo.fcc.gov)**: last-resort county lookup by coordinates. Sent: latitude and longitude. [API documentation](https://geo.fcc.gov/api/census/).

No other data leaves your site. The plugin does not track visitors.

== Privacy ==

Net control enters spotter reports (call sign, name, spotter ID, town, county, weather observations and remarks). They are stored in your site's database, in the plugin's own tables. The public card shows call sign, town, county and observations only; first names are shown only if you turn that on, and spotter IDs and remarks are never public. Call signs are sent to the lookup services above only when call sign lookup is turned on. Visitors' browsers never contact outside services: fonts, images and scripts are all bundled with the plugin.

== Development ==

Source code, issues and releases: https://github.com/einsteine77/spotter-net-manager

== Installation ==

1. Upload the plugin and activate it.
2. Go to SKYWARN → Settings and fill in Your group and National Weather Service. Turn on call sign lookup if you want it.
3. Add net control operators under SKYWARN → Team, or set SKYWARN access to Allowed on their user profiles.
4. Net control signs in at yoursite.com/skywarn-admin and activates the net.

== Frequently Asked Questions ==

= The card doesn't show on my front page =
It only shows while the net is active or on standby. If your theme puts it in the wrong place, set "Card position (advanced)" to a CSS selector, or switch to shortcode-only and add [skywarn_net] where you want it.

= Can I use the official SKYWARN logo? =
Only if your group is authorized to. Upload it under SKYWARN → Settings → SKYWARN graphics. The built-in emblem is original artwork and doesn't use the SKYWARN name or logo.

== Screenshots ==

1. The activation banner with check-in countdown across the top of the site, and the SKYWARN card first on the front page.
2. The SKYWARN card: net control, collection window, frequency, stats and the live check-in chart with NWS-criteria highlighting.
3. Net control: activate, standby or secure the net and set the net details.
4. Time conditions: collection window, check-in schedule and how long each round stays open.
5. The check-in form: the call sign lookup fills in name, town and county, and NWS criteria are flagged as you type.
6. The separate net control sign-in page.
7. The SKYWARN column, filter and bulk actions on the Users screen.

== Changelog ==

= 1.1.0 =
* Renamed to Spotter Net Manager for SKYWARN (slug spotter-net-manager).
* WordPress.org directory review: all output escaped or filtered with wp_kses, prepared SQL with table placeholders, scripts and styles enqueued (no inline blocks), bundled ZIP data loaded as PHP, prefixed user role.
* Requires WordPress 6.2 or later.
* Call sign lookup is now off until you turn it on in Settings. The NWS training link on the card can be removed, and the admin bar badge only shows while a net is up.

= 1.0.0 =
* First public release.
