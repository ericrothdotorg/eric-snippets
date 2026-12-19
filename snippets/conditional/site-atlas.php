<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

/* ============================================================================
 * SITE ATLAS — every entry of the site, how much a visitor has read of it,
 * and how the entries link to each other
 * ----------------------------------------------------------------------------
 * Scope: "Run snippet everywhere" (mandatory). The progress number arrives via
 * admin-ajax (this snippet's own request) and the cleanup runs via wp-cron; in
 * both contexts a front-end-only snippet would never register its hooks.
 *
 * WHAT IT DOES
 *   One list of all entries (the places, section "The places") on the Site Journey page:
 *   progress, achievement and explorer cards, the Galaxy | Index block, the explorers'
 *   countries, and a personal link / QR code to continue on another device. Built in the
 *   editor from normal blocks plus the building blocks below ([er_site_atlas_progress],
 *   [er_site_atlas_galaxy], [er_site_atlas_countries], [er_site_atlas_stat],
 *   [er_site_atlas_qr_code]); the live values load after the page (admin-ajax
 *   er_site_atlas_data). The Galaxy | Index block shows one type at a time, two ways:
 *   - Galaxy: one constellation per topic (the front page above all), a star per entry.
 *   - Index: the same entries as a list by topic; built into the page, so it is plain
 *     HTML: also the way to every entry for keyboard and screen reader users.
 *   Picking a star or an entry shows, in the panel beside, how it links: Links Here (entries
 *   that link to it), Links Out (entries it links to), and in the Galaxy as lines.
 *   Every place a visitor opens adds its id to a list in the browser (localStorage
 *   "er_site_atlas"; logged-in users too, counted like everyone else). Only the number
 *   of places read is sent (own request, after load, bots skipped) and kept per visitor
 *   for the levels; which places, only once the visitor asks for a personal link (Copy
 *   Personal Link / Show QR Code). That link holds a random code; the server keeps the
 *   places read under it, kept up to date as the visitor reads, so opening the link
 *   brings the progress back in any browser (the browser keeps the code in localStorage
 *   "er_site_atlas_link"). The explorer figures (how many visitors, from where) are Site
 *   Reach's: every visitor of the last 90 days, read from Visitor Tracking's table.
 *
 * OWNS
 *   Table er_site_atlas (visitor_id, explored, link_code, ids, updated_at): created and
 *   updated here (dbDelta), cleaned here (ER_SITE_ATLAS_DAYS, links ER_SITE_ATLAS_LINK_DAYS,
 *   daily cron er_site_atlas_daily_cleanup).
 *
 * READS (behind function_exists, never writes)
 *   Eric Companion PHP: er_uncounted_ids() (1d), er_things_hub_id(), connections
 *   er_links_to() (1g), enlarge (1f)
 *   Number Counter: window.erCountUp(), the count-up of the purple numbers (without it,
 *   the numbers just appear)
 *   Visitor Tracking: er_trk_visitor_id(), er_trk_is_bot(), er_trk_is_datacenter(),
 *   er_trk_get_client_ip(), er_trk_anonymize_ip(); er_live_visitors: the explorer figures
 *   (every visitor, as on Site Reach)
 *
 * COUNTED
 *   Every published page, post, interest, quote and trait, except the German
 *   items er_uncounted_ids() returns (Eric Companion PHP 1d). The same rule as
 *   every counter on the site; private pages never count.
 *
 * SECTIONS (in this order)
 *   Settings              numbers, constellation colours, all wording, preview samples
 *   Helpers               the browser list's name, shared JS rules, types, hubs
 *   The places            all places (cached 12 h), constellation links
 *   Table & progress      er_site_atlas table, the progress request, personal links, daily cleanup
 *   Recording             every place adds itself to the browser list (wp_footer 20)
 *   Data for the page     admin-ajax er_site_atlas_data: places + what the visitors add up to
 *   The page              Site Journey's shortcodes, its CSS (wp_head) and JS (wp_footer 21)
 *   QR code library       third-party, loaded only on request (admin-ajax er_site_atlas_qr)
 *
 * COMMON CHANGES (where to make them)
 *   In the editor, no code:
 *     Headings, intro texts, cards, buttons   normal blocks on the Site Journey page
 *     Galaxy key words, tab label             [er_site_atlas_galaxy label visited notyet next]
 *     Button order / position                 move the Button blocks freely
 *     Where the QR code appears               a Shortcode block with [er_site_atlas_qr_code];
 *                                             aligned right / centred: inside a Row group
 *   In this snippet: everything in SETTINGS, right below this header
 *     Numbers (90-day window)                 ER_SITE_ATLAS_DAYS
 *     Personal links (kept, made per hour)    ER_SITE_ATLAS_LINK_DAYS, ER_SITE_ATLAS_LINKS_PER_HOUR
 *     Colours of the constellations           er_site_atlas_hues()
 *     Wording the scripts write               er_site_atlas_texts()       (keep %d / %s)
 *     Sample values in the editor preview     er_site_atlas_stat_sample()
 *     Sizes, spacing, other colours           search "SITE ATLAS STYLES"
 *   Afterwards: purge LiteSpeed; in the editor, ↻ Refresh in the shortcode preview.
 * ========================================================================== */

// ======================================
// SETTINGS: CHANGE THINGS HERE
// ======================================
// Numbers, colours, wording and the editor preview's samples, all in one place.
// Styles (sizes, spacing, other colours): search for "SITE ATLAS STYLES".

defined( 'ER_SITE_ATLAS_DAYS' ) || define( 'ER_SITE_ATLAS_DAYS', 90 ); // same window as Visitor Tracking
defined( 'ER_SITE_ATLAS_REQUESTS' ) || define( 'ER_SITE_ATLAS_REQUESTS', 30 ); // progress requests per IP and minute, at most (as Visitor Tracking's beacon)
defined( 'ER_SITE_ATLAS_LINK_DAYS' ) || define( 'ER_SITE_ATLAS_LINK_DAYS', 365 ); // a personal link not used for this long is deleted
defined( 'ER_SITE_ATLAS_PAGE' ) || define( 'ER_SITE_ATLAS_PAGE', '/this-site/site-journey/' ); // the Site Journey page: the card This Entry links there
defined( 'ER_SITE_ATLAS_LINKS_PER_HOUR' ) || define( 'ER_SITE_ATLAS_LINKS_PER_HOUR', 5 ); // new personal links per IP and hour, at most

// Colours of the constellations in the Galaxy, used in this order (then repeated)
function er_site_atlas_hues() {
	return array( '#2283d8', '#8b7fe8', '#2bb38a', '#e0679a', '#d08a2c', '#4aa3f0', '#6fd0b0', '#c59bf2', '#f0a35c', '#5cc1d6', '#e8807a', '#9fcf5a', '#7d9cf0', '#d9b44a' );
}

