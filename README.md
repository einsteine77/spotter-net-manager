# Spotter Net Manager for SKYWARN

**Run a SKYWARN® weather spotter net from your amateur radio club's WordPress site.**

When net control activates the net, a banner goes up across the top of every page with a countdown to the next check-in. A live SKYWARN card shows up on the front page with net control, the reporting window, active NWS alerts and a chart of every station's current conditions. Net control logs check-ins from a fast entry form that looks up each call sign. Reports that meet NWS criteria are flagged, and a ready-to-send storm report is one click away.

![Spotter Net Manager for SKYWARN](.wordpress-org/banner-1544x500.png)

![SKYWARN card on the front page](.wordpress-org/screenshot-2.png)

## Features

**On your website**
- **Activation banner** on every page, with the hazard, net control and frequency, and a live **countdown to the next check-in**. It changes to "Check-ins open now" while a round is open and reads "Report collection has ended" after the last one.
- **SKYWARN card** placed automatically first on the front page, or anywhere you want with `[skywarn_net]`:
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
- **Fast check-in form** with **call sign lookup**: name, town and county from QRZ (optional XML subscription), the FCC license database (callook.info) or HamDB (US and Canada). County comes from a bundled Census ZIP-to-county table, so it's instant and needs no outside service. Past check-ins supply spotter ID and usual reporting location.
- Records temperature, wind chill, pressure and trend, conditions, wind speed, gust and direction (measured or estimated), snowfall total and rate, depth, ice, rain, hail, visibility, damage and remarks.
- **NWS criteria flags** with adjustable thresholds. **Email NWS** opens a ready-made storm report, **Copy** puts it on the clipboard, and **Mark relayed** tracks what's been passed on.
- **Fill from station**: pulls current conditions from any NWS/ASOS station (for example KBUF).
- **Net log** for every activation, with a printable log and CSV export.

| Net control | Check-in form | Sign-in page |
|---|---|---|
| ![](.wordpress-org/screenshot-3.png) | ![](.wordpress-org/screenshot-5.png) | ![](.wordpress-org/screenshot-6.png) |

## Install

1. Download `spotter-net-manager.zip` from the [latest release](https://github.com/einsteine77/spotter-net-manager/releases/latest), then in WordPress go to **Plugins → Add New → Upload Plugin**.
2. Activate it, then go to **SKYWARN → Settings**:
   - **Your group:** club name, default net frequency, linked modes, listen-live link, counties, and an optional weather station ID.
   - **National Weather Service:** your forecast office, its storm report email, and alert county or zone codes (find yours at [alerts.weather.gov](https://alerts.weather.gov)).
   - **On your website:** where the card goes and the net control login address.
3. Add net control operators under **SKYWARN → Team** (they get a set-password email), or set **SKYWARN access: Allowed** on any user's profile.
4. When weather threatens, net control signs in at `yoursite.com/skywarn-admin`, fills in the net details and time conditions, and clicks **Activate net**.

### Shortcodes
- `[skywarn_net]`: the SKYWARN card, only shown while the net is active or on standby.
- `[skywarn_banner]`: places the banner by hand. Normally it's added automatically.

### Requirements
WordPress 6.2+ and PHP 7.4+. Your server needs to reach `api.weather.gov` for alerts and station data, and `callook.info` / `api.hamdb.org` for call sign lookup.

## Privacy
The public card shows call sign, town and county. Spotter IDs, remarks and NWS contact details are never shown publicly, and first names are off by default. Nothing is sent anywhere except the lookups and NWS requests listed above.

## Credits
- ZIP-to-county data: U.S. Census Bureau 2020 ZCTA-to-county relationship file (public domain).
- Fonts: Big Shoulders Display and Public Sans, SIL Open Font License (see `assets/fonts`).
- Built by Jeremy Medinac, N2UGS, for the BARRA SKYWARN net in Buffalo, NY.

## Disclaimer
SKYWARN® is a registered service mark of the National Oceanic and Atmospheric Administration. This is an independent amateur radio project and is not affiliated with or endorsed by NOAA or the National Weather Service. The included emblem is original artwork, not the official SKYWARN logo. If your group is authorized to use the official logo, upload it in Settings. Always follow your local NWS office's reporting procedures.

## License
GPL-2.0-or-later. See [LICENSE](LICENSE).
