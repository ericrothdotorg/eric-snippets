<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

/* ============================================================================
 * SITE ATLAS — every entry of the site, how much a visitor has read of it,
 * and how the entries link to each other
 * ----------------------------------------------------------------------------
 * Scope: "Run snippet everywhere" (mandatory). The page's data and the personal links
 * go through admin-ajax and the cleanup runs via wp-cron; in both contexts
 * a front-end-only snippet would never register its hooks.
 *
 * WHAT IT DOES
 *   One list of all entries (the places, section "The places") on the Site Journey page:
 *   reading discs, achievement and explorer cards, the levels, the constellations, the explorers'
 *   countries, and a personal link to continue on another device. Built in the editor from
 *   normal blocks plus the building blocks below ([er_site_atlas_levels],
 *   [er_site_atlas_constellations], [er_site_atlas_countries], [er_site_atlas_stat]); the
 *   live values load after the page (admin-ajax er_site_atlas_data).
 *   A constellation = the entries of one type on the same topic. Each is a foldable card with
 *   its entries, what is read and which entries each one is linked to and from (worded as in
 *   Related). Plain HTML, built into the page. All start folded; a line above them offers one.
 *   Every place a visitor opens adds its id to a list in the browser (localStorage
 *   "er_site_atlas"; logged-in users too). It stays there: something is only sent
 *   once the visitor asks for a personal link (Copy Your Link). That
 *   link holds a random code; the server keeps the places read under it, kept up to date as
 *   the visitor reads, so opening the link brings the progress back in any browser (the browser
 *   keeps the code in localStorage "er_site_atlas_link").
 *   The explorer figures (how many visitors, from where) are Site Reach's: every visitor of
 *   the last 90 days, read from Visitor Tracking's table.
 *
 * OWNS
 *   Table er_site_atlas (link_code, ids, updated_at): the personal links. Created and
 *   updated here (dbDelta), cleaned here (ER_SITE_ATLAS_LINK_DAYS, daily cron
 *   er_site_atlas_daily_cleanup).
 *
 * READS (behind function_exists, never writes)
 *   Eric Companion PHP: er_uncounted_ids() (1d), er_things_hub_id(), connections
 *   er_links_to() (1g), the labels Linked to / from (er_companion_texts())
 *   Number Counter: window.erCountUp(), the count-up of the purple numbers (without it,
 *   the numbers just appear)
 *   Visitor Tracking: er_trk_is_bot(), er_trk_get_client_ip(), er_trk_anonymize_ip();
 *   er_live_visitors: the explorer figures (every visitor, as on Site Reach)
 *   Site Essentials & Cookies: opening tabs on hover (without it, a click opens them)
 *
 * COUNTED
 *   Every published page, post, interest, quote and trait, except the German
 *   items er_uncounted_ids() returns (Eric Companion PHP 1d). The same rule as
 *   every counter on the site; private pages never count.
 *
 * SECTIONS (in this order)
 *   Settings              numbers, all wording
 *   Helpers               the browser list's name, shared JS rules, types
 *   The places            all places (cached 12 h), constellation links
 *   Table & progress      er_site_atlas table, the personal links, daily cleanup
 *   Recording             every place adds itself to the browser list (wp_footer 20)
 *   This Entry            what the visitor has read, below an entry
 *                         (Eric Companion PHP 7g); its CSS (wp_head) and JS (wp_footer 21)
 *   Data for the page     admin-ajax er_site_atlas_data: places + what the visitors add up to
 *   The page              Site Journey's shortcodes, its CSS (wp_head) and JS (wp_footer 21)
 *
 * COMMON CHANGES (where to make them)
 *   In the editor, no code:
 *     Headings, intro texts, cards, buttons   normal blocks on the Site Journey page
 *     Reading discs (icons, links, words)     the Custom HTML block under Your Reading So Far
 *     Button order / position                 move the Button blocks freely
 *   In this snippet: everything in SETTINGS, right below this header
 *     Numbers (90-day window)                 ER_SITE_ATLAS_DAYS
 *     Personal links (kept, made per hour)    ER_SITE_ATLAS_LINK_DAYS, ER_SITE_ATLAS_LINKS_PER_HOUR
 *     Levels (from how many entries)          er_site_atlas_texts()       (levels, levelsAt)
 *     Wording the scripts write               er_site_atlas_texts()       (keep %d / %s)
 *     Sizes, spacing, colours                 search "SITE ATLAS STYLES"
 *   Afterwards: purge LiteSpeed.
 * ========================================================================== */

// ======================================
// SETTINGS: CHANGE THINGS HERE
// ======================================
// Numbers and wording, all in one place.
// Styles (sizes, spacing, colours): search for "SITE ATLAS STYLES".

defined( 'ER_SITE_ATLAS_DAYS' ) || define( 'ER_SITE_ATLAS_DAYS', 90 ); // same window as Visitor Tracking
defined( 'ER_SITE_ATLAS_REQUESTS' ) || define( 'ER_SITE_ATLAS_REQUESTS', 30 ); // personal link requests per IP and minute, at most (as Visitor Tracking's beacon)
defined( 'ER_SITE_ATLAS_LINK_DAYS' ) || define( 'ER_SITE_ATLAS_LINK_DAYS', 365 ); // a personal link not used for this long is deleted
defined( 'ER_SITE_ATLAS_PAGE' ) || define( 'ER_SITE_ATLAS_PAGE', '/this-site/site-journey/' ); // the Site Journey page: This Entry links there
defined( 'ER_SITE_ATLAS_LINKS_PER_HOUR' ) || define( 'ER_SITE_ATLAS_LINKS_PER_HOUR', 5 ); // new personal links per IP and hour, at most

// Every text the snippet writes itself, grouped by where it shows. Change the wording
// here only. %d / %1$d / %2$d / %s are filled in by the script: keep them.
function er_site_atlas_texts() {
	return array(
		// [er_site_atlas_constellations] (the types' names: er_site_atlas_types())
		'topicRead'    => '%1$s of %2$s read',	// a card, beside its name (both numbers bold)
		'read'         => 'read',	// screen readers, after a read entry (the others see the ✓)
		'link1'        => '1 link',	// the button after an entry: shows what it links with
		'linkN'        => '%d links',	// opens Linked to, Linked from, Linked to / from (Related's labels: Eric Companion PHP)
		'topicPage'    => 'See all of %s',	// below the entries: the name (with →) links to the constellation's own page
		'nextRead'     => 'next',	// the mark on the entry of the card Read this next

		// The line above the type buttons, by where the visitor stands. %1$s, %2$s: links (a constellation opens its card)
		'offerFrom'    => '%1$s got you curious? The constellation %2$s has %3$s where that came from.',	// comes from an entry; its constellation, the entries left (lvIn1 / lvInN)
		'offerFirst'   => 'First time out here? Meet the one to blame in the constellation %1$s - or be brave and hit %2$s.',	// nothing read yet; the first constellation, offerRandom
		'offerRandom'  => 'Random Entry',	// as the button (in the editor)
		'offerBack'    => 'Good to see you again! The constellation %1$s still has %2$s up its sleeve for you.',	// has read before; the constellation last read, offerLeft
		'offerDone'    => 'You’ve read the whole constellation %1$s - hats off! Fancy the constellation %2$s next? %3$s to go.',	// that constellation is finished; the one to go on with, offerLeft
		'offerLeft1'   => '1 entry',	// the entries left, in the two texts above
		'offerLeftN'   => '%d entries',
		'offerAll'     => 'You’ve read it all - we’re officially out of universe! Luckily, it keeps expanding - so come back soon.',	// every constellation finished

		// This Entry (Eric Companion PHP 7g): the tiles below an entry (%s: the constellation)
		'tileRead'     => 'You’ve read',	// then doneOf and teEntries: "4 of 13 Entries"
		'tileIn'       => 'in %s',
		'tileNext'     => 'Read this next',	// the line under it: nextLeft or nextLast
		'teAllRead'    => 'All read ✓',	// instead of the next entry
		'tileMore'     => 'Find more on %s',	// everything in the constellation read; %s: the link to Site Journey
		'tileLinks'    => 'Linked with',	// then "3 Entries"
		'teEntry'      => 'Entry',
		'teEntries'    => 'Entries',
		'tileSome'     => '%1$s in %2$s',	// how many of them are inside the constellation: "5 in This Site"
		'tileAll'      => 'all in %s',	// every one of them
		'tileNone'     => 'none in %s',
		'teNoLinks'    => 'No links yet',
		'tileAlone'    => 'Standing on its own for now',	// the line under it, until the first link
		'journey'      => 'Site Journey',

		// The achievement cards: each card's title is in the editor, here is the line under its value
		// Level: by the number of entries read; [er_site_atlas_levels] shows them all
		'levels'       => array( 'Newcomer', 'Explorer', 'Pathfinder', 'Navigator', 'Voyager', 'Legend' ),
		'levelsAt'     => array( 1, 10, 50, 100, 200 ),	// read at least this many; the last level: every entry
		'lvIn1'        => '1 more entry',	// then lvTo: "1 more entry to Pathfinder"
		'lvInN'        => '%d more entries',	// "4 more entries to Legend"
		'lvTo'         => 'to %s',	// %s: the next level, in bold
		'lvLegend'     => 'You’ve read every entry',	// the top level, Legend
		'lvAt1'        => '1 Entry',	// [er_site_atlas_levels]: below a level's name
		'lvAtN'        => '%d Entries',
		'lvAtAll'      => 'all Entries',
		'lvHere'       => 'You are here: %d',	// below the visitor's level: the entries read
		'lvHereAt'     => 'You are here: %1$s, %2$s',	// below the compact path on phones: the level, "64 Entries"

		// Constellations completed: "3 of 36"
		// A constellation = one term of a type's taxonomy (Pages: things, Posts: category, …): its entries
		'quotesName'   => '%s Quotes',	// the quote constellations (groups): pages have an About Me, Personal and Professional too
		'doneOf'       => '%1$s of %2$s',	// the type buttons too (both numbers bold)
		'done0'        => 'Your first one is waiting',	// 0
		'done1'        => 'You’ve read every entry in it',	// 1
		'doneN'        => 'You’ve read every entry in them',	// 2 or more

		// Favourite constellation: its name
		'favRead'      => 'You’ve read %1$d of its %2$d entries',
		'favNone'      => 'Shows up once you start reading',	// nothing read yet

		// Read this next: an entry of the constellation to go on with (the line above the type buttons offers the same); it follows as a link
		'nextLeft'     => '%d left in',	// "9 left in Professional", this one included; in the tile of This Entry too
		'nextLast'     => 'last one in',	// its last unread entry: "last one in Professional"
		'nextNone'     => 'You’ve read them all!',	// every constellation finished

		// [er_site_atlas_stat show="my-country-note"] (card: explorers from the visitor's country; the value is their number)
		'countryNote'  => 'From %s, like you',	// %s: the country, in bold
		'countryNone'  => 'From your country, like you',	// the country is not known (yet)

		// Buttons #site-atlas-new, #site-atlas-link (feedback on the button, 3 s)
		'everywhere'   => 'You’ve read them all!',	// #site-atlas-new with nothing left unread
		'copied'       => 'Link copied ✓',
		'selectCopy'   => 'Copy the link below',	// the browser refused copying
		'linkLabel'    => 'Your personal link',	// screen readers: the link field

		// Notes above the first building block on the Site Journey page
		'restored'     => 'Welcome back! %d pages from your personal link were added here.',
		'restoredNone' => 'Welcome back! Your progress is up to date.',
		'linkGone'     => 'This personal link no longer exists (not used for a year).',
		'linkFailed'   => 'Your personal link could not be created right now. Please try again later.',
		'failed'       => 'Your progress could not be loaded right now. Please try again later.',
	);
}

