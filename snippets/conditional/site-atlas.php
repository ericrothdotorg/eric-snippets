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
 *   countries, and a personal link / QR code to continue on another device. Built in the
 *   editor from normal blocks plus the building blocks below ([er_site_atlas_levels],
 *   [er_site_atlas_constellations], [er_site_atlas_countries], [er_site_atlas_stat],
 *   [er_site_atlas_qr_code]); the live values load after the page (admin-ajax er_site_atlas_data).
 *   A constellation = the entries of one type on the same topic. Each is a foldable card with
 *   its entries, what is read and how each entry links to others: Links Here (entries that
 *   link to it), Links Out (entries it links to). Plain HTML, built into the page.
 *   Every place a visitor opens adds its id to a list in the browser (localStorage
 *   "er_site_atlas"; logged-in users too). It stays there: something is only sent
 *   once the visitor asks for a personal link (Copy Personal Link / Show QR Code). That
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
 *   er_links_to() (1g)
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
 *   Data for the page     admin-ajax er_site_atlas_data: places + what the visitors add up to
 *   The page              Site Journey's shortcodes, its CSS (wp_head) and JS (wp_footer 21)
 *   QR code library       third-party, loaded only on request (admin-ajax er_site_atlas_qr)
 *
 * COMMON CHANGES (where to make them)
 *   In the editor, no code:
 *     Headings, intro texts, cards, buttons   normal blocks on the Site Journey page
 *     Reading discs (icons, links, words)     the Custom HTML block under Your Reading So Far
 *     Button order / position                 move the Button blocks freely
 *     Where the QR code appears               a Shortcode block with [er_site_atlas_qr_code];
 *                                             aligned right / centred: inside a Row group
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
		'linkN'        => '%d links',
		'linksHere'    => 'Links Here:',	// entries that link to it
		'linksOut'     => 'Links Out:',	// entries it links to
		'topicPage'    => 'See all of %s',	// below the entries: the name (with →) links to the constellation's own page
		'goOn1'        => 'Continue here: 1 entry left',	// above the open card's name
		'goOnN'        => 'Continue here: %d entries left',
		'nextRead'     => 'next',	// the mark on the entry of the card Read this next

		// This Entry (Eric Companion PHP 7g): the part journey in the sidebar
		'teLinks'      => 'Linked with %1$s %2$s in %3$s and %4$s elsewhere',	// links inside the constellation, entry / entries, the constellation, links outside
		'teLinksIn'    => 'Linked with %1$s %2$s in %3$s',	// only inside
		'teLinksOut'   => 'Linked with %1$s %2$s, none in %3$s',	// only outside (%1$s: those)
		'teEntry'      => 'entry',
		'teEntries'    => 'entries',
		'teNoLinks'    => 'No links yet',
		'teRead'       => 'You’ve read %2$s of %3$s in %1$s',	// constellation, read (a number), all
		'teNext'       => 'Next unread:',
		'teAllRead'    => 'All read ✓',	// the tile Read this next too

		// This Entry: the tiles below an entry (%s: the constellation) and the visitor's level below them
		'tileRead'     => 'You’ve read',	// then doneOf
		'tileIn'       => 'in %s',
		'tileNext'     => 'Read this next',	// the line under it: nextLeft / nextLast
		'tileMore'     => 'Find the next one on %s',	// everything in the constellation read; %s: the link to Site Journey
		'tileLinks'    => 'Linked with',	// then "3 entries" (teEntry / teEntries)
		'tileBoth'     => '%1$s in %2$s, %3$s elsewhere',	// links inside the constellation and outside
		'tileAll'      => 'All in %s',	// only inside
		'tileNone'     => 'None in %s',	// only outside
		'levelOn'      => 'Your level on %s:',	// %s: the link to Site Journey
		'journey'      => 'Site Journey',

		// The achievement cards: each card's title is in the editor, here is the line under its value
		// Level: by the number of entries read; [er_site_atlas_levels] shows them all
		'levels'       => array( 'Newcomer', 'Explorer', 'Pathfinder', 'Navigator', 'Voyager', 'Legend' ),
		'levelsAt'     => array( 1, 10, 50, 100, 200 ),	// read at least this many; the last level: every entry
		'lvIn1'        => '1 more entry',	// then lvTo: "1 more entry to Pathfinder"
		'lvInN'        => '%d more entries',	// "4 more entries to Legend"
		'lvTo'         => 'to %s',	// %s: the next level, in bold
		'lvLegend'     => 'You’ve read every entry',	// the top level, Legend
		'lvAt1'        => '1 entry',	// [er_site_atlas_levels]: below a level's name
		'lvAtN'        => '%d entries',
		'lvAtAll'      => 'all entries',
		'lvHere'       => 'You are here: %d',	// below the visitor's level: the entries read
		'lvHereAt'     => 'You are here: %1$s, %2$s',	// below the compact path on phones: the level, "64 entries"

		// Constellations completed: "3 of 36"
		// A constellation = one term of a type's taxonomy (Pages: things, Posts: category, …): its entries
		'doneOf'       => '%1$s of %2$s',	// the type buttons too (both numbers bold)
		'done0'        => 'Your first one is waiting',	// 0
		'done1'        => 'You’ve read every entry in it',	// 1
		'doneN'        => 'You’ve read every entry in them',	// 2 or more

		// Favourite constellation: its name
		'favRead'      => 'You’ve read %1$d of its %2$d entries',
		'favNone'      => 'Shows up once you start reading',	// nothing read yet

		// Read this next: an entry of the constellation the visitor comes from, else of the one closest to done; the constellation follows as a link
		'nextLeft'     => 'Then %d left in',	// "Then 1 left in Professional"
		'nextLast'     => 'Completes',	// its last unread entry: "Completes Professional"
		'nextNone'     => 'You’ve read them all!',	// every constellation finished

		// [er_site_atlas_stat show="my-country-note"] (card: explorers from the visitor's country; the value is their number)
		'countryNote'  => 'Explorers from %s, you included',	// %s: the country, in bold
		'countryNone'  => 'Explorers from your country, you included',	// the country is not known (yet)

		// Buttons #site-atlas-new, #site-atlas-link, #site-atlas-qr (feedback on the button, 3 s)
		'everywhere'   => 'You’ve read them all!',	// #site-atlas-new with nothing left unread
		'copied'       => 'Link copied ✓',
		'selectCopy'   => 'Copy the link below',	// the browser refused copying
		'linkLabel'    => 'Your personal link',	// screen readers: the link field
		'hideQr'       => 'Hide QR Code',
		'qrShown'      => 'QR code shown below.',	// screen readers only: confirms the click (the page text explains the scanning)
		'qrAlt'        => 'QR code of your personal link',
		'qrFailed'     => 'QR code not available',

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
		. 'path: function (box, done, all) { var lv = this.level(done, all), stops = box.children, here = box.querySelector(".er-site-atlas-goon");'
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

// My Pages, the overview of all pages: 0 without Eric Companion PHP
function er_site_atlas_hub() {
	return function_exists( 'er_things_hub_id' ) ? (int) er_things_hub_id() : 0;
}

// ======================================
// THE PLACES
// ======================================

