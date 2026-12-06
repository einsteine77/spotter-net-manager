=== Spotter Net Manager for SKYWARN ===
Contributors: einsteine77
Tags: skywarn, amateur radio, ham radio, weather, spotter
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a SKYWARN weather spotter net from your club's site: activation banner with check-in countdown, live spotter-report card, fast logging, net logs.

== Description ==

When net control activates the net, a banner with a countdown to the next check-in runs across the top of every page, and a live SKYWARN card appears first on the front page. The card shows net control, the reporting window, active NWS alerts and every station's current conditions.

* Activation banner on every page with a live check-in countdown; standby mode in amber.
* SKYWARN card: net details, NWS alerts, summary tiles and a check-in chart with temperature, pressure, conditions, wind, snowfall total and rate. Placed automatically on the front page or with [swnm_net].
* Separate net control sign-in page at /skywarn-admin (configurable).
* SKYWARN Admin user category with Allowed / Paused / No access per user, from the Users screen, profiles or the Team tab.
* Time conditions: collection window, check-ins every N minutes or at set times, round length, auto-secure.
* Fast check-in form: stations that checked in before fill in from their last report, and a ZIP code fills in the county from a bundled Census table (works offline).
* NWS criteria flags, Email NWS / Copy storm report, Mark relayed.
* Fill current conditions from any NWS station.
* Net log with print view and CSV export.

SKYWARN® is a registered service mark of NOAA. This plugin is not affiliated with or endorsed by NOAA or the National Weather Service.

== External services ==

This plugin connects to one external service, and only if you turn on the features that use it.

**National Weather Service API (api.weather.gov)**, operated by NOAA's National Weather Service.

* What it is used for: showing active NWS weather alerts for your area on the SKYWARN card and on the Net control page, and filling in current conditions from a weather station on the check-in form ("Fill from station").
* When data is sent: alerts are requested only if you enter county or zone codes under SKYWARN → Settings → National Weather Service, when the SKYWARN card or the Net control page loads while a net is active or on standby (results are cached for 5 minutes). Station conditions are requested only if you enter a weather station ID in Settings, when net control opens the check-in form (cached for 10 minutes).
* What data is sent: the county or zone codes, or the station ID, that you entered. Requests come from your web server, not from visitors' browsers, and include your site address in the User-Agent header as the NWS asks. No information about your visitors or spotters is sent.
* Terms of use and disclaimer: https://www.weather.gov/disclaimer
* Privacy policy: https://www.weather.gov/privacy
* API documentation: https://www.weather.gov/documentation/services-web-api

No other data leaves your site. The plugin does not track visitors or users, and does not contact any other server.

== Privacy ==

Net control enters spotter reports (call sign, name, spotter ID, town, county, weather observations and remarks). They are stored in your site's database, in the plugin's own tables. The public card shows call sign, town, county and observations only; first names are shown only if you turn that on, and spotter IDs and remarks are never public. Nothing typed into the check-in form is sent outside your site: the ZIP-to-county lookup uses a table bundled with the plugin. Visitors' browsers never contact outside services: fonts, images and scripts are all bundled with the plugin.

== Development ==

Source code, issues and releases: https://github.com/einsteine77/spotter-net-manager

== Installation ==

1. Upload the plugin and activate it.
2. Go to SKYWARN → Settings and fill in Your group and National Weather Service.
3. Add net control operators under SKYWARN → Team, or set SKYWARN access to Allowed on their user profiles.
4. Net control signs in at yoursite.com/skywarn-admin and activates the net.

== Frequently Asked Questions ==

= The card doesn't show on my front page =
It only shows while the net is active or on standby. If your theme puts it in the wrong place, set "Card position (advanced)" to a CSS selector, or switch to shortcode-only and add [swnm_net] where you want it.

= Can I use the official SKYWARN logo? =
Only if your group is authorized to. Upload it under SKYWARN → Settings → SKYWARN graphics. The built-in emblem is original artwork and doesn't use the SKYWARN name or logo.

== Screenshots ==

1. The activation banner with check-in countdown across the top of the site, and the SKYWARN card first on the front page.
2. The SKYWARN card: net control, collection window, frequency, stats and the live check-in chart with NWS-criteria highlighting.
3. Net control: activate, standby or secure the net and set the net details.
4. Time conditions: collection window, check-in schedule and how long each round stays open.
5. The check-in form: returning stations fill in from their last report, a ZIP code fills in the county, and NWS criteria are flagged as you type.
6. The separate net control sign-in page.
7. The SKYWARN column, filter and bulk actions on the Users screen.

== Changelog ==

= 1.2.0 =
* Removed online call sign lookup (QRZ, callook.info, HamDB) and the Census/FCC county services. The check-in form now fills in returning stations from their past reports, and a new ZIP box fills in the county from the bundled Census table, with no outside connections.
* Shortcodes are now [swnm_net] and [swnm_banner], and admin pages and the REST route use the plugin's swnm prefix.
* The SKYWARN admin menu now sits with the other plugin menus.


= 1.1.0 =
* Renamed to Spotter Net Manager for SKYWARN (slug spotter-net-manager).
* WordPress.org directory review: all output escaped or filtered with wp_kses, prepared SQL with table placeholders, scripts and styles enqueued (no inline blocks), bundled ZIP data loaded as PHP, prefixed user role.
* Requires WordPress 6.2 or later.
* Call sign lookup is now off until you turn it on in Settings. The NWS training link on the card can be removed, and the admin bar badge only shows while a net is up.

= 1.0.0 =
* First public release.