// ======================================
// HELPERS
// ======================================

// The browser list of read places: one name for everyone (logged-in users are counted like visitors)
function er_site_atlas_list_name() {
	return 'er_site_atlas';
}

// Where the browser keeps the code of its personal link, once the visitor has one
function er_site_atlas_link_name() {
	return 'er_site_atlas_link';
}

// What every script on the page shares, written once: how the browser list is read, which entry is
// "next", numbers in bold, and the visitor's level with its path. Printed at the top of each script that needs them (recording,
// Site Journey page); the first one defines window.erSiteAtlasLib, the others reuse it.
function er_site_atlas_js_lib() {
	return 'window.erSiteAtlasLib = window.erSiteAtlasLib || {'
		// The browser list of read entries (ids); empty if missing or unreadable
		. 'load: function (key) { var v = []; try { v = JSON.parse(localStorage.getItem(key)) || []; } catch (e) {} return Array.isArray(v) ? v : []; },'
		// The next unread entry of a constellation (ids in the order of its card): the first unread one after
		// "self", wrapping around; from the start if self is not in it. Used by the cards Read this
		// next and This Entry.
		. 'next: function (ids, self, isRead) { var at = ids.indexOf(self); for (var k = 1; k <= ids.length; k++) { var id = ids[(at + k + ids.length) % ids.length]; if (!isRead(id)) return id; } return 0; },'
		// A text with every number in it bold (<b>)
		. 'bold: function (text) { var out = document.createDocumentFragment(); text.split(/(\d+)/).forEach(function (s, i) { if (i % 2) { var b = document.createElement("b"); b.textContent = s; s = b; } out.append(s); }); return out; },'
		// Level: by the entries read (levelsAt in SETTINGS), the last one with every entry
		. 'level: function (done, all) { var at = ' . wp_json_encode( er_site_atlas_texts()['levelsAt'] ) . '.concat(all), now = 0; at.forEach(function (n, i) { if (done >= n) now = i; }); return { at: at, now: now }; },'
		// The path of the levels (er_site_atlas_levels): the stops reached, how far the line to the next one is done, "You are here"
		. 'path: function (box, done, all) { var lv = this.level(done, all), stops = box.children, here = box.querySelector(".er-site-atlas-here");'
		. 'for (var i = 0; i <= lv.now; i++) { stops[i].classList.add("is-reached"); stops[i].style.setProperty("--site-atlas-read", i < lv.now ? 1 : (done - lv.at[i]) / (lv.at[i + 1] - lv.at[i]) || 0); }'
		. 'stops[lv.now].setAttribute("aria-current", "step"); stops[lv.now].append(here); here.replaceChildren(this.bold(' . wp_json_encode( er_site_atlas_texts()['lvHere'] ) . '.replace("%d", done))); }'
		. '};' . "\n";
}

function er_site_atlas_excluded() {
	return function_exists( 'er_uncounted_ids' ) ? er_uncounted_ids() : array(); // owner: Eric Companion PHP
}

// Content types on the journey, in the order of their buttons: label and the taxonomy that groups
// them (the same as the filter pills)
function er_site_atlas_types() {
	return array(
		'page'         => array( 'Pages', 'things' ),
		'post'         => array( 'Posts', 'category' ),
		'my-interests' => array( 'Interests', 'topics' ),
		'my-quotes'    => array( 'Quotes', 'groups' ),
		'my-traits'    => array( 'Traits', 'types' ),
	);
}

// A constellation's name: its term's, a quote group's with "Quotes" (About Me Quotes)
function er_site_atlas_constellation( $type, $term ) {
	$name = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
	return 'my-quotes' === $type ? sprintf( er_site_atlas_texts()['quotesName'], $name ) : $name;
}

// My Pages, the overview of all pages: 0 without Eric Companion PHP
function er_site_atlas_hub() {
	return function_exists( 'er_things_hub_id' ) ? (int) er_things_hub_id() : 0;
}

// ======================================
// THE PLACES
// ======================================

// One place, without its links (keys: below)
function er_site_atlas_item( $p ) {
	$types   = er_site_atlas_types();
	$type    = $p->post_type;
	$groups  = array();
	$no_term = false;
	if ( $p->ID !== er_site_atlas_hub() ) {
		$terms = get_the_terms( $p, $types[ $type ][1] );
		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$groups[] = er_site_atlas_constellation( $type, $term );
			}
		} elseif ( 'page' !== $type ) {
			$groups[] = 'my-traits' === $type ? 'My Traits' : $types[ $type ][0];
			$no_term  = true; // This Entry shows it under its type; the cards on Site Journey leave it out
		}
	}
	$item = array(
		'i' => $p->ID,
		't' => html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ),
		'u' => wp_make_link_relative( get_permalink( $p ) ),
		'y' => $type,
		'g' => $groups,
	);
	if ( $no_term ) {
		$item['n'] = 1;
	}
	return $item;
}

// All places: id, title, relative url, type, groups (g: its constellations = the terms of its
// type's taxonomy, as on the filter pills; n: no term of its own, g holds its type's name; o: the
// places it links to, Eric Companion PHP 1g; the other direction follows from these).
// A place in several constellations shows in each of them but is counted once, as its own type, so
// the numbers match the site's real counts. The front page and My Pages are in no constellation.
// Cached 12 h, cleared whenever content or terms change.
function er_site_atlas_items() {
	$items = get_transient( 'er_site_atlas_items' );
	if ( is_array( $items ) ) {
		return $items;
	}
	$posts = get_posts( array(
		'post_type'      => array_keys( er_site_atlas_types() ),
		'post_status'    => 'publish',
		'has_password'   => false,
		'post__not_in'   => er_site_atlas_excluded(),
		'posts_per_page' => -1,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	) );
	$items = array();
	foreach ( $posts as $p ) {
		$items[] = er_site_atlas_item( $p );
	}
	// Its links: only to places (the same counting rule), never to itself
	if ( function_exists( 'er_links_to' ) ) { // owner: Eric Companion PHP 1g
		update_meta_cache( 'post', wp_list_pluck( $items, 'i' ) ); // er_links_to() reads post meta: one query, not one per entry
		$places = array_flip( wp_list_pluck( $items, 'i' ) );
		foreach ( $items as &$item ) {
			$out = array_values( array_filter( array_unique( er_links_to( $item['i'] ) ), function ( $id ) use ( $places, $item ) { return isset( $places[ $id ] ) && $id !== $item['i']; } ) );
			if ( $out ) {
				$item['o'] = $out;
			}
		}
		unset( $item );
	}
	set_transient( 'er_site_atlas_items', $items, 12 * HOUR_IN_SECONDS );
	return $items;
}

// Each constellation's own page ("post|Karma" => /category/karma/), so the cards can link a constellation.
// Cached like the places, cleared with them.
function er_site_atlas_constellation_links() {
	$links = get_transient( 'er_site_atlas_links' );
	if ( is_array( $links ) ) {
		return $links;
	}
	$links = array();
	foreach ( er_site_atlas_types() as $type => $t ) {
		$terms = get_terms( array( 'taxonomy' => $t[1], 'hide_empty' => true ) );
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$url = get_term_link( $term );
			if ( ! is_wp_error( $url ) ) {
				$links[ $type . '|' . er_site_atlas_constellation( $type, $term ) ] = wp_make_link_relative( $url );
			}
		}
	}
	set_transient( 'er_site_atlas_links', $links, 12 * HOUR_IN_SECONDS );
	return $links;
}

// Content or a term changed: both lists are built anew, and every cached page showing the constellations is purged
// (LiteSpeed; the shortcode tags its page), so the cards in the page and the data loaded after it always match.
function er_site_atlas_flush() {
	delete_transient( 'er_site_atlas_items' );
	delete_transient( 'er_site_atlas_links' );
	do_action( 'litespeed_purge', 'er_site_atlas_constellations' );
}
add_action( 'save_post', 'er_site_atlas_flush' );
add_action( 'deleted_post', 'er_site_atlas_flush' );
add_action( 'set_object_terms', 'er_site_atlas_flush' );
add_action( 'edited_term', 'er_site_atlas_flush' );
add_action( 'delete_term', 'er_site_atlas_flush' );

// ======================================
// TABLE & PROGRESS NUMBERS
// ======================================

// One row per personal link: link_code (the random code in the link), ids (the places read,
// comma-separated), updated_at (last use). Created and later changed with dbDelta (WordPress's own
// table update: adds what is missing, never removes). Raise the schema number when it changes.
function er_site_atlas_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( "CREATE TABLE {$wpdb->prefix}er_site_atlas (
  link_code varchar(32) NOT NULL,
  ids text DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (link_code),
  KEY updated_at (updated_at)
) {$wpdb->get_charset_collate()};" );
}
add_action( 'init', function () {
	if ( get_option( 'er_site_atlas_schema' ) !== '2' ) {
		er_site_atlas_install_table();
		update_option( 'er_site_atlas_schema', '2' );
	}
	if ( ! wp_next_scheduled( 'er_site_atlas_daily_cleanup' ) ) {
		wp_schedule_event( time(), 'daily', 'er_site_atlas_daily_cleanup' );
	}
} );

