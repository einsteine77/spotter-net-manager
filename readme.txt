=== SKYWARN Net Manager ===
Contributors: n2ugs
Tags: skywarn, amateur radio, ham radio, weather, spotter
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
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

* api.weather.gov (National Weather Service): active alerts for the counties you set, and current observations for the optional weather station. Sent: zone codes or station ID.
* callook.info and api.hamdb.org: call sign lookups from the report form. Sent: the call sign typed. Optional QRZ XML (xmldata.qrz.com) if you enter a QRZ subscription login.
* geocoding.geo.census.gov and geo.fcc.gov: county lookup by coordinates, only when a ZIP code isn't in the bundled table.

== Installation ==

1. Upload the plugin and activate it.
2. Go to SKYWARN → Settings and fill in Your group and National Weather Service.
3. Add net control operators under SKYWARN → Team, or set SKYWARN access to Allowed on their user profiles.
4. Net control signs in at yoursite.com/skywarn-admin and activates the net.

== Frequently Asked Questions ==

= The card doesn't show on my front page =
It only shows while the net is active or on standby. If your theme puts it in the wrong place, set "Card position (advanced)" to a CSS selector, or switch to shortcode-only and add [skywarn_net] where you want it.

= Can I use the official SKYWARN logo? =
Only if your group is authorized. Upload it under SKYWARN → Settings → SKYWARN graphics. The built-in emblem is original artwork.

== Changelog ==

= 1.0.0 =
* First public release, split out of the BARRA Tech Refresh site plugin.
