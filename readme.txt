=== AI With Me Store Posts ===
Contributors: sethshoultes
Tags: ai, storage, notes, mcp, assistant
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: ai-with-me
Stable tag: 0.1.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Keep what AI With Me's add-ons store, such as Memory's notes, as private posts on your site instead of in AI With Me's own tables.

== Description ==

AI With Me keeps its add-ons' records, such as Memory's notes, in tables of its own on your site. Store Posts adds a second place to keep them: one private post per record, in a post type nothing public can reach.

**Nothing public**

A record kept as a post is never a page, a search result, a feed item, a sitemap entry, a REST route or a row in Tools > Export. No role, administrators included, can open or edit one in wp-admin. A record is written exactly as it was saved, past every content filter, and keeps no revisions.

**Other plugins may see them**

Plugins that copy or index every post, such as backup, search or sync plugins, may see records kept as posts. That is why AI With Me's own tables stay the default.

**Choosing where a feature keeps its records**

Under **Settings > AI note storage**, an administrator chooses where each feature keeps its records. The choice is offered only while the feature holds none yet: moving existing records from one store to another is not offered.

== Installation ==

1. Install and activate AI With Me 0.2.0 or newer first.
2. Install and activate AI With Me Store Posts. Its folder must be `ai-with-me-store-posts`.
3. Go to **Settings > AI note storage** and choose private posts for a feature that holds no records yet.

== Frequently Asked Questions ==

= What happens when I delete it? =

Every record kept as a post is deleted with it. A feature that was using it then has no store until an administrator chooses AI With Me's tables again.

= Does it work on multisite? =

Not yet. It refuses to activate on a multisite network, as AI With Me does.

== External services ==

**Update checks.** Updates come through AI With Me's own update check: about twice a day it asks ai-with-me.com for this plugin's newest version, and it downloads a new version from there when you update. Like any web request, this shows your server's IP address. Nothing else is sent.

== Changelog ==

= 0.1.2 =
* The plugin names its author, Seth Shoultes, so WordPress's Plugins screen shows who made it.
* Code comments tidied.

= 0.1.1 =
* AI note storage sits under the AI With Me menu when AI With Me has one, and the page has AI With Me's look.
* The page says what it is: "Where each feature keeps its notes: as private posts, or in the site's own tables. A feature can switch only while it holds no notes."

= 0.1.0 =
* First release. Keep AI With Me's records as private posts, and choose where each feature keeps them.