// The checks every request from the page passes (no nonce: pages are cached for days): POST only,
// Visitor Tracking's bot list, and a per-IP limit (ER_SITE_ATLAS_REQUESTS a minute). $per_hour: a
// second, hourly limit of its own (new personal links). Ends the request if a check fails.
function er_site_atlas_guard( $per_hour = 0 ) {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		wp_die( '', '', array( 'response' => 400 ) );
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	if ( function_exists( 'er_trk_is_bot' ) && er_trk_is_bot( $ua ) ) {
		wp_die( '', '', array( 'response' => 204 ) );
	}
	$ip = function_exists( 'er_trk_get_client_ip' ) ? er_trk_get_client_ip() : ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$ip = md5( (string) ( function_exists( 'er_trk_anonymize_ip' ) ? er_trk_anonymize_ip( $ip ) : $ip ) );
	foreach ( array( array( 'er_site_atlas_rl_' . $ip, ER_SITE_ATLAS_REQUESTS, MINUTE_IN_SECONDS ), array( 'er_site_atlas_rlh_' . $ip, $per_hour, HOUR_IN_SECONDS ) ) as $limit ) {
		if ( ! $limit[1] ) {
			continue;
		}
		$n = (int) get_transient( $limit[0] );
		if ( $n >= $limit[1] ) {
			wp_die( '', '', array( 'response' => 429 ) );
		}
		set_transient( $limit[0], $n + 1, $limit[2] );
	}
}

// A link code as sent by the browser, or '' if it is not one (22 characters: 16 random bytes, base64url)
function er_site_atlas_code( $raw ) {
	$raw = is_string( $raw ) ? $raw : '';
	return preg_match( '/^[A-Za-z0-9_-]{22}$/', $raw ) ? $raw : '';
}

// Place ids from a comma-separated text: only existing places, each once, in the order read
function er_site_atlas_ids( $csv ) {
	static $places = null;
	if ( null === $places ) {
		$places = array_flip( wp_list_pluck( er_site_atlas_items(), 'i' ) );
	}
	$ids = array_unique( array_map( 'absint', explode( ',', (string) $csv ) ) );
	return array_values( array_filter( $ids, function ( $id ) use ( $places ) { return isset( $places[ $id ] ); } ) );
}

// A personal link kept up to date: sent by the recording script (below) after load from every place a
// visitor with a link opens, and by the Site Journey page after a link was opened. The places read are
// added to the link's row (site time). A link that no longer exists answers 410: the browser forgets it.
function er_site_atlas_store() {
	er_site_atlas_guard();
	global $wpdb;
	$t    = $wpdb->prefix . 'er_site_atlas';
	$code = er_site_atlas_code( wp_unslash( $_POST['link'] ?? '' ) );
	$old  = $code ? $wpdb->get_row( $wpdb->prepare( "SELECT ids FROM $t WHERE link_code = %s", $code ) ) : null;
	if ( ! $old ) {
		wp_die( '', '', array( 'response' => 410 ) );
	}
	$ids = er_site_atlas_ids( $old->ids . ',' . sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) );
	$wpdb->update( $t, array( 'ids' => implode( ',', $ids ), 'updated_at' => current_time( 'mysql' ) ), array( 'link_code' => $code ) );
	wp_die( '', '', array( 'response' => 204 ) );
}
add_action( 'wp_ajax_er_site_atlas_store', 'er_site_atlas_store' );
add_action( 'wp_ajax_nopriv_er_site_atlas_store', 'er_site_atlas_store' );

// A new personal link, only when the visitor asks for it (Copy Your Link): a new
// random code with the places read so far (ids). At most ER_SITE_ATLAS_LINKS_PER_HOUR per IP.
function er_site_atlas_link_create() {
	er_site_atlas_guard( ER_SITE_ATLAS_LINKS_PER_HOUR );
	global $wpdb;
	$code = rtrim( strtr( base64_encode( random_bytes( 16 ) ), '+/', '-_' ), '=' );
	$ids  = er_site_atlas_ids( sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) );
	$wpdb->insert( $wpdb->prefix . 'er_site_atlas', array( 'link_code' => $code, 'ids' => implode( ',', $ids ), 'updated_at' => current_time( 'mysql' ) ) );
	wp_send_json_success( array( 'link' => $code ) );
}
add_action( 'wp_ajax_er_site_atlas_link_create', 'er_site_atlas_link_create' );
add_action( 'wp_ajax_nopriv_er_site_atlas_link_create', 'er_site_atlas_link_create' );

// A personal link opened on the Site Journey page: the places it holds (existing places only).
// 410 if the link no longer exists. The page then merges them and sends the result back (store).
function er_site_atlas_link_load() {
	er_site_atlas_guard();
	global $wpdb;
	$code = er_site_atlas_code( wp_unslash( $_POST['link'] ?? '' ) );
	$ids  = $code ? $wpdb->get_var( $wpdb->prepare( "SELECT ids FROM {$wpdb->prefix}er_site_atlas WHERE link_code = %s", $code ) ) : null;
	if ( null === $ids ) {
		wp_send_json_error( null, 410 );
	}
	wp_send_json_success( array( 'ids' => er_site_atlas_ids( $ids ) ) );
}
add_action( 'wp_ajax_er_site_atlas_link_load', 'er_site_atlas_link_load' );
add_action( 'wp_ajax_nopriv_er_site_atlas_link_load', 'er_site_atlas_link_load' );

// Daily: links not used for ER_SITE_ATLAS_LINK_DAYS. Rows are stored in site time, so the cutoff is too.
add_action( 'er_site_atlas_daily_cleanup', function () {
	global $wpdb;
	er_site_atlas_install_table(); // safety net after a partial restore
	$wpdb->query( $wpdb->prepare(
		"DELETE FROM {$wpdb->prefix}er_site_atlas WHERE updated_at < %s",
		wp_date( 'Y-m-d H:i:s', time() - ER_SITE_ATLAS_LINK_DAYS * DAY_IN_SECONDS )
	) );
} );

// ======================================
// RECORDING (every front-end page)
// ======================================

// The place on screen: pages, posts, interests, quotes and traits that are not
// excluded. Archives, search and 404 get 0. Cached per request.
function er_site_atlas_place() {
	static $id = null;
	if ( null !== $id ) {
		return $id;
	}
	$id = 0;
	// The posts page (My Blog) is an archive for WordPress, but a place on the journey
	$posts_page = is_home() && ! is_front_page() && get_option( 'page_for_posts' );
	if ( ! ( $posts_page || is_singular( array_keys( er_site_atlas_types() ) ) ) || ! empty( $GLOBALS['er_synthetic_page'] ) ) {
		return $id;
	}
	$place = $posts_page ? (int) get_option( 'page_for_posts' ) : (int) get_queried_object_id();
	if ( $place && ! in_array( $place, er_site_atlas_excluded(), true ) ) {
		$id = $place;
	}
	return $id;
}

// The place on screen adds itself to the browser list. With a personal link in this browser, the
// link's code and the list then go to er_site_atlas_store() after load, when the browser is idle (at
// most 2 s), so the link stays up to date; without one, nothing is sent. A link that no longer exists
// (410) is forgotten. Bots are skipped here (navigator.webdriver, Visitor Tracking's words in the
// browser name), and again on the server.
add_action( 'wp_footer', function () {
	$id = er_site_atlas_place();
	if ( ! $id ) {
		return;
	}
	echo '<script id="er-site-atlas-record-js">' . er_site_atlas_js_lib() . '(function(){var k="' . er_site_atlas_list_name() . '",v=erSiteAtlasLib.load(k);'
		. 'var id=' . $id . ';if(v.indexOf(id)<0){v.push(id);try{localStorage.setItem(k,JSON.stringify(v))}catch(e){}}'
		. 'if(navigator.webdriver||/(bot|crawl|spider|slurp|lighthouse|headlesschrome)/i.test(navigator.userAgent))return;'
		. 'var n="' . er_site_atlas_link_name() . '",l="";try{l=localStorage.getItem(n)||""}catch(e){}if(!l)return;'
		. 'function send(){var b=new URLSearchParams();b.set("action","er_site_atlas_store");b.set("link",l);b.set("ids",v.join(","));'
		. 'fetch("' . esc_url( admin_url( 'admin-ajax.php' ) ) . '",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:b.toString(),keepalive:true,credentials:"same-origin"})'
		. '.then(function(r){if(r.status===410)try{localStorage.removeItem(n)}catch(e){}}).catch(function(){})}'
		. 'function idle(){"requestIdleCallback" in window?requestIdleCallback(send,{timeout:2000}):setTimeout(send,0)}'
		. 'document.readyState==="complete"?idle():window.addEventListener("load",idle)'
		. '})();</script>' . "\n";
}, 20 );

// ======================================
// THIS ENTRY: what the visitor has read (Eric Companion PHP 7g)
// ======================================
// On a place's own page. The entry's constellation: its type and its first topic (as its breadcrumbs), for entries
// without a topic the type's (n). My Pages, the overview of all pages, has no topic: its constellation is all
// pages ("in Pages"). What shows: the entries it links with in and outside the constellation (both directions), how many
// of the constellation the visitor has read and the next unread one (erSiteAtlasLib.next, as the card Read this next).
// As tiles below the entry, and below them the visitor's level. The read marks come from the browser list, so the script
// below fills in what depends on them.
// A German page or quote is no place (reading it does not count), but it shows the same: a page what its English version
// shows, a quote the constellation of its own topic.
function er_site_atlas_this_entry( $id ) {
	static $done = array();
	if ( isset( $done[ $id ] ) ) {
		return $done[ $id ]; // asked for by the tiles and the script, worked out once
	}
	$items = er_site_atlas_items();
	$by    = array();
	foreach ( $items as $it ) {
		$by[ $it['i'] ] = $it;
	}
	$me    = $by[ $id ] ?? null;
	if ( ! $me && er_site_atlas_german() === $id ) {
		$me      = er_site_atlas_item( get_post( $id ) );
		$me['o'] = array_values( array_intersect( er_links_to( $id ), array_keys( $by ) ) );
	}
	$whole = $id === er_site_atlas_hub();
	if ( ! $me || ( ! $me['g'] && ! $whole ) ) {
		return $done[ $id ] = null;
	}
	$topic   = $whole ? er_site_atlas_types()[ $me['y'] ][0] : $me['g'][0]; // "Pages", or its first constellation
	$members = array();
	$here    = array(); // entries linking to this one
	foreach ( $items as $it ) {
		if ( $it['y'] === $me['y'] && ( $whole || in_array( $topic, $it['g'], true ) ) ) {
			$members[] = array( $it['i'], $it['t'], $it['u'] );
		}
		if ( in_array( $id, $it['o'] ?? array(), true ) ) {
			$here[] = $it['i'];
		}
	}
	// By title, as on the cards on Site Journey; pages in no constellation (front page, My Pages) last, so they are "next" last
	usort( $members, function ( $a, $b ) use ( $by ) { return ( ! $by[ $a[0] ]['g'] <=> ! $by[ $b[0] ]['g'] ) ?: strcasecmp( $a[1], $b[1] ); } );
	$linked = array_unique( array_merge( $me['o'] ?? array(), $here ) );
	$inside = array_values( array_intersect( $linked, array_column( $members, 0 ) ) );
	return $done[ $id ] = array( 'type' => $me['y'], 'topic' => $topic, 'members' => $members, 'inside' => $inside, 'outside' => count( $linked ) - count( $inside ) );
}

