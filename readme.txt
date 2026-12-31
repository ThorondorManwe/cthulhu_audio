=== Cthulhu Audio Player ===
Contributors: carlosrangel
Tags: bandcamp, audio player, sticky player, persistent audio, pjax, block
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Persistent sticky Bandcamp audio player with client-side navigation and Gutenberg block for uninterrupted full-song playback while browsing.

== Description ==

Cthulhu Audio Player adds a persistent Bandcamp soundtrack bar to your WordPress site and uses lightweight client-side navigation (PJAX) so visitors can listen to complete Bandcamp songs uninterrupted as they browse posts, archives, and pages.

Features:
* Official Bandcamp embedded player streaming full songs with no login required.
* Persistent sticky player bar (expanded on desktop, compact floating pill on mobile by default).
* Previous, Next, Stop, Playlist Drawer, Full Album Tracklist toggle, and Minimize (keeps audio playing).
* Easy Bandcamp setup: paste any Bandcamp `/album/` or `/track/` URL or Bandcamp Share/Embed iframe HTML.
* Custom `Cthulhu Bandcamp Player` Gutenberg block with one-click "Play in Sticky Bar" handoff.
* Safe client-side navigation that automatically re-initializes Cthulhu WebGL FX scenes, Cthulhu Editorial tickers/tabs, and gracefully falls back to normal loads for WP Admin, external links, and Gravity Forms pages.

== Installation ==

1. Activate **Cthulhu Audio Player** in WordPress Plugins.
2. Open **Settings → Cthulhu Audio Player**.
3. Paste a Bandcamp album or track URL (or Bandcamp Embed iframe code), click **Add Bandcamp Release**, and click **Save Changes**.
