=== Twinpost – Duplicate Posts, Pages & CPTs ===
Contributors: jahidcse
Tags: duplicate post, duplicate page, clone, copy, bulk duplicate
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Duplicate posts, pages, and custom post types in one click, in bulk, or right from the editor.

== Description ==

Twinpost is a lightweight duplicator for posts, pages, and any custom post type. Make a copy from the post list, the block editor, the classic editor, or the toolbar. You can also copy hundreds of items at once without timeouts.

= Ways to duplicate =

* **One click** – a *Duplicate* link under every item in the post list.
* **Duplicate with Options** – set the title and status, make several copies at once, and choose whether to include custom fields, the featured image, and terms.
* **Bulk duplicate** – select items and choose *Duplicate* from Bulk actions. Copies are made in small batches with a progress bar, so large selections do not time out.
* **Block editor** – *Duplicate* buttons in the post sidebar.
* **Classic editor** – *Duplicate* links in the Publish box.
* **Toolbar** – a *Duplicate* link in the admin bar while you view or edit a post.

= What gets copied =

* Title, content, excerpt, parent, menu order, comment/ping status, and password
* Custom fields and post metadata, including page templates and page builder data
* Featured image
* Categories, tags, and custom taxonomy terms
* Optionally the original author and the original date

Editor locks and Elementor CSS caches are not copied, so each copy builds its own styles.

= Settings =

* Choose which post types show the Duplicate actions
* Choose which user roles can duplicate
* Default status for copies: draft, pending, private, or published
* Title prefix and suffix, with a live preview
* Keep the current user or the original author, and the current or original date
* After duplicating, stay on the list or open the copy in the editor
* Exclude any meta key from copying

= Safe by design =

* Users can only copy items they can edit. Copies are published only by users who are allowed to publish.
* Every action is protected by a nonce and runs as a POST request.
* If a copy cannot be completed, the half-made copy is removed.

= For developers =

* `twinpost_post_data` filter – change the data used to create the copy.
* `twinpost_excluded_meta` filter – add or remove meta keys that are not copied.
* `twinpost_after_copy` action – runs after a copy is fully created, with the new ID, the source post, and the options.

== Installation ==

1. Upload the `twinpost` folder to `/wp-content/plugins/`, or install it from **Plugins → Add New**.
2. Activate the plugin.
3. Go to **Settings → Twinpost** to choose post types, roles, and copy defaults.

== Frequently Asked Questions ==

= Which post types are supported? =

Posts, pages, and any custom post type that has an admin screen. Turn each one on or off under **Settings → Twinpost → Post Types**.

= Who can duplicate content? =

By default, Administrators and Editors. You can change this under **Permissions**. A user also needs permission to edit the source item and to create items of that type.

= Is the copy published right away? =

No. By default, copies are saved as drafts. You can change the default status, or pick a status for each copy with *Duplicate with Options*.

= Does it work with Elementor and other page builders? =

Yes. Page builder data is stored in post meta, which is copied. Elementor's CSS cache is skipped on purpose, so Elementor makes fresh styles for the copy.

= I have unsaved changes in the editor. What gets copied? =

The last saved version. The block editor warns you before you duplicate a post that has unsaved changes.

= Does the plugin delete its data on uninstall? =

Yes. Its settings are removed when you delete the plugin. The copies you made stay.

== Screenshots ==

1. Settings – choose the post types that can be duplicated.
2. Settings – copy defaults with a live title preview.
3. Duplicate with Options.
4. Bulk duplicate with progress.
5. Duplicate buttons in the block editor sidebar.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