// On a German page the id of its English version, on a German quote its own, elsewhere 0
function er_site_atlas_german() {
	$id = is_singular( array_keys( er_site_atlas_types() ) ) ? (int) get_queried_object_id() : 0;
	return $id && function_exists( 'er_is_german' ) && er_is_german( $id ) ? ( er_lang_counterpart( $id ) ?: $id ) : 0; // owner: Eric Companion PHP
}

// This page's constellation for the tiles and the level, or null; marks the page for the script. topicLink: its name, linked to
// its own page, as on Site Journey
function er_site_atlas_this_page() {
	$id = er_site_atlas_place() ?: er_site_atlas_german();
	$c  = $id ? er_site_atlas_this_entry( $id ) : null;
	if ( $c ) {
		$GLOBALS['er_site_atlas_card'] = $id;
		$url            = er_site_atlas_constellation_links()[ $c['type'] . '|' . $c['topic'] ] ?? '';
		$c['topicLink'] = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $c['topic'] ) . '</a>' : esc_html( $c['topic'] );
	}
	return $c;
}

// Three tiles ("—" until the script has filled them)
add_filter( 'er_this_entry_tiles', function ( $tiles ) {
	$c = er_site_atlas_this_page();
	if ( ! $c ) {
		return $tiles;
	}
	$t     = er_site_atlas_texts();
	$topic = $c['topicLink'];
	$in    = count( $c['inside'] );
	$out   = $c['outside'];
	$all   = $in + $out;
	$tiles[] = array( $t['tileRead'], sprintf( esc_html( $t['doneOf'] ), '<b class="er-te-count">—</b>', '<b>' . count( $c['members'] ) . '</b>' ) . ' ' . esc_html( $t['teEntries'] ), sprintf( esc_html( $t['tileIn'] ), $topic ) );
	$tiles[] = array( $t['tileNext'], '<span class="er-te-tile-next">—</span>', '<span class="er-te-tile-left"></span> ' . $topic );
	$tiles[] = $all
		? array( $t['tileLinks'], '<b>' . $all . '</b> ' . esc_html( 1 === $all ? $t['teEntry'] : $t['teEntries'] ), $in && $out ? sprintf( esc_html( $t['tileSome'] ), '<b>' . $in . '</b>', $topic ) : sprintf( esc_html( $in ? $t['tileAll'] : $t['tileNone'] ), $topic ) )
		: array( $t['tileLinks'], esc_html( $t['teNoLinks'] ), esc_html( $t['tileAlone'] ) );
	return $tiles;
} );

// Styles wherever This Entry or a building block stands
add_action( 'wp_head', function () {
	if ( empty( $GLOBALS['er_site_atlas_card'] ) && empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	?>
	<style id="er-site-atlas-css">
		/* The share read, on the discs' rims, the path of the levels and the constellations' bars: --site-atlas-read (0 to 1, set by the script) */
		:is(.er-site-atlas-discs, .er-site-atlas-levels, .er-site-atlas-bar) {--site-atlas-line: var(--color-5);}
		body.dark-mode :is(.er-site-atlas-discs, .er-site-atlas-levels, .er-site-atlas-bar) {--site-atlas-line: var(--color-3);}
		@property --site-atlas-read {syntax: "<number>"; inherits: true; initial-value: 0;} /* registered: it can fill smoothly */
		.er-site-atlas-bar {display: block; grid-column: 1 / -1; height: 7px; border-radius: 4px; background: linear-gradient(to right, var(--color-1) calc(var(--site-atlas-read) * 100%), var(--site-atlas-line) 0); transition: --site-atlas-read 0.8s ease;}
		.er-site-atlas-here {font-weight: var(--er-fw-normal); color: var(--er-orange);} /* You are here */
		:is(.er-site-atlas-here, .er-site-atlas-levels) :is(b, strong) {font-weight: var(--er-fw-bold);}

		/* LEVELS: a path with a stop per level (::before) and the line to the next one (::after). Below 960px from top to
		   bottom; is-compact (This Entry): only the stops, "You are here" below them (er-te-here) */
		.er-site-atlas-levels {--dot: 20px; display: flex;}
		.er-site-atlas-levels > div {flex: 1; position: relative; padding-top: 30px;}
		.er-site-atlas-levels > div:last-child {flex: none;} /* as wide as its text: the path ends with the tiles */
		.er-site-atlas-levels > div > * {display: block;}
		.er-site-atlas-levels > div::before {content: ""; position: absolute; left: 0; top: 0; width: var(--dot); height: var(--dot); box-sizing: border-box; border: 3px solid var(--site-atlas-line); border-radius: 50%;}
		.er-site-atlas-levels > .is-reached::before {border-color: var(--color-1); background: var(--color-1);}
		.er-site-atlas-levels > div:not(:last-child)::after {content: ""; position: absolute; left: var(--dot); right: 0; top: calc(var(--dot) / 2 - 2px); height: 4px; background: linear-gradient(var(--to, to right), var(--color-1) calc(var(--site-atlas-read) * 100%), var(--site-atlas-line) 0); transition: --site-atlas-read 0.8s ease;}
		@media (max-width: 959px) {
			.er-site-atlas-levels:not(.is-compact) {--to: to bottom; display: block;}
			.er-site-atlas-levels:not(.is-compact) > div {padding: 0 0 18px 34px;}
			.er-site-atlas-levels:not(.is-compact) > div:last-child {padding-bottom: 0;}
			.er-site-atlas-levels:not(.is-compact) > div::before {top: 2px;}
			.er-site-atlas-levels:not(.is-compact) > div:not(:last-child)::after {left: calc(var(--dot) / 2 - 2px); right: auto; top: calc(var(--dot) + 2px); bottom: -2px; width: 4px; height: auto;}
			.er-site-atlas-levels.is-compact > div {padding-top: var(--dot);}
			.er-site-atlas-levels.is-compact > div:last-child {width: var(--dot);}
			.er-site-atlas-levels.is-compact > div > * {display: none;}
		}
		@media (prefers-reduced-motion: reduce) {.er-site-atlas-levels > div::after, .er-site-atlas-bar {transition: none;}}

		/* THIS ENTRY: the visitor's level below the tiles, on phones its line */
		.er-te-here {margin: 10px 0 0;}
		@media (min-width: 960px) {.er-te-here {display: none;}}
	</style>
	<?php
}, 20 );

// What depends on the read marks, after the place has added itself to the list (wp_footer 20)
add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['er_site_atlas_card'] ) ) {
		return;
	}
	$id  = $GLOBALS['er_site_atlas_card'];
	$cfg = array(
		'list'    => er_site_atlas_list_name(),
		'self'    => $id,
		'members' => er_site_atlas_this_entry( $id )['members'], // the constellation: [id, title, url]
		'quote'   => 'my-quotes' === er_site_atlas_this_entry( $id )['type'],
		'places'  => wp_list_pluck( er_site_atlas_items(), 'i' ), // for the level: every entry
		'journey' => home_url( ER_SITE_ATLAS_PAGE ),
		'texts'   => array_intersect_key( er_site_atlas_texts(), array_flip( array( 'teAllRead', 'nextLeft', 'nextLast', 'tileMore', 'journey', 'levels', 'lvAt1', 'lvAtN', 'lvHereAt', 'lvLegend' ) ) ),
	);
	?>
	<script id="er-site-atlas-this-entry-js">
	<?php echo er_site_atlas_js_lib(); ?>
	(function () {
		var CFG = <?php echo wp_json_encode( $cfg ); ?>, T = CFG.texts, LIB = erSiteAtlasLib;
		var seen = new Set(LIB.load(CFG.list));
		function read(id) { return seen.has(id); }
		function all(sel, fn) { document.querySelectorAll(sel).forEach(fn); }
		function link(url, text) { var a = document.createElement('a'); a.href = url; a.textContent = text; return a; }
		var ids = CFG.members.map(function (m) { return m[0]; }), n = ids.filter(read).length;
		var next = CFG.members[ids.indexOf(LIB.next(ids, CFG.self, read))]; // undefined: all read
		function nextLink() { var a = link(next[2], next[1]); if (CFG.quote) a.className = 'er-quote-mark'; return a; } // the quote ring, as on Site Journey
		var done = CFG.places.filter(read).length, total = CFG.places.length;

		all('.er-te-count', function (e) { e.textContent = n; });
		// Tile Read this next
		all('.er-te-tile-next', function (e) { e.replaceChildren(next ? nextLink() : T.teAllRead); });
		all('.er-te-tile-left', function (e) {
			var left = ids.length - n, more = T.tileMore.split('%s');
			if (next) e.replaceChildren(LIB.bold(left === 1 ? T.nextLast : T.nextLeft.replace('%d', left)));
			else if (done === total) e.parentElement.textContent = T.lvLegend;
			else e.parentElement.replaceChildren(more[0], link(CFG.journey, T.journey), more[1]);
		});
		// The level
		all('.er-site-atlas-levels.is-compact', function (e) { LIB.path(e, done, total); });
		all('.er-te-here', function (e) { e.replaceChildren(LIB.bold(T.lvHereAt.replace('%1$s', T.levels[LIB.level(done, total).now]).replace('%2$s', done === 1 ? T.lvAt1 : T.lvAtN.replace('%d', done)))); });
	})();
	</script>
	<?php
}, 21 );