// All places: id, title, relative url, type, groups (g: its constellations = the terms of its
// type's taxonomy, as on the filter pills; n: no term of its own, g holds its type's name; o: the
// places it links to, Eric Companion PHP 1g; the other direction, Links Here, follows from these).
// A place in several constellations shows in each of them but is counted once, as its own type, so
// the numbers match the site's real counts. The front page and My Pages are in no constellation.
// Cached 12 h, cleared whenever content or terms change.
function er_site_atlas_items() {
	$items = get_transient( 'er_site_atlas_items' );
	if ( is_array( $items ) ) {
		return $items;
	}
	$types = er_site_atlas_types();
	$hub   = er_site_atlas_hub();
	$posts = get_posts( array(
		'post_type'      => array_keys( $types ),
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
		$type    = $p->post_type;
		$groups  = array();
		$no_term = false;
		if ( $p->ID !== $hub ) {
			$terms = get_the_terms( $p, $types[ $type ][1] );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$groups[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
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
		$items[] = $item;
	}
	// Links Out: only to places (the same counting rule), never to itself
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
				$links[ $type . '|' . html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ] = wp_make_link_relative( $url );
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

// Place ids from a comma-separated text: only existing places, each once, sorted
function er_site_atlas_ids( $csv ) {
	static $places = null;
	if ( null === $places ) {
		$places = array_flip( wp_list_pluck( er_site_atlas_items(), 'i' ) );
	}
	$ids = array_unique( array_map( 'absint', explode( ',', (string) $csv ) ) );
	$ids = array_values( array_filter( $ids, function ( $id ) use ( $places ) { return isset( $places[ $id ] ); } ) );
	sort( $ids );
	return $ids;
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

// A new personal link, only when the visitor asks for it (Copy Personal Link / Show QR Code): a new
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
// In the sidebar as the part journey, with Site Journey's card (er_this_entry_card); below the entry as tiles, and below
// them the visitor's level. The read marks come from the browser list, so the script below fills in what depends on them.
function er_site_atlas_this_entry( $id ) {
	static $done = array();
	if ( isset( $done[ $id ] ) ) {
		return $done[ $id ]; // on the page twice (sidebar, end), worked out once
	}
	$items = er_site_atlas_items();
	$by    = array();
	foreach ( $items as $it ) {
		$by[ $it['i'] ] = $it;
	}
	$me    = $by[ $id ] ?? null;
	$whole = $id === er_site_atlas_hub();
	if ( ! $me || ( ! $me['g'] && ! $whole ) ) {
		return $done[ $id ] = null;
	}
	if ( $whole ) {
		$topic = er_site_atlas_types()[ $me['y'] ][0]; // "Pages"
	} else {
		$terms = get_the_terms( $id, er_site_atlas_types()[ $me['y'] ][1] );
		$topic = $terms && ! is_wp_error( $terms ) ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
		if ( ! in_array( $topic, $me['g'], true ) ) {
			$topic = $me['g'][0];
		}
	}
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

// This page's constellation for the filters below, or null; marks the page for the script. topicLink: its name, linked to
// its own page, as on Site Journey
function er_site_atlas_this_page() {
	$id = er_site_atlas_place();
	$c  = $id ? er_site_atlas_this_entry( $id ) : null;
	if ( $c ) {
		$GLOBALS['er_site_atlas_card'] = $id;
		$url            = er_site_atlas_constellation_links()[ $c['type'] . '|' . $c['topic'] ] ?? '';
		$c['topicLink'] = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $c['topic'] ) . '</a>' : esc_html( $c['topic'] );
	}
	return $c;
}

// Sidebar: the reading lines stay hidden until the script has filled them
add_filter( 'er_this_entry_parts', function ( $parts ) {
	$c = er_site_atlas_this_page();
	if ( ! $c ) {
		return $parts;
	}
	$t     = er_site_atlas_texts();
	$num   = function ( $n ) { return '<b>' . (int) $n . '</b>'; };
	$word  = function ( $n ) use ( $t ) { return esc_html( 1 === $n ? $t['teEntry'] : $t['teEntries'] ); };
	$in    = count( $c['inside'] );
	$out   = $c['outside'];
	$name  = esc_html( $c['topic'] );
	$links = $in && $out ? sprintf( esc_html( $t['teLinks'] ), $num( $in ), $word( $in ), $name, $num( $out ) )
		: ( $in ? sprintf( esc_html( $t['teLinksIn'] ), $num( $in ), $word( $in ), $name )
		: ( $out ? sprintf( esc_html( $t['teLinksOut'] ), $num( $out ), $word( $out ), $name ) : esc_html( $t['teNoLinks'] ) ) );
	$parts['journey'] = '<div class="er-this-entry-part">'
		. ( function_exists( 'er_this_entry_card' ) ? er_this_entry_card( ER_SITE_ATLAS_PAGE ) : '' )
		. '<div class="er-this-entry-text"><p>' . $links . '</p>'
		. '<div class="er-te-journey" hidden>'
		. '<p>' . sprintf( esc_html( $t['teRead'] ), $c['topicLink'], '<b class="er-te-count">0</b>', '<b>' . count( $c['members'] ) . '</b>' ) . '</p>'
		. '<span class="er-te-bar"><i></i></span><p class="er-te-next"></p></div></div></div>';
	return $parts;
} );

// Below the entry: three tiles ("—" until the script has filled them) …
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
	$tiles[] = array( $t['tileRead'], sprintf( esc_html( $t['doneOf'] ), '<b class="er-te-count">—</b>', '<b>' . count( $c['members'] ) . '</b>' ), sprintf( esc_html( $t['tileIn'] ), $topic ) );
	$tiles[] = array( $t['tileNext'], '<span class="er-te-tile-next">—</span>', '<span class="er-te-tile-left"></span> ' . $topic );
	$tiles[] = $all
		? array( $t['tileLinks'], '<b>' . $all . '</b> ' . esc_html( 1 === $all ? $t['teEntry'] : $t['teEntries'] ), $in && $out ? sprintf( esc_html( $t['tileBoth'] ), '<b>' . $in . '</b>', $topic, '<b>' . $out . '</b>' ) : sprintf( esc_html( $in ? $t['tileAll'] : $t['tileNone'] ), $topic ) )
		: array( $t['tileLinks'], esc_html( $t['teNoLinks'] ), '' );
	return $tiles;
} );

// … and the visitor's level
add_filter( 'er_this_entry_below', function ( $html ) {
	if ( empty( $GLOBALS['er_site_atlas_card'] ) ) {
		return $html;
	}
	$t = er_site_atlas_texts();
	return $html . '<p class="er-te-level">' . sprintf( esc_html( $t['levelOn'] ), '<a href="' . esc_url( home_url( ER_SITE_ATLAS_PAGE ) ) . '">' . esc_html( $t['journey'] ) . '</a>' ) . '</p>'
		. er_site_atlas_levels( true ) . '<p class="er-site-atlas-goon er-te-here">&nbsp;</p>';
} );

// Styles on every place's page (in the head: This Entry is in the page itself) and wherever a building block stands
add_action( 'wp_head', function () {
	if ( ! er_site_atlas_place() && empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	?>
	<style id="er-site-atlas-css">
		/* The share read, on the discs' rims, the path of the levels and the constellations' bars: --site-atlas-read (0 to 1, set by the script) */
		:is(.er-site-atlas-discs, .er-site-atlas-levels, .er-site-atlas-constellations) {--site-atlas-line: var(--color-5);}
		body.dark-mode :is(.er-site-atlas-discs, .er-site-atlas-levels, .er-site-atlas-constellations) {--site-atlas-line: var(--color-3);}
		@property --site-atlas-read {syntax: "<number>"; inherits: true; initial-value: 0;} /* registered: it can fill smoothly */
		.er-site-atlas-goon {grid-column: 1 / -1; font-weight: var(--er-fw-normal); color: var(--er-orange);} /* Continue here; You are here */
		:is(.er-site-atlas-goon, .er-site-atlas-levels) :is(b, strong) {font-weight: var(--er-fw-bold);}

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
		@media (prefers-reduced-motion: reduce) {.er-site-atlas-levels > div::after {transition: none;}}

		/* THIS ENTRY: the visitor's level below the tiles, then the bar in the sidebar */
		.er-te-level {margin: var(--er-para-gap) 0 16px;}
		.er-te-here {margin: 10px 0 0;}
		@media (min-width: 960px) {.er-te-here {display: none;}}
		.er-te-bar {display: block; height: 6px; margin: 8px 0; border-radius: 3px; background: var(--color-5); overflow: hidden;}
		body.dark-mode .er-te-bar {background: var(--color-3);}
		.er-te-bar i {display: block; height: 100%; width: 0; border-radius: 3px; background: var(--color-1);}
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
		'places'  => wp_list_pluck( er_site_atlas_items(), 'i' ), // for the level: every entry
		'journey' => home_url( ER_SITE_ATLAS_PAGE ),
		'texts'   => array_intersect_key( er_site_atlas_texts(), array_flip( array( 'teNext', 'teAllRead', 'nextLeft', 'nextLast', 'tileMore', 'journey', 'levels', 'lvAt1', 'lvAtN', 'lvHereAt', 'lvLegend' ) ) ),
	);
	?>
	<script id="er-site-atlas-this-entry-js">
	(function () {
		var CFG = <?php echo wp_json_encode( $cfg ); ?>, T = CFG.texts, LIB = erSiteAtlasLib;
		var seen = new Set(LIB.load(CFG.list));
		function read(id) { return seen.has(id); }
		function all(sel, fn) { document.querySelectorAll(sel).forEach(fn); }
		function link(url, text) { var a = document.createElement('a'); a.href = url; a.textContent = text; return a; }
		var ids = CFG.members.map(function (m) { return m[0]; }), n = ids.filter(read).length;
		var next = CFG.members[ids.indexOf(LIB.next(ids, CFG.self, read))]; // undefined: all read
		var done = CFG.places.filter(read).length, total = CFG.places.length;

		all('.er-te-count', function (e) { e.textContent = n; });
		// Sidebar
		all('.er-te-bar i', function (e) { e.style.width = 100 * n / ids.length + '%'; });
		all('.er-te-next', function (e) { if (next) e.append(T.teNext + ' ', link(next[2], next[1])); else e.textContent = T.teAllRead; });
		all('.er-te-journey', function (e) { e.hidden = false; });
		// Tile Read this next
		all('.er-te-tile-next', function (e) { e.replaceChildren(next ? link(next[2], next[1]) : T.teAllRead); });
		all('.er-te-tile-left', function (e) {
			var left = ids.length - n, more = T.tileMore.split('%s');
			if (next) e.replaceChildren(LIB.bold(left === 1 ? T.nextLast : T.nextLeft.replace('%d', left - 1)));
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
//     "6 links" after an entry shows its Links Here and Links Out; the last line leads to the
//     constellation's own page. All cards are folded except the one with the entry of the card Read this
//     next: "Continue here: 1 entry left" above its name, the entry marked "next". Built into the page;
//     without JavaScript it shows every type.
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
// [er_site_atlas_qr_code]
//     Where the QR code appears: place it in the editor (e.g. right below the buttons; for
//     right or centred, put the Shortcode block in a Row group and set its justification).
//     Without it, the code appears right below the QR button's own Buttons block.
//
// Buttons: any Button block linking to #site-atlas-new (random unread place),
// #site-atlas-link (copy the personal link) or #site-atlas-qr (show / hide the QR code).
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
// $compact: This Entry, only the stops on small screens.
function er_site_atlas_levels( $compact = false ) {
	$t     = er_site_atlas_texts();
	$stops = '';
	foreach ( $t['levels'] as $i => $name ) {
		$at     = $t['levelsAt'][ $i ] ?? 0; // 0: the last level, every entry
		$from   = $at ? ( 1 === $at ? $t['lvAt1'] : sprintf( $t['lvAtN'], $at ) ) : $t['lvAtAll'];
		$stops .= '<div role="listitem"><strong>' . esc_html( $name ) . '</strong><span>' . preg_replace( '/\d+/', '<b>$0</b>', esc_html( $from ) ) . '</span>'
			. ( $i ? '' : '<span class="er-site-atlas-goon">&nbsp;</span>' ) . '</div>';
	}
	return '<div class="er-site-atlas-levels' . ( $compact ? ' is-compact' : '' ) . '" role="list">' . $stops . '</div>';
}
add_shortcode( 'er_site_atlas_levels', function () {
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
				$rows .= '<li data-id="' . (int) $p['i'] . '"><a href="' . esc_url( $p['u'] ) . '">' . esc_html( $p['t'] ) . '</a>'
					. ( $n ? '<button type="button" aria-expanded="false">' . esc_html( 1 === $n ? $t['link1'] : sprintf( $t['linkN'], $n ) ) . '</button>' : '' ) . '</li>';
			}
			$page    = $pages[ $type . '|' . $topic ] ?? '';
			$cards[] = '<details class="er-site-atlas-topic card-highlight" data-topic="' . esc_attr( $topic ) . '"><summary><span class="er-site-atlas-name">' . esc_html( $topic ) . '</span>'
				. '<span class="er-site-atlas-count">' . sprintf( esc_html( $t['topicRead'] ), '<b>0</b>', '<b>' . count( $places ) . '</b>' ) . '</span><span class="er-site-atlas-bar"></span></summary><ul>' . $rows . '</ul>'
				. ( $page ? '<p>' . sprintf( esc_html( $t['topicPage'] ), '<a href="' . esc_url( $page ) . '">' . esc_html( $topic ) . ' →</a>' ) . '</p>' : '' ) . '</details>';
		}
		$cols = '';
		for ( $left = 3; $left; $left-- ) {
			$cols .= '<div>' . implode( '', array_splice( $cards, 0, (int) ceil( count( $cards ) / $left ) ) ) . '</div>';
		}
		$panels .= '<div class="er-site-atlas-cols" id="er-site-atlas-' . esc_attr( $type ) . '" role="tabpanel" aria-label="' . esc_attr( $names[0] ) . '"' . ( $first ? '' : ' hidden' ) . '>' . $cols . '</div>';
	}
	return '<div class="er-site-atlas-constellations"><div class="er-site-atlas-types wp-block-tab-list" role="tablist">' . $tabs . '</div>' . $panels . '</div>';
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

add_shortcode( 'er_site_atlas_qr_code', function () {
	er_site_atlas_mark();
	return '<div class="er-site-atlas-qrcode"></div>';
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

		/* CONSTELLATIONS: the type buttons (the site's pills: Eric Companion CSS B2), then the cards (card-highlight) */
		.er-site-atlas-types {display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: var(--er-para-gap);}
		:is(.er-site-atlas-types, .er-site-atlas-count) b {font-weight: var(--er-fw-bold);}
		.er-site-atlas-types button:not([aria-selected="true"]) b:first-child {color: var(--er-purple);}
		.er-site-atlas-cols:not([hidden]) {display: flex; align-items: flex-start; gap: var(--er-para-gap);}
		.er-site-atlas-cols > div {flex: 1 1 0; min-width: 0;}
		.er-site-atlas-topic {--er-list-indent: 0px; margin-bottom: var(--er-para-gap);} /* the site's list indent: none here, the marks stand under the name */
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
		.er-site-atlas-bar {grid-column: 1 / -1; height: 7px; border-radius: 4px; background: linear-gradient(to right, var(--color-1) calc(var(--site-atlas-read) * 100%), var(--site-atlas-line) 0); transition: --site-atlas-read 0.8s ease;}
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
		.er-site-atlas-linked .er-quote-mark {display: inline-block;} /* on one line: the ring stands after the name */
		@media (max-width: 959px) {.er-site-atlas-cols:not([hidden]) {display: block;}}

		.er-site-atlas-link {display: block; width: 100%; font-size: var(--er-fs-sm);}
		.er-site-atlas-qrcode:has(svg) {margin-top: 16px; width: 220px; padding: 10px; background: #fff; border-radius: 10px;}
		.er-site-atlas-qrcode:empty {display: none;} /* until it shows something: no space, no gap, even inside a Row */
		.er-site-atlas-qrcode svg {display: block; width: 100%; height: auto;}
		.er-site-atlas-qrcode .er-site-atlas-link {margin-top: 16px;}
		@media (prefers-reduced-motion: reduce) {.er-site-atlas-discs .counter-card::before, .er-site-atlas-bar {transition: none;}}
	</style>
	<noscript><style id="er-site-atlas-noscript-css">
		/* Without JavaScript: the constellations of every type, one type below the other; no numbers, no links lists */
		.er-site-atlas-types, .er-site-atlas-topic li button, .er-site-atlas-count, .er-site-atlas-bar {display: none;}
		.er-site-atlas-cols, .er-site-atlas-cols:not([hidden]) {display: block;}
		.er-site-atlas-cols::before {content: attr(aria-label); display: block; margin-bottom: 10px; font-weight: var(--er-fw-bold);}
	</style></noscript>
	<?php
} );

add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	$cfg = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'self' => er_site_atlas_place(), 'list' => er_site_atlas_list_name(), 'link' => er_site_atlas_link_name(), 'types' => array_map( function ( $t ) { return strtolower( $t[0] ); }, er_site_atlas_types() ), 'texts' => er_site_atlas_texts() ); // self: this page, if it is a place
	?>
	<script id="er-site-atlas-journey-js">
	<?php echo er_site_atlas_js_lib(); ?>
	window.erSiteAtlas = <?php echo wp_json_encode( $cfg ); ?>;
	(function () {
		var CFG = window.erSiteAtlas || {};
		var T = CFG.texts || {};
		var LIST = CFG.list, LINK = CFG.link; // the browser list's name, the personal link code's name
		var TYPES = CFG.types; // type => its live value (data-site-atlas-stat): page => pages, my-quotes => quotes …
		var items = [], byId = {}, seen = {}, links = {}, here = {};
		var explorers = 0, week = 0, countries = [];
		var upNext = null; // the card Read this next: its entry (id) and constellation (type, name, entries left)

		// The building blocks are optional: each part only runs where its block is on the page
		var L = document.querySelector('.er-site-atlas-levels');
		var S = document.querySelector('.er-site-atlas-constellations');
		var Q = document.querySelector('.er-site-atlas-qrcode');
		var C = document.querySelectorAll('.er-site-atlas-countries');
		var first = document.querySelector('.er-site-atlas-levels, .er-site-atlas-constellations, .er-site-atlas-countries, .er-site-atlas-qrcode, [data-site-atlas-stat]');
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
		function label(btn) {
			if (!btn.__label) btn.__label = btn.textContent;
			return btn.__label;
		}
		function flash(btn, text) {
			label(btn);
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
		// The link, made on the first click (Copy Personal Link / Show QR Code) with the places read so far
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
		// Constellations: one per type and term (Personal pages and Personal quotes are two), their entries by title, as on the cards
		function constellations() {
			var map = {};
			items.forEach(function (it) {
				if (it.n) return; // no topic of its own: no card either
				it.g.forEach(function (g) {
					var k = it.y + '|' + g;
					(map[k] = map[k] || { type: it.y, name: g, url: links[k], quote: it.y === 'my-quotes', list: [] }).list.push(it);
				});
			});
			return Object.keys(map).map(function (k) {
				var t = map[k];
				t.list.sort(byTitle);
				t.read = t.list.filter(function (it) { return seen[it.i]; }).length;
				t.left = t.list.length - t.read;
				return t;
			});
		}
		// A constellation name links to the constellation's own page; a quote constellation carries the quote ring
		function constellationPart(t) { return { a: [t.url || '', t.name], q: t.quote }; }
		// The entry the visitor comes from: the page with the link to this one (the browser tells it), if it is an entry
		function cameFrom() {
			var url;
			try { url = new URL(document.referrer); } catch (e) { return null; } // opened directly
			return url.origin === location.origin && items.filter(function (it) { return it.u === url.pathname; })[0] || null;
		}
		function achievements(c) {
			var lv = levelCard(c), all = constellations(), done = 0, fav = null, near = null;
			all.forEach(function (t) {
				if (!t.left) done++;
				if (t.read && (!fav || t.read > fav.read || (t.read === fav.read && t.left < fav.left))) fav = t;
				if (t.left && (!near || (t.read > 0) > (near.read > 0) || ((t.read > 0) === (near.read > 0) && t.left < near.left))) near = t;
			});
			// To continue with: the constellation of the entry the visitor comes from, with the same next unread entry as on its
			// card This Entry. My Pages has none: the next unread page of all, in its constellation. If nothing is left there,
			// or without such an entry: the constellation closest to done
			var from = cameFrom(), page = from && !from.g.length && items.filter(function (it) { return it.y === 'page' && it.g.length && !seen[it.i]; }).sort(byTitle)[0];
			var at = page || from, own = at && all.filter(function (t) { return t.left && t.type === at.y && t.name === at.g[0]; })[0];
			if (own) near = own;
			var next = page || (near ? byId[erSiteAtlasLib.next(near.list.map(function (it) { return it.i; }), own ? from.i : CFG.self, function (id) { return seen[id]; })] : null);
			upNext = next && { id: next.i, type: near.type, name: near.name, left: near.left };
			return {
				level: lv[0], 'level-note': lv[1],
				completed: T.doneOf.replace('%1$s', done).replace('%2$s', all.length), 'completed-note': done ? (done === 1 ? T.done1 : T.doneN) : T.done0,
				favourite: fav ? [constellationPart(fav)] : '—', 'favourite-note': fav ? T.favRead.replace('%1$d', fav.read).replace('%2$d', fav.list.length) : T.favNone,
				next: near ? [{ a: [next.u, next.t] }] : '✓',
				'next-note': near ? [(near.left === 1 ? T.nextLast : T.nextLeft.replace('%d', near.left - 1)) + ' ', constellationPart(near)] : T.nextNone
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
				// A value is a text, or a list of parts: texts (their numbers bold), { strong: name }, { a: [href, text] }
				(Array.isArray(v) ? v : [v]).forEach(function (part) {
					var node;
					if (part.strong) { node = document.createElement('strong'); node.textContent = part.strong; }
					else if (part.a) {
						node = document.createElement(part.a[0] ? 'a' : 'span');
						if (part.a[0]) node.href = part.a[0];
						node.textContent = part.a[1];
						if (part.q) node.className = 'er-quote-mark'; // the quote ring (Eric Companion CSS)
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
		// The read marks, each card's count and bar, then the card to continue with: open, labelled, its next entry marked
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
			var next = upNext && S.querySelector('#er-site-atlas-' + upNext.type + ' [data-topic="' + CSS.escape(upNext.name) + '"] li[data-id="' + upNext.id + '"]');
			if (!next) return; // everything read (or not in this copy of the page)
			var card = next.closest('.er-site-atlas-topic'), goOn = document.createElement('span'), mark = document.createElement('em');
			goOn.className = 'er-site-atlas-goon';
			goOn.append(erSiteAtlasLib.bold(upNext.left === 1 ? T.goOn1 : T.goOnN.replace('%d', upNext.left)));
			card.querySelector('summary').prepend(goOn);
			mark.textContent = T.nextRead;
			next.firstElementChild.after(mark);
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
				box = document.createElement('div');
				box.className = 'er-site-atlas-linked';
				[[T.linksHere, here[li.dataset.id]], [T.linksOut, byId[li.dataset.id].o]].forEach(function (part) {
					if (!part[1]) return;
					var line = document.createElement('div'), name = document.createElement('b');
					name.textContent = part[0];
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

		// ---- Buttons: any link or button block pointing to #site-atlas-new, #site-atlas-link or #site-atlas-qr ----
		function somewhereNew(btn) {
			var open = items.filter(function (it) { return !seen[it.i]; });
			if (!open.length) { flash(btn, T.everywhere); return; }
			location.href = open[Math.floor(Math.random() * open.length)].u;
		}
		// Where the QR code (or the link to copy by hand) appears: the [er_site_atlas_qr_code] block, placed
		// in the editor. Without one, right below the button's own Buttons block.
		function spot(btn) {
			if (!Q) {
				Q = document.createElement('div');
				Q.className = 'er-site-atlas-qrcode';
				(btn.closest('.wp-block-buttons') || btn).after(Q);
			}
			return Q;
		}
		// Copies the link; only if the browser refuses, the link is shown below for copying by hand
		// The first time the link is still being made while the click is handled; Safari only copies
		// within the click itself, so the text goes to the clipboard as a promise (ClipboardItem).
		function copyLink(btn) {
			var url = link();
			var done = function () { flash(btn, T.copied); };
			var failed = function () { flash(btn, T.linkFailed); };
			var byHand = function (u) {
				var box = spot(btn);
				box.textContent = '';
				var out = document.createElement('input');
				out.type = 'text'; out.readOnly = true; out.className = 'er-site-atlas-link'; out.value = u;
				out.setAttribute('aria-label', T.linkLabel);
				box.appendChild(out);
				out.select();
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
		// On / off: shows the QR code below the buttons, the button switches to "Hide"
		var qrLoading = null;
		function showQr(btn) {
			var box = spot(btn);
			label(btn);
			if (box.querySelector('svg')) {
				box.textContent = '';
				btn.textContent = btn.__label;
				btn.setAttribute('aria-expanded', 'false');
				return;
			}
			if (!qrLoading) {
				qrLoading = new Promise(function (ok, fail) {
					var s = document.createElement('script');
					s.src = CFG.ajax + '?action=er_site_atlas_qr';
					s.onload = ok; s.onerror = fail;
					document.head.appendChild(s);
				});
			}
			qrLoading.then(link).then(function (url) {
				var q = window.qrcode(0, 'L');
				q.addData(url);
				q.make();
				box.innerHTML = q.createSvgTag({ cellSize: 4, margin: 2, scalable: true, alt: T.qrAlt });
				clearTimeout(btn.__timer);
				btn.textContent = T.hideQr;
				btn.setAttribute('aria-expanded', 'true');
				live.textContent = T.qrShown;
			}, function () { qrLoading = null; flash(btn, T.qrFailed); });
		}
		document.addEventListener('click', function (e) {
			var a = e.target.closest && e.target.closest('a[href$="#site-atlas-new"], a[href$="#site-atlas-link"], a[href$="#site-atlas-qr"]');
			if (!a) return;
			e.preventDefault();
			if (!items.length) return;
			var h = a.getAttribute('href');
			if (/#site-atlas-new$/.test(h)) somewhereNew(a);
			else if (/#site-atlas-link$/.test(h)) copyLink(a);
			else showQr(a);
		});

		// ---- Start ----
		function start(data) {
			items = data.items || [];
			links = data.links || {};
			explorers = data.explorers || 0;
			week = data.week || 0;
			countries = data.countries || [];
			items.forEach(function (it) { byId[it.i] = it; });
			items.forEach(function (it) { (it.o || []).forEach(function (id) { (here[id] = here[id] || []).push(it.i); }); }); // Links Here: the other direction of Links Out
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
				var b = e.target.closest('button');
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

// ======================================
// QR CODE LIBRARY (third-party, minified: do not edit)
// ======================================
// QR code generator, only loaded when a visitor asks for the QR code.
// qrcode-generator 2.0.4, (c) 2009 Kazuhiko Arase, MIT licence (minified).
function er_site_atlas_qr() {
	header( 'Content-Type: application/javascript; charset=utf-8' );
	header( 'Cache-Control: public, max-age=2592000' );
	header_remove( 'Expires' );
	header_remove( 'Pragma' );
	echo <<<'JS'
var qrcode=function(){var t=function(t,r){var e=t,n=g[r],o=null,i=0,a=null,u=[],f={},c=function(t,r){o=function(t){for(var r=new Array(t),e=0;e<t;e+=1){r[e]=new Array(t);for(var n=0;n<t;n+=1)r[e][n]=null}return r}(i=4*e+17),l(0,0),l(i-7,0),l(0,i-7),s(),h(),d(t,r),e>=7&&v(t),null==a&&(a=p(e,n,u)),w(a,r)},l=function(t,r){for(var e=-1;e<=7;e+=1)if(!(t+e<=-1||i<=t+e))for(var n=-1;n<=7;n+=1)r+n<=-1||i<=r+n||(o[t+e][r+n]=0<=e&&e<=6&&(0==n||6==n)||0<=n&&n<=6&&(0==e||6==e)||2<=e&&e<=4&&2<=n&&n<=4)},h=function(){for(var t=8;t<i-8;t+=1)null==o[t][6]&&(o[t][6]=t%2==0);for(var r=8;r<i-8;r+=1)null==o[6][r]&&(o[6][r]=r%2==0)},s=function(){for(var t=B.getPatternPosition(e),r=0;r<t.length;r+=1)for(var n=0;n<t.length;n+=1){var i=t[r],a=t[n];if(null==o[i][a])for(var u=-2;u<=2;u+=1)for(var f=-2;f<=2;f+=1)o[i+u][a+f]=-2==u||2==u||-2==f||2==f||0==u&&0==f}},v=function(t){for(var r=B.getBCHTypeNumber(e),n=0;n<18;n+=1){var a=!t&&1==(r>>n&1);o[Math.floor(n/3)][n%3+i-8-3]=a}for(n=0;n<18;n+=1){a=!t&&1==(r>>n&1);o[n%3+i-8-3][Math.floor(n/3)]=a}},d=function(t,r){for(var e=n<<3|r,a=B.getBCHTypeInfo(e),u=0;u<15;u+=1){var f=!t&&1==(a>>u&1);u<6?o[u][8]=f:u<8?o[u+1][8]=f:o[i-15+u][8]=f}for(u=0;u<15;u+=1){f=!t&&1==(a>>u&1);u<8?o[8][i-u-1]=f:u<9?o[8][15-u-1+1]=f:o[8][15-u-1]=f}o[i-8][8]=!t},w=function(t,r){for(var e=-1,n=i-1,a=7,u=0,f=B.getMaskFunction(r),c=i-1;c>0;c-=2)for(6==c&&(c-=1);;){for(var g=0;g<2;g+=1)if(null==o[n][c-g]){var l=!1;u<t.length&&(l=1==(t[u]>>>a&1)),f(n,c-g)&&(l=!l),o[n][c-g]=l,-1==(a-=1)&&(u+=1,a=7)}if((n+=e)<0||i<=n){n-=e,e=-e;break}}},p=function(t,r,e){for(var n=A.getRSBlocks(t,r),o=b(),i=0;i<e.length;i+=1){var a=e[i];o.put(a.getMode(),4),o.put(a.getLength(),B.getLengthInBits(a.getMode(),t)),a.write(o)}var u=0;for(i=0;i<n.length;i+=1)u+=n[i].dataCount;if(o.getLengthInBits()>8*u)throw"code length overflow. ("+o.getLengthInBits()+">"+8*u+")";for(o.getLengthInBits()+4<=8*u&&o.put(0,4);o.getLengthInBits()%8!=0;)o.putBit(!1);for(;!(o.getLengthInBits()>=8*u||(o.put(236,8),o.getLengthInBits()>=8*u));)o.put(17,8);return function(t,r){for(var e=0,n=0,o=0,i=new Array(r.length),a=new Array(r.length),u=0;u<r.length;u+=1){var f=r[u].dataCount,c=r[u].totalCount-f;n=Math.max(n,f),o=Math.max(o,c),i[u]=new Array(f);for(var g=0;g<i[u].length;g+=1)i[u][g]=255&t.getBuffer()[g+e];e+=f;var l=B.getErrorCorrectPolynomial(c),h=k(i[u],l.getLength()-1).mod(l);for(a[u]=new Array(l.getLength()-1),g=0;g<a[u].length;g+=1){var s=g+h.getLength()-a[u].length;a[u][g]=s>=0?h.getAt(s):0}}var v=0;for(g=0;g<r.length;g+=1)v+=r[g].totalCount;var d=new Array(v),w=0;for(g=0;g<n;g+=1)for(u=0;u<r.length;u+=1)g<i[u].length&&(d[w]=i[u][g],w+=1);for(g=0;g<o;g+=1)for(u=0;u<r.length;u+=1)g<a[u].length&&(d[w]=a[u][g],w+=1);return d}(o,n)};f.addData=function(t,r){var e=null;switch(r=r||"Byte"){case"Numeric":e=M(t);break;case"Alphanumeric":e=x(t);break;case"Byte":e=m(t);break;case"Kanji":e=L(t);break;default:throw"mode:"+r}u.push(e),a=null},f.isDark=function(t,r){if(t<0||i<=t||r<0||i<=r)throw t+","+r;return o[t][r]},f.getModuleCount=function(){return i},f.make=function(){if(e<1){for(var t=1;t<40;t++){for(var r=A.getRSBlocks(t,n),o=b(),i=0;i<u.length;i++){var a=u[i];o.put(a.getMode(),4),o.put(a.getLength(),B.getLengthInBits(a.getMode(),t)),a.write(o)}var g=0;for(i=0;i<r.length;i++)g+=r[i].dataCount;if(o.getLengthInBits()<=8*g)break}e=t}c(!1,function(){for(var t=0,r=0,e=0;e<8;e+=1){c(!0,e);var n=B.getLostPoint(f);(0==e||t>n)&&(t=n,r=e)}return r}())},f.createTableTag=function(t,r){t=t||2;var e="";e+='<table style="',e+=" border-width: 0px; border-style: none;",e+=" border-collapse: collapse;",e+=" padding: 0px; margin: "+(r=void 0===r?4*t:r)+"px;",e+='">',e+="<tbody>";for(var n=0;n<f.getModuleCount();n+=1){e+="<tr>";for(var o=0;o<f.getModuleCount();o+=1)e+='<td style="',e+=" border-width: 0px; border-style: none;",e+=" border-collapse: collapse;",e+=" padding: 0px; margin: 0px;",e+=" width: "+t+"px;",e+=" height: "+t+"px;",e+=" background-color: ",e+=f.isDark(n,o)?"#000000":"#ffffff",e+=";",e+='"/>';e+="</tr>"}return e+="</tbody>",e+="</table>"},f.createSvgTag=function(t,r,e,n){var o={};"object"==typeof arguments[0]&&(t=(o=arguments[0]).cellSize,r=o.margin,e=o.alt,n=o.title),t=t||2,r=void 0===r?4*t:r,(e="string"==typeof e?{text:e}:e||{}).text=e.text||null,e.id=e.text?e.id||"qrcode-description":null,(n="string"==typeof n?{text:n}:n||{}).text=n.text||null,n.id=n.text?n.id||"qrcode-title":null;var i,a,u,c,g=f.getModuleCount()*t+2*r,l="";for(c="l"+t+",0 0,"+t+" -"+t+",0 0,-"+t+"z ",l+='<svg version="1.1" xmlns="http://www.w3.org/2000/svg"',l+=o.scalable?"":' width="'+g+'px" height="'+g+'px"',l+=' viewBox="0 0 '+g+" "+g+'" ',l+=' preserveAspectRatio="xMinYMin meet"',l+=n.text||e.text?' role="img" aria-labelledby="'+y([n.id,e.id].join(" ").trim())+'"':"",l+=">",l+=n.text?'<title id="'+y(n.id)+'">'+y(n.text)+"</title>":"",l+=e.text?'<description id="'+y(e.id)+'">'+y(e.text)+"</description>":"",l+='<rect width="100%" height="100%" fill="white" cx="0" cy="0"/>',l+='<path d="',a=0;a<f.getModuleCount();a+=1)for(u=a*t+r,i=0;i<f.getModuleCount();i+=1)f.isDark(a,i)&&(l+="M"+(i*t+r)+","+u+c);return l+='" stroke="transparent" fill="black"/>',l+="</svg>"},f.createDataURL=function(t,r){t=t||2,r=void 0===r?4*t:r;var e=f.getModuleCount()*t+2*r,n=r,o=e-r;return I(e,e,function(r,e){if(n<=r&&r<o&&n<=e&&e<o){var i=Math.floor((r-n)/t),a=Math.floor((e-n)/t);return f.isDark(a,i)?0:1}return 1})},f.createImgTag=function(t,r,e){t=t||2,r=void 0===r?4*t:r;var n=f.getModuleCount()*t+2*r,o="";return o+="<img",o+=' src="',o+=f.createDataURL(t,r),o+='"',o+=' width="',o+=n,o+='"',o+=' height="',o+=n,o+='"',e&&(o+=' alt="',o+=y(e),o+='"'),o+="/>"};var y=function(t){for(var r="",e=0;e<t.length;e+=1){var n=t.charAt(e);switch(n){case"<":r+="&lt;";break;case">":r+="&gt;";break;case"&":r+="&amp;";break;case'"':r+="&quot;";break;default:r+=n}}return r};return f.createASCII=function(t,r){if((t=t||1)<2)return function(t){t=void 0===t?2:t;var r,e,n,o,i,a=1*f.getModuleCount()+2*t,u=t,c=a-t,g={"██":"█","█ ":"▀"," █":"▄","  ":" "},l={"██":"▀","█ ":"▀"," █":" ","  ":" "},h="";for(r=0;r<a;r+=2){for(n=Math.floor((r-u)/1),o=Math.floor((r+1-u)/1),e=0;e<a;e+=1)i="█",u<=e&&e<c&&u<=r&&r<c&&f.isDark(n,Math.floor((e-u)/1))&&(i=" "),u<=e&&e<c&&u<=r+1&&r+1<c&&f.isDark(o,Math.floor((e-u)/1))?i+=" ":i+="█",h+=t<1&&r+1>=c?l[i]:g[i];h+="\n"}return a%2&&t>0?h.substring(0,h.length-a-1)+Array(a+1).join("▀"):h.substring(0,h.length-1)}(r);t-=1,r=void 0===r?2*t:r;var e,n,o,i,a=f.getModuleCount()*t+2*r,u=r,c=a-r,g=Array(t+1).join("██"),l=Array(t+1).join("  "),h="",s="";for(e=0;e<a;e+=1){for(o=Math.floor((e-u)/t),s="",n=0;n<a;n+=1)i=1,u<=n&&n<c&&u<=e&&e<c&&f.isDark(o,Math.floor((n-u)/t))&&(i=0),s+=i?g:l;for(o=0;o<t;o+=1)h+=s+"\n"}return h.substring(0,h.length-1)},f.renderTo2dContext=function(t,r){r=r||2;for(var e=f.getModuleCount(),n=0;n<e;n++)for(var o=0;o<e;o++)t.fillStyle=f.isDark(n,o)?"black":"white",t.fillRect(o*r,n*r,r,r)},f};t.stringToBytes=(t.stringToBytesFuncs={default:function(t){for(var r=[],e=0;e<t.length;e+=1){var n=t.charCodeAt(e);r.push(255&n)}return r}}).default,t.createStringToBytes=function(t,r){var e=function(){for(var e=S(t),n=function(){var t=e.read();if(-1==t)throw"eof";return t},o=0,i={};;){var a=e.read();if(-1==a)break;var u=n(),f=n()<<8|n();i[String.fromCharCode(a<<8|u)]=f,o+=1}if(o!=r)throw o+" != "+r;return i}(),n="?".charCodeAt(0);return function(t){for(var r=[],o=0;o<t.length;o+=1){var i=t.charCodeAt(o);if(i<128)r.push(i);else{var a=e[t.charAt(o)];"number"==typeof a?(255&a)==a?r.push(a):(r.push(a>>>8),r.push(255&a)):r.push(n)}}return r}};var r,e,n,o,i,a=1,u=2,f=4,c=8,g={L:1,M:0,Q:3,H:2},l=0,h=1,s=2,v=3,d=4,w=5,p=6,y=7,B=(r=[[],[6,18],[6,22],[6,26],[6,30],[6,34],[6,22,38],[6,24,42],[6,26,46],[6,28,50],[6,30,54],[6,32,58],[6,34,62],[6,26,46,66],[6,26,48,70],[6,26,50,74],[6,30,54,78],[6,30,56,82],[6,30,58,86],[6,34,62,90],[6,28,50,72,94],[6,26,50,74,98],[6,30,54,78,102],[6,28,54,80,106],[6,32,58,84,110],[6,30,58,86,114],[6,34,62,90,118],[6,26,50,74,98,122],[6,30,54,78,102,126],[6,26,52,78,104,130],[6,30,56,82,108,134],[6,34,60,86,112,138],[6,30,58,86,114,142],[6,34,62,90,118,146],[6,30,54,78,102,126,150],[6,24,50,76,102,128,154],[6,28,54,80,106,132,158],[6,32,58,84,110,136,162],[6,26,54,82,110,138,166],[6,30,58,86,114,142,170]],e=1335,n=7973,i=function(t){for(var r=0;0!=t;)r+=1,t>>>=1;return r},(o={}).getBCHTypeInfo=function(t){for(var r=t<<10;i(r)-i(e)>=0;)r^=e<<i(r)-i(e);return 21522^(t<<10|r)},o.getBCHTypeNumber=function(t){for(var r=t<<12;i(r)-i(n)>=0;)r^=n<<i(r)-i(n);return t<<12|r},o.getPatternPosition=function(t){return r[t-1]},o.getMaskFunction=function(t){switch(t){case l:return function(t,r){return(t+r)%2==0};case h:return function(t,r){return t%2==0};case s:return function(t,r){return r%3==0};case v:return function(t,r){return(t+r)%3==0};case d:return function(t,r){return(Math.floor(t/2)+Math.floor(r/3))%2==0};case w:return function(t,r){return t*r%2+t*r%3==0};case p:return function(t,r){return(t*r%2+t*r%3)%2==0};case y:return function(t,r){return(t*r%3+(t+r)%2)%2==0};default:throw"bad maskPattern:"+t}},o.getErrorCorrectPolynomial=function(t){for(var r=k([1],0),e=0;e<t;e+=1)r=r.multiply(k([1,C.gexp(e)],0));return r},o.getLengthInBits=function(t,r){if(1<=r&&r<10)switch(t){case a:return 10;case u:return 9;case f:case c:return 8;default:throw"mode:"+t}else if(r<27)switch(t){case a:return 12;case u:return 11;case f:return 16;case c:return 10;default:throw"mode:"+t}else{if(!(r<41))throw"type:"+r;switch(t){case a:return 14;case u:return 13;case f:return 16;case c:return 12;default:throw"mode:"+t}}},o.getLostPoint=function(t){for(var r=t.getModuleCount(),e=0,n=0;n<r;n+=1)for(var o=0;o<r;o+=1){for(var i=0,a=t.isDark(n,o),u=-1;u<=1;u+=1)if(!(n+u<0||r<=n+u))for(var f=-1;f<=1;f+=1)o+f<0||r<=o+f||0==u&&0==f||a==t.isDark(n+u,o+f)&&(i+=1);i>5&&(e+=3+i-5)}for(n=0;n<r-1;n+=1)for(o=0;o<r-1;o+=1){var c=0;t.isDark(n,o)&&(c+=1),t.isDark(n+1,o)&&(c+=1),t.isDark(n,o+1)&&(c+=1),t.isDark(n+1,o+1)&&(c+=1),0!=c&&4!=c||(e+=3)}for(n=0;n<r;n+=1)for(o=0;o<r-6;o+=1)t.isDark(n,o)&&!t.isDark(n,o+1)&&t.isDark(n,o+2)&&t.isDark(n,o+3)&&t.isDark(n,o+4)&&!t.isDark(n,o+5)&&t.isDark(n,o+6)&&(e+=40);for(o=0;o<r;o+=1)for(n=0;n<r-6;n+=1)t.isDark(n,o)&&!t.isDark(n+1,o)&&t.isDark(n+2,o)&&t.isDark(n+3,o)&&t.isDark(n+4,o)&&!t.isDark(n+5,o)&&t.isDark(n+6,o)&&(e+=40);var g=0;for(o=0;o<r;o+=1)for(n=0;n<r;n+=1)t.isDark(n,o)&&(g+=1);return e+=Math.abs(100*g/r/r-50)/5*10},o),C=function(){for(var t=new Array(256),r=new Array(256),e=0;e<8;e+=1)t[e]=1<<e;for(e=8;e<256;e+=1)t[e]=t[e-4]^t[e-5]^t[e-6]^t[e-8];for(e=0;e<255;e+=1)r[t[e]]=e;var n={glog:function(t){if(t<1)throw"glog("+t+")";return r[t]},gexp:function(r){for(;r<0;)r+=255;for(;r>=256;)r-=255;return t[r]}};return n}();function k(t,r){if(void 0===t.length)throw t.length+"/"+r;var e=function(){for(var e=0;e<t.length&&0==t[e];)e+=1;for(var n=new Array(t.length-e+r),o=0;o<t.length-e;o+=1)n[o]=t[o+e];return n}(),n={getAt:function(t){return e[t]},getLength:function(){return e.length},multiply:function(t){for(var r=new Array(n.getLength()+t.getLength()-1),e=0;e<n.getLength();e+=1)for(var o=0;o<t.getLength();o+=1)r[e+o]^=C.gexp(C.glog(n.getAt(e))+C.glog(t.getAt(o)));return k(r,0)},mod:function(t){if(n.getLength()-t.getLength()<0)return n;for(var r=C.glog(n.getAt(0))-C.glog(t.getAt(0)),e=new Array(n.getLength()),o=0;o<n.getLength();o+=1)e[o]=n.getAt(o);for(o=0;o<t.getLength();o+=1)e[o]^=C.gexp(C.glog(t.getAt(o))+r);return k(e,0).mod(t)}};return n}var A=function(){var t=[[1,26,19],[1,26,16],[1,26,13],[1,26,9],[1,44,34],[1,44,28],[1,44,22],[1,44,16],[1,70,55],[1,70,44],[2,35,17],[2,35,13],[1,100,80],[2,50,32],[2,50,24],[4,25,9],[1,134,108],[2,67,43],[2,33,15,2,34,16],[2,33,11,2,34,12],[2,86,68],[4,43,27],[4,43,19],[4,43,15],[2,98,78],[4,49,31],[2,32,14,4,33,15],[4,39,13,1,40,14],[2,121,97],[2,60,38,2,61,39],[4,40,18,2,41,19],[4,40,14,2,41,15],[2,146,116],[3,58,36,2,59,37],[4,36,16,4,37,17],[4,36,12,4,37,13],[2,86,68,2,87,69],[4,69,43,1,70,44],[6,43,19,2,44,20],[6,43,15,2,44,16],[4,101,81],[1,80,50,4,81,51],[4,50,22,4,51,23],[3,36,12,8,37,13],[2,116,92,2,117,93],[6,58,36,2,59,37],[4,46,20,6,47,21],[7,42,14,4,43,15],[4,133,107],[8,59,37,1,60,38],[8,44,20,4,45,21],[12,33,11,4,34,12],[3,145,115,1,146,116],[4,64,40,5,65,41],[11,36,16,5,37,17],[11,36,12,5,37,13],[5,109,87,1,110,88],[5,65,41,5,66,42],[5,54,24,7,55,25],[11,36,12,7,37,13],[5,122,98,1,123,99],[7,73,45,3,74,46],[15,43,19,2,44,20],[3,45,15,13,46,16],[1,135,107,5,136,108],[10,74,46,1,75,47],[1,50,22,15,51,23],[2,42,14,17,43,15],[5,150,120,1,151,121],[9,69,43,4,70,44],[17,50,22,1,51,23],[2,42,14,19,43,15],[3,141,113,4,142,114],[3,70,44,11,71,45],[17,47,21,4,48,22],[9,39,13,16,40,14],[3,135,107,5,136,108],[3,67,41,13,68,42],[15,54,24,5,55,25],[15,43,15,10,44,16],[4,144,116,4,145,117],[17,68,42],[17,50,22,6,51,23],[19,46,16,6,47,17],[2,139,111,7,140,112],[17,74,46],[7,54,24,16,55,25],[34,37,13],[4,151,121,5,152,122],[4,75,47,14,76,48],[11,54,24,14,55,25],[16,45,15,14,46,16],[6,147,117,4,148,118],[6,73,45,14,74,46],[11,54,24,16,55,25],[30,46,16,2,47,17],[8,132,106,4,133,107],[8,75,47,13,76,48],[7,54,24,22,55,25],[22,45,15,13,46,16],[10,142,114,2,143,115],[19,74,46,4,75,47],[28,50,22,6,51,23],[33,46,16,4,47,17],[8,152,122,4,153,123],[22,73,45,3,74,46],[8,53,23,26,54,24],[12,45,15,28,46,16],[3,147,117,10,148,118],[3,73,45,23,74,46],[4,54,24,31,55,25],[11,45,15,31,46,16],[7,146,116,7,147,117],[21,73,45,7,74,46],[1,53,23,37,54,24],[19,45,15,26,46,16],[5,145,115,10,146,116],[19,75,47,10,76,48],[15,54,24,25,55,25],[23,45,15,25,46,16],[13,145,115,3,146,116],[2,74,46,29,75,47],[42,54,24,1,55,25],[23,45,15,28,46,16],[17,145,115],[10,74,46,23,75,47],[10,54,24,35,55,25],[19,45,15,35,46,16],[17,145,115,1,146,116],[14,74,46,21,75,47],[29,54,24,19,55,25],[11,45,15,46,46,16],[13,145,115,6,146,116],[14,74,46,23,75,47],[44,54,24,7,55,25],[59,46,16,1,47,17],[12,151,121,7,152,122],[12,75,47,26,76,48],[39,54,24,14,55,25],[22,45,15,41,46,16],[6,151,121,14,152,122],[6,75,47,34,76,48],[46,54,24,10,55,25],[2,45,15,64,46,16],[17,152,122,4,153,123],[29,74,46,14,75,47],[49,54,24,10,55,25],[24,45,15,46,46,16],[4,152,122,18,153,123],[13,74,46,32,75,47],[48,54,24,14,55,25],[42,45,15,32,46,16],[20,147,117,4,148,118],[40,75,47,7,76,48],[43,54,24,22,55,25],[10,45,15,67,46,16],[19,148,118,6,149,119],[18,75,47,31,76,48],[34,54,24,34,55,25],[20,45,15,61,46,16]],r=function(t,r){var e={};return e.totalCount=t,e.dataCount=r,e},e={};return e.getRSBlocks=function(e,n){var o=function(r,e){switch(e){case g.L:return t[4*(r-1)+0];case g.M:return t[4*(r-1)+1];case g.Q:return t[4*(r-1)+2];case g.H:return t[4*(r-1)+3];default:return}}(e,n);if(void 0===o)throw"bad rs block @ typeNumber:"+e+"/errorCorrectionLevel:"+n;for(var i=o.length/3,a=[],u=0;u<i;u+=1)for(var f=o[3*u+0],c=o[3*u+1],l=o[3*u+2],h=0;h<f;h+=1)a.push(r(c,l));return a},e}(),b=function(){var t=[],r=0,e={getBuffer:function(){return t},getAt:function(r){var e=Math.floor(r/8);return 1==(t[e]>>>7-r%8&1)},put:function(t,r){for(var n=0;n<r;n+=1)e.putBit(1==(t>>>r-n-1&1))},getLengthInBits:function(){return r},putBit:function(e){var n=Math.floor(r/8);t.length<=n&&t.push(0),e&&(t[n]|=128>>>r%8),r+=1}};return e},M=function(t){var r=a,e=t,n={getMode:function(){return r},getLength:function(t){return e.length},write:function(t){for(var r=e,n=0;n+2<r.length;)t.put(o(r.substring(n,n+3)),10),n+=3;n<r.length&&(r.length-n==1?t.put(o(r.substring(n,n+1)),4):r.length-n==2&&t.put(o(r.substring(n,n+2)),7))}},o=function(t){for(var r=0,e=0;e<t.length;e+=1)r=10*r+i(t.charAt(e));return r},i=function(t){if("0"<=t&&t<="9")return t.charCodeAt(0)-"0".charCodeAt(0);throw"illegal char :"+t};return n},x=function(t){var r=u,e=t,n={getMode:function(){return r},getLength:function(t){return e.length},write:function(t){for(var r=e,n=0;n+1<r.length;)t.put(45*o(r.charAt(n))+o(r.charAt(n+1)),11),n+=2;n<r.length&&t.put(o(r.charAt(n)),6)}},o=function(t){if("0"<=t&&t<="9")return t.charCodeAt(0)-"0".charCodeAt(0);if("A"<=t&&t<="Z")return t.charCodeAt(0)-"A".charCodeAt(0)+10;switch(t){case" ":return 36;case"$":return 37;case"%":return 38;case"*":return 39;case"+":return 40;case"-":return 41;case".":return 42;case"/":return 43;case":":return 44;default:throw"illegal char :"+t}};return n},m=function(r){var e=f,n=t.stringToBytes(r),o={getMode:function(){return e},getLength:function(t){return n.length},write:function(t){for(var r=0;r<n.length;r+=1)t.put(n[r],8)}};return o},L=function(r){var e=c,n=t.stringToBytesFuncs.SJIS;if(!n)throw"sjis not supported.";!function(){var t=n("友");if(2!=t.length||38726!=(t[0]<<8|t[1]))throw"sjis not supported."}();var o=n(r),i={getMode:function(){return e},getLength:function(t){return~~(o.length/2)},write:function(t){for(var r=o,e=0;e+1<r.length;){var n=(255&r[e])<<8|255&r[e+1];if(33088<=n&&n<=40956)n-=33088;else{if(!(57408<=n&&n<=60351))throw"illegal char at "+(e+1)+"/"+n;n-=49472}n=192*(n>>>8&255)+(255&n),t.put(n,13),e+=2}if(e<r.length)throw"illegal char at "+(e+1)}};return i},D=function(){var t=[],r={writeByte:function(r){t.push(255&r)},writeShort:function(t){r.writeByte(t),r.writeByte(t>>>8)},writeBytes:function(t,e,n){e=e||0,n=n||t.length;for(var o=0;o<n;o+=1)r.writeByte(t[o+e])},writeString:function(t){for(var e=0;e<t.length;e+=1)r.writeByte(t.charCodeAt(e))},toByteArray:function(){return t},toString:function(){var r="";r+="[";for(var e=0;e<t.length;e+=1)e>0&&(r+=","),r+=t[e];return r+="]"}};return r},S=function(t){var r=t,e=0,n=0,o=0,i={read:function(){for(;o<8;){if(e>=r.length){if(0==o)return-1;throw"unexpected end of file./"+o}var t=r.charAt(e);if(e+=1,"="==t)return o=0,-1;t.match(/^\s$/)||(n=n<<6|a(t.charCodeAt(0)),o+=6)}var i=n>>>o-8&255;return o-=8,i}},a=function(t){if(65<=t&&t<=90)return t-65;if(97<=t&&t<=122)return t-97+26;if(48<=t&&t<=57)return t-48+52;if(43==t)return 62;if(47==t)return 63;throw"c:"+t};return i},I=function(t,r,e){for(var n=function(t,r){var e=t,n=r,o=new Array(t*r),i={setPixel:function(t,r,n){o[r*e+t]=n},write:function(t){t.writeString("GIF87a"),t.writeShort(e),t.writeShort(n),t.writeByte(128),t.writeByte(0),t.writeByte(0),t.writeByte(0),t.writeByte(0),t.writeByte(0),t.writeByte(255),t.writeByte(255),t.writeByte(255),t.writeString(","),t.writeShort(0),t.writeShort(0),t.writeShort(e),t.writeShort(n),t.writeByte(0);var r=a(2);t.writeByte(2);for(var o=0;r.length-o>255;)t.writeByte(255),t.writeBytes(r,o,255),o+=255;t.writeByte(r.length-o),t.writeBytes(r,o,r.length-o),t.writeByte(0),t.writeString(";")}},a=function(t){for(var r=1<<t,e=1+(1<<t),n=t+1,i=u(),a=0;a<r;a+=1)i.add(String.fromCharCode(a));i.add(String.fromCharCode(r)),i.add(String.fromCharCode(e));var f,c,g,l=D(),h=(f=l,c=0,g=0,{write:function(t,r){if(t>>>r!=0)throw"length over";for(;c+r>=8;)f.writeByte(255&(t<<c|g)),r-=8-c,t>>>=8-c,g=0,c=0;g|=t<<c,c+=r},flush:function(){c>0&&f.writeByte(g)}});h.write(r,n);var s=0,v=String.fromCharCode(o[s]);for(s+=1;s<o.length;){var d=String.fromCharCode(o[s]);s+=1,i.contains(v+d)?v+=d:(h.write(i.indexOf(v),n),i.size()<4095&&(i.size()==1<<n&&(n+=1),i.add(v+d)),v=d)}return h.write(i.indexOf(v),n),h.write(e,n),h.flush(),l.toByteArray()},u=function(){var t={},r=0,e={add:function(n){if(e.contains(n))throw"dup key:"+n;t[n]=r,r+=1},size:function(){return r},indexOf:function(r){return t[r]},contains:function(r){return void 0!==t[r]}};return e};return i}(t,r),o=0;o<r;o+=1)for(var i=0;i<t;i+=1)n.setPixel(i,o,e(i,o));var a=D();n.write(a);for(var u=function(){var t=0,r=0,e=0,n="",o={},i=function(t){n+=String.fromCharCode(a(63&t))},a=function(t){if(t<0);else{if(t<26)return 65+t;if(t<52)return t-26+97;if(t<62)return t-52+48;if(62==t)return 43;if(63==t)return 47}throw"n:"+t};return o.writeByte=function(n){for(t=t<<8|255&n,r+=8,e+=1;r>=6;)i(t>>>r-6),r-=6},o.flush=function(){if(r>0&&(i(t<<6-r),t=0,r=0),e%3!=0)for(var o=3-e%3,a=0;a<o;a+=1)n+="="},o.toString=function(){return n},o}(),f=a.toByteArray(),c=0;c<f.length;c+=1)u.writeByte(f[c]);return u.flush(),"data:image/gif;base64,"+u};return t}();qrcode.stringToBytesFuncs["UTF-8"]=function(t){return function(t){for(var r=[],e=0;e<t.length;e++){var n=t.charCodeAt(e);n<128?r.push(n):n<2048?r.push(192|n>>6,128|63&n):n<55296||n>=57344?r.push(224|n>>12,128|n>>6&63,128|63&n):(e++,n=65536+((1023&n)<<10|1023&t.charCodeAt(e)),r.push(240|n>>18,128|n>>12&63,128|n>>6&63,128|63&n))}return r}(t)},function(t){"function"==typeof define&&define.amd?define([],t):"object"==typeof exports&&(module.exports=t())}(function(){return qrcode});
JS;
	exit;
}
add_action( 'wp_ajax_er_site_atlas_qr', 'er_site_atlas_qr' );
add_action( 'wp_ajax_nopriv_er_site_atlas_qr', 'er_site_atlas_qr' );
