=== Steam Calendar ===
Contributors: nookbat
Tags: steam, games, calendar, steam deck, releases
Requires at least: 6.3
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Steam game release calendar for WordPress with Steam Deck compatibility, gamepad support, and Russian language badges.

== Description ==

Steam Calendar displays an interactive monthly grid of Steam game releases fetched directly from the public Steam Store API (no API key required).

Features:
* Monthly 7-column calendar grid defaulting to the current month with Previous / Next / Today navigation.
* Steam Deck compatibility icon badge on every game (Verified, Playable, Unsupported, Unknown).
* Gamepad / controller support badge (Full, Partial, None).
* Russian language support badge (Interface & subtitles, Full audio, None).
* Direct link to each game's Steam store page opening in a new tab.
* Client-side filters for Steam Deck, Gamepad, and Russian language.
* Day detail modal when a day has more releases than fit in the cell.
* Server-side WordPress transient caching and admin settings page.
* Localization in Russian (ru_RU), English (en_US), and Simplified Chinese (zh_CN).

== Installation ==

1. Upload `steam-calendar-<version>.zip` via Plugins -> Add New -> Upload Plugin.
2. Activate the plugin.
3. Add `[steam_calendar]` to any page or post (or insert the `Steam Calendar` block).
4. Optional: configure cache TTL, region, and display limits under Settings -> Steam Calendar.

== Changelog ==

= 0.1.2 =
* Split current-month candidate budget between upcoming and already-released games in All Releases mode.
* Switched public REST rate limiter to fixed 1-minute buckets so counts do not outlive their window.

= 0.1.1 =
* Fixed day modal styling on light themes by scoping CSS variables to modal backdrop.
* Fixed Russian language detection for subtitle-only and audio-only games.
* Fixed cache clearing on persistent object caches (Redis/Memcached) via versioned cache keys.
* Fixed current-month popular mode truncating already-released games.
* Improved chronological binary search bounds, UTC/PT month boundary padding, and page limits.
* Added Gutenberg block title and editor script so the block appears in the inserter.
* Added per-IP rate limiting and in-flight lock on the public REST endpoint.

= 0.1.0 =
* Initial release.