// ======================================
// DATA FOR THE PAGE (admin-ajax, GET, read-only)
// ======================================

// What the visitors of the last 90 days add up to, cached for 15 minutes:
//   explorers every visitor, as on Site Reach (Visitor Tracking's table er_live_visitors)
//   week      the visitors of the last 7 days (same table)
//   countries [[country code, visitors], …], most first (same table)
// Rows are stored in site time, so the cutoffs are computed in site time too.
function er_site_atlas_crowd() {
	$crowd = get_transient( 'er_site_atlas_crowd' );
	if ( is_array( $crowd ) ) {
		return $crowd;
	}
	global $wpdb;
	$crowd = array( 'explorers' => 0, 'week' => 0, 'countries' => array() );
	$since = wp_date( 'Y-m-d H:i:s', time() - ER_SITE_ATLAS_DAYS * DAY_IN_SECONDS );
	if ( function_exists( 'er_trk_visitor_id' ) ) { // owner of er_live_visitors: Visitor Tracking
		$lv  = $wpdb->prefix . 'er_live_visitors';
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT COUNT(*) AS n, SUM(last_seen >= %s) AS week FROM $lv WHERE last_seen >= %s",
			wp_date( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ), $since
		) );
		$crowd['explorers'] = (int) ( $row->n ?? 0 );
		$crowd['week']      = (int) ( $row->week ?? 0 );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT country_code AS cc, COUNT(*) AS n FROM $lv WHERE country_code <> '' AND last_seen >= %s GROUP BY country_code ORDER BY n DESC",
			$since
		), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$crowd['countries'][] = array( strtoupper( $r['cc'] ), (int) $r['n'] );
		}
	}
	set_transient( 'er_site_atlas_crowd', $crowd, 15 * MINUTE_IN_SECONDS );
	return $crowd;
}

// Places, constellation links and what the visitors add up to.
function er_site_atlas_data() {
	$crowd = er_site_atlas_crowd();
	wp_send_json_success( array(
		'items'     => er_site_atlas_items(),
		'links'     => (object) er_site_atlas_constellation_links(),
		'explorers' => $crowd['explorers'],
		'week'      => $crowd['week'],
		'countries' => $crowd['countries'],
	) );
}
add_action( 'wp_ajax_er_site_atlas_data', 'er_site_atlas_data' );
add_action( 'wp_ajax_nopriv_er_site_atlas_data', 'er_site_atlas_data' );

// ======================================
// THE PAGE: BUILDING BLOCKS (Site Journey)
// ======================================
// Headings, texts and buttons are normal blocks in the editor. The snippet only
// provides the live parts. Each one is optional: its script part runs only where
// the block is on the page.
//
// [er_site_atlas_levels]
//     The levels as a path (levels, levelsAt in SETTINGS): the part done is blue, "You are here: 64"
//     below the visitor's level. Built into the page; the script fills it.
// [er_site_atlas_constellations]
//     One type at a time (buttons with "11 of 32"; with a mouse, hovering opens it), a card per
//     constellation (details): its name, how much of it is read, its entries (✓ read, ○ not yet).
//     "6 links" after an entry shows which ones it is linked to and from; the last line leads to the
//     constellation's own page. It always starts with the first type, all cards folded. The line above
//     (offer… in SETTINGS) offers the constellation to go on with; its link opens that card (#er-site-atlas-…,
//     works as an address too). The entry of the card Read this next is marked "next". Built into the
//     page; without JavaScript it shows every type.
// [er_site_atlas_countries count="…" skip="…"]
//     The explorers' countries, most first, in the footer tag cloud's format.
//     count = only the first n; skip = all after the first n (e.g. inside a Details
//     block, which hides when nothing is left for it).
// [er_site_atlas_stat show="…" size="big"]
//     One live value, usable inside any text. size="big": large, on its own line.
//     In a Custom HTML block no shortcode is needed: any element with data-site-atlas-stat="…" is filled.
//     show = explored, total (entries read so far, all entries)
//          reading discs:     pages, posts, interests, quotes, traits (read so far)
//          achievement cards: level, completed, favourite, next
//                             (each also as …-note: the line under the value)
//          explorer cards:    explorers, active-week, countries,
//                             my-country-n (explorers there, the visitor included)
//                             with my-country-note (the line under it, the country in bold)
//
// Buttons: any Button block linking to #site-atlas-new (random unread place) or
// #site-atlas-link (copy the personal link).
// Feedback such as "Link copied ✓" shows on the button itself for 3 seconds.
// Reading discs: Custom HTML with Number Counter's discs (counter-grid counter-discs) plus the class
// er-site-atlas-discs. A disc's counter-value (read so far) also fills its rim.
// Achievement cards: Custom HTML, tiles (er-tiles, Eric Companion CSS), each with its title, a live value (er-tile-value)
// and its …-note (er-tile-note). The explorer cards: columns with card-highlight.
//
// Rule for every value about other visitors: it never shows how little they read.
// The explorer values count people.

function er_site_atlas_mark() { $GLOBALS['er_site_atlas_journey'] = true; } // style (head) and script (footer) on this page only

// Live values written straight into a Custom HTML block (data-site-atlas-stat) mark the page too
add_filter( 'render_block', function ( $html ) {
	if ( strpos( $html, 'data-site-atlas-stat' ) !== false ) {
		er_site_atlas_mark();
	}
	return $html;
} );

// Each level is a stop with the line to the next one. "You are here" is written by the script; until then its line is
// kept free below the first level, so nothing moves.
// compact="yes": This Entry (in the Entry End patterns), only the stops on small screens.
function er_site_atlas_levels( $compact = false ) {
	$t     = er_site_atlas_texts();
	$stops = '';
	foreach ( $t['levels'] as $i => $name ) {
		$at     = $t['levelsAt'][ $i ] ?? 0; // 0: the last level, every entry
		$from   = $at ? ( 1 === $at ? $t['lvAt1'] : sprintf( $t['lvAtN'], $at ) ) : $t['lvAtAll'];
		$stops .= '<div role="listitem"><strong>' . esc_html( $name ) . '</strong><span>' . preg_replace( '/\d+/', '<b>$0</b>', esc_html( $from ) ) . '</span>'
			. ( $i ? '' : '<span class="er-site-atlas-here">&nbsp;</span>' ) . '</div>';
	}
	return '<div class="er-site-atlas-levels' . ( $compact ? ' is-compact' : '' ) . '" role="list">' . $stops . '</div>';
}
add_shortcode( 'er_site_atlas_levels', function ( $atts ) {
	if ( 'yes' === shortcode_atts( array( 'compact' => '' ), $atts )['compact'] ) {
		return er_site_atlas_this_page() ? '<div>' . er_site_atlas_levels( true ) . '<p class="er-site-atlas-here er-te-here">&nbsp;</p></div>' : '';
	}
	er_site_atlas_mark();
	return er_site_atlas_levels();
} );

// Per type its constellations in alphabetical order, their entries too (as the overview pages' lists). Left out:
// entries without a topic of their own (n). The cards stand in three columns, filled from top to bottom: an opened
// card moves only the ones below it, and on phones, where the columns follow each other, the order stays.
add_shortcode( 'er_site_atlas_constellations', function () {
	er_site_atlas_mark();
	$GLOBALS['er_has_tabs'] = true; // the type buttons open on hover too, as core's Tabs block (Site Essentials)
	do_action( 'litespeed_tag_add', 'er_site_atlas_constellations' ); // the entries are in the page: purged by this tag (er_site_atlas_flush)
	$t      = er_site_atlas_texts();
	$pages  = er_site_atlas_constellation_links();
	$linked = array(); // id => the places it links with, both directions
	$topics = array(); // type => topic => its places
	$totals = array(); // type => how many places
	foreach ( er_site_atlas_items() as $it ) {
		$totals[ $it['y'] ] = ( $totals[ $it['y'] ] ?? 0 ) + 1;
		foreach ( $it['o'] ?? array() as $id ) {
			$linked[ $it['i'] ][ $id ] = $linked[ $id ][ $it['i'] ] = true;
		}
		foreach ( empty( $it['n'] ) ? $it['g'] : array() as $topic ) {
			$topics[ $it['y'] ][ $topic ][] = $it;
		}
	}
	$tabs   = '';
	$panels = '';
	foreach ( er_site_atlas_types() as $type => $names ) {
		if ( empty( $topics[ $type ] ) ) {
			continue;
		}
		$first = '' === $tabs;
		$tabs .= '<button type="button" role="tab" aria-controls="er-site-atlas-' . esc_attr( $type ) . '" aria-selected="' . ( $first ? 'true' : 'false' ) . '">'
			. esc_html( $names[0] ) . ' ' . sprintf( esc_html( $t['doneOf'] ), '<b data-site-atlas-stat="' . esc_attr( strtolower( $names[0] ) ) . '">0</b>', '<b>' . $totals[ $type ] . '</b>' ) . '</button>';
		uksort( $topics[ $type ], 'strcasecmp' );
		$cards = array();
		foreach ( $topics[ $type ] as $topic => $places ) {
			usort( $places, function ( $a, $b ) { return strcasecmp( $a['t'], $b['t'] ); } );
			$rows = '';
			foreach ( $places as $p ) {
				$n     = count( $linked[ $p['i'] ] ?? array() );
				$rows .= '<li data-id="' . (int) $p['i'] . '"><a' . ( 'my-quotes' === $type ? ' class="er-quote-mark"' : '' ) . ' href="' . esc_url( $p['u'] ) . '">' . esc_html( $p['t'] ) . '</a>'
					. ( $n ? '<button type="button" aria-expanded="false">' . esc_html( 1 === $n ? $t['link1'] : sprintf( $t['linkN'], $n ) ) . '</button>' : '' ) . '</li>';
			}
			$page    = $pages[ $type . '|' . $topic ] ?? '';
			$cards[] = '<details class="er-site-atlas-topic card-highlight" id="' . esc_attr( 'er-site-atlas-' . $type . '-' . sanitize_title( $topic ) ) . '" data-topic="' . esc_attr( $topic ) . '"><summary><span class="er-site-atlas-name">' . esc_html( $topic ) . '</span>'
				. '<span class="er-site-atlas-count">' . sprintf( esc_html( $t['topicRead'] ), '<b>0</b>', '<b>' . count( $places ) . '</b>' ) . '</span><span class="er-site-atlas-bar"></span></summary><ul>' . $rows . '</ul>'
				. ( $page ? '<p>' . sprintf( esc_html( $t['topicPage'] ), '<a href="' . esc_url( $page ) . '">' . esc_html( $topic ) . ' →</a>' ) . '</p>' : '' ) . '</details>';
		}
		$cols = '';
		for ( $left = 3; $left; $left-- ) {
			$cols .= '<div>' . implode( '', array_splice( $cards, 0, (int) ceil( count( $cards ) / $left ) ) ) . '</div>';
		}
		$panels .= '<div class="er-site-atlas-cols" id="er-site-atlas-' . esc_attr( $type ) . '" role="tabpanel" aria-label="' . esc_attr( $names[0] ) . '"' . ( $first ? '' : ' hidden' ) . '>' . $cols . '</div>';
	}
	return '<div class="er-site-atlas-constellations"><p class="er-site-atlas-offer card-highlight" data-site-atlas-stat="offer">&nbsp;</p><div class="er-site-atlas-types wp-block-tab-list" role="tablist">' . $tabs . '</div>' . $panels . '</div>';
} );

