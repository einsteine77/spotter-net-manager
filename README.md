# Spotter Net Manager for SKYWARN

**Run a SKYWARN® weather spotter net from your amateur radio club's WordPress site.**

When net control activates the net, a banner goes up across the top of every page with a countdown to the next check-in. A live SKYWARN card shows up on the front page with net control, the reporting window, active NWS alerts and a chart of every station's current conditions. Net control logs check-ins from a fast entry form. Reports that meet NWS criteria are flagged, and a ready-to-send storm report is one click away.

![Spotter Net Manager for SKYWARN](.wordpress-org/banner-1544x500.png)

![SKYWARN card on the front page](.wordpress-org/screenshot-2.png)

## Features

**On your website**
- **Activation banner** on every page, with the hazard, net control and frequency, and a live **countdown to the next check-in**. It changes to "Check-ins open now" while a round is open and reads "Report collection has ended" after the last one.
- **SKYWARN card** placed automatically first on the front page, or anywhere you want with `[swnm_net]`:
  - net control and alternate, collection window, frequency and linked modes
  - active NWS alerts for your counties
  - summary tiles: stations checked in, top snowfall, peak snow rate, peak wind, lowest pressure, reports relayed
  - a check-in chart: station, location, time, temperature and wind chill, pressure and trend, conditions, wind speed, gust and direction arrow, snowfall total and rate, with NWS-criteria highlighting
- **Works with any theme**: classic, block (Twenty Twenty-Five) and page builders. The card adapts to the width it's given.
- **Cache-proof**: the banner and card refresh themselves every minute, and the countdown runs in the visitor's browser. Common page caches are cleared when the net changes.
- Standby mode (amber), a public bulletin, and "what spotters should report" guidance that fills in from the hazard type.

**For net control**
- **Separate sign-in page** at `/skywarn-admin` (the address can be changed). It shows live net status, accepts a call sign or email, and locks out after repeated failed attempts.
- **SKYWARN Admin user category** with per-person **Allowed / Paused / No access**, managed from Users (a column, filter links and bulk actions), each profile, or the Team tab. SKYWARN-only users see nothing else in the dashboard.
- **Time conditions**: the collection window, check-ins every N minutes or at set clock times (or an open net), how long each round stays open, and optional auto-secure.
- **Fast check-in form**: stations that checked in before fill in from their last report, and a ZIP code fills in the county from a bundled Census ZIP-to-county table (offline, no outside service).
- Records temperature, wind chill, pressure and trend, conditions, wind speed, gust and direction (measured or estimated), snowfall total and rate, depth, ice, rain, hail, visibility, damage and remarks.
- **NWS criteria flags** with adjustable thresholds. **Email NWS** opens a ready-made storm report, **Copy** puts it on the clipboard, and **Mark relayed** tracks what's been passed on.
- **Fill from station**: pulls current conditions from any NWS/ASOS station (for example KBUF).
- **Net log** for every activation, with a printable log and CSV export.

| Net control | Check-in form | Sign-in page |
|---|---|---|
| ![](.wordpress-org/screenshot-3.png) | ![](.wordpress-org/screenshot-5.png) | ![](.wordpress-org/screenshot-6.png) |

## Why there's no online call sign lookup

Versions 1.0 and 1.1 could fill in a spotter's name, town and county by looking up the call sign online, using callook.info and HamDB (FCC license data), QRZ (with an XML subscription), and the Census and FCC location services for the county.

**Version 1.2.0 removes all of that.** The WordPress.org plugin directory requires every outside service a plugin contacts to be documented in the readme with links to that service's terms of service and privacy policy. callook.info and HamDB don't publish either, so they can't be documented the way the directory requires, and keeping a lookup that only works for QRZ subscribers wasn't worth the extra outside connection. Removing the online lookup also means nothing typed into the check-in form ever leaves your site.

What the check-in form does instead:

- **Returning stations fill in automatically.** Type a call sign that has checked in on any earlier net on your site and the name, spotter ID, town, county and check-in method fill in from that station's last report.
- **ZIP code → county, offline.** Type a 5-digit ZIP and the county fills in from a U.S. Census Bureau ZIP-to-county table bundled with the plugin (all 33,791 ZIP codes). No internet connection is used.
- Anything else is typed once by net control, and it's remembered for that station's next check-in.

The only outside service the plugin can still contact is the National Weather Service API, and only for features you turn on: NWS alerts for the county codes you enter, and "Fill from station" for the weather station ID you enter. See the readme's *External services* section for its terms and privacy links.

## Install

1. Download `spotter-net-manager.zip` from the [latest release](https://github.com/einsteine77/spotter-net-manager/releases/latest), then in WordPress go to **Plugins → Add New → Upload Plugin**.
2. Activate it, then go to **SKYWARN → Settings**:
   - **Your group:** club name, default net frequency, linked modes, listen-live link, counties, and an optional weather station ID.
   - **National Weather Service:** your forecast office, its storm report email, and alert county or zone codes (find yours at [alerts.weather.gov](https://alerts.weather.gov)).
   - **On your website:** where the card goes and the net control login address.
3. Add net control operators under **SKYWARN → Team** (they get a set-password email), or set **SKYWARN access: Allowed** on any user's profile.
4. When weather threatens, net control signs in at `yoursite.com/skywarn-admin`, fills in the net details and time conditions, and clicks **Activate net**.

### Shortcodes
- `[swnm_net]`: the SKYWARN card, only shown while the net is active or on standby.
- `[swnm_banner]`: places the banner by hand. Normally it's added automatically.

### Requirements
WordPress 6.2+ and PHP 7.4+. Your server needs to reach `api.weather.gov` only if you use NWS alerts or the weather-station fill.

## Privacy
The public card shows call sign, town and county. Spotter IDs, remarks and NWS contact details are never shown publicly, and first names are off by default. The only outside service is the NWS API, used only for the alert and weather-station features you turn on.

## Credits
- ZIP-to-county data: U.S. Census Bureau 2020 ZCTA-to-county relationship file (public domain).
- Fonts: Big Shoulders Display and Public Sans, SIL Open Font License (see `assets/fonts`).
- Built by Jeremy Medinac, N2UGS, for the BARRA SKYWARN net in Buffalo, NY.

## Disclaimer
SKYWARN® is a registered service mark of the National Oceanic and Atmospheric Administration. This is an independent amateur radio project and is not affiliated with or endorsed by NOAA or the National Weather Service. The included emblem is original artwork, not the official SKYWARN logo. If your group is authorized to use the official logo, upload it in Settings. Always follow your local NWS office's reporting procedures.

## License
GPL-2.0-or-later. See [LICENSE](LICENSE).