// Every text the snippet writes itself, grouped by where it shows. Change the wording
// here only. %d / %1$d / %2$d / %s are filled in by the script: keep them.
function er_site_atlas_texts() {
	return array(
		// [er_site_atlas_progress] and [er_site_atlas_galaxy]: type names, "42 of 350"
		'pages'        => 'Pages',
		'posts'        => 'Posts',
		'interests'    => 'Interests',
		'quotes'       => 'Quotes',
		'traits'       => 'Traits',
		'of'           => '%1$d of %2$d',

		// [er_site_atlas_galaxy]: the switch, the panel, the Index
		'galaxy'       => 'Galaxy',
		'index'        => 'Index',
		'read'         => 'Read',	// the panel: the picked entry, after its topic
		'unread'       => 'Not read yet',
		'linksHere'    => 'Links Here',	// entries that link to an entry: the panel "↙ Links Here (4)", the Index's key
		'linksOut'     => 'Links Out',	// entries an entry links to
		'arrowHere'    => '↙',	// before Links Here and its number (the Index: "↙ 4 ↗ 1" beside each entry)
		'arrowOut'     => '↗',	// before Links Out and its number
		'ixHead'       => 'Links Here / Out',	// the Index: above the numbers, at the topic's right
		'openEntry'    => 'Open Entry',
		'closePanel'   => 'Close',	// the panel's × (screen readers)
		'ixNumbers'    => '%1$d Links Here, %2$d Links Out',	// the Index: screen readers, after each entry's numbers
		'topicRead'    => '%1$d of %2$d read',	// the Index: after a topic's name
		'showTopic'    => 'Show entries of %s',	// phones, the Index: a topic's + (screen readers)
		// The card This Entry below an entry and in the sidebar (Eric Companion PHP 7g): its parts galaxy and journey
		'teLinks'      => 'Links: %1$s in %3$s, %2$s elsewhere',	// %3$s: the constellation
		'teNoLinks'    => 'No links yet',
		'teRead'       => '%1$s · %2$s of %3$s read',	// constellation, read (a number), all
		'teNext'       => 'Next unread:',
		'teAllRead'    => 'All read ✓',
		'teJourney'    => 'Site Journey →',
		'enlarge'      => 'Enlarge galaxy',	// buttons (screen readers and tooltips)
		'reduce'       => 'Reduce galaxy',
		'close'        => 'Close enlarged galaxy',
		'reset'        => 'Reset view',

		// [er_site_atlas_stat show="level"] and "level-note" (card: level)
		// Levels by where a visitor stands among all visitors of the last 90 days
		'levels'       => array( 'Newcomer', 'Explorer', 'Pathfinder', 'Voyager', 'Legend' ),
		'lvTop'        => 'Among the top %s of visitors',	// "Among the top 25% of visitors · "
		'lvIn1'        => 'in 1 more entry',	// after the next level in bold: "Pathfinder in 1 more entry"
		'lvInN'        => 'in %d more entries',	// "Pathfinder in 3 more entries"
		'lvLegend'     => 'You\'ve read more than anyone',	// the top level, Legend

		// [er_site_atlas_stat show="completed-note"] (card: constellations completed; the value is the number)
		// A constellation = one term of a type's taxonomy (Pages: things, Posts: category, …): its entries, drawn together in the Galaxy
		'done0'        => 'Constellations completed – your first one is waiting',	// 0
		'done1'        => 'Constellation completed',	// 1
		'doneN'        => 'Constellations completed',	// 2 or more

		// [er_site_atlas_stat show="favourite-note"] (card: favourite constellation; the value is its name)
		'fav1'         => 'Your favourite constellation · 1 entry',
		'favN'         => 'Your favourite constellation · %d entries',
		'favNone'      => 'Your favourite constellation shows up here',	// nothing read yet

		// [er_site_atlas_stat show="my-country-note"] (card: explorers from the visitor's country; the value is their number)
		'countryNote'  => 'Explorers from %s, you included',	// %s: the country, in bold
		'countryNone'  => 'Explorers from your country, you included',	// the country is not known (yet)

		// [er_site_atlas_stat show="almost-note"] (card: almost there; the value is the constellation's name)
		// The next unread entry follows as a link: "… · next: Deeds"
		'near1'        => 'Almost there: 1 entry to go · next:',
		'nearN'        => 'Almost there: %d entries to go · next:',
		'nearAll'      => 'You\'ve read them all!',	// every constellation finished

		// Buttons #site-atlas-new, #site-atlas-link, #site-atlas-qr (feedback on the button, 3 s)
		'everywhere'   => 'You\'ve read them all!',	// #site-atlas-new with nothing left unread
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

// Sample values for the editor preview only, built from the real texts so the wording
// always matches what visitors see. Numbers and constellation names are made up.
function er_site_atlas_stat_sample( $show ) {
	$t     = er_site_atlas_texts();
	$constellation = '<a href="#">Karma</a>';
	$samples = array(
		'percent'        => '12%',
		'explored'       => '42',
		'total'          => '350',
		'level'          => esc_html( $t['levels'][1] ),
		'level-note'     => esc_html( sprintf( $t['lvTop'], '25%' ) ) . ' · <b>' . esc_html( $t['levels'][2] ) . '</b> ' . esc_html( sprintf( $t['lvInN'], 3 ) ),
		'completed'      => '2',
		'completed-note' => esc_html( $t['doneN'] ),
		'favourite'      => $constellation,
		'favourite-note' => esc_html( sprintf( $t['favN'], 7 ) ),
		'almost'         => $constellation,
		'almost-note'    => esc_html( sprintf( $t['nearN'], 3 ) ) . ' <a href="#">Deeds</a>',
		'explorers'      => '1,234',
		'active-week'    => '56',
		'countries'      => '40',
		'my-country-note'=> str_replace( '%s', '<b>Switzerland</b>', esc_html( $t['countryNote'] ) ),
		'my-country-n'   => '12',
	);
	return isset( $samples[ $show ] ) ? $samples[ $show ] : '—';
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

// The two rules every script on the page shares, written once: how the browser list is read,
// and which entry is "next". Printed at the top of each script that needs them (recording,
// Site Journey page); the first one defines window.erSiteAtlasLib, the others reuse it.
function er_site_atlas_js_lib() {
	return 'window.erSiteAtlasLib = window.erSiteAtlasLib || {'
		// The browser list of read entries (ids); empty if missing or unreadable
		. 'load: function (key) { var v = []; try { v = JSON.parse(localStorage.getItem(key)) || []; } catch (e) {} return Array.isArray(v) ? v : []; },'
		// The next unread entry of a constellation (ids in site order): the first unread one after
		// "self", wrapping around; from the start if self is not in it. The Almost-there card
		// uses it (and the Galaxy's pulsing star shows the same entry).
		. 'next: function (ids, self, isRead) { var at = ids.indexOf(self); for (var k = 1; k <= ids.length; k++) { var id = ids[(at + k + ids.length) % ids.length]; if (!isRead(id)) return id; } return 0; }'
		. '};' . "\n";
}

function er_site_atlas_excluded() {
	return function_exists( 'er_uncounted_ids' ) ? er_uncounted_ids() : array(); // owner: Eric Companion PHP
}

// Content types on the journey, in tab order: label and the taxonomy that groups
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

// The overview page of a type, shown as the hub star in the middle of its galaxy. Found
// the way the breadcrumbs find it (Eric Companion PHP 1b): My Pages from the hub
// setting, My Blog from WordPress's Posts page, the others as the page whose slug is
// the type's archive slug (my-interests, my-quotes, my-traits). No ids to maintain.
function er_site_atlas_hub( $type ) {
	if ( 'page' === $type ) {
		return function_exists( 'er_things_hub_id' ) ? er_things_hub_id() : 0;
	}
	if ( 'post' === $type ) {
		return (int) get_option( 'page_for_posts' );
	}
	$obj  = get_post_type_object( $type );
	$slug = ( $obj && is_string( $obj->has_archive ) ) ? $obj->has_archive : $type;
	$hub  = get_posts( array( 'name' => $slug, 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ) );
	return $hub ? (int) $hub[0] : 0;
}

// ======================================
// THE PLACES
// ======================================

// All places: id, title, relative url, type, groups (g: its constellations = the terms
// of its type's taxonomy, as on the filter pills, one constellation each; n: no term of its
// own, g holds its type's name; h: the galaxy it is the hub of; o: the places it links to,
// Eric Companion PHP 1g; the other direction, Links Here, the script works out from these). A place in several constellations shines in each of their
// constellations but is counted once, as its own type, so the numbers match the
// site's real counts. A page without a constellation (the front page) sits in the middle of the Pages galaxy. An overview page
// (er_site_atlas_types()) is also drawn as the hub in the middle of its galaxy; My Pages,
// the hub of the Pages galaxy itself, sits only there.
// Cached 12 h, cleared whenever content or terms change.
function er_site_atlas_items() {
	$items = get_transient( 'er_site_atlas_items' );
	if ( is_array( $items ) ) {
		return $items;
	}
	$types = er_site_atlas_types();
	$hubs  = array();
	foreach ( $types as $type => $t ) {
		$hubs[ er_site_atlas_hub( $type ) ] = $type;
	}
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
		$type   = $p->post_type;
		$hub    = isset( $hubs[ $p->ID ] ) ? $hubs[ $p->ID ] : '';
		$groups  = array();
		$no_term = false;
		if ( $hub !== $type ) {
			$terms = get_the_terms( $p, $types[ $type ][1] );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$groups[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
				}
			} elseif ( 'page' !== $type ) {
				$groups[] = 'my-traits' === $type ? 'My Traits' : $types[ $type ][0];
				$no_term  = true; // the Galaxy shows it under its type; the Index leaves it out (Site Notes lists it as a to-do)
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
		if ( 'page' === $type && 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $p->ID ) {
			$item['r'] = 1; // the front page: drawn above every galaxy, everything sits under it
		}
		if ( $hub ) {
			$item['h'] = $hub;
			// As the hub star it links to WordPress's own list of its type (/my-quotes/ …;
			// for posts the Posts page): with a redirect that lands on this page, without
			// one on the list. Pages have no such list: My Pages itself.
			$list      = 'page' === $hub ? get_permalink( $p ) : get_post_type_archive_link( $hub );
			$item['a'] = wp_make_link_relative( $list ? $list : get_permalink( $p ) );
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
function er_site_atlas_flush() { delete_transient( 'er_site_atlas_items' ); delete_transient( 'er_site_atlas_links' ); }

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
add_action( 'save_post', 'er_site_atlas_flush' );
add_action( 'deleted_post', 'er_site_atlas_flush' );
add_action( 'set_object_terms', 'er_site_atlas_flush' );
add_action( 'edited_term', 'er_site_atlas_flush' );
add_action( 'delete_term', 'er_site_atlas_flush' );

// ======================================
// TABLE & PROGRESS NUMBERS
// ======================================

// One row per reader: visitor_id (the visitor Visitor Tracking knows: its cookie after Accept, else a
// hash of the anonymised IP and browser), explored (how many places read), updated_at. A reader who
// made a personal link also has link_code (the random code in the link) and ids (the places read,
// comma-separated), so the link can bring the progress back in any browser. Such a row follows its
// reader: when the link is used in another browser, the row takes that browser's visitor id, so the
// reader is counted once, not once per browser. Created and later changed with dbDelta (WordPress's
// own table update: adds what is missing, never removes). Raise the schema number when it changes.
function er_site_atlas_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( "CREATE TABLE {$wpdb->prefix}er_site_atlas (
  visitor_id varchar(64) NOT NULL,
  explored smallint(5) unsigned NOT NULL DEFAULT 0,
  link_code varchar(32) DEFAULT NULL,
  ids text DEFAULT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (visitor_id),
  UNIQUE KEY link_code (link_code),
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

// The visitor Visitor Tracking knows, or '' without it
function er_site_atlas_visitor() {
	return function_exists( 'er_trk_visitor_id' ) ? (string) er_trk_visitor_id() : '';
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

// A visitor id that is about to be taken over by a link's row: if it has a row of its own, that row
// goes. Without a link code its progress came from the same browser, which now sends it with the
// link; with another link's code (another reader on the same id, e.g. same network and browser
// without cookie) the row is kept under an id of its own, "l_" + its code.
function er_site_atlas_free( $visitor_id, $keep_code ) {
	global $wpdb;
	$t   = $wpdb->prefix . 'er_site_atlas';
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT link_code FROM $t WHERE visitor_id = %s", $visitor_id ) );
	if ( ! $row || $row->link_code === $keep_code ) {
		return;
	}
	if ( $row->link_code ) {
		$wpdb->update( $t, array( 'visitor_id' => 'l_' . $row->link_code ), array( 'visitor_id' => $visitor_id ) );
	} else {
		$wpdb->delete( $t, array( 'visitor_id' => $visitor_id ) );
	}
}

// The progress, sent by the recording script (below) after load from every place a visitor opens,
// and by the Site Journey page after a personal link was opened. Rows are in site time.
//   Without a link: explored, the number of places read. It comes from the browser, so it is capped
//   at the number of places; it never goes down. Needs Visitor Tracking (the visitor's id).
//   With a link (link + ids): the places read are added to the link's row, which takes this visitor's
//   id. A link that no longer exists answers 410: the browser forgets it.
// Logged-in users count like everyone else; visits from server centres don't count (Visitor Tracking's
// check, as on Site Reach).
function er_site_atlas_store() {
	er_site_atlas_guard();
	if ( function_exists( 'er_trk_is_datacenter' ) && er_trk_is_datacenter() ) {
		wp_die( '', '', array( 'response' => 204 ) );
	}
	global $wpdb;
	$t       = $wpdb->prefix . 'er_site_atlas';
	$visitor = er_site_atlas_visitor();
	$code    = er_site_atlas_code( wp_unslash( $_POST['link'] ?? '' ) );
	if ( $code ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT visitor_id, explored, ids FROM $t WHERE link_code = %s", $code ) );
		if ( ! $row ) {
			wp_die( '', '', array( 'response' => 410 ) );
		}
		$ids = er_site_atlas_ids( $row->ids . ',' . sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) );
		$vid = '' !== $visitor ? $visitor : $row->visitor_id;
		if ( $vid !== $row->visitor_id ) {
			er_site_atlas_free( $vid, $code );
		}
		$wpdb->update( $t, array(
			'visitor_id' => $vid,
			'explored'   => max( (int) $row->explored, count( $ids ) ),
			'ids'        => implode( ',', $ids ),
			'updated_at' => current_time( 'mysql' ),
		), array( 'link_code' => $code ) );
		wp_die( '', '', array( 'response' => 204 ) );
	}
	$count = min( absint( $_POST['explored'] ?? 0 ), count( er_site_atlas_items() ) );
	if ( '' !== $visitor && $count > 0 ) {
		$wpdb->query( $wpdb->prepare(
			"INSERT INTO $t (visitor_id, explored, updated_at) VALUES (%s, %d, %s)
			ON DUPLICATE KEY UPDATE explored = GREATEST(explored, VALUES(explored)), updated_at = VALUES(updated_at)",
			$visitor, $count, current_time( 'mysql' )
		) );
	}
	wp_die( '', '', array( 'response' => 204 ) );
}
add_action( 'wp_ajax_er_site_atlas_store', 'er_site_atlas_store' );
add_action( 'wp_ajax_nopriv_er_site_atlas_store', 'er_site_atlas_store' );

// A new personal link, only when the visitor asks for it (Copy Personal Link / Show QR Code): a new
// random code for this visitor's row, with the places read so far (ids). Always a new code: one is
// never handed out again to whoever shares a visitor id. At most ER_SITE_ATLAS_LINKS_PER_HOUR per IP.
function er_site_atlas_link_create() {
	er_site_atlas_guard( ER_SITE_ATLAS_LINKS_PER_HOUR );
	global $wpdb;
	$t    = $wpdb->prefix . 'er_site_atlas';
	$code = rtrim( strtr( base64_encode( random_bytes( 16 ) ), '+/', '-_' ), '=' );
	$ids  = er_site_atlas_ids( sanitize_text_field( wp_unslash( $_POST['ids'] ?? '' ) ) );
	$vid  = er_site_atlas_visitor();
	$vid  = '' !== $vid ? $vid : 'l_' . $code;
	er_site_atlas_free( $vid, '' );
	$wpdb->query( $wpdb->prepare(
		"INSERT INTO $t (visitor_id, explored, link_code, ids, updated_at) VALUES (%s, %d, %s, %s, %s)
		ON DUPLICATE KEY UPDATE explored = GREATEST(explored, VALUES(explored)), link_code = VALUES(link_code), ids = VALUES(ids), updated_at = VALUES(updated_at)",
		$vid, count( $ids ), $code, implode( ',', $ids ), current_time( 'mysql' )
	) );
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

// Daily: rows without a link after ER_SITE_ATLAS_DAYS, rows with one after ER_SITE_ATLAS_LINK_DAYS,
// both since their last use. Rows are stored in site time, so the cutoffs are in site time too.
add_action( 'er_site_atlas_daily_cleanup', function () {
	global $wpdb;
	er_site_atlas_install_table(); // safety net after a partial restore
	$wpdb->query( $wpdb->prepare(
		"DELETE FROM {$wpdb->prefix}er_site_atlas WHERE (link_code IS NULL AND updated_at < %s) OR updated_at < %s",
		wp_date( 'Y-m-d H:i:s', time() - ER_SITE_ATLAS_DAYS * DAY_IN_SECONDS ),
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

// Every link on the page to Site Journey (footer, sidebar, the text) gets #pick=this place: Site Journey then opens
// with it picked, as from the card This Entry.
// The place adds itself to the browser list, then the list's length goes to er_site_atlas_store()
// after load, when the browser is idle (at most 2 s), as Visitor Tracking's beacon does; with a
// personal link in this browser, the link's code and the list itself too (the link stays up to date).
// A link that no longer exists (410) is forgotten. Bots are skipped here as there (navigator.webdriver,
// the same words in the browser name), and again on the server.
add_action( 'wp_footer', function () {
	$id = er_site_atlas_place();
	if ( ! $id ) {
		return;
	}
	echo '<script id="er-site-atlas-record-js">' . er_site_atlas_js_lib() . '(function(){var k="' . er_site_atlas_list_name() . '",v=erSiteAtlasLib.load(k);'
		. 'var id=' . $id . ';if(v.indexOf(id)<0){v.push(id);try{localStorage.setItem(k,JSON.stringify(v))}catch(e){}}'
		. 'document.querySelectorAll("a[href]").forEach(function(a){if(a.origin===location.origin&&a.pathname===' . wp_json_encode( ER_SITE_ATLAS_PAGE ) . '&&!a.hash)a.hash="pick="+id});'
		. 'if(navigator.webdriver||/(bot|crawl|spider|slurp|lighthouse|headlesschrome)/i.test(navigator.userAgent))return;'
		. 'var n="' . er_site_atlas_link_name() . '",l="";try{l=localStorage.getItem(n)||""}catch(e){}'
		. 'function send(){var b=new URLSearchParams();b.set("action","er_site_atlas_store");b.set("explored",String(v.length));if(l){b.set("link",l);b.set("ids",v.join(","))}'
		. 'fetch("' . esc_url( admin_url( 'admin-ajax.php' ) ) . '",{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:b.toString(),keepalive:true,credentials:"same-origin"})'
		. '.then(function(r){if(r.status===410)try{localStorage.removeItem(n)}catch(e){}}).catch(function(){})}'
		. 'function idle(){"requestIdleCallback" in window?requestIdleCallback(send,{timeout:2000}):setTimeout(send,0)}'
		. 'document.readyState==="complete"?idle():window.addEventListener("load",idle)'
		. '})();</script>' . "\n";
}, 20 );

// ======================================
// THIS ENTRY: the parts galaxy and journey of the card (Eric Companion PHP 7g)
// ======================================
// On a place's own page. The entry's constellation: its type and its first topic (as its breadcrumbs), for
// entries without a topic the type's (n). galaxy: a small picture of the constellation, the entry in the middle,
// ringed, pale lines to the entries there it links with (both directions); a simple pattern, not the
// Galaxy's shape. Under it the links in and outside the constellation, and Site Journey, which opens the
// Galaxy with this entry picked (#pick=). journey: how many of the constellation the visitor has read and
// the next unread one (erSiteAtlasLib.next, as the Almost-there card). The read marks come from the browser
// list, so both are finished by the script below; journey stays hidden until then.
function er_site_atlas_this_entry( $id ) {
	static $done = array();
	if ( isset( $done[ $id ] ) ) {
		return $done[ $id ]; // the card can be on the page twice (sidebar, end), worked out once
	}
	$items = er_site_atlas_items();
	$by    = array();
	foreach ( $items as $it ) {
		$by[ $it['i'] ] = $it;
	}
	if ( ! isset( $by[ $id ] ) || empty( $by[ $id ]['g'] ) ) {
		return $done[ $id ] = null;
	}
	$me    = $by[ $id ];
	$terms = get_the_terms( $id, er_site_atlas_types()[ $me['y'] ][1] );
	$topic = $terms && ! is_wp_error( $terms ) ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
	if ( ! in_array( $topic, $me['g'], true ) ) {
		$topic = $me['g'][0];
	}
	$members = array();
	$here    = array(); // entries linking to this one
	foreach ( $items as $it ) {
		if ( $it['y'] === $me['y'] && in_array( $topic, $it['g'], true ) ) {
			$members[] = array( $it['i'], $it['t'], $it['u'] );
		}
		if ( in_array( $id, $it['o'] ?? array(), true ) ) {
			$here[] = $it['i'];
		}
	}
	usort( $members, function ( $a, $b ) { return strnatcasecmp( $a[1], $b[1] ); } ); // the Index's order
	$linked = array_unique( array_merge( $me['o'] ?? array(), $here ) );
	$inside = array_values( array_intersect( $linked, array_column( $members, 0 ) ) );
	return $done[ $id ] = array( 'type' => $me['y'], 'topic' => $topic, 'members' => $members, 'inside' => $inside, 'outside' => count( $linked ) - count( $inside ) );
}

add_filter( 'er_this_entry_parts', function ( $parts, $post_id ) {
	$id = er_site_atlas_place();
	$c  = $id ? er_site_atlas_this_entry( $id ) : null;
	if ( ! $c ) {
		return $parts;
	}
	$GLOBALS['er_site_atlas_card'] = $id; // the script below finishes the parts
	$t = er_site_atlas_texts();
	// The picture: 270 × 112 for the stars, the name below. The entry in the middle, the others on a spiral
	// around it (golden angle), spread over the whole picture (115 to the sides, 44 up and down).
	$svg = '<svg class="er-te-sky" viewBox="0 0 270 128" role="img" aria-label="' . esc_attr( $c['topic'] ) . '">';
	$raw = array();
	$k   = 0;
	foreach ( $c['members'] as $m ) {
		if ( $m[0] !== $id ) {
			$a             = $k * 2.39996 + 0.6;
			$r             = 1 + sqrt( $k );
			$raw[ $m[0] ]  = array( cos( $a ) * $r, sin( $a ) * $r );
			$k++;
		}
	}
	$wx = max( 1e-6, max( array_map( function ( $p ) { return abs( $p[0] ); }, $raw ?: array( array( 1, 1 ) ) ) ) );
	$wy = max( 1e-6, max( array_map( function ( $p ) { return abs( $p[1] ); }, $raw ?: array( array( 1, 1 ) ) ) ) );
	$at = array( $id => array( 135, 56 ) );
	foreach ( $raw as $o => $p ) {
		$at[ $o ] = array( round( 135 + $p[0] / $wx * 115, 1 ), round( 56 + $p[1] / $wy * 44, 1 ) );
	}
	foreach ( $c['inside'] as $o ) {
		$svg .= '<line x1="135" y1="56" x2="' . $at[ $o ][0] . '" y2="' . $at[ $o ][1] . '"/>';
	}
	foreach ( $c['members'] as $m ) {
		$svg .= '<circle data-id="' . (int) $m[0] . '" cx="' . $at[ $m[0] ][0] . '" cy="' . $at[ $m[0] ][1] . '" r="' . ( $m[0] === $id ? 4.6 : 3 ) . '"><title>' . esc_html( $m[1] ) . '</title></circle>';
	}
	$svg .= '<circle class="er-te-ring" cx="135" cy="56" r="9"/><text x="135" y="122" text-anchor="middle">' . esc_html( $c['topic'] ) . '</text></svg>';
	$num   = function ( $n ) { return '<span class="er-te-num">' . (int) $n . '</span>'; };
	$links = ( $c['inside'] || $c['outside'] ) ? sprintf( esc_html( $t['teLinks'] ), $num( count( $c['inside'] ) ), $num( $c['outside'] ), esc_html( $c['topic'] ) ) : esc_html( $t['teNoLinks'] );
	$parts['galaxy'] = '<div class="er-this-entry-part er-te-galaxy">' . $svg . '<div class="er-te-galaxy-text"><p>' . $links . '</p>'
		. '<a href="' . esc_url( home_url( ER_SITE_ATLAS_PAGE ) . '#pick=' . $id ) . '">' . esc_html( $t['teJourney'] ) . '</a></div></div>';
	$url   = er_site_atlas_constellation_links()[ $c['type'] . '|' . $c['topic'] ] ?? ''; // the constellation's own page, as on Site Journey
	$topic = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $c['topic'] ) . '</a>' : esc_html( $c['topic'] );
	$parts['journey'] = '<div class="er-this-entry-part er-te-journey" hidden data-members="' . esc_attr( wp_json_encode( $c['members'] ) ) . '">'
		. '<p>' . sprintf( esc_html( $t['teRead'] ), $topic, '<span class="er-te-num er-te-count">0</span>', $num( count( $c['members'] ) ) ) . '</p>'
		. '<span class="er-te-bar"><i></i></span><p class="er-te-next"></p></div>';
	return $parts;
}, 10, 2 );

// Styles of the parts, on every place's page (in the head: the card is in the page itself)
add_action( 'wp_head', function () {
	if ( ! er_site_atlas_place() ) {
		return;
	}
	echo '<style id="er-site-atlas-this-entry-css">'
		. '.er-te-sky {display: block; width: 100%; height: auto; margin-bottom: 8px; border-radius: 8px; background: var(--color-6);}' // the Galaxy's dark sky, both colour modes
		. '.er-te-sky line {stroke: #e8d9a8; stroke-opacity: 0.6; stroke-width: 1;}' // the picked entry's lines, as in the Galaxy
		. '.er-te-sky circle {fill: var(--color-6); stroke: #8b7fe8; stroke-width: 1.2;}'
		. '.er-te-sky circle.is-read {fill: #fff; stroke: #fff;}'
		. '.er-te-sky .er-te-ring {fill: none; stroke: #e8d9a8; stroke-width: 1.3;}'
		. '.er-te-sky text {fill: var(--color-5); font-size: 11px; font-family: inherit;}'
		. '.er-this-entry.is-end .er-te-galaxy {container-type: inline-size; display: flex; flex-wrap: wrap; align-items: center; column-gap: 16px;} .er-this-entry.is-end .er-te-galaxy-text {flex: 1 1 100%;}' // below the entry: the picture above its text ...
		. '@container (min-width: 360px) {.er-this-entry.is-end .er-te-sky {flex: 0 0 180px; margin: 0;} .er-this-entry.is-end .er-te-galaxy-text {flex: 1 1 0;} .er-this-entry.is-end .er-te-sky text {display: none;}}' // ... small and beside it where the part has room for both (by its own width, not the screen's: the strip shares it); the name: too small there, the text beside it names the constellation
		. '.er-te-num {color: var(--er-purple); font-weight: var(--er-fw-bold);}' // the link numbers: the site's number purple, as Site Reach's
		. '.er-te-bar {display: block; height: 6px; margin: 8px 0; border-radius: 3px; background: var(--color-5); overflow: hidden;}'
		. 'body.dark-mode .er-te-bar {background: var(--color-3);}'
		. '.er-te-bar i {display: block; height: 100%; width: 0; border-radius: 3px; background: var(--color-1);}' // as the progress bars on Site Journey
		. '</style>' . "\n";
}, 20 );

// The read marks and the journey part, after the place has added itself to the list (wp_footer 20)
add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['er_site_atlas_card'] ) ) {
		return;
	}
	$t = er_site_atlas_texts();
	?>
	<script id="er-site-atlas-this-entry-js">
	(function () {
		var seen = erSiteAtlasLib.load(<?php echo wp_json_encode( er_site_atlas_list_name() ); ?>), self = <?php echo (int) $GLOBALS['er_site_atlas_card']; ?>;
		var T = <?php echo wp_json_encode( array( 'next' => $t['teNext'], 'all' => $t['teAllRead'] ) ); ?>;
		function read(id) { return seen.indexOf(id) >= 0; }
		document.querySelectorAll('.er-te-sky circle[data-id]').forEach(function (c) { c.classList.toggle('is-read', read(+c.getAttribute('data-id'))); });
		document.querySelectorAll('.er-te-journey').forEach(function (j) {
			var m = JSON.parse(j.getAttribute('data-members')), ids = m.map(function (x) { return x[0]; });
			var n = ids.filter(read).length, next = erSiteAtlasLib.next(ids, self, read), p = j.querySelector('.er-te-next');
			j.querySelector('.er-te-count').textContent = n;
			j.querySelector('.er-te-bar i').style.width = (ids.length ? 100 * n / ids.length : 0) + '%';
			if (next) {
				var e = m[ids.indexOf(next)], a = document.createElement('a');
				a.href = e[2]; a.textContent = e[1];
				p.append(T.next + ' ', a);
			} else {
				p.textContent = T.all;
			}
			j.hidden = false;
		});
	})();
	</script>
	<?php
}, 21 );

// ======================================
// DATA FOR THE PAGE (admin-ajax, GET, read-only)
// ======================================

// What the visitors of the last 90 days add up to, cached for 15 minutes:
//   hist      { explored: readers } - the levels: how much readers have read (this snippet's table)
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
	$crowd = array( 'hist' => array(), 'explorers' => 0, 'week' => 0, 'countries' => array() );
	$since = wp_date( 'Y-m-d H:i:s', time() - ER_SITE_ATLAS_DAYS * DAY_IN_SECONDS ); // rows with a personal link stay longer
	$rows  = $wpdb->get_results( $wpdb->prepare(
		"SELECT explored, COUNT(*) AS n FROM {$wpdb->prefix}er_site_atlas WHERE updated_at >= %s GROUP BY explored",
		$since
	), ARRAY_A );
	foreach ( (array) $rows as $r ) {
		$crowd['hist'][ (int) $r['explored'] ] = (int) $r['n'];
	}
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
		'hist'      => (object) $crowd['hist'],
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
// [er_site_atlas_progress]
//     Ring and bars.
// [er_site_atlas_galaxy label="…" visited="…" notyet="…" next="…"]
//     One dark block (both colour modes): the bar (types; phones: in a drawer behind one button;
//     the switch Galaxy | Index), the view, the panel. Stays under the header while it scrolls.
//     Galaxy: read stars shine white, lines between two read stars light up, a completed
//     constellation shines with a ✓, the "next" entry (the Almost-there card's) pulses, a
//     constellation's name opens its page (site link style, dark pair; so do the names of the
//     overview and front page stars). A constellation's size follows its number of entries;
//     its tilt, elongation and star pattern come from its name. The mouse shows a star's title.
//     Key words: visited, notyet, next. Enlarge button: the whole block over the window
//     (shared with Site Reach: Eric Companion PHP 1f).
//     Index: the entries of the type by topic (those with a topic of their own: the others are a
//     to-do in Site Notes), the topic's name linked to its page, read entries with a ✓. Built
//     into the page; without JavaScript it shows every type and is the only view.
//     A star or an entry, clicked or tapped, is picked: the panel (phones: a sheet at the bottom)
//     shows its Links Here and Links Out, each entry there picks that one, Open Entry opens it;
//     in the Galaxy its links show as pale lines. Ctrl / middle click opens an entry as usual.
// [er_site_atlas_countries count="…" skip="…"]
//     The explorers' countries, most first, in the footer tag cloud's format.
//     count = only the first n; skip = all after the first n (e.g. inside a Details
//     block, which hides when nothing is left for it).
// [er_site_atlas_stat show="…" size="big"]
//     One live value, usable inside any text. size="big": large, on its own line.
//     show = percent, explored, total
//          achievement cards: level, completed, favourite, almost
//                             (each also as …-note: the line under the value)
//          explorer cards:    explorers, active-week, countries,
//                             my-country-n (explorers there, the visitor included)
//                             with my-country-note (the line under it, the country in bold)
//     The editor preview (Editor Live Previews) shows sample values: er_site_atlas_stat_sample().
//     It is recognised by its route, er_site_atlas_is_editor_preview(); Editor Live Previews needs no change.
// [er_site_atlas_qr_code]
//     Where the QR code appears: place it in the editor (e.g. right below the buttons; for
//     right or centred, put the Shortcode block in a Row group and set its justification).
//     Without it, the code appears right below the QR button's own Buttons block.
//
// Buttons: any Button block linking to #site-atlas-new (random unread place),
// #site-atlas-link (copy the personal link) or #site-atlas-qr (show / hide the QR code).
// Feedback such as "Link copied ✓" shows on the button itself for 3 seconds.
// Cards: the columns holding the four achievement cards carry the class
// card-highlight (Advanced → Additional CSS class), styled in Eric Companion CSS.
//
// Rule for every value about other visitors: it never shows how little they read.
// The level only says where a visitor stands ("among the top 5%"), the explorer
// values count people.

function er_site_atlas_mark() { $GLOBALS['er_site_atlas_journey'] = true; } // style (head) and script (footer) on this page only

add_shortcode( 'er_site_atlas_progress', function () {
	er_site_atlas_mark();
	return '<div class="er-site-atlas-progress"><div class="er-site-atlas-ringbox">'
		. '<svg class="er-site-atlas-ring" viewBox="0 0 112 112" aria-hidden="true">'
		. '<circle cx="56" cy="56" r="46" fill="none" stroke-width="10" class="er-site-atlas-track"/>'
		. '<circle cx="56" cy="56" r="46" fill="none" stroke-width="10" stroke-linecap="round" stroke-dasharray="0 289" transform="rotate(-90 56 56)" class="er-site-atlas-arc"/>'
		. '</svg><div class="er-site-atlas-ringtxt"><b class="er-site-atlas-pct">0%</b><span class="er-site-atlas-of"></span></div></div>'
		. '<div class="er-site-atlas-bars"></div></div>';
} );

add_shortcode( 'er_site_atlas_galaxy', function ( $atts ) {
	er_site_atlas_mark();
	do_action( 'litespeed_tag_add', 'er_site_atlas_galaxy' ); // the Index is in the page: purged by tag after a save (below)
	$a = shortcode_atts( array( 'label' => 'Choose a type:', 'visited' => 'read', 'notyet' => 'unread', 'next' => 'next' ), $atts );
	$t = er_site_atlas_texts();
	return '<div class="er-site-atlas-galaxy" data-visited="' . esc_attr( $a['visited'] ) . '" data-notyet="' . esc_attr( $a['notyet'] ) . '" data-next="' . esc_attr( $a['next'] ) . '">'
		. '<div class="er-site-atlas-galaxybox">'
		. '<div class="er-site-atlas-tabbar">'
		. '<button type="button" class="er-site-atlas-tab er-site-atlas-pick" aria-expanded="false" aria-controls="er-site-atlas-picker"></button>' // phones: opens the type list
		. '<div class="er-site-atlas-picker" id="er-site-atlas-picker"><span class="er-site-atlas-tablabel" id="er-site-atlas-tablabel">' . esc_html( $a['label'] ) . '</span>'
		. '<div class="er-site-atlas-tabs" role="tablist" aria-labelledby="er-site-atlas-tablabel"></div></div>'
		. '<div class="er-site-atlas-switch">'
		. '<button type="button" class="er-site-atlas-switchbtn" data-view="galaxy" aria-pressed="true">' . esc_html( $t['galaxy'] ) . '</button>'
		. '<button type="button" class="er-site-atlas-switchbtn" data-view="index" aria-pressed="false">' . esc_html( $t['index'] ) . '</button>'
		. '</div></div>'
		. '<div class="er-site-atlas-main">'
		. ( function_exists( 'er_enlarge_close' ) ? er_enlarge_close( $t['close'] ) : '' ) // enlarged: × top right, in both views (Eric Companion PHP 1f)
		. '<div class="er-site-atlas-views" id="er-site-atlas-view" role="tabpanel">'
		. '<div class="er-site-atlas-galaxyview"><svg class="er-site-atlas-svg" viewBox="0 0 1000 420" aria-hidden="true"></svg>'
		. ( function_exists( 'er_enlarge_button' ) ? er_enlarge_button( $t['enlarge'], $t['reduce'] ) : '' ) // enlarge / reduce: top left of the Galaxy
		. '<button type="button" class="er-site-atlas-reset" aria-label="' . esc_attr( $t['reset'] ) . '" title="' . esc_attr( $t['reset'] ) . '"><svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false"><path d="M2.5 8a5.5 5.5 0 1 0 1.6-3.9M2.5 2.5v2.6h2.6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>' // reset: top right of the Galaxy
		. '<div class="er-site-atlas-key" aria-hidden="true"><span><i class="is-seen"></i>' . esc_html( $a['visited'] ) . '</span><span><i></i>' . esc_html( $a['notyet'] ) . '</span>'
		. '<span class="er-site-atlas-keynext" hidden><i class="is-next"></i>' . esc_html( $a['next'] ) . '</span></div></div>' // shown while a next entry exists
		. '<div class="er-site-atlas-indexview">' . er_site_atlas_index_html() . '</div>'
		. '</div>'
		. '<div class="er-site-atlas-panel" role="region" aria-label="' . esc_attr( $t['linksHere'] . ' / ' . $t['linksOut'] ) . '"></div>' // filled when an entry is picked
		. '</div>'
		. '<div class="er-site-atlas-tip" hidden></div>'
		. '</div></div>';
} );

// The Index: per type its entries by topic, in the topics' and the entries' alphabetical order (as the
// Galaxy's constellations). Left out: the front page, overview pages (the Galaxy's middle) and entries
// without a topic of their own (n; Site Notes lists them as a to-do). An entry in two topics shows in both.
// A topic's name links to its page where it has one, followed by "| 2 of 10 read" (the script fills it in, with the
// read marks), and at its right "Links Here / Out" above the numbers beside each entry ("↙ 4 ↗ 1").
function er_site_atlas_index_html() {
	$types  = er_site_atlas_types();
	$links  = er_site_atlas_constellation_links();
	$t      = er_site_atlas_texts();
	$items  = er_site_atlas_items();
	$here   = array(); // id => how many places link to it (the other direction of o)
	foreach ( $items as $it ) {
		foreach ( isset( $it['o'] ) ? $it['o'] : array() as $id ) {
			$here[ $id ] = ( $here[ $id ] ?? 0 ) + 1;
		}
	}
	$topics = array(); // type => topic => [ [ title, address, id, links here, links out ], … ]
	foreach ( $items as $it ) {
		if ( ! empty( $it['n'] ) ) {
			continue;
		}
		foreach ( $it['g'] as $topic ) {
			$topics[ $it['y'] ][ $topic ][] = array( $it['t'], $it['u'], $it['i'], $here[ $it['i'] ] ?? 0, isset( $it['o'] ) ? count( $it['o'] ) : 0 );
		}
	}
	$names = array( 'page' => $t['pages'], 'post' => $t['posts'], 'my-interests' => $t['interests'], 'my-quotes' => $t['quotes'], 'my-traits' => $t['traits'] );
	$html  = '';
	foreach ( array_keys( $types ) as $type ) {
		if ( empty( $topics[ $type ] ) ) {
			continue;
		}
		uksort( $topics[ $type ], 'strnatcasecmp' );
		$html .= '<section class="er-site-atlas-ix" data-type="' . esc_attr( $type ) . '" aria-label="' . esc_attr( $names[ $type ] ) . '"><p class="er-site-atlas-ixtype">' . esc_html( $names[ $type ] ) . '</p><div class="er-site-atlas-ixcols">';
		foreach ( $topics[ $type ] as $topic => $rows ) {
			usort( $rows, function ( $a, $b ) { return strnatcasecmp( $a[0], $b[0] ); } );
			$url   = isset( $links[ $type . '|' . $topic ] ) ? $links[ $type . '|' . $topic ] : '';
			$html .= '<div class="er-site-atlas-topic"><h3 class="er-site-atlas-topichead">'
				. ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $topic ) . '</a>' : '<span>' . esc_html( $topic ) . '</span>' )
				. '<span class="er-site-atlas-topicn"></span>'
				. '<span class="er-site-atlas-ixhead" aria-hidden="true">' . esc_html( $t['ixHead'] ) . '</span>'
				. '<button type="button" class="er-site-atlas-topictoggle" aria-expanded="false" aria-label="' . esc_attr( sprintf( $t['showTopic'], $topic ) ) . '"></button></h3><ul>';
			foreach ( $rows as $r ) {
				$html .= '<li data-id="' . (int) $r[2] . '"><a href="' . esc_url( $r[1] ) . '">' . esc_html( $r[0] ) . '</a>'
					. '<span class="er-site-atlas-ixn"><span aria-hidden="true">' . esc_html( $t['arrowHere'] . ' ' . $r[3] . ' ' . $t['arrowOut'] . ' ' . $r[4] ) . '</span>'
					. '<span class="screen-reader-text">' . esc_html( sprintf( $t['ixNumbers'], $r[3], $r[4] ) ) . '</span></span></li>';
			}
			$html .= '</ul></div>';
		}
		$html .= '</div></section>';
	}
	return $html;
}

// Saving an entry changes the Index, so every cached page showing it is purged: the shortcode tags its page
// 'er_site_atlas_galaxy', wherever it sits; the purge goes by that tag, not by page.
add_action( 'save_post', function ( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! isset( er_site_atlas_types()[ $post->post_type ] ) ) {
		return;
	}
	do_action( 'litespeed_purge', 'er_site_atlas_galaxy' );
}, 30, 2 );

add_shortcode( 'er_site_atlas_countries', function ( $atts ) {
	er_site_atlas_mark();
	$a = shortcode_atts( array( 'count' => 0, 'skip' => 0 ), $atts );
	// The footer tag cloud's format and separator (Eric Companion CSS); left-align: not justified
	return '<p class="er-site-atlas-countries tag-cloud-footer left-align" data-count="' . absint( $a['count'] ) . '" data-skip="' . absint( $a['skip'] ) . '"></p>';
} );

add_shortcode( 'er_site_atlas_stat', function ( $atts ) {
	er_site_atlas_mark();
	$a = shortcode_atts( array( 'show' => 'percent', 'size' => '' ), $atts );
	$cls = 'big' === $a['size'] ? 'er-site-atlas-stat is-big' : 'er-site-atlas-stat'; // size="big": a large number on its own line
	if ( '-note' === substr( $a['show'], -5 ) ) {
		$cls .= ' is-note'; // the line under a card's value: its own line, italic
	}
	// In the editor preview a sample instead of "—"; visitors get the live value
	$value = er_site_atlas_is_editor_preview() ? er_site_atlas_stat_sample( $a['show'] ) : '—';
	return '<span class="' . $cls . '" data-site-atlas-stat="' . esc_attr( $a['show'] ) . '">' . $value . '</span>';
} );

// The editor preview (Editor Live Previews) renders a shortcode in a REST request to its
// route custom/v1/shortcode-preview. If that route is ever renamed there, rename it here
// too, or the editor shows "—" again (visitors are never affected).
function er_site_atlas_is_editor_preview() {
	$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
	return '/custom/v1/shortcode-preview' === untrailingslashit( $route );
}

add_shortcode( 'er_site_atlas_qr_code', function () {
	er_site_atlas_mark();
	return '<div class="er-site-atlas-qrcode"></div>';
} );

// Styles in the head of a page with a building block (the template, and with it the shortcodes, is rendered
// before wp_head): the Index is in the page itself, so it is styled before it shows.
add_action( 'wp_head', function () {
	if ( empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	?>
	<style id="er-site-atlas-journey-css">
		/* SITE ATLAS STYLES: sizes, spacing and colours of the Site Journey page's building blocks */
		:is(.er-site-atlas-progress, .er-site-atlas-msg) {--site-atlas-line: var(--color-5); --site-atlas-head: var(--color-4);}
		body.dark-mode :is(.er-site-atlas-progress, .er-site-atlas-msg) {--site-atlas-line: var(--color-3); --site-atlas-head: var(--color-7);}
		.er-site-atlas-galaxy [hidden] {display: none !important;}
		.er-site-atlas-progress {display: flex; flex-wrap: wrap; align-items: center; gap: 12px 24px;}
		.er-site-atlas-ringbox {position: relative; flex: 0 0 132px; width: 132px; height: 132px;}
		.er-site-atlas-ring {display: block; width: 100%; height: 100%;}
		.er-site-atlas-track {stroke: var(--site-atlas-line);}
		.er-site-atlas-arc {stroke: var(--color-1); transition: stroke-dasharray 0.8s ease;}
		.er-site-atlas-ringtxt {position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center;}
		.er-site-atlas-ringtxt b {font-size: var(--er-fs-xl); color: var(--er-purple); line-height: 1.1;} /* the site's number purple (as the counters) */
		.er-site-atlas-ringtxt span {font-size: var(--er-fs-sm);}
		.er-site-atlas-bars {flex: 1 1 280px; display: grid; grid-template-columns: max-content 1fr max-content; gap: 8px 12px; align-items: center; font-size: var(--er-fs-sm);}
		.er-site-atlas-bar {height: 8px; border-radius: 4px; background: var(--site-atlas-line); overflow: hidden;}
		.er-site-atlas-bar i {display: block; height: 100%; background: var(--color-1); border-radius: 4px; transition: width 0.8s ease;}

		/* GALAXY | INDEX: one dark block in both colour modes (galaxy colours: --color-6 and the dark link pair,
		   style.css, ≥ 4.9:1 on --color-6). The bar stays under the header while the block scrolls (Posts, Interests).
		   --site-atlas-top: the header's height, --site-atlas-bar: the bar's own, both measured by the script. */
		.er-site-atlas-galaxybox {position: relative; background: var(--color-6); color: var(--color-5); border-radius: 12px; overflow: clip; --er-link: var(--color-11); --er-link-hover: var(--color-12);} /* clip, not hidden: hidden would stop the sticky bar */
		body.dark-mode .er-site-atlas-galaxybox {box-shadow: 0 0 0 1px var(--color-4);} /* its black is the dark page's black */
		.er-site-atlas-tabbar {display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 22px 18px; background: var(--color-10); border-bottom: 1px solid var(--color-4); position: sticky; top: var(--site-atlas-top, 0px); z-index: 3;}
		.er-site-atlas-tablabel {font-size: var(--er-fs-sm); font-weight: var(--er-fw-bold); color: var(--color-5);}
		.er-site-atlas-tabs {display: flex; flex-wrap: wrap; gap: 8px;}
		.er-site-atlas-tab {font: inherit; font-size: var(--er-fs-sm); padding: 7px 16px; border-radius: 20px; border: 1px solid var(--color-1); background: var(--color-10); color: var(--color-5); cursor: pointer; transition: border-color 0.2s, background 0.2s;}
		.er-site-atlas-tab:hover {background: var(--color-6); border-color: var(--color-2);}
		.er-site-atlas-tab:is([aria-selected="true"], [aria-pressed="true"]) {background: var(--color-1); border-color: var(--color-1); color: var(--color-8);}
		.er-site-atlas-tabnum {margin-left: 4px; font-size: var(--er-fs-sm); font-weight: var(--er-fw-bold); color: #ffd700;} /* gold, as the front-page stat numbers */
		.er-site-atlas-tab[aria-selected="true"] .er-site-atlas-tabnum {color: var(--color-8);}
		/* The switch Galaxy | Index: two halves of one pill, at the bar's right end */
		.er-site-atlas-switch {display: flex; margin-left: auto;}
		.er-site-atlas-switchbtn {font: inherit; font-size: var(--er-fs-sm); padding: 7px 16px; border: 1px solid var(--color-3); background: none; color: var(--color-5); cursor: pointer;}
		.er-site-atlas-switchbtn:first-child {border-radius: 20px 0 0 20px;}
		.er-site-atlas-switchbtn:last-child {border-radius: 0 20px 20px 0; margin-left: -1px;}
		.er-site-atlas-switchbtn:hover {background: var(--color-6);}
		.er-site-atlas-switchbtn[aria-pressed="true"] {background: var(--color-8); border-color: var(--color-8); color: var(--color-6); cursor: default;}
		/* View and panel share one cell: the view takes the whole width, the panel slides in over its right side
		   once an entry is picked and stays in view while a long view scrolls (phones: a sheet at the bottom) */
		.er-site-atlas-main {position: relative; display: grid; grid-template-columns: minmax(0, 1fr);}
		.er-site-atlas-views, .er-site-atlas-panel {grid-area: 1 / 1;}
		.er-site-atlas-views {min-width: 0;}
		.er-site-atlas-galaxy:not(.is-index) .er-site-atlas-indexview, .er-site-atlas-galaxy.is-index .er-site-atlas-galaxyview {display: none;}
		.er-site-atlas-galaxyview {position: relative;}
		.er-site-atlas-svg {display: block; width: 100%; height: auto;}
		.er-site-atlas-label {fill: var(--color-5); letter-spacing: 0.4px; font-family: inherit;}
		.er-site-atlas-label.is-done {fill: var(--color-8); font-weight: var(--er-fw-bold);} /* a completed constellation */
		.er-site-atlas-labellink .er-site-atlas-label {fill: var(--er-link); font-weight: var(--er-fw-bold);} /* the site's link style (SVG text: fill) */
		.er-site-atlas-labellink:hover .er-site-atlas-label {fill: var(--er-link-hover);}
		.er-site-atlas-next {fill: none; stroke: #ffd700; stroke-width: 1.5; transform-box: fill-box; transform-origin: center; animation: er-site-atlas-pulse 1.8s ease-out infinite;}
		@keyframes er-site-atlas-pulse {from {transform: scale(1); opacity: 0.9;} to {transform: scale(2.2); opacity: 0;}}
		.er-site-atlas-star {cursor: pointer;}
		.er-site-atlas-tw {animation: er-site-atlas-tw 3.2s ease-in-out infinite alternate;}
		@keyframes er-site-atlas-tw {from {opacity: 1;} to {opacity: 0.45;}}
		/* The picked entry: pale gold, the same in the Galaxy (its ring and link lines) and the Index (its row) */
		.er-site-atlas-links line {stroke: #e8d9a8; stroke-opacity: 0.55; stroke-width: 1;}
		.er-site-atlas-picked {fill: none; stroke: #e8d9a8; stroke-width: 1.2;}
		.er-site-atlas-tip {position: absolute; z-index: 4; max-width: 260px; padding: 7px 10px; border-radius: 8px; background: rgba(14, 24, 37, 0.95); border: 1px solid var(--color-3); color: var(--color-5); font-size: var(--er-fs-sm); line-height: 1.4; pointer-events: none;}
		.er-site-atlas-tip b {display: block; color: var(--color-8);}
		.er-site-atlas-key {position: absolute; left: 12px; bottom: 10px; display: flex; gap: 16px; font-size: var(--er-fs-sm); color: var(--color-5); pointer-events: none;}
		.er-site-atlas-key i {display: inline-block; width: 9px; height: 9px; margin-right: 6px; border-radius: 50%; border: 1.5px solid #8b7fe8; vertical-align: -1px;}
		.er-site-atlas-key i.is-seen {background: #fff; border-color: #fff; box-shadow: 0 0 0 3px rgba(231, 240, 248, 0.15);}
		.er-site-atlas-key i.is-next {border-color: #ffd700; box-shadow: 0 0 0 3px rgba(255, 215, 0, 0.25);}
		/* The Index: topics in columns, each topic with its read count; entries as links, read ones with ✓.
		   Headings and lists carry the block's class: the theme's rules for headings and lists in post content
		   (sizes, margins, indent) are more specific than a bare class. */
		.er-site-atlas-indexview {padding: 18px 20px 24px;}
		.er-site-atlas-ixtype {display: none;} /* the type's name: only without JavaScript, where every type shows */
		.er-site-atlas-ixcols {columns: 4 330px; column-gap: 28px;} /* 330px: a topic's line (name | 2 of 10 read, Links Here / Out) stays on one line */
		.er-site-atlas-topic {break-inside: avoid; margin-bottom: 16px;}
		.er-site-atlas-galaxy .er-site-atlas-topichead {display: flex; align-items: baseline; gap: 8px; margin: 0 0 4px; padding-bottom: 4px; border-bottom: 1px solid var(--color-4); font-size: var(--er-fs-sm); font-weight: var(--er-fw-bold); line-height: var(--er-lh-tight); color: var(--color-8);}
		.er-site-atlas-topichead a {color: var(--color-8);} /* a topic's page: light like a heading, underlined on hover */
		.er-site-atlas-topichead a:hover {color: var(--color-8); text-decoration: underline;}
		.er-site-atlas-topicn {margin-left: -2px; font-size: var(--er-fs-xs); font-weight: var(--er-fw-normal); color: var(--color-5); white-space: nowrap;} /* "| 2 of 10 read", right after the name */
		.er-site-atlas-topicn:not(:empty)::before {content: "|"; margin-right: 6px; color: var(--color-3);}
		.er-site-atlas-ixhead {margin-left: auto; font-size: var(--er-fs-xs); font-weight: var(--er-fw-normal); color: var(--color-5); white-space: nowrap;} /* "Links Here / Out", above the numbers */
		.er-site-atlas-topictoggle {display: none;}
		.er-site-atlas-galaxy .er-site-atlas-topic ul {list-style: none; margin: 0 !important; padding: 0 !important;} /* !important: the theme's list rule in post content (indent + gap) */
		.er-site-atlas-galaxy .er-site-atlas-topic li {display: flex; align-items: baseline; gap: 8px; margin: 0 !important; padding: 2px 0; font-size: var(--er-fs-sm); line-height: var(--er-lh-tight);}
		.er-site-atlas-ixn {margin-left: auto; font-size: var(--er-fs-xs); color: var(--color-5); white-space: nowrap;} /* ↙ 4 ↗ 1 */
		.er-site-atlas-topic li.is-read > a::before {content: "✓ ";}
		.er-site-atlas-topic li.is-picked {box-shadow: inset 2px 0 0 #e8d9a8; padding-left: 10px; margin-left: -10px !important;}
		.er-site-atlas-topic li.is-picked > a {color: #e8d9a8;}
		/* The panel: the picked entry, its Links Here and Links Out, Open Entry; slides in from the right (its ×
		   slides it away, the entry stays picked). Enlarged: it starts below the enlarged view's × (top right). */
		.er-site-atlas-panel {position: sticky; z-index: 2; top: calc(var(--site-atlas-top, 0px) + var(--site-atlas-bar, 0px)); justify-self: end; align-self: start; width: 280px; max-height: calc(100vh - var(--site-atlas-top, 0px) - var(--site-atlas-bar, 0px)); overflow-y: auto; padding: 18px; border-left: 1px solid var(--color-4); border-bottom: 1px solid var(--color-4); border-radius: 0 0 0 12px; background: var(--color-10); box-shadow: -10px 0 24px rgba(0, 0, 0, 0.35); font-size: var(--er-fs-sm); line-height: var(--er-lh-tight); transform: translateX(105%); visibility: hidden; transition: transform 0.25s ease, visibility 0s 0.25s;}
		.er-site-atlas-panel.is-open {transform: none; visibility: visible; transition: transform 0.25s ease;}
		@media (min-width: 600px) {.er-enlarge-layer .er-site-atlas-panel {top: var(--site-atlas-bar, 0px); max-height: calc(100vh - var(--site-atlas-bar, 0px) - 56px);}} /* phones: the sheet at the bottom, enlarged too */
		.is-full .er-site-atlas-panel {margin-top: 56px; border-top: 1px solid var(--color-4); border-radius: 12px 0 0 12px;}
		.er-site-atlas-main > .er-enlarge-close {z-index: 3;} /* the enlarged view's ×: top right (Eric Companion CSS), over both views */
		.is-full .er-site-atlas-indexview {padding-top: 56px;} /* enlarged: the Index starts below that × */
		.er-site-atlas-galaxy .er-site-atlas-panel p {margin: 0;}
		.er-site-atlas-ptitle {padding-right: 28px; font-size: var(--er-fs-md); font-weight: var(--er-fw-bold); color: var(--color-8);}
		.er-site-atlas-pmeta, .er-site-atlas-plabel {margin-top: 4px !important; font-size: var(--er-fs-xs); color: var(--color-5);}
		.er-site-atlas-plabel {margin-top: 16px !important;}
		.er-site-atlas-galaxy .er-site-atlas-panel ul {list-style: none; margin: 6px 0 0 !important; padding: 0 !important;}
		.er-site-atlas-galaxy .er-site-atlas-panel li {margin: 0 !important; padding: 2px 0;}
		.er-site-atlas-panel li.is-read > a::before {content: "✓ ";}
		.er-site-atlas-galaxy .er-site-atlas-open {display: inline-block; margin-top: 18px; padding: 7px 16px; font-size: var(--er-fs-sm);} /* the site's button (wp-element-button), a bit smaller */
		.er-site-atlas-close {position: absolute; right: 10px; top: 12px; width: 32px; height: 32px; padding: 0; border: 0; border-radius: 50%; background: none; color: var(--color-5); font-size: 22px; line-height: 1; cursor: pointer;}
		.er-site-atlas-close:hover {color: var(--color-8);}
		@media (max-width: 599px) {
			.er-site-atlas-panel {position: fixed; z-index: 100001; left: 0; right: 0; top: auto; bottom: 0; width: auto; max-height: 55vh; margin-top: 0; border-left: 0; border-bottom: 0; border-top: 1px solid var(--color-4); border-radius: 12px 12px 0 0; box-shadow: 0 -10px 24px rgba(0, 0, 0, 0.45); transform: translateY(105%); justify-self: stretch;} /* above the enlarged view's layer too; stretch: the panel's justify-self end would also shrink the fixed sheet */
			.is-full .er-site-atlas-panel {margin-top: 0; border-radius: 12px 12px 0 0;}
		}
		/* Phones: the bar's types in a drawer behind one button (right under it, over the view); a topic's
		   entries open with its + (a picked entry's topic opens by itself) */
		.er-site-atlas-picker {display: contents;}
		.er-site-atlas-pick {display: none;}
		@media (max-width: 599px) {
			.er-site-atlas-tabbar {padding: 12px 14px; gap: 8px;}
			.er-site-atlas-pick {display: flex; align-items: center; gap: 6px; flex: 1 1 0; min-width: max-content; white-space: nowrap;} /* never cut: when it and the switch no longer fit side by side (many entries read), the switch goes to its own line */
			:is(.er-site-atlas-pick, .er-site-atlas-switchbtn) {padding-left: 10px; padding-right: 10px;} /* side by side down to 360px */
			.er-site-atlas-pick svg {flex: none; margin-left: auto; transition: transform 0.2s;}
			.is-open .er-site-atlas-pick svg {transform: rotate(180deg);}
			.er-site-atlas-picker {display: none; position: absolute; left: 0; right: 0; top: var(--site-atlas-drawer-top, 100%); flex-direction: column; gap: 10px; padding: 14px; background: var(--color-10); border-bottom: 1px solid var(--color-4); box-shadow: 0 10px 18px rgba(0, 0, 0, 0.35);}
			.is-open .er-site-atlas-picker {display: flex;}
			.er-site-atlas-picker .er-site-atlas-tabs {flex-direction: column; flex-wrap: nowrap;}
			.er-site-atlas-picker .er-site-atlas-tab {display: flex; justify-content: space-between;}
			.er-site-atlas-indexview {padding: 12px 14px 18px;}
			.er-site-atlas-galaxy.is-ready .er-site-atlas-topictoggle {display: block; flex: none; width: 24px; padding: 0; border: 0; background: none; color: var(--er-link); font: inherit; font-weight: var(--er-fw-bold); cursor: pointer;}
			.er-site-atlas-topictoggle::before {content: "+";}
			.er-site-atlas-topictoggle[aria-expanded="true"]::before {content: "\2212";}
			.er-site-atlas-galaxy.is-ready .er-site-atlas-topic:not(.is-open) :is(ul, .er-site-atlas-ixhead) {display: none;} /* closed: its entries and their column label */
			.er-site-atlas-galaxy .er-site-atlas-topichead {flex-wrap: wrap;} /* too narrow for one line: the label "Links Here / Out" goes below, at the right */
			.er-site-atlas-galaxy.is-ready .er-site-atlas-topictoggle {margin-left: auto;}
			.er-site-atlas-ixhead {order: 1; flex: 1 0 100%; text-align: right;}
		}
		/* Enlarge (shared look and layer: Eric Companion CSS, script: Eric Companion PHP 1f). Here: the button's
		   place, and the block's width in the layer: --site-atlas-full-w from the script - as wide as the Galaxy fits
		   the window's height (panel included); a Galaxy too tall for that (Posts, Interests) takes the full width
		   and scrolls, the bar on top. */
		.er-site-atlas-galaxyview > .er-enlarge-btn {position: absolute; z-index: 2; left: 10px; top: 10px;}
		/* Reset (the view of a first visit; look: Eric Companion CSS B10): top right of the Galaxy, left of the open panel,
		   enlarged beside the × */
		.er-site-atlas-reset {position: absolute; z-index: 2; right: 10px; top: 10px; transition: right 0.25s ease;}
		@media (min-width: 600px) {.er-site-atlas-galaxy:not(.is-full) .er-site-atlas-main:has(.er-site-atlas-panel.is-open) .er-site-atlas-reset {right: 290px;}} /* the panel: 280px */
		.is-full .er-site-atlas-reset {top: 12px; right: 54px;} /* the × (Eric Companion CSS): 36px at 10px */
		.er-enlarge-layer > .er-site-atlas-galaxy {width: min(100%, var(--site-atlas-full-w, 100%));}
		.er-enlarge-layer .er-site-atlas-tabbar {top: 0;}
		.er-site-atlas-link {display: block; width: 100%; font-size: var(--er-fs-sm);}
		.er-site-atlas-qrcode:has(svg) {margin-top: 16px; width: 220px; padding: 10px; background: #fff; border-radius: 10px;}
		.er-site-atlas-qrcode:empty {display: none;} /* until it shows something: no space, no gap, even inside a Row */
		.er-site-atlas-qrcode svg {display: block; width: 100%; height: auto;}
		.er-site-atlas-qrcode .er-site-atlas-link {margin-top: 16px;}
		.er-site-atlas-stat.is-big {display: block; font-size: var(--er-fs-xl); font-weight: var(--er-fw-bold); line-height: 1.2; color: var(--color-4);} /* xl: long constellation names wrap between words */
		body.dark-mode .er-site-atlas-stat.is-big {color: var(--color-7);}
		:is(body, body.dark-mode) .er-site-atlas-stat.is-big.is-num {color: var(--er-purple);} /* a number: the site's number purple (as the counters), counts up */
		.er-site-atlas-stat.is-note {display: block; font-style: italic; text-align: left;} /* the note under a card's value: no justified gaps */
		.er-site-atlas-msg {margin: 0.5rem 0 0; font-size: var(--er-fs-sm); color: var(--site-atlas-head);}
		.er-site-atlas-msg:empty {display: none;}
		@media (prefers-reduced-motion: reduce) {.er-site-atlas-arc, .er-site-atlas-bar i {transition: none;} .er-site-atlas-next {animation: none; transform: scale(1.6); opacity: 0.8;}}
	</style>
	<noscript><style id="er-site-atlas-noscript-css">
		/* Without JavaScript: the Index of every type is the whole block (no Galaxy, no bar, no panel) */
		.er-site-atlas-galaxy .er-site-atlas-galaxyview, .er-site-atlas-tabbar, .er-site-atlas-panel {display: none !important;}
		.er-site-atlas-galaxy .er-site-atlas-indexview {display: block !important;}
		.er-site-atlas-main {grid-template-columns: minmax(0, 1fr);}
		.er-site-atlas-ixtype {display: block; margin: 0 0 10px; font-weight: var(--er-fw-bold); color: var(--color-8);}
		.er-site-atlas-ix + .er-site-atlas-ix {margin-top: 24px;}
	</style></noscript>
	<?php
} );

add_action( 'wp_footer', function () {
	if ( empty( $GLOBALS['er_site_atlas_journey'] ) ) {
		return;
	}
	$cfg = array( 'ajax' => admin_url( 'admin-ajax.php' ), 'self' => er_site_atlas_place(), 'list' => er_site_atlas_list_name(), 'link' => er_site_atlas_link_name(), 'texts' => er_site_atlas_texts(), 'hues' => er_site_atlas_hues() ); // self: this page, if it is a place
	?>
	<script id="er-site-atlas-journey-js">
	<?php echo er_site_atlas_js_lib(); ?>
	window.erSiteAtlas = <?php echo wp_json_encode( $cfg ); ?>;
	(function () {
		var CFG = window.erSiteAtlas || {};
		var T = CFG.texts || {};
		var LIST = CFG.list, LINK = CFG.link; // the browser list's name, the personal link code's name
		var TYPES = [['page', T.pages], ['post', T.posts], ['my-interests', T.interests], ['my-quotes', T.quotes], ['my-traits', T.traits]];
		var HUES = CFG.hues; // er_site_atlas_hues() in SETTINGS
		var NS = 'http://www.w3.org/2000/svg';
		var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		var items = [], byId = {}, seen = {}, hist = {}, links = {}, here = {}, current = 'page';
		var explorers = 0, week = 0, countries = [];
		var nextId = 0; // the Almost-there card's next entry: it pulses in the Galaxy

		// The building blocks are optional: each part only runs where its block is on the page
		var P = document.querySelector('.er-site-atlas-progress');
		var S = document.querySelector('.er-site-atlas-galaxy');
		var Q = document.querySelector('.er-site-atlas-qrcode');
		var C = document.querySelectorAll('.er-site-atlas-countries');
		var first = document.querySelector('.er-site-atlas-progress, .er-site-atlas-galaxy, .er-site-atlas-countries, .er-site-atlas-qrcode, [data-site-atlas-stat]');
		if (!first) return;

		function el(tag, attrs, parent) {
			var e = document.createElementNS(NS, tag);
			for (var k in attrs) e.setAttribute(k, attrs[k]);
			if (parent) parent.appendChild(e);
			return e;
		}
		// A visible note only where the visitor arrives (welcome back, loading failed)
		function say(text) {
			var spot = first.closest('p, h1, h2, h3, h4, h5, h6') || first, note = spot.__note;
			if (!note) {
				note = spot.__note = document.createElement('p');
				note.className = 'er-site-atlas-msg';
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
					post('er_site_atlas_store', { link: m[1], ids: list.join(','), explored: list.length }).catch(function () {});
					say(added ? T.restored.replace('%d', added) : T.restoredNone);
				})
				.catch(function () { say(T.failed); });
		}

		// ---- Seeded randomness, so every star keeps its place on every visit ----
		function rng(seed) {
			var s = seed % 2147483647; if (s <= 0) s += 2147483646;
			return function () { s = s * 16807 % 2147483647; return (s - 1) / 2147483646; };
		}
		function hash(text) { // a stable number from a name, as a seed for rng()
			var h = 7;
			for (var i = 0; i < text.length; i++) h = (h * 31 + text.charCodeAt(i)) % 2147483647;
			return h;
		}

		// ---- Numbers ----
		function pct(n, of) {
			if (!of) return '0%';
			var p = n / of * 100;
			return (p > 0 && p < 1) ? '<1%' : Math.floor(p) + '%';
		}
		function counts() {
			var c = {}, all = 0, done = 0;
			TYPES.forEach(function (t) { c[t[0]] = [0, 0]; });
			items.forEach(function (it) { c[it.y][1]++; all++; if (seen[it.i]) { c[it.y][0]++; done++; } });
			return { per: c, all: all, done: done };
		}
		// Level: where this visitor stands among the visitors of the last 90 days. Only the
		// standing is shown ("among the top 5%"), never a number about the others.
		function level(own) {
			var names = T.levels, visitors = 0, max = 0;
			Object.keys(hist).forEach(function (k) { visitors += hist[k]; max = Math.max(max, +k); });
			function share(n) { // share of visitors who read fewer than n entries, in %
				var below = 0;
				Object.keys(hist).forEach(function (k) { if (+k < n) below += hist[k]; });
				return visitors ? below / visitors * 100 : 100;
			}
			function rank(n) { // 0 Newcomer … 4 Legend
				var p = share(n);
				return p < 50 ? 0 : (p >= 99 && n >= max ? 4 : (p >= 99 ? 3 : (p >= 90 ? 2 : 1)));
			}
			var now = rank(own), need = own + 1;
			while (need <= max + 1 && rank(need) <= now) need++;
			var more = need - own, up = rank(need);
			if (now === 4) return [names[4], T.lvLegend];
			var next = [{ b: names[up] }, ' ' + (more === 1 ? T.lvIn1 : T.lvInN.replace('%d', more))]; // "Explorer in 1 more entry"
			if (now === 0) return [names[0], next];
			var top = [1, 2, 5, 10, 25, 50].filter(function (x) { return x >= 100 - share(own); })[0];
			return [names[now], [T.lvTop.replace('%s', top + '%') + ' · '].concat(next)];
		}
		// Constellations: one per type and term (Personal pages and Personal quotes are two). In site
		// order: pages along the page tree, the rest by publication.
		function constellations() {
			var map = {};
			items.forEach(function (it) {
				it.g.forEach(function (g) {
					var k = it.y + '|' + g;
					(map[k] = map[k] || { name: g, url: links[k], quote: it.y === 'my-quotes', list: [] }).list.push(it);
				});
			});
			return Object.keys(map).map(function (k) {
				var t = map[k];
				if (t.list[0].y === 'page') t.list.sort(function (a, b) { return a.u < b.u ? -1 : 1; });
				t.read = t.list.filter(function (it) { return seen[it.i]; }).length;
				t.left = t.list.length - t.read;
				return t;
			});
		}
		// A constellation name links to the constellation's own page; a quote constellation carries the quote ring
		function constellationPart(t) { return { a: [t.url || '', t.name], q: t.quote }; }
		function achievements(c) {
			var lv = level(c.done), all = constellations(), done = 0, fav = null, near = null;
			all.forEach(function (t) {
				if (!t.left) done++;
				if (t.read && (!fav || t.read > fav.read || (t.read === fav.read && t.left < fav.left))) fav = t;
				if (t.left && (!near || (t.read > 0) > (near.read > 0) || ((t.read > 0) === (near.read > 0) && t.left < near.left))) near = t;
			});
			// The next unread entry (erSiteAtlasLib.next)
			var next = near ? byId[erSiteAtlasLib.next(near.list.map(function (it) { return it.i; }), CFG.self, function (id) { return seen[id]; })] : null;
			nextId = next ? next.i : 0;
			return {
				level: lv[0], 'level-note': lv[1],
				completed: String(done), 'completed-note': done ? (done === 1 ? T.done1 : T.doneN) : T.done0,
				favourite: fav ? [constellationPart(fav)] : '—', 'favourite-note': fav ? (fav.read === 1 ? T.fav1 : T.favN.replace('%d', fav.read)) : T.favNone,
				almost: near ? [constellationPart(near)] : '✓',
				'almost-note': near ? [(near.left === 1 ? T.near1 : T.nearN.replace('%d', near.left)) + ' ', { a: [next.u, next.t] }] : T.nearAll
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
				s['my-country-note'] = [T.countryNote.slice(0, at), { b: country(cc) }, T.countryNote.slice(at + 2)];
				s['my-country-n'] = String(Math.max(here ? here[1] : 0, 1)); // the visitor counts too (figures are cached 15 min)
			}
		}
		function stats(c) {
			var s = achievements(c);
			s.percent = pct(c.done, c.all);
			s.explored = String(c.done);
			s.total = String(c.all);
			crowd(s);
			return s;
		}
		// A number on its own line (size="big"): purple, counting up (Number Counter's erCountUp; without it the
		// value shows at once). "<1%" stays as it is. The ring's percentage is purple too, but does not count:
		// it sits at the top, a visitor would scroll past before it ends.
		function countUp(e, v) {
			if (window.erCountUp && /^[\d,]+%?$/.test(v)) window.erCountUp(e, v); else e.textContent = v;
		}
		function isNumber(v) { return typeof v === 'string' && /^(<1|[\d,]+)%?$/.test(v); }
		function numbers() {
			var c = counts(), s = stats(c);
			document.querySelectorAll('[data-site-atlas-stat]').forEach(function (e) {
				var v = s[e.getAttribute('data-site-atlas-stat')];
				if (v === undefined) return;
				var num = e.classList.contains('is-big') && isNumber(v);
				e.classList.toggle('is-num', num);
				if (num) { countUp(e, v); return; }
				e.textContent = '';
				// A value is a text, or a list of parts: texts, { b: bold }, { a: [href, text] }
				(Array.isArray(v) ? v : [v]).forEach(function (part) {
					var node = part;
					if (part && part.b) { node = document.createElement('b'); node.textContent = part.b; }
					else if (part && part.a) {
						node = document.createElement(part.a[0] ? 'a' : 'span');
						if (part.a[0]) node.href = part.a[0];
						node.textContent = part.a[1];
						if (part.q) node.className = 'er-quote-mark'; // the quote ring (Eric Companion CSS)
					}
					e.append(node);
				});
			});
			if (P) progress(c);
			return c;
		}

		// ---- [er_site_atlas_progress]: ring and bars ----
		function progress(c) {
			var len = 2 * Math.PI * 46;
			P.querySelector('.er-site-atlas-arc').setAttribute('stroke-dasharray', (c.all ? c.done / c.all * len : 0) + ' ' + len);
			P.querySelector('.er-site-atlas-pct').textContent = pct(c.done, c.all);
			P.querySelector('.er-site-atlas-of').textContent = T.of.replace('%1$d', c.done).replace('%2$d', c.all);
			var bars = P.querySelector('.er-site-atlas-bars');
			bars.textContent = '';
			TYPES.forEach(function (t) {
				var v = c.per[t[0]];
				var name = document.createElement('span'); name.textContent = t[1];
				var bar = document.createElement('span'); bar.className = 'er-site-atlas-bar';
				var fill = document.createElement('i'); fill.style.width = (v[1] ? v[0] / v[1] * 100 : 0) + '%';
				bar.appendChild(fill);
				bar.setAttribute('role', 'progressbar');
				bar.setAttribute('aria-label', t[1]);
				bar.setAttribute('aria-valuemin', '0');
				bar.setAttribute('aria-valuemax', String(v[1]));
				bar.setAttribute('aria-valuenow', String(v[0]));
				var num = document.createElement('span'); num.textContent = v[0] + '/' + v[1];
				bars.append(name, bar, num);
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

		// ---- [er_site_atlas_galaxy]: Galaxy | Index ----
		var view = 'galaxy', picked = 0, pos = {}; // the view shown, the picked entry, where each entry's stars are in the Galaxy drawn
		var linkLayer = null, pickLayer = null;     // the Galaxy's layers for the picked entry's link lines and ring
		function inType(it, type) { return it.r || it.y === type || it.h === type; } // drawn in the Galaxy of that type (the front page: in every one)
		function clusters(type) {
			var map = {}, order = [], hub = [];
			items.forEach(function (it) {
				if (it.r) return;                                                            // the front page: above every galaxy
				if (it.h === type || (it.y === type && !it.g.length && !it.h)) hub.push(it); // the middle
				if (it.y !== type) return;
				it.g.forEach(function (g) {                                                  // a star in each of its constellations
					if (!map[g]) { map[g] = []; order.push(g); }
					map[g].push(it);
				});
			});
			order.sort(function (a, b) { return a.localeCompare(b); });
			hub.sort(function (a, b) { return (b.h === type) - (a.h === type); });
			return { list: order.map(function (g) { return [g, map[g]]; }), hub: hub };
		}

		function tabs() {
			var box = S.querySelector('.er-site-atlas-tabs'), c = counts();
			box.textContent = '';
			TYPES.forEach(function (t) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'er-site-atlas-tab';
				b.setAttribute('role', 'tab');
				b.setAttribute('aria-selected', t[0] === current ? 'true' : 'false');
				b.setAttribute('aria-controls', 'er-site-atlas-view');
				var n = document.createElement('span');
				n.className = 'er-site-atlas-tabnum';
				n.textContent = c.per[t[0]][0] + '/' + c.per[t[0]][1];
				b.append(t[1] + ' ', n);
				b.addEventListener('click', function () { setType(t[0]); });
				box.appendChild(b);
				if (t[0] === current) pick(t[1], n.textContent);
			});
		}

		// Phones: the button that opens the type list shows the current type and its numbers
		function pick(name, num) {
			var p = S.querySelector('.er-site-atlas-pick');
			if (!p) return;
			var n = document.createElement('span');
			n.className = 'er-site-atlas-tabnum';
			n.textContent = num;
			p.replaceChildren(name + ' ', n);
			p.insertAdjacentHTML('beforeend', '<svg viewBox="0 0 12 12" width="12" height="12" aria-hidden="true" focusable="false"><path d="M2 4l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>');
		}
		function drawer(on) {
			var bar = S.querySelector('.er-site-atlas-tabbar'), p = S.querySelector('.er-site-atlas-pick');
			if (!p || on === bar.classList.contains('is-open')) return;
			if (on) bar.style.setProperty('--site-atlas-drawer-top', (p.offsetTop + p.offsetHeight + 8) + 'px'); // right under the button
			bar.classList.toggle('is-open', on);
			p.setAttribute('aria-expanded', String(on));
		}

		// Reset: the view of a first visit (Pages, Galaxy, nothing picked, panel closed); the reading progress stays
		function reset() {
			drawer(false);
			keepBar(function () { current = TYPES[0][0]; view = 'galaxy'; picked = 0; tabs(); show(); });
			remember();
		}

		function setType(type) {
			drawer(false);
			keepBar(function () { current = type; tabs(); show(); });
			remember();
		}

		// Where the visitor was in the block (type, view, picked entry, panel open, scroll position), kept for this
		// browser tab only (sessionStorage: gone with the tab, never sent anywhere). Coming back to the page in
		// the same tab, the block opens as it was left; back to it with the browser's Back, at the same spot too.
		var MEMORY = LIST + '_view';
		function remember() {
			try { sessionStorage.setItem(MEMORY, JSON.stringify({ type: current, view: view, picked: picked, open: P2.classList.contains('is-open'), y: Math.round(scrollY) })); } catch (e) {}
		}
		function recall() {
			// From an entry's card This Entry (Site Journey →, #pick=id): its galaxy, the entry picked, the panel open,
			// the page at the block. The address loses the #pick again.
			var hp = /^#pick=(\d+)$/.exec(location.hash);
			if (hp && byId[+hp[1]]) {
				history.replaceState(null, '', location.pathname + location.search);
				current = byId[+hp[1]].y; view = 'galaxy'; picked = +hp[1];
				return { open: true, pick: true };
			}
			var m = null;
			try { m = JSON.parse(sessionStorage.getItem(MEMORY)); } catch (e) {}
			if (!m || !TYPES.some(function (t) { return t[0] === m.type; })) return null;
			current = m.type;
			view = m.view === 'index' ? 'index' : 'galaxy';
			picked = byId[m.picked] ? m.picked : 0;
			return m;
		}
		// The view of the current type: Galaxy or Index, the switch and the panel
		function show() {
			S.classList.toggle('is-index', view === 'index');
			S.querySelectorAll('.er-site-atlas-switchbtn').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-view') === view)); });
			if (view === 'galaxy') galaxy(); else index();
			panel();
		}

		function galaxy() {
			var svg = S.querySelector('.er-site-atlas-svg'), wide = S.querySelector('.er-site-atlas-galaxyview').clientWidth >= 600;
			tip.hidden = true; // its star is about to be redrawn
			pos = {};
			var cl = clusters(current), n = cl.list.length, hub = cl.hub.length > 0;
			var vw = wide ? 1000 : 420;
			// The front page sits above everything, in every galaxy, in a band of its own at the top.
			// Its line runs straight down to the middle, so no constellation may sit in the centre
			// column above it: an even number of columns, and on phones a lone constellation goes below (too
			// narrow to sit beside that line; wide, it sits beside it like the others and the galaxy stays as low).
			var root = items.filter(function (it) { return it.r; })[0], top = root ? (wide ? 70 : 84) : 0;
			// Up to 4 constellations around a hub: one row (4 columns keep a cell wider than tall, so nothing
			// gets smaller and the galaxy stays low); more than 4: two rows or more, as before.
			var cols = wide ? (n > 8 ? (hub ? 4 : 5) : (n > 4 ? (hub && !root ? 3 : 4) : (hub ? (n === 1 ? 1 : n + n % 2) : n))) : Math.min(n, 2);
			cols = Math.max(1, cols);
			var rows = Math.max(1, Math.ceil(n / cols));
			// With a hub the clusters sit above and below a free band in the middle
			var topRows = hub ? (root && n === 1 && !wide ? 0 : Math.ceil(rows / 2)) : rows, band = hub ? 90 : 0;
			var ch = wide ? 210 : 190, cw = vw / cols, vh = top + rows * ch + band + 26; // 26: room for the key
			svg.textContent = '';
			svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + vh);
			var r = rng(4242), nameBottom = 0;
			// A constellation's size follows its number of entries (the largest fills its cell), and
			// each constellation gets its own tilt and elongation from its name: no two look alike
			var most = Math.max.apply(null, cl.list.map(function (c) { return c[1].length; }).concat(1));
			// Nebulae first, then the far stars, then the constellations on top
			var centers = cl.list.map(function (c, i) {
				var col = i % cols, row = Math.floor(i / cols), inLast = n - (rows - 1) * cols;
				var off = (row === rows - 1) ? (cols - inLast) * cw / 2 : 0;
				var y = top + ch * row + ch / 2 - 8 + (row >= topRows ? band : 0);
				var size = Math.max(0.45, c[1].length / most), shape = rng(hash(c[0]));
				return [off + cw * col + cw / 2 + (r() - 0.5) * cw * 0.7, y + (r() - 0.5) * ch * 0.55, Math.min(cw, ch) * 0.38 * size, shape() * Math.PI, 0.45 + shape() * 0.5];
			});
			// Scattered like a real sky, not in rank and file: the cells above are only a starting point,
			// each moved well off its cell. Then each constellation counts as a box (nebula plus its name
			// below) and boxes push apart until none overlap. All stay inside the map's width, off the hub
			// stars and off the middle line; if they need more room, the galaxy grows taller.
			var hubAt = top + topRows * ch + band / 2 - 6, gap = 12;
			function area(c, i) { // [left, top, right, bottom] of a nebula with its name
				var m = c[2] * 1.45, half = Math.max(m, (cl.list[i][0].length + 6) * (wide ? 4.2 : 4.8));
				return [c[0] - half, c[1] - m, c[0] + half, c[1] + m + 34];
			}
			for (var pass = 0; pass < 120; pass++) {
				centers.forEach(function (a, i) {
					centers.forEach(function (b, j) {
						if (j <= i) return;
						var A = area(a, i), B = area(b, j);
						var ox = Math.min(A[2], B[2]) - Math.max(A[0], B[0]) + gap, oy = Math.min(A[3], B[3]) - Math.max(A[1], B[1]) + gap;
						if (ox <= 0 || oy <= 0) return;
						if (ox < oy) { var sx = a[0] < b[0] ? -1 : 1; a[0] += sx * ox / 2; b[0] -= sx * ox / 2; }
						else { var sy = a[1] < b[1] ? -1 : 1; a[1] += sy * oy / 2; b[1] -= sy * oy / 2; }
					});
				});
				centers.forEach(function (c, i) {
					var A = area(c, i), half = (A[2] - A[0]) / 2, m = c[1] - A[1];
					if (hub) { // the hub stars with their names: a box nobody may enter
						var hw = (cl.hub.length - 1) * (wide ? 75 : 55) + (wide ? 75 : 60), H = [vw / 2 - hw, hubAt - 24, vw / 2 + hw, hubAt + 34];
						var hx = Math.min(A[2], H[2]) - Math.max(A[0], H[0]) + gap, hy = Math.min(A[3], H[3]) - Math.max(A[1], H[1]) + gap;
						if (hx > 0 && hy > 0) { if (hx < hy) c[0] += c[0] < vw / 2 ? -hx : hx; else c[1] += c[1] < hubAt ? -hy : hy; }
					}
					if (root && hub && c[1] < hubAt && Math.abs(c[0] - vw / 2) < m + 12) c[0] += c[0] < vw / 2 ? -4 : 4;
					c[0] = Math.min(vw - half, Math.max(half, c[0]));
					c[1] = Math.max(top + m, c[1]);
				});
			}
			// Taller if the constellations needed the room (the far stars below fill the new height too)
			vh = Math.max(vh, Math.max.apply(null, centers.map(function (c, i) { return area(c, i)[3]; })) + 26);
			svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + vh);
			centers.forEach(function (c, i) {
				var h = HUES[i % HUES.length], t = c[3], tilt = 'rotate(' + (t * 180 / Math.PI) + ' ' + c[0] + ' ' + c[1] + ')', ry = Math.max(c[4], 0.6);
				c[5] = c[1]; // the nebula's lowest point: the constellation's name goes below it
				[[0, 0, 1.2, 0.95, 0.07], [0.25, -0.1, 1, 0.7, 0.07], [-0.2, 0.12, 0.5, 0.4, 0.09]].forEach(function (e) {
					var dx = c[2] * e[0], dy = c[2] * e[1], ex = c[2] * e[2], ey = c[2] * e[3] * ry;
					el('ellipse', { cx: c[0] + dx, cy: c[1] + dy, rx: ex, ry: ey, fill: h, opacity: e[4], transform: tilt }, svg);
					c[5] = Math.max(c[5], c[1] + dx * Math.sin(t) + dy * Math.cos(t) + Math.sqrt(Math.pow(ex * Math.sin(t), 2) + Math.pow(ey * Math.cos(t), 2)));
				});
			});
			for (var s = 0; s < (wide ? 260 : 130); s++) {
				var big = r() > 0.9;
				el('circle', { cx: r() * vw, cy: r() * vh, r: big ? 1.1 : 0.6, fill: big ? '#8da6b9' : '#3a4f66', opacity: 0.4 + r() * 0.6 }, svg);
			}
			// Hub stars in the middle: side by side if there is more than one
			var hubY = top + topRows * ch + band / 2 - 6, step = wide ? 150 : 110;
			var hubs = cl.hub.map(function (it, k) { return [vw / 2 + (k - (cl.hub.length - 1) / 2) * step, hubY, it]; });
			var rx = vw / 2, ry = top - (wide ? 24 : 28); // the front page's spot (drawn last)
			hubs.forEach(function (hb) {
				centers.forEach(function (c) {
					el('line', { x1: hb[0], y1: hb[1], x2: c[0], y2: c[1], stroke: '#8da6b9', 'stroke-opacity': 0.25, 'stroke-dasharray': '2 5', 'stroke-width': 1 }, svg);
				});
				if (root) el('line', { x1: rx, y1: ry, x2: hb[0], y2: hb[1], stroke: '#e7f0f8', 'stroke-opacity': 0.35, 'stroke-dasharray': '2 5', 'stroke-width': 1 }, svg);
			});
			linkLayer = el('g', { 'class': 'er-site-atlas-links' }, svg); // the picked entry's links: under the stars
			cl.list.forEach(function (c, i) {
				var cx = centers[i][0], cy = centers[i][1], rad = centers[i][2], tilt = centers[i][3], flat = centers[i][4], h = HUES[i % HUES.length];
				// Stars scattered like a real constellation: each takes, of 12 random spots in the
				// constellation's tilted, elongated area, the one farthest from the stars already
				// placed. Seeded by entry and constellation: every star keeps its place on every visit,
				// and a new entry adds a star without moving the others.
				var placed = [];
				var pts = c[1].map(function (it) {
					var rr = rng(it.i + hash(c[0]) % 100000), best = null;
					for (var k = 0; k < 12; k++) {
						var a = rr() * 6.283, d = Math.sqrt(rr()), px = Math.cos(a) * d, py = Math.sin(a) * d * flat, gap = 9;
						placed.forEach(function (q) { gap = Math.min(gap, Math.pow(q[0] - px, 2) + Math.pow(q[1] - py, 2)); });
						if (!best || gap > best[2]) best = [px, py, gap];
					}
					placed.push(best);
					var x = best[0] * Math.cos(tilt) - best[1] * Math.sin(tilt), y = best[0] * Math.sin(tilt) + best[1] * Math.cos(tilt);
					return [cx + x * rad, cy + y * rad * 0.85, it];
				});
				var lowest = Math.max(centers[i][5], Math.max.apply(null, pts.map(function (p) { return p[1]; })) + 8); // below nebula and stars
				// Constellation lines: each star joins its nearest star already in the figure
				var inFig = [0];
				while (inFig.length < pts.length) {
					var best = null;
					for (var a = 0; a < inFig.length; a++) {
						for (var b = 0; b < pts.length; b++) {
							if (inFig.indexOf(b) >= 0) continue;
							var dd = Math.pow(pts[inFig[a]][0] - pts[b][0], 2) + Math.pow(pts[inFig[a]][1] - pts[b][1], 2);
							if (!best || dd < best[2]) best = [inFig[a], b, dd];
						}
					}
					inFig.push(best[1]);
					// A line between two read stars lights up, so reading draws the figure
					var lit = seen[pts[best[0]][2].i] && seen[pts[best[1]][2].i];
					el('line', { x1: pts[best[0]][0], y1: pts[best[0]][1], x2: pts[best[1]][0], y2: pts[best[1]][1], stroke: h, 'stroke-opacity': lit ? 0.95 : 0.35, 'stroke-width': lit ? 1.6 : 1 }, svg);
				}
				var done = 0;
				pts.forEach(function (p) { star(svg, p[0], p[1], p[2], h, false); if (seen[p[2].i]) done++; });
				var full = done === c[1].length; // a completed constellation
				// The name opens the constellation's own page (where there is one)
				var url = links[current + '|' + c[0]], holder = url ? el('a', { href: url, tabindex: '-1', 'class': 'er-site-atlas-labellink' }, svg) : svg;
				var ty = lowest + (wide ? 24 : 30); // a clear gap below the nebula (more on narrow screens: larger text)
				nameBottom = Math.max(nameBottom, ty);
				var t = el('text', { x: cx, y: ty, 'text-anchor': 'middle', 'class': 'er-site-atlas-label' + (full ? ' is-done' : ''), 'font-size': wide ? 13 : 16 }, holder);
				t.textContent = c[0] + '  ' + done + '/' + c[1].length + (full ? ' ✓' : '');
			});
			hubs.forEach(function (hb) {
				star(svg, hb[0], hb[1], hb[2], '#e7f0f8', true);
				// Its name links like a constellation's: to its type's list, as the star does
				var hl = el('a', { href: hb[2].a || hb[2].u, tabindex: '-1', 'class': 'er-site-atlas-labellink' }, svg);
				var t = el('text', { x: hb[0], y: hb[1] + 26, 'text-anchor': 'middle', 'class': 'er-site-atlas-label', 'font-size': wide ? 13 : 16 }, hl);
				t.textContent = hb[2].t;
			});
			// The front page on top, in gold (its line down to the overview is drawn with the others)
			if (root) {
				star(svg, rx, ry, root, '#ffd700', true);
				var rl = el('a', { href: root.u, tabindex: '-1', 'class': 'er-site-atlas-labellink' }, svg); // its name links too
				var rt = el('text', { x: rx, y: ry - 16, 'text-anchor': 'middle', 'class': 'er-site-atlas-label', 'font-size': wide ? 13 : 16 }, rl);
				rt.textContent = root.t;
			}
			pickLayer = el('g', {}, svg); // the picked entry's ring: over everything
			// A name low in the bottom row makes the galaxy a bit taller rather than being cut off or covered
			// by the key: room for the key's real height + its bottom offset (10px) + a 12px gap, in galaxy units
			// (the galaxy scales with its width, the key does not)
			var room = Math.max(34, Math.ceil((S.querySelector('.er-site-atlas-key').offsetHeight + 22) * vw / (svg.clientWidth || vw)));
			if (nameBottom + room > vh) svg.setAttribute('viewBox', '0 0 ' + vw + ' ' + (nameBottom + room));
			fitVars();
			drawPicked();
			// The key names "next" only while its star is in this galaxy
			var keyNext = S.querySelector('.er-site-atlas-keynext');
			if (keyNext) keyNext.hidden = !svg.querySelector('.er-site-atlas-next');
		}

		// Switching type or view while the block is scrolled under the bar: a shorter view would leave the
		// visitor below it. The page (or the enlarged view) moves so the bar stays where it was and the
		// new view starts right under it.
		function keepBar(change) {
			var bar = S.querySelector('.er-site-atlas-tabbar'), at = bar.getBoundingClientRect().top;
			var inside = S.getBoundingClientRect().top < at - 1; // the block's top has scrolled above the bar
			change();
			if (!inside) return;
			var by = S.getBoundingClientRect().top - at, lay = S.closest('.er-enlarge-layer');
			if (lay) lay.scrollTop += by; else window.scrollBy(0, by);
		}

		// Width of the enlarged block (CSS: .er-enlarge-layer): as wide as the whole Galaxy fits the window's height,
		// plus the panel beside it. If that is narrower than on the page (Posts, Interests: too tall for any window),
		// the full width.
		function fitVars() {
			if (!S.classList.contains('is-full')) return;
			var vb = S.querySelector('.er-site-atlas-svg').viewBox.baseVal, side = getComputedStyle(P2).position === 'fixed' ? 0 : P2.offsetWidth;
			var pad = Math.min(40, Math.max(10, 0.03 * Math.min(innerWidth, innerHeight))); // the layer's padding (Eric Companion CSS)
			var fit = (innerHeight - 2 * pad - S.querySelector('.er-site-atlas-tabbar').offsetHeight) * vb.width / vb.height + side;
			S.style.setProperty('--site-atlas-full-w', fit >= parseFloat(S.dataset.pageW) ? fit + 'px' : '100%');
		}

		function star(svg, x, y, it, hue, big) {
			var a = el('a', { href: (big && it.a) || it.u, tabindex: '-1', 'class': 'er-site-atlas-star' }, svg); // hub star: its type's list
			a.__it = it;
			(pos[it.i] = pos[it.i] || []).push([x, y, big]);
			el('circle', { cx: x, cy: y, r: S.querySelector('.er-site-atlas-galaxyview').clientWidth < 600 ? 12 : 9, fill: 'transparent' }, a); // easier to hit (more on narrow screens)
			// Read stars shine white
			if (seen[it.i]) {
				el('circle', { cx: x, cy: y, r: big ? 11 : 7.5, fill: '#e7f0f8', opacity: 0.13 }, a);
				var c = el('circle', { cx: x, cy: y, r: big ? 5.5 : 3.6, fill: '#ffffff', 'class': reduce ? '' : 'er-site-atlas-tw' }, a);
				if (!reduce) c.style.animationDelay = (it.i % 37) / 10 + 's';
			} else {
				el('circle', { cx: x, cy: y, r: big ? 4.6 : 2.9, fill: '#070c12', stroke: hue, 'stroke-width': big ? 1.6 : 1.2 }, a);
			}
			// The next entry (the Almost-there card's) pulses
			if (it.i === nextId) el('circle', { cx: x, cy: y, r: big ? 6 : 4.5, 'class': 'er-site-atlas-next' }, a);
		}

		// The picked entry in the Galaxy: a ring round each of its stars, a pale line to each star it links with
		function drawPicked() {
			if (!linkLayer) return;
			linkLayer.textContent = ''; pickLayer.textContent = '';
			if (!picked || !pos[picked]) return;
			linked(picked).forEach(function (id) {
				(pos[id] || []).forEach(function (q) {
					pos[picked].forEach(function (p) { el('line', { x1: p[0], y1: p[1], x2: q[0], y2: q[1] }, linkLayer); });
				});
			});
			pos[picked].forEach(function (p) { el('circle', { cx: p[0], cy: p[1], r: p[2] ? 10 : 7.5, 'class': 'er-site-atlas-picked' }, pickLayer); });
		}
		function linked(id) { // Links Here and Links Out together, once each
			var all = (here[id] || []).concat(byId[id].o || []);
			return all.filter(function (x, k) { return byId[x] && all.indexOf(x) === k; });
		}

		// ---- The Index: the current type's part, read marks and counts (as the visitor's list stands) ----
		function index() {
			S.querySelectorAll('.er-site-atlas-ix').forEach(function (sec) { sec.hidden = sec.getAttribute('data-type') !== current; });
			markIndex();
		}
		function markIndex() {
			S.querySelectorAll('.er-site-atlas-topic').forEach(function (t) {
				var rows = t.querySelectorAll('li[data-id]'), read = 0;
				rows.forEach(function (li) {
					var id = +li.getAttribute('data-id'), on = !!seen[id], a = li.firstElementChild;
					if (on) read++;
					if (on !== li.classList.contains('is-read')) { // read: ✓ (styles) and, inside the link, the word for screen readers
						li.classList.toggle('is-read', on);
						var w = a.querySelector('.screen-reader-text');
						if (on && !w) { w = document.createElement('span'); w.className = 'screen-reader-text'; w.textContent = ' (' + T.read + ')'; a.append(w); }
						if (!on && w) w.remove();
					}
					li.classList.toggle('is-picked', id === picked);
					if (id === picked) openTopic(t, true);
				});
				t.querySelector('.er-site-atlas-topicn').textContent = T.topicRead.replace('%1$d', read).replace('%2$d', rows.length);
			});
		}
		function openTopic(topic, on) { // phones: a topic's entries shown or not
			topic.classList.toggle('is-open', on);
			topic.querySelector('.er-site-atlas-topictoggle').setAttribute('aria-expanded', String(on));
		}

		// ---- The panel: the picked entry, Links Here, Links Out, Open Entry (slides in; phones: a sheet at the bottom) ----
		var P2 = S ? S.querySelector('.er-site-atlas-panel') : null, said = 0;
		function panel() {
			P2.textContent = '';
			if (!picked) { P2.classList.remove('is-open'); return; }
			var it = byId[picked], close = document.createElement('button');
			close.type = 'button'; close.className = 'er-site-atlas-close'; close.textContent = '\u00d7'; close.setAttribute('aria-label', T.closePanel);
			var title = document.createElement('p'); title.className = 'er-site-atlas-ptitle'; title.textContent = it.t;
			var meta = document.createElement('p'); meta.className = 'er-site-atlas-pmeta';
			meta.textContent = (it.g.length ? it.g.join(', ') + ' \u00b7 ' : '') + (seen[it.i] ? T.read : T.unread);
			P2.append(close, title, meta);
			[[T.arrowHere + ' ' + T.linksHere, here[picked] || []], [T.arrowOut + ' ' + T.linksOut, it.o || []]].forEach(function (part) {
				var ids = part[1].filter(function (id) { return byId[id]; }).sort(function (a, b) { return byId[a].t.localeCompare(byId[b].t); });
				var l = document.createElement('p'); l.className = 'er-site-atlas-plabel'; l.textContent = part[0] + ' (' + ids.length + ')';
				P2.append(l);
				if (!ids.length) return;
				var ul = document.createElement('ul');
				ids.forEach(function (id) {
					var li = document.createElement('li'), a = document.createElement('a');
					if (seen[id]) li.className = 'is-read';
					a.href = byId[id].u; a.textContent = byId[id].t; a.setAttribute('data-pick', id);
					li.append(a); ul.append(li);
				});
				P2.append(ul);
			});
			var go = document.createElement('a');
			go.className = 'er-site-atlas-open wp-element-button'; go.href = it.u; go.textContent = T.openEntry;
			P2.append(go);
			P2.scrollTop = 0;
			if (said !== picked) { said = picked; live.textContent = it.t; } // screen readers: what was picked
		}

		// Picks an entry: the panel shows it, the Galaxy rings it and draws its links, the Index marks it.
		// An entry of another type switches the type first (the view stays).
		function choose(id) {
			if (!byId[id]) return;
			picked = id;
			if (!inType(byId[id], current)) { setType(byId[id].y); P2.classList.add('is-open'); return; }
			if (view === 'galaxy') drawPicked(); else markIndex();
			panel();
			P2.classList.add('is-open'); // it slides in on a pick only, not when the view or type changes
			remember();
		}

		// A plain click on a star, an Index entry or an entry in the panel picks it; Ctrl / Shift / middle click
		// opens it as usual. The mouse shows a star's title beside it.
		var tip = S ? S.querySelector('.er-site-atlas-tip') : null;
		function events() {
			var box = S.querySelector('.er-site-atlas-galaxybox');
			var visited = S.getAttribute('data-visited'), notyet = S.getAttribute('data-notyet'), nextWord = S.getAttribute('data-next');
			box.addEventListener('pointerover', function (e) {
				if (e.pointerType !== 'mouse') return;
				var a = e.target.closest && e.target.closest('.er-site-atlas-star');
				if (!a || !a.__it) return;
				var it = a.__it, r = a.getBoundingClientRect(), b = box.getBoundingClientRect();
				tip.textContent = '';
				var t = document.createElement('b'); t.textContent = it.t;
				var s = document.createElement('span');
				s.textContent = (it.g.length ? it.g.join(', ') + ' \u00b7 ' : '') + (seen[it.i] ? visited : notyet) + (it.i === nextId ? ' \u00b7 ' + nextWord : '');
				tip.append(t, s);
				tip.hidden = false;
				var left = Math.min(Math.max(4, r.left - b.left + r.width / 2 - tip.offsetWidth / 2), b.width - tip.offsetWidth - 4);
				var top = r.top - b.top - tip.offsetHeight - 6;
				tip.style.left = left + 'px';
				tip.style.top = (top < 4 ? r.bottom - b.top + 6 : top) + 'px';
			});
			box.addEventListener('pointerout', function (e) {
				var a = e.target.closest && e.target.closest('.er-site-atlas-star');
				if (a && !a.contains(e.relatedTarget)) tip.hidden = true;
			});
			box.addEventListener('click', function (e) {
				var star = e.target.closest('.er-site-atlas-star'), entry = e.target.closest('.er-site-atlas-ix li[data-id] > a, [data-pick]');
				if ((star || entry) && !(e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button)) {
					e.preventDefault();
					choose(star ? star.__it.i : +(entry.getAttribute('data-pick') || entry.parentElement.getAttribute('data-id')));
					return;
				}
				var sw = e.target.closest('.er-site-atlas-switchbtn');
				if (sw && sw.getAttribute('data-view') !== view) { view = sw.getAttribute('data-view'); keepBar(show); remember(); return; }
				var tg = e.target.closest('.er-site-atlas-topictoggle');
				if (tg) { var t = tg.closest('.er-site-atlas-topic'); openTopic(t, !t.classList.contains('is-open')); return; }
				if (e.target.closest('.er-site-atlas-reset')) { reset(); return; }
				if (e.target.closest('.er-site-atlas-close')) { P2.classList.remove('is-open'); remember(); } // slides away, the entry stays picked
			});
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
			hist = data.hist || {};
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
			countryList();
			document.addEventListener('er:visitor', numbers); // the own country arrives after the beacon
			if (S) {
				S.classList.add('is-ready'); // phones: the Index's topics open with their +
				var was = recall();
				tabs(); show(); events();
				if (was && picked && was.open) P2.classList.add('is-open');
				// Back with the browser's Back: the same spot on the page (the block is built after the page, so the
				// browser's own scroll restore can land elsewhere); the spot is noted as the page is left
				var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
				if (was && was.pick) { var hd = document.querySelector('.er-header'); scrollTo(0, S.getBoundingClientRect().top + scrollY - (hd ? hd.offsetHeight : 0) - 12); remember(); }
				else if (was && nav && nav.type === 'back_forward') scrollTo(0, was.y);
				addEventListener('pagehide', remember);
				var w = S.querySelector('.er-site-atlas-galaxyview').clientWidth || S.clientWidth;
				var refit = function () { // redrawn only where the Galaxy changes its layout (600px wide)
					var now = S.querySelector('.er-site-atlas-galaxyview').clientWidth || S.clientWidth;
					if ((now >= 600) !== (w >= 600)) { w = now; if (view === 'galaxy') galaxy(); } else fitVars();
				};
				window.addEventListener('resize', refit);

				// Phones: the type list opens and closes with its button; a tap anywhere else or Esc closes it
				var pickBtn = S.querySelector('.er-site-atlas-pick');
				if (pickBtn) pickBtn.addEventListener('click', function () { drawer(!S.querySelector('.er-site-atlas-tabbar').classList.contains('is-open')); });
				document.addEventListener('click', function (e) { if (!S.querySelector('.er-site-atlas-tabbar').contains(e.target)) drawer(false); });
				document.addEventListener('keydown', function (e) { if (e.key === 'Escape') drawer(false); });

				// The sticky bar sits right under the header, the panel under the bar: their heights, kept up to date
				// (the header shrinks on scroll, the bar wraps on narrow screens)
				var header = document.querySelector('.er-header'), bar = S.querySelector('.er-site-atlas-tabbar');
				if (window.ResizeObserver) {
					if (header) new ResizeObserver(function () { S.style.setProperty('--site-atlas-top', header.offsetHeight + 'px'); }).observe(header);
					new ResizeObserver(function () { S.style.setProperty('--site-atlas-bar', bar.offsetHeight + 'px'); }).observe(bar);
				}

				// Enlarge: the whole block over the window (shared: Eric Companion PHP 1f). Before: the page width
				// (the enlarged block is never smaller); after: the tooltip closes, the block's width is set.
				if (window.erEnlarge) window.erEnlarge(S, {
					before: function (on) { if (on) S.dataset.pageW = S.offsetWidth; },
					after: function () { tip.hidden = true; refit(); }
				});
			}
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