add_shortcode( 'er_site_atlas_countries', function ( $atts ) {
	er_site_atlas_mark();
	$a = shortcode_atts( array( 'count' => 0, 'skip' => 0 ), $atts );
	// The footer tag cloud's format and separator (Eric Companion CSS); left-align: not justified
	return '<p class="er-site-atlas-countries tag-cloud-footer left-align" data-count="' . absint( $a['count'] ) . '" data-skip="' . absint( $a['skip'] ) . '"></p>';
} );

add_shortcode( 'er_site_atlas_stat', function ( $atts ) {
	er_site_atlas_mark();
	$a = shortcode_atts( array( 'show' => 'explored', 'size' => '' ), $atts );
	// size="big": a large value on its own line; …-note: the line under a value (Eric Companion CSS, Tiles)
	$cls = 'big' === $a['size'] ? ' class="er-tile-value"' : ( '-note' === substr( $a['show'], -5 ) ? ' class="er-tile-note"' : '' );
	// "—" until the script fills in the live value
	return '<span' . $cls . ' data-site-atlas-stat="' . esc_attr( $a['show'] ) . '">—</span>';
} );

// Styles in the head of a page with a building block (the template, and with it the shortcodes, is rendered
// before wp_head): the cards are in the page itself, so it is styled before it shows.
add_action( 'wp_head', function () {
	if ( empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	?>
	<style id="er-site-atlas-journey-css">
		/* SITE ATLAS STYLES: sizes, spacing and colours of the Site Journey page's building blocks (the levels, the share read: er-site-atlas-css, THIS ENTRY) */
		/* READING DISCS: Number Counter's discs, their rim filled by the share read */
		.er-site-atlas-discs .counter-card {position: relative;}
		.counter-discs.er-site-atlas-discs :is(.counter-value, .counter-label) {font-size: var(--er-fs-lg);} /* "31 of 32" as "3 of 36" on the achievement card */
		.er-site-atlas-discs .counter-label {padding-left: 0.25em; color: var(--color-4);}
		body.dark-mode .er-site-atlas-discs .counter-label {color: var(--color-7);}
		.er-site-atlas-discs .counter-label strong {font-weight: var(--er-fw-bold);}
		.er-site-atlas-discs .counter-card::before {content: ""; position: absolute; inset: -1px; border-radius: 50%; pointer-events: none; background: conic-gradient(var(--color-1) calc(var(--site-atlas-read) * 100%), var(--site-atlas-line) 0); -webkit-mask: radial-gradient(closest-side, transparent calc(100% - 8px), #000 calc(100% - 7px)); mask: radial-gradient(closest-side, transparent calc(100% - 8px), #000 calc(100% - 7px)); transition: --site-atlas-read 0.8s ease;}

		/* CONSTELLATIONS: the line with the offer (card-highlight), the type buttons (the site's pills: Eric Companion CSS B2), then the cards (card-highlight) */
		.er-site-atlas-constellations {--gap: 1.75rem;} /* one below the other and side by side, as the rows of Display Posts' cards */
		:is(.er-site-atlas-offer, .er-site-atlas-types) {margin-bottom: var(--gap);}
		.er-site-atlas-types {display: flex; flex-wrap: wrap; gap: 10px;}
		:is(.er-site-atlas-types, .er-site-atlas-count) b {font-weight: var(--er-fw-bold);}
		.er-site-atlas-types button:not([aria-selected="true"]) b:first-child {color: var(--er-purple);}
		.er-site-atlas-cols:not([hidden]) {display: flex; align-items: flex-start; gap: var(--gap);}
		.er-site-atlas-cols > div {flex: 1 1 0; min-width: 0;}
		.er-site-atlas-topic {--er-list-indent: 0px;} /* the site's list indent: none here, the marks stand under the name */
		.er-site-atlas-topic + .er-site-atlas-topic {margin-top: var(--gap);} /* only between cards: none below the last one, the next title brings its own space */
		.er-site-atlas-topic > summary {display: grid; grid-template-columns: 1fr auto; align-items: baseline; gap: 8px 12px; list-style: none; color: inherit;}
		.er-site-atlas-topic > summary::-webkit-details-marker {display: none;}
		.er-site-atlas-name {font-size: var(--er-fs-lg); line-height: 1.2; color: var(--color-4);}
		body.dark-mode .er-site-atlas-name {color: var(--color-7);}
		.er-site-atlas-name::after {content: "▾"; margin-left: 8px; font-size: var(--er-fs-body); color: var(--er-link);}
		.er-site-atlas-topic[open] .er-site-atlas-name::after {content: "▴";}
		.er-site-atlas-count {font-size: var(--er-fs-sm); font-weight: var(--er-fw-normal);}
		.er-site-atlas-count b {font-size: var(--er-fs-body);}
		.er-site-atlas-count b:first-child {color: var(--er-purple);}
		.er-site-atlas-topic.is-done .er-site-atlas-count::after {content: " ✓";}
		.er-site-atlas-topic > :is(ul, p) {margin-top: 12px;}
		.er-site-atlas-topic > ul {list-style: none;}
		.er-site-atlas-topic li {display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 8px; margin: 0; padding: 4px 0 4px 22px; position: relative; text-align: left;}
		.er-site-atlas-topic li::before {content: ""; position: absolute; left: 0; top: 11px; width: 11px; height: 11px; box-sizing: border-box; border: 1.5px solid var(--color-9); border-radius: 50%;} /* not read yet */
		.er-site-atlas-topic li.is-read::before {content: "✓"; top: 4px; width: auto; height: auto; border: 0; font-weight: var(--er-fw-bold); color: var(--er-link);}
		.er-site-atlas-topic li em {font-size: var(--er-fs-sm);} /* next */
		.er-site-atlas-topic li button {margin-left: auto; padding: 0; border: 0; background: none; font: inherit; font-size: var(--er-fs-sm); color: inherit; cursor: pointer;}
		.er-site-atlas-topic li button:hover {color: var(--er-link-hover);}
		.er-site-atlas-topic li button::after {content: " ▾";}
		.er-site-atlas-topic li button[aria-expanded="true"]::after {content: " ▴";}
		.er-site-atlas-linked {flex: 1 0 100%; padding: 2px 0 6px; font-size: var(--er-fs-sm);}
		.er-site-atlas-topic .er-quote-mark {display: inline-block;} /* on one line: the ring stands after the name */
		@media (max-width: 959px) {
			.er-site-atlas-cols:not([hidden]) {display: block;}
			.er-site-atlas-cols > div + div:not(:empty) {margin-top: var(--gap);}
		}

		.er-site-atlas-link {display: block; width: 100%; font-size: var(--er-fs-sm);} /* the link to copy by hand */
		@media (prefers-reduced-motion: reduce) {.er-site-atlas-discs .counter-card::before {transition: none;}}
	</style>
	<noscript><style id="er-site-atlas-noscript-css">
		/* Without JavaScript: the constellations of every type, one type below the other; no offer, no numbers, no links lists */
		.er-site-atlas-offer, .er-site-atlas-types, .er-site-atlas-topic li button, .er-site-atlas-count, .er-site-atlas-bar {display: none;}
		.er-site-atlas-cols, .er-site-atlas-cols:not([hidden]) {display: block;}
		.er-site-atlas-cols + .er-site-atlas-cols, .er-site-atlas-cols > div + div:not(:empty) {margin-top: var(--gap);}
		.er-site-atlas-cols::before {content: attr(aria-label); display: block; margin-bottom: 10px; font-weight: var(--er-fw-bold);}
	</style></noscript>
	<?php
} );

add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	$cfg = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'self' => er_site_atlas_place(), 'list' => er_site_atlas_list_name(), 'link' => er_site_atlas_link_name(), 'types' => array_map( function ( $t ) { return strtolower( $t[0] ); }, er_site_atlas_types() ), 'texts' => er_site_atlas_texts() ); // self: this page, if it is a place
	if ( function_exists( 'er_companion_texts' ) ) { // owner: Eric Companion PHP, the labels as in Related
		$cfg['texts'] += array_intersect_key( er_companion_texts(), array_flip( array( 'linkedTo', 'linkedFrom', 'linkedBoth' ) ) );
	}
	?>
	<script id="er-site-atlas-journey-js">
	<?php echo er_site_atlas_js_lib(); ?>
	window.erSiteAtlas = <?php echo wp_json_encode( $cfg ); ?>;
	(function () {
		var CFG = window.erSiteAtlas || {};
		var T = CFG.texts || {};
		var LIST = CFG.list, LINK = CFG.link; // the browser list's name, the personal link code's name
		var TYPES = CFG.types; // type => its live value (data-site-atlas-stat): page => pages, my-quotes => quotes …
		var items = [], byId = {}, seen = {}, links = {}, linkedFrom = {};
		var explorers = 0, week = 0, countries = [];
		var upNext = null; // the card Read this next: its entry (id) and constellation (topic)

		// The building blocks are optional: each part only runs where its block is on the page
		var L = document.querySelector('.er-site-atlas-levels');
		var S = document.querySelector('.er-site-atlas-constellations');
		var C = document.querySelectorAll('.er-site-atlas-countries');
		var first = document.querySelector('.er-site-atlas-levels, .er-site-atlas-constellations, .er-site-atlas-countries, [data-site-atlas-stat]');
		if (!first) return;

		// A visible note only where the visitor arrives (welcome back, loading failed)
		function say(text) {
			var spot = first.closest('.counter-grid, .er-tiles, p, h1, h2, h3, h4, h5, h6') || first, note = spot.__note;
			if (!note) {
				note = spot.__note = document.createElement('p');
				note.setAttribute('role', 'status');
				spot.before(note);
			}
			note.textContent = text;
		}
		// Button feedback: the button itself says what happened, then returns to its own text.
		// A hidden live region tells screen readers the same.
		var live = document.createElement('span');
		live.className = 'screen-reader-text';
		live.setAttribute('role', 'status');
		document.body.appendChild(live);
		function flash(btn, text) {
			if (!btn.__label) btn.__label = btn.textContent;
			btn.textContent = text;
			live.textContent = text;
			clearTimeout(btn.__timer);
			btn.__timer = setTimeout(function () { btn.textContent = btn.__label; }, 3000);
		}

		// ---- Stored journey (written on every page by the recording script) ----
		function load() { return erSiteAtlasLib.load(LIST); }
		function save(list) {
			try { localStorage.setItem(LIST, JSON.stringify(list)); } catch (e) {}
		}

		// ---- Personal link: a random code; the server keeps the places read under it (er_site_atlas_store) ----
		function post(action, data) {
			var b = new URLSearchParams(data); b.set('action', action);
			return fetch(CFG.ajax, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: b.toString(), credentials: 'same-origin' });
		}
		function code(set) { // this browser's link code: read, or set ('' forgets it)
			try {
				if (set === undefined) return localStorage.getItem(LINK) || '';
				if (set) localStorage.setItem(LINK, set); else localStorage.removeItem(LINK);
			} catch (e) {}
			return set || '';
		}
		function address(c) { return location.origin + location.pathname + '#link=' + c; }
		// The link, made on the first click (Copy Your Link) with the places read so far
		var making = null;
		function link() {
			if (code()) return Promise.resolve(address(code()));
			making = making || post('er_site_atlas_link_create', { ids: load().join(',') })
				.then(function (r) { return r.ok ? r.json() : null; })
				.then(function (j) { making = null; if (!j || !j.success) throw 0; code(j.data.link); return address(j.data.link); },
					function (e) { making = null; throw e; });
			return making;
		}

		// A personal link opened here: its places join this browser's list, the browser keeps its code from
		// now on, and the merged list goes back to the server. The address bar is cleaned either way.
		function restore() {
			var m = /^#link=([A-Za-z0-9_-]{22})$/.exec(location.hash);
			if (!m) return Promise.resolve();
			history.replaceState(null, '', location.pathname + location.search);
			return post('er_site_atlas_link_load', { link: m[1] })
				.then(function (r) {
					if (r.status === 410) { if (code() === m[1]) code(''); say(T.linkGone); return null; }
					return r.ok ? r.json() : null;
				})
				.then(function (j) {
					if (!j || !j.success) return;
					var list = load(), added = 0;
					j.data.ids.forEach(function (id) { if (byId[id] && list.indexOf(id) < 0) { list.push(id); added++; } });
					save(list);
					code(m[1]);
					post('er_site_atlas_store', { link: m[1], ids: list.join(',') }).catch(function () {});
					say(added ? T.restored.replace('%d', added) : T.restoredNone);
				})
				.catch(function () { say(T.failed); });
		}

		// ---- Numbers ----
		function counts() {
			var c = {}, all = 0, done = 0;
			Object.keys(TYPES).forEach(function (t) { c[t] = [0, 0]; });
			items.forEach(function (it) { c[it.y][1]++; all++; if (seen[it.i]) { c[it.y][0]++; done++; } });
			return { per: c, all: all, done: done };
		}
		function levelCard(c) { // [name, the line under it: "4 more entries to Explorer"]
			var lv = erSiteAtlasLib.level(c.done, c.all), next = lv.now + 1, more = lv.at[next] - c.done;
			if (next === lv.at.length) return [T.levels[lv.now], T.lvLegend];
			return [T.levels[lv.now], [(more === 1 ? T.lvIn1 : T.lvInN.replace('%d', more)) + ' ' + T.lvTo.replace('%s', ''), { strong: T.levels[next] }]];
		}
		function byTitle(a, b) { return a.t.toLowerCase() < b.t.toLowerCase() ? -1 : 1; }
		// Constellations: one per type and term (Personal and Personal Quotes are two), in the order of the cards, their entries too
		function constellations() {
			var map = {};
			items.forEach(function (it) {
				if (it.n) return; // no topic of its own: no card either
				it.g.forEach(function (g) {
					var k = it.y + '|' + g;
					(map[k] = map[k] || { type: it.y, name: g, url: links[k], list: [] }).list.push(it);
				});
			});
			var order = Object.keys(TYPES);
			return Object.keys(map).map(function (k) {
				var t = map[k];
				t.list.sort(byTitle);
				t.read = t.list.filter(function (it) { return seen[it.i]; }).length;
				t.left = t.list.length - t.read;
				return t;
			}).sort(function (a, b) { return order.indexOf(a.type) - order.indexOf(b.type) || (a.name.toLowerCase() < b.name.toLowerCase() ? -1 : 1); });
		}
		function constellationPart(t) { return { a: [t.url || '', t.name] }; } // linked to its own page
		function entryPart(it) { return { a: [it.u, it.t], q: it.y === 'my-quotes' }; }
		// The card of a constellation, null if it is not in this copy of the page
		function cardOf(t) { return S && S.querySelector('#er-site-atlas-' + t.type + ' [data-topic="' + CSS.escape(t.name) + '"]'); }
		function cardPart(t) { var card = cardOf(t); return card ? { a: ['#' + card.id, t.name] } : constellationPart(t); }
		// A text with its %1$s, %2$s … as the parts of a live value (numbers())
		function fill(text, parts) { return text.split(/%(\d)\$s/).map(function (s, i) { return i % 2 ? parts[s - 1] : s; }); }
		// What the visitor can go on from: every entry in a constellation, but not Site Journey itself
		function leadsOn(it) { return it && it.g.length && !it.n && it.i !== CFG.self; }
		// The entry the visitor comes from: the page with the link to this one (the browser tells it), if it is an entry
		function cameFrom() {
			var url;
			try { url = new URL(document.referrer); } catch (e) { return null; } // opened directly
			return url.origin === location.origin && items.filter(function (it) { return it.u === url.pathname && leadsOn(it); })[0] || null;
		}
		// The line above the type buttons (offer… in SETTINGS)
		function offer(from, own, goOn) {
			if (!goOn) return T.offerAll;
			if (!own) return fill(T.offerFirst, [cardPart(goOn), { a: ['#site-atlas-new', T.offerRandom] }]);
			var left = goOn.left === 1 ? T.offerLeft1 : T.offerLeftN.replace('%d', goOn.left);
			if (goOn !== own) return fill(T.offerDone, [cardPart(own), cardPart(goOn), left]);
			if (from) return fill(T.offerFrom, [entryPart(from), cardPart(goOn), goOn.left === 1 ? T.lvIn1 : T.lvInN.replace('%d', goOn.left)]);
			return fill(T.offerBack, [cardPart(goOn), left]);
		}
		function achievements(c) {
			var lv = levelCard(c), all = constellations(), done = 0, fav = null;
			all.forEach(function (t) {
				if (!t.left) done++;
				if (t.read && (!fav || t.read > fav.read || (t.read === fav.read && t.left < fav.left))) fav = t;
			});
			// To go on with: the constellation (the first, as on its card This Entry) of the entry the visitor comes from, else
			// of the last new one read; once finished the one closest to done of those begun, else the next one, in the order of the cards
			var from = cameFrom(), last = from || load().map(function (id) { return byId[id]; }).filter(leadsOn).pop();
			var own = last && all.filter(function (t) { return t.type === last.y && t.name === last.g[0]; })[0];
			var begun = all.filter(function (t) { return t.left && t.list.some(function (it) { return seen[it.i] && leadsOn(it); }); }).sort(function (a, b) { return a.left - b.left; });
			var goOn = own && own.left ? own : begun[0] || erSiteAtlasLib.next(all, own, function (t) { return !t.left; });
			upNext = goOn && { id: erSiteAtlasLib.next(goOn.list.map(function (it) { return it.i; }), last && last.i, function (id) { return seen[id]; }), topic: goOn };
			return {
				level: lv[0], 'level-note': lv[1],
				completed: T.doneOf.replace('%1$s', done).replace('%2$s', all.length), 'completed-note': done ? (done === 1 ? T.done1 : T.doneN) : T.done0,
				favourite: fav ? [constellationPart(fav)] : '—', 'favourite-note': fav ? T.favRead.replace('%1$d', fav.read).replace('%2$d', fav.list.length) : T.favNone,
				next: goOn ? [entryPart(byId[upNext.id])] : '✓',
				'next-note': goOn ? [(goOn.left === 1 ? T.nextLast : T.nextLeft.replace('%d', goOn.left)) + ' ', constellationPart(goOn)] : T.nextNone,
				offer: offer(from, own, goOn)
			};
		}
		// Country names in English, from the codes (as World Map does)
		var regions = (function () { try { return new Intl.DisplayNames(['en'], { type: 'region' }); } catch (e) { return null; } })();
		function country(cc) { try { return regions ? regions.of(cc) : cc; } catch (e) { return cc; } }
		// The visitor's own country: Visitor Tracking's answer on this page, or the last one this session
		function myCountry() {
			var v = window.ERVisitor;
			if (!v) { try { v = JSON.parse(sessionStorage.getItem('er_visitor')); } catch (e) {} }
			return v && v.cc ? String(v.cc).toUpperCase() : '';
		}
		// All explorers (every visitor, as on Site Reach): how many and where from, never how much they read
		function crowd(s) {
			s.explorers = explorers.toLocaleString('en');
			s['active-week'] = week.toLocaleString('en');
			s.countries = String(countries.length);
			var cc = myCountry(), at = T.countryNote.indexOf('%s');
			s['my-country-note'] = T.countryNone; // until Visitor Tracking's answer names the country
			if (cc) {
				var here = countries.filter(function (c) { return c[0] === cc; })[0];
				s['my-country-note'] = [T.countryNote.slice(0, at), { strong: country(cc) }, T.countryNote.slice(at + 2)];
				s['my-country-n'] = String(Math.max(here ? here[1] : 0, 1)); // the visitor counts too (figures are cached 15 min)
			}
		}
		function stats(c) {
			var s = achievements(c);
			s.explored = String(c.done);
			s.total = String(c.all);
			Object.keys(TYPES).forEach(function (t) { s[TYPES[t]] = String(c.per[t][0]); });
			crowd(s);
			return s;
		}
		// A number on its own line (size="big"): purple, counting up (Number Counter's erCountUp; without it the
		// value shows at once). The reading discs and the constellations completed (the 3 in "3 of 36")
		// are purple too, but do not count: they sit at the top, a visitor would scroll past before they end.
		function countUp(e, v) {
			if (window.erCountUp) window.erCountUp(e, v); else e.textContent = v;
		}
		function isNumber(v) { return typeof v === 'string' && /^[\d,]+$/.test(v); }
		function numbers() {
			var c = counts(), s = stats(c);
			document.querySelectorAll('[data-site-atlas-stat]').forEach(function (e) {
				var v = s[e.getAttribute('data-site-atlas-stat')];
				if (v === undefined) return;
				var num = isNumber(v), big = e.classList.contains('er-tile-value');
				e.classList.toggle('is-num', num && big);
				if (num) { if (big) countUp(e, v); else e.textContent = v; return; }
				e.textContent = '';
				// A value is a text, or a list of parts: texts (their numbers bold), { strong: name }, { a: [href, text], q: a quote }
				(Array.isArray(v) ? v : [v]).forEach(function (part) {
					var node;
					if (part.strong) { node = document.createElement('strong'); node.textContent = part.strong; }
					else if (part.a) {
						node = document.createElement(part.a[0] ? 'a' : 'span');
						if (part.a[0]) node.href = part.a[0];
						node.textContent = part.a[1];
						if (part.q) node.className = 'er-quote-mark'; // the quote ring (Eric Companion CSS): many quotes share an entry's name
					} else node = erSiteAtlasLib.bold(part);
					e.append(node);
				});
			});
			// The reading discs: each rim fills by the share read of its type (All Entries: of all)
			document.querySelectorAll('.er-site-atlas-discs .counter-value').forEach(function (e) {
				var show = e.getAttribute('data-site-atlas-stat'), t = Object.keys(TYPES).filter(function (t) { return TYPES[t] === show; })[0];
				var v = t ? c.per[t] : [c.done, c.all];
				e.closest('.counter-card').style.setProperty('--site-atlas-read', v[1] ? v[0] / v[1] : 0);
			});
		}

		// [er_site_atlas_countries]: "Switzerland (4) | Germany (40)", the numbers bold, most explorers first. A block holding
		// nothing (e.g. skip="21" with 21 countries or fewer) hides, with its Details block if in one.
		function countryList() {
			C.forEach(function (box) {
				var skip = +box.getAttribute('data-skip'), count = +box.getAttribute('data-count');
				var part = countries.slice(skip, count ? skip + count : undefined);
				box.textContent = '';
				part.forEach(function (c, i) {
					if (i) {
						var sep = document.createElement('span');
						sep.className = 'tag-separator';
						sep.textContent = '|';
						box.append('\u00a0', sep, ' '); // no break before "|": a line never starts with it
					}
					var n = document.createElement('b');
					n.textContent = '(' + c[1] + ')';
					box.append(country(c[0]) + ' ', n);
				});
				box.hidden = !part.length;
				if (box.parentElement.matches('details')) box.parentElement.hidden = !part.length;
			});
		}

		// ---- [er_site_atlas_constellations] ----
		// The read marks, each card's count and bar, the mark on the entry to read next
		function cards() {
			S.querySelectorAll('.er-site-atlas-topic').forEach(function (card) {
				var rows = card.querySelectorAll('li'), read = 0;
				rows.forEach(function (li) {
					if (!seen[li.dataset.id]) return;
					read++;
					li.classList.add('is-read');
					var word = document.createElement('span');
					word.className = 'screen-reader-text';
					word.textContent = ' (' + T.read + ')';
					li.firstElementChild.after(word);
				});
				card.querySelector('.er-site-atlas-count b').textContent = read;
				card.style.setProperty('--site-atlas-read', read / rows.length);
				card.classList.toggle('is-done', read === rows.length);
			});
			var card = upNext && cardOf(upNext.topic), next = card && card.querySelector('li[data-id="' + upNext.id + '"]');
			if (next) { // not with everything read (or not in this copy of the page)
				var mark = document.createElement('em');
				mark.textContent = T.nextRead;
				next.firstElementChild.after(mark);
			}
			// An address with #…: a card opens, and what was written above moved the rest. Not :target, the browser may set it later
			var target = document.getElementById(decodeURIComponent(location.hash.slice(1)));
			if (!target) return;
			if (target.matches('.er-site-atlas-topic')) openCard(target);
			target.scrollIntoView();
		}
		function openCard(card) {
			card.open = true;
			show(card.closest('.er-site-atlas-cols').id);
		}
		function show(id) { // one type's cards
			S.querySelectorAll('[role="tab"]').forEach(function (b) { b.setAttribute('aria-selected', String(b.getAttribute('aria-controls') === id)); });
			S.querySelectorAll('.er-site-atlas-cols').forEach(function (p) { p.hidden = p.id !== id; });
		}
		// "6 links": the entries it links with, below it (written on the first click)
		function linked(btn) {
			var li = btn.parentElement, box = li.querySelector('.er-site-atlas-linked'), on = btn.getAttribute('aria-expanded') !== 'true';
			if (!box) {
				var to = byId[li.dataset.id].o || [], from = linkedFrom[li.dataset.id] || [];
				var both = to.filter(function (id) { return from.indexOf(id) >= 0; }), oneWay = function (id) { return both.indexOf(id) < 0; };
				box = document.createElement('div');
				box.className = 'er-site-atlas-linked';
				[[T.linkedTo, to.filter(oneWay)], [T.linkedFrom, from.filter(oneWay)], [T.linkedBoth, both]].forEach(function (part) {
					if (!part[1].length) return;
					var line = document.createElement('div'), name = document.createElement('b');
					name.textContent = part[0] + ':';
					line.append(name);
					part[1].map(function (id) { return byId[id]; }).sort(function (a, b) { return a.t.localeCompare(b.t); }).forEach(function (it, i) {
						var a = document.createElement('a');
						a.href = it.u; a.textContent = it.t;
						if (it.y === 'my-quotes') a.className = 'er-quote-mark'; // many quotes share an entry's name
						line.append(i ? ', ' : ' ', a);
					});
					box.append(line);
				});
				li.append(box);
			}
			box.hidden = !on;
			btn.setAttribute('aria-expanded', String(on));
		}

		// ---- Buttons: any link or button block pointing to #site-atlas-new or #site-atlas-link ----
		function somewhereNew(btn) {
			var open = items.filter(function (it) { return !seen[it.i]; });
			if (!open.length) { flash(btn, T.everywhere); return; }
			location.href = open[Math.floor(Math.random() * open.length)].u;
		}
		// Copies the link; only if the browser refuses, it shows in a field below the button, to copy by hand.
		// The first time the link is still being made while the click is handled; Safari only copies
		// within the click itself, so the text goes to the clipboard as a promise (ClipboardItem).
		var field = null;
		function copyLink(btn) {
			var url = link();
			var done = function () { flash(btn, T.copied); };
			var failed = function () { flash(btn, T.linkFailed); };
			var byHand = function (u) {
				if (!field) {
					field = document.createElement('input');
					field.type = 'text'; field.readOnly = true; field.className = 'er-site-atlas-link';
					field.setAttribute('aria-label', T.linkLabel);
					(btn.closest('.wp-block-buttons') || btn).after(field);
				}
				field.value = u;
				field.select();
				flash(btn, T.selectCopy);
			};
			var plain = function () {
				url.then(function (u) {
					if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(u).then(done, function () { byHand(u); });
					else byHand(u);
				}, failed);
			};
			if (navigator.clipboard && navigator.clipboard.write && window.ClipboardItem) {
				var blob = url.then(function (u) { return new Blob([u], { type: 'text/plain' }); });
				navigator.clipboard.write([new ClipboardItem({ 'text/plain': blob })]).then(done, plain);
			} else { plain(); }
		}
		document.addEventListener('click', function (e) {
			var a = e.target.closest && e.target.closest('a[href$="#site-atlas-new"], a[href$="#site-atlas-link"]');
			if (!a) return;
			e.preventDefault();
			if (!items.length) return;
			if (/#site-atlas-new$/.test(a.getAttribute('href'))) somewhereNew(a); else copyLink(a);
		});

		// ---- Start ----
		function start(data) {
			items = data.items || [];
			links = data.links || {};
			explorers = data.explorers || 0;
			week = data.week || 0;
			countries = data.countries || [];
			items.forEach(function (it) { byId[it.i] = it; });
			items.forEach(function (it) { (it.o || []).forEach(function (id) { (linkedFrom[id] = linkedFrom[id] || []).push(it.i); }); });
			return restore().then(draw); // a personal link in the address bar joins the list first
		}
		function draw() {
			load().forEach(function (id) { if (byId[id]) seen[id] = true; });
			numbers();
			if (L) { var c = counts(); erSiteAtlasLib.path(L, c.done, c.all); }
			countryList();
			document.addEventListener('er:visitor', numbers); // the own country arrives after the beacon
			if (!S) return;
			cards();
			S.addEventListener('click', function (e) {
				var b = e.target.closest('button'), a = e.target.closest('.er-site-atlas-offer a[href^="#er-site-atlas-"]');
				if (a) openCard(document.getElementById(a.hash.slice(1))); // then the browser goes there
				if (b) { if (b.getAttribute('role') === 'tab') show(b.getAttribute('aria-controls')); else linked(b); }
			});
		}
		fetch(CFG.ajax + '?action=er_site_atlas_data', { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (j && j.success) return start(j.data); throw 0; })
			.catch(function () { say(T.failed); });
	})();
	</script>
	<?php
}, 21 );
