=== VK Dynamic If Block ===
Contributors: vektor-inc,kurudrive,doshimaf,toro_unit
Tags: dynamic block, if, Conditional branch, Conditional Display, Custom Field, Full Site Editing
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

VK Dynamic If Block displays its Inner Blocks based on specified conditions, such as whether the current page is the front page or a single post, the post type, or the value of a Custom Field.

== Description ==

VK Dynamic If Block is a custom WordPress block, primarily designed for FSE, that allows users to display Inner Block based on specified conditions. With this block, you can show or hide Inner Block depending on various conditions, such as whether the current page is the front page or a single post, the post type, or the value of a Custom Field.

== Installation ==

1. Upload the plugin files to the '/wp-content/plugins/vk-dynamic-if-block' directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Use the block editor to add a "Dynamic If" block to your post or page.

== Frequently Asked Questions ==

= Can I use multiple conditions? =

You cannot specify too many conditions.
However, by nesting Dynamic If Blocks, various conditional branching can be handled.

== Screenshots ==

1. Block settings in the editor sidebar.
2. Dynamic If block in the site editor.
3. Dynamic If block in the site editor.

== Changelog ==

= 1.8.0 =
* [ New Feature ] Add a "Post Field" condition that shows the content only when the excerpt or the featured image is set.
* [ New Feature ] Add an option to also display the block on the child pages or all subpages of the selected pages.
* [ Bug Fix ] Show "No restriction" instead of the internal condition name in the label at the top right of the Dynamic If block when a condition is left unset.
* [ Bug Fix ][ Dynamic If ] Fix the "Number of days from the date of publication" display period hiding the content too early or too late by the site's timezone offset.
* [ Bug Fix ][ Dynamic If ] Cache language choices to avoid waiting for WordPress.org on every editor load.
* [ Bug Fix ][ Dynamic If ] Fix the Dynamic If block being shown or hidden based on the result for another page (such as search results, 404 or archive pages) on sites using a persistent object cache such as Redis.
* [ Bug Fix ][ Dynamic If ] Fix the else content of a nested Dynamic If block being mistaken for the outer block's else, which showed content that did not match the settings.
* [ Bug Fix ][ Dynamic If ] Improve how the else content of the Dynamic If block is detected.

= 1.7.0 =
* [ Spec Change ] Change the "Mobile Device Only" condition to a "Device Type" selector with No restriction, Mobile Devices Only, and PC Only options.
* [ Bug Fix ] Exclude display conditions that depend on the request (device type, login state, user role, display period and language) from the display judgement cache.
* [ Bug Fix ] Include boolean values in the detection of legacy display condition settings.
* [ Bug Fix ] Create the equivalent condition before clearing legacy display condition settings in the editor.
* [ Bug Fix ] Restore the block attribute declaration for the legacy device type setting in the editor.
* [ Bug Fix ] Fix full width and wide width blocks inside the Dynamic If block being shifted sideways or not spreading to their width in the editor.
* [ Other ] Fix a warning shown in the browser console when using the Dynamic If block or the Dynamic If - Else block in the WordPress 7.2 editor.
* [ Other ] Updated "Tested up to" to WordPress 7.2.

= 1.6.1 =
[ Other ] Fix an issue where blocks become locked and cannot be edited when inserting patterns in WordPress 7.0.
[ Other ] Update vk-helpers library from 0.0.4 to 0.2.1.

= 1.6.0 =
[ Specification change ] Change the display order of page settings UI for Page Type > is_page.

= 1.5.1 =
[ Specification change ] Change the version number to four segments.
[ Specification change ] Lightweight and faster author extraction method.
[ Bug fix ] Fix an issue where blocks wobble on the template list screen in the site editor.
[ Bug fix ] Fix console warning message.
[ Other ] Fix editor CSS loading method.

= 1.5.0 =
[ Add Function ] Added specific page selection functionality for Page Type conditions.

= 1.4.2 =
[ Bug fix ] Fix an issue where else block content is cut off in the middle for complex HTML structures.

= 1.4.1 =
[ Bug fix ] Fix an issue where the date input field is not displayed when "Direct input in this block" is initially selected for display period conditions.

= 1.4.0 =
[ Add Function ] Add Else block functionality to display alternative content when conditions are not met.

= 1.3.2 =
[ Bug fix ] Fix an issue where the condition label is not translated.
[ Bug fix ] Fix Language condition error

= 1.3.1 =
[ Bug fix ] Fix translation not working for some labels.

= 1.3.0 =
[ Add Function ] Added condition to display content based on specific taxonomy and terms.
[ Add Function ] Added condition to display only to mobile devices.
[ Other ] Fix translation

= 1.2.0 =
[ Other ] Prevent automatic migration of old block structure on frontend and migrate to new structure when saving in editor.

= 1.1.0 =
[ Add Function ] Add page hierarchy conditions (parent/child page) to page type and post type conditions for pages.
[ Bug fix ] Fix an issue where duplicating the VK Dynamic If Block caused all instances to share the same condition.
[ Bug fix ] Fix Label color

= 1.0.0 =
[ Specification Change ] Changed UI to stacked condition format.

= 0.9.4 =
[ Other ] Update alert message

= 0.9.3 =
[ Specification change ] Change version 1 download url to GitHub from .org
[ Bug fix ] Fix Label color

= 0.9.2 =
[ Specification change ] Added update notification for version 1.

= 0.9.1 =
[ Specification change ] Add the condition !is_year() && !is_month() && !is_date() for Post Type Archives.

= 0.8.6 =
[ Specification change ][ Author Archive ] Changed to target only users with the role of Contributor or higher who have at least one published article.

= 0.8.5 =
[ Add Function ][ Author Archive ] Allow specifying the author.
[ Bug Fix ] Fix readme typo

= 0.8.4 =
[ Add Function ] Add exclusion indicator to condition labels.

= 0.8.3 =
[ Specification change ] Fixed the zoom-out toggle not always displaying in the editor toolbar (updated blocks.json API version from 2 to 3).

= 0.8.1 =
[ Bug Fix ] Fixed an issue where en_US could not be specified in the language selection options.

= 0.8.0 =
[ Add Function ] Add a conditional branching function based on language.

= 0.7.0 =
[ Add Function ] Added condition to display only to login user.
[ Specification Change ] Fix WordPress 6.3 transforms settings.

= 0.6.3 =
[ Fix ] Fixed a bug related to the period setting when referencing a custom field.

= 0.6.2 =
[ Fix ] Fix the bug in conditional branching based on user roles.

= 0.6.1 =
[ Fix ] Correct the translation

= 0.6.0 =
[ Add Function ] Added user roles condition
[ Add Function ] Added date condition
[ Fix ] Added UserRole label to block.

= 0.5.0 =
[ Add Function ]Added transforms settings to wrap and unwrap.

= 0.4.3 =
* [ Bug fix ] Fixed bug in conditional branching based on custom field values

= 0.4.1 =
* Update descriptions

= 0.4.0 =
* Add custom field conditions

= 0.3.1 =
* Fix translate

= 0.3.0 =
* Add exclusion setting

= 0.2.7 =
* Set text domain for translations

= 0.2.6 =
* Set text domain for translations

= 0.2.4 =
* Fix readme

= 0.2.3 =
* Add fallback for vendor files failed to deliver or load.

= 0.2.1 =
* Add default paragraph block

= 0.2.0 =
* Add conditions

= 0.1.0 =
* Initial release

== Upgrade Notice ==

= 0.1.0 =
* Initial release
