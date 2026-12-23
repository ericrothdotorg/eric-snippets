<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

/* ============================================================================
 * CUSTOM DASHBOARD — the admin dashboard's own widgets (admin only)
 * SELF-CONTAINED: everything the dashboard needs lives in this snippet. Never put
 * anything for it into another file (no comments, markers, settings, styles,
 * helpers). Read from other snippets behind function_exists(); never write into them.
 * ----------------------------------------------------------------------------
 * SECTIONS
 *   Settings ............ numbers, widgets, links, feeds, thresholds, exceptions:
 *                         change things here (styles: search "CUSTOM DASHBOARD STYLES")
 *   Shared helpers ...... button row, date format
 *   At a Glance, Theme Snapshot, Editing Rules, Hosting & Code Repos, Quick Links,
 *   Recent Site Activity, Analysis Toolkit (incl. YouTube + link checks),
 *   Performance (PageSpeed), Optimize & Clean-Up, RSS Feed, Styling, Hook registration
 * ========================================================================== */

// ======================================
// SETTINGS: CHANGE THINGS HERE
// ======================================

defined('CUSTOM_YT_BATCH') || define('CUSTOM_YT_BATCH', 20);   // YouTube check: videos per request
defined('CUSTOM_LC_BATCH') || define('CUSTOM_LC_BATCH', 20);   // link check: jobs per request (a job = 1 link, or up to 50 Wikipedia articles)
defined('CUSTOM_RSS_ITEMS') || define('CUSTOM_RSS_ITEMS', 10); // RSS Feed: items per feed

// The widgets: id => [title, render function]. The order is the first arrangement only:
// WordPress remembers where you dragged them (per user).
function er_custom_widgets() {
	return [
		'custom_theme_snapshot'       => ['🎨 Theme Snapshot',        'er_custom_render_theme_snapshot_widget'],
		'custom_editing_rules'        => ['📌 Editing Rules',         'er_custom_render_editing_rules_widget'],
		'hosting_code_repo'           => ['🌀 Hosting & Code Repos',  'er_custom_render_hosting_repo_widget'],
		'quick_links'                 => ['🔗 Quick Links',           'er_custom_render_quick_links_widget'],
		'custom_activity_alerts'      => ['🗓️ Recent Site Activity',  'er_custom_render_activity_widget'],
		'custom_analysis_toolkit'     => ['📊 Analysis Toolkit',      'er_custom_render_analysis_toolkit'],
		'custom_performance'          => ['🚀 Performance',           'er_custom_perf_render_widget'],
		'custom_optimize_and_cleanup' => ['🧹 Optimize & Clean-Up',   'er_custom_render_innodb_cleanup'],
		'custom_rss_feeds_widget'     => ['📰 RSS Feed',              'er_custom_render_rss_feeds_widget'],
	];
}

// Button rows and feeds: label => address. A row label groups a row ("Hostinger").
// {site} = the home page address, filled in for the online checkers.
// Site Notes: the private page with my notes (its slug: SETTINGS of the snippet Site Notes; without it 'site-notes').
// Returns its links (View, Edit, its table Patterns), or nothing if the page doesn't exist.
function er_custom_site_notes_links() {
	$slug = function_exists('er_notes_settings') ? er_notes_settings()['slug'] : 'site-notes';
	$page = get_posts(['name' => $slug, 'post_type' => 'page', 'post_status' => ['private', 'publish', 'draft'], 'numberposts' => 1]);
	if (!$page) return [];
	return [
		'View' => get_permalink($page[0]),
		'Edit' => get_edit_post_link($page[0]->ID, 'raw'),
		'Patterns' => get_permalink($page[0]) . '#Patterns',
	];
}

function er_custom_links() {
	return [
		// 🌀 Hosting & Code Repos
		'hosting' => [
			'Hostinger' => [
				'Login'   => 'https://auth.hostinger.com/login',
				'Webmail' => 'https://mail.hostinger.com/',
				'AI'      => admin_url('admin.php?page=hostinger-ai-assistant'),
			],
			'Repos' => array_filter([
				'GitHub'   => 'https://github.com/ericrothdotorg',
				'Patterns' => er_custom_site_notes_links()['Patterns'] ?? '',
			]),
			'Snippets' => [
				'Manage'        => admin_url('admin.php?page=snippets'),
				'Live Export'   => wp_nonce_url(admin_url('admin-post.php?action=custom_live_export'), 'custom_live_export'),
			],
		],
		// 🔗 Quick Links
		'quick' => [
			'Chatbots' => [
				'Copilot'  => 'https://m365.cloud.microsoft/chat',
				'Frontier' => 'https://stride.microsoft.com/',
				'Claude'   => 'https://claude.ai/',
				'DS'       => 'https://chat.deepseek.com/',
			],
			'Sponsors' => [
				'GitHub'  => 'https://github.com/ericrothdotorg',
				'Patreon' => 'https://www.patreon.com/cw/ericrothdotorg',
				'PayPal'  => 'https://www.paypal.com/paypalme/ericrothdotorg',
				'BMC'     => 'https://buymeacoffee.com/ericrothdotorg',
			],
		],
		// 📊 Analysis Toolkit: online checkers of the home page, then tools
		'checkers' => [
			'Google Rich'   => 'https://search.google.com/test/rich-results?url={site}',
			'schema.org'    => 'https://validator.schema.org/?url={site}',
			'Accessibility' => 'https://wave.webaim.org/report#/{site}',
		],
		'tools' => [
			'W3.org Dev Tools' => 'https://www.w3.org/developers/tools/',
			'MS Clarity'       => 'https://clarity.microsoft.com/projects/view/eic7b2e9o1/dashboard',
		],
		// 📰 RSS Feed: one section per feed, in this order
		'feeds' => [
			'My Blog'      => home_url('/feed/'),
			'My Interests' => home_url('/my-interests/feed/'),
		],
	];
}

// 🧹 Health status of the database rows.
// Meta rows (postmeta, termmeta, usermeta), by size: [orange from, red from].
// At or below orange = green. Above orange = orange. Above red = red.
function er_custom_health_cutoffs() {
	return [
		'meta' => [10000, 50000],
	];
}
// Post Stats and Map View rows: cleaned daily by their owners (Stats Engine, Visitor Tracking), so
// their size only follows the traffic. Judged instead by the rows that cleanup should have removed:
// none = green, any = red (the cleanup did not run). One day's grace, as the cleanup runs once a day.

// Video IDs that always fail the oEmbed check but are fine in the page.
function er_custom_yt_excluded_ids() {
	return ['-cW'];
}

// Never checked (part of the URL is enough)
function er_custom_lc_excluded() {
	return [
		'/professional/support-services/projects/', // intentional 404 example on CO2 Compensation
	];
}

// ======================================
// SHARED HELPERS
// ======================================

// Renders a row of link buttons. Used by every widget that shows a button row,
// so spacing and markup stay identical everywhere. Optional label in front.
function er_custom_render_button_row(array $links, $style = '', $row_label = '') {
	echo '<div class="cd-widget cd-flex"' . ($style ? ' style="' . esc_attr($style) . '"' : '') . '>';
	if ($row_label) echo '<span class="cd-subhead cd-row-label">' . esc_html($row_label) . '</span>';
	foreach ($links as $label => $url) {
		echo '<a href="' . esc_url($url) . '" target="_blank" class="button">' . esc_html($label) . '</a>';
	}
	echo '</div>';
}

// One date style everywhere: "July 20, 2026", with time "October 5, 2026 - 07:43".
function er_custom_format_date($timestamp, $with_time = false) {
	return '<em class="cd-date">' . esc_html(wp_date($with_time ? 'F j, Y - H:i' : 'F j, Y', $timestamp)) . '</em>';
}

// ======================================
// 📇 AT A GLANCE
// ======================================

// Add CPTs, styled like the core rows: normal weight and the post type's own
// menu icon instead of the default circle.
add_filter('dashboard_glance_items', 'er_custom_filter_dashboard_glance_items');
function er_custom_filter_dashboard_glance_items($items) {
	$post_types = get_post_types(['public' => true, '_builtin' => false], 'objects');
	foreach ($post_types as $pt) {
		$count = wp_count_posts($pt->name)->publish;
		if ($count) {
			$icon = (is_string($pt->menu_icon) && strpos($pt->menu_icon, 'dashicons-') === 0) ? $pt->menu_icon : 'dashicons-admin-post';
			$items[] = sprintf(
				'<a href="edit.php?post_type=%1$s" target="_blank" class="cd-glance"><i class="dashicons %4$s" aria-hidden="true"></i>%2$s %3$s</a>',
				esc_attr($pt->name),
				number_format_i18n($count),
				esc_html($pt->labels->name),
				esc_attr($icon)
			);
		}
	}
	// Site Notes: one full-width line, the last one before "WordPress … running …" (View + Edit buttons of the private page, as in Quick Links)
	$notes = er_custom_site_notes_links();
	if ($notes) {
		$items[] = sprintf(
			'<span class="cd-glance cd-notes cd-widget cd-flex"><span class="cd-subhead cd-row-label">Site Notes</span><a href="%1$s" target="_blank" class="button">View</a><a href="%2$s" target="_blank" class="button">Edit</a></span>',
			esc_url($notes['View']),
			esc_url($notes['Edit'])
		);
	}
	return $items;
}

// ======================================
// 🎨 THEME SNAPSHOT
// ======================================

function er_custom_render_theme_snapshot_widget() {
	$theme     = wp_get_theme();
	$theme_dir = get_theme_root() . '/' . $theme->get_stylesheet();
	$updated   = er_custom_format_date(filemtime($theme_dir . '/style.css'));

	printf('<p>Theme is <strong>%s</strong> (v%s). Last updated: %s</p>',
		esc_html($theme->get('Name')),
		esc_html($theme->get('Version')),
		$updated
	);
	// Changelog = the active theme's own readme.txt (== Changelog == section).
	er_custom_render_button_row([
		'Site Editor'    => admin_url('site-editor.php'),
		'View Changelog' => get_stylesheet_directory_uri() . '/readme.txt?ver=' . filemtime($theme_dir . '/readme.txt'),
	]);
}

// ======================================
// 📌 EDITING RULES — FILE-BASED REMINDER
// ======================================

function er_custom_render_editing_rules_widget() {
	echo '<div style="line-height: 1.6;">';
	echo '<p style="margin: 0 0 10px;"><strong class="cd-alert">This Site is file-based.</strong></p>';
	echo '<ul style="margin: 0 0 10px; padding-left: 18px; list-style: disc;">';
	echo '<li>Templates &amp; Parts → Edit the Theme Files (<code>Templates/</code>, <code>Parts/</code>) directly.</li>';
	echo '<li>Styles → Edit <code>theme.json</code>, <code>style.css</code>, <code>snippet.css</code></li>';
	echo '<li><strong class="cd-alert">Never</strong> edit in Appearance → Editor cuz saving there creates a DB Copy that silently overrides the File.</li>';
	echo '</ul>';
	echo '<p style="margin: 0;"><span class="cd-success cd-bold">OK to edit in the Editor</span>: The <strong>Synced Patterns</strong> (→ <strong>Patterns</strong>) and the <strong>Nav Menus</strong> cuz these have no File Form.</p>';
	echo '</div>';
}

// ======================================
// 🌀 HOSTING & CODE REPO
// ======================================

function er_custom_render_hosting_repo_widget() {
	$first = true;
	foreach (er_custom_links()['hosting'] as $row_label => $links) { // SETTINGS
		er_custom_render_button_row($links, $first ? '' : 'margin-top: 6px;', $row_label);
		$first = false;
	}
}

// "Live Export": all snippets as the site runs them, in the plugin's export format
// (.code-snippets.json). Why not the plugin's own export: with file-based execution the
// site runs the files, but that export reads the database copy, which can lag behind
// (it did on 14.11.2026). This reads wp-content/code-snippets/<folder>/{php,css}/index.php:
// the files' own register of every snippet, with its code and settings.
add_action('admin_post_custom_live_export', 'er_custom_live_export');
function er_custom_live_export() {
	if (!current_user_can('manage_options')) wp_die('Not allowed.', 403);
	check_admin_referer('custom_live_export');
	$snippets = [];
	foreach (array_merge(glob(WP_CONTENT_DIR . '/code-snippets/*/php/index.php') ?: [], glob(WP_CONTENT_DIR . '/code-snippets/*/css/index.php') ?: []) as $index) {
		$list = include $index;
		if (!is_array($list)) continue;
		foreach ($list as $id => $snip) {
			if (!empty($snip['trashed'])) continue;
			$snippets[(int) $id] = [
				'id'       => (int) $id,
				'name'     => $snip['name'] ?? '',
				'desc'     => $snip['desc'] ?? '',
				'tags'     => $snip['tags'] ?? [],
				'scope'    => $snip['scope'] ?? '',
				'priority' => (int) ($snip['priority'] ?? 10),
				'active'   => !empty($snip['active']),
				'modified' => $snip['modified'] ?? '',
				'code'     => $snip['code'] ?? '',
			];
		}
	}
	if (!$snippets) wp_die('No snippet files found under wp-content/code-snippets/.', 404);
	ksort($snippets);
	$json = wp_json_encode([
		'generator'    => 'Custom Dashboard: Live Export (from the snippet files)',
		'date_created' => wp_date('Y-m-d H:i'), // site time (Europe/Zurich)
		'snippets'     => array_values($snippets),
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	nocache_headers();
	header('Content-Type: application/json; charset=utf-8');
	header('Content-Disposition: attachment; filename="snippets-live-' . wp_date('Y-m-d-Hi') . '.code-snippets.json"');
	header('Content-Length: ' . strlen($json));
	echo $json;
	exit;
}

// ======================================
// 🔗 QUICK LINKS
// ======================================

function er_custom_render_quick_links_widget() {
	$groups = er_custom_links()['quick']; // SETTINGS
	$first = true;
	foreach ($groups as $row_label => $links) {
		if (!$links) continue; // a row without links
		er_custom_render_button_row($links, $first ? '' : 'margin-top: 6px;', $row_label);
		$first = false;
	}
}

// ======================================
// 🗓️ RECENT SITE ACTIVITY
// ======================================

function er_custom_render_activity_widget() {
	global $wpdb;
	$table = $wpdb->prefix . 'er_post_stats';
	// Start of today in site time. er_post_stats stores site time; contact
	// messages and subscribers are stamped by MySQL in UTC, so they are
	// compared with the same moment in UTC. (CURDATE() would be the UTC day.)
	$today     = current_time('Y-m-d') . ' 00:00:00';
	$today_utc = get_gmt_from_date($today);

	$cached = get_transient('custom_activity_stats');
	if ($cached === false) {
		// Views, likes and dislikes come from the "Stats Engine" snippet — the same
		// source the frontend shortcodes read. If the engine is ever switched off,
		// this shows zeros instead of crashing.
		$stats = function_exists('er_stats_snapshot') ? er_stats_snapshot() : [
			'views_today'    => 0, 'views_total'    => 0, 'real_views_today'    => 0,
			'likes_today'    => 0, 'likes_total'    => 0, 'real_likes_today'    => 0,
			'dislikes_today' => 0, 'dislikes_total' => 0, 'real_dislikes_today' => 0,
		];
		$cached = array_merge($stats, [
			'contact_today'     => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}er_contact_messages WHERE submitted_at >= %s", $today_utc)),
			'contact_total'     => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}er_contact_messages"),
			'subscribers_today' => $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}er_subscribers WHERE created_at >= %s", $today_utc)),
			'subscribers_total' => $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}er_subscribers"),
		]);
		set_transient('custom_activity_stats', $cached, 5 * MINUTE_IN_SECONDS);
	}

	// Posts reacted to today. Read live on every load, so a new vote shows up
	// immediately instead of waiting out the five-minute transient above.
	$posts_reacted = function($type) use ($wpdb, $table, $today) {
		return $wpdb->get_results($wpdb->prepare("
			SELECT DISTINCT p.ID, p.post_title, p.post_type
			FROM {$table} ps
			JOIN {$wpdb->posts} p ON p.ID = ps.post_id
			WHERE ps.type = %s AND ps.row_type = 'event'
			  AND ps.created_at >= %s
			  AND p.post_status = 'publish'
			ORDER BY p.post_title ASC
		", $type, $today));
	};
	$liked_today    = $posts_reacted('like');
	$disliked_today = $posts_reacted('dislike');

	$format = fn($num) => number_format_i18n((int) $num, 0);
	// Control line: how many of today's figures were recorded from real visitors.
	$real = fn($num) => ' <span class="cd-muted" style="font-size: 12px;">(' . number_format_i18n((int) $num, 0) . ' real)</span>';
	// Rows open themselves when there is something real to see, so a real vote
	// never hides behind a click.
	$fold = fn($posts) => empty($posts) ? 'none' : 'block';
	// Fingerprint of the current list. Changes when a different post is reacted to.
	$signature = fn($posts) => implode('.', array_map(fn($p) => (int) $p->ID, $posts));

	$render_today_list = function($posts) {
		if (empty($posts)) {
			echo '<li style="font-style: italic;">Nothing to review.</li>';
			return;
		}
		foreach ($posts as $p) {
			$type_label = ucfirst(str_replace('-', ' ', $p->post_type));
			echo '<li style="margin-bottom: 5px;">';
			echo '<a href="' . esc_url(get_edit_post_link($p->ID)) . '" target="_blank">' . esc_html($p->post_title) . '</a>';
			echo ' <span class="cd-muted" style="font-size: 11px;">(' . esc_html($type_label) . ')</span>';
			echo ' <a href="' . esc_url(get_permalink($p->ID)) . '" target="_blank" class="cd-muted" style="font-size: 11px;">↗</a>';
			echo '</li>';
		}
	};

	$reaction_row = function($label, $slug, $today_val, $real_val, $total_val, $posts)
	                use ($format, $real, $fold, $signature, $render_today_list) {
		echo '<li>' . $label . ': ';
		echo '<span class="cd-toggle cd-summary" data-target="' . esc_attr($slug) . '-today">' . $format($today_val) . ' today</span>' . $real($real_val);
		echo ' / <strong>' . $format($total_val) . '</strong> total';
		echo '<ul id="' . esc_attr($slug) . '-today" data-signature="' . esc_attr($signature($posts)) . '" style="display:' . $fold($posts) . '; margin: 8px 0 4px 16px; font-size: 13px; line-height: 1.8;">';
		$render_today_list($posts);
		echo '</ul></li>';
	};

	echo '<ul style="line-height: 1.5;">';
	echo '<li>Contact Messages: <strong class="cd-alert">' . $format($cached['contact_today']) . '</strong> today / <strong>' . $format($cached['contact_total']) . '</strong> total</li>';
	echo '<li>Subscribers: <strong class="cd-alert">' . $format($cached['subscribers_today']) . '</strong> new today / <strong>' . $format($cached['subscribers_total']) . '</strong> total</li>';
	echo '<li>Views: <strong class="cd-alert">' . $format($cached['views_today']) . '</strong> today' . $real($cached['real_views_today'] ?? 0) . ' / <strong>' . $format($cached['views_total']) . '</strong> total</li>';
	$reaction_row('Likes',    'likes',    $cached['likes_today'],    $cached['real_likes_today'] ?? 0,    $cached['likes_total'],    $liked_today);
	$reaction_row('Dislikes', 'dislikes', $cached['dislikes_today'], $cached['real_dislikes_today'] ?? 0, $cached['dislikes_total'], $disliked_today);
	echo '</ul>';
}

// ======================================
// 📊 ANALYSIS TOOLKIT
// ======================================

function er_custom_render_analysis_toolkit() {
	er_custom_render_external_tools_buttons();
	er_custom_render_site_metrics();
	er_custom_render_tools_and_actions();
}

function er_custom_render_external_tools_buttons() {
	$site = urlencode(home_url('/'));
	$links = [];
	foreach (er_custom_links()['checkers'] as $label => $url) { // SETTINGS: {site} filled in here
		$links[$label] = str_replace('{site}', $site, $url);
	}
	er_custom_render_button_row($links);
}

function er_custom_render_site_metrics() {
	global $wpdb;
	$total_media    = array_sum((array) wp_count_attachments());
	$db_table_count = count($wpdb->get_col('SHOW TABLES'));

	// First public IPv4 we can find across the usual proxy headers.
	$visitor_ip = '';
	foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $header) {
		if (empty($_SERVER[$header])) continue;
		foreach (explode(',', $_SERVER[$header]) as $candidate) {
			$candidate = trim($candidate);
			if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
				$visitor_ip = $candidate;
				break 2;
			}
		}
	}

	// Shows the IPv4 when there is one, otherwise falls back to a city lookup.
	if ($visitor_ip !== '') {
		$cd_display = 'Your IP: <strong>' . esc_html($visitor_ip) . '</strong>';
	} else {
		// Cached per IP for a day: without it every dashboard load waited for
		// ip-api.com (up to 5 s) whenever you are on IPv6.
		$raw = $_SERVER['REMOTE_ADDR'] ?? '';
		$loc = get_transient('cd_place_' . md5($raw));
		if ($loc === false) {
			$loc = 'Unknown';
			if (filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
				$resp = wp_remote_get("http://ip-api.com/json/{$raw}?fields=status,city,country", ['timeout' => 5]);
				if (!is_wp_error($resp)) {
					$data = json_decode(wp_remote_retrieve_body($resp), true);
					if (isset($data['status']) && $data['status'] === 'success') {
						$loc = trim(($data['city'] ?? '') . ', ' . ($data['country'] ?? ''), ', ');
					}
				}
			}
			set_transient('cd_place_' . md5($raw), $loc, DAY_IN_SECONDS);
		}
		$cd_display = 'Place: <strong>' . esc_html($loc) . '</strong>';
	}

	// Active plugins straight from the option: correct for the label, and no
	// scan of every plugin file on each dashboard load.
	$plugin_count = count((array) get_option('active_plugins', []));

	echo '<div class="cd-widget cd-flex cd-gap">';
	echo '<div style="width: calc(50% - 5px);">';
	echo '<p style="margin: 0 0 5px;">Media Files: <strong>' . number_format_i18n($total_media) . '</strong></p>';
	echo '<p style="margin: 0;">InnoDB Tables: <strong>' . number_format_i18n($db_table_count) . '</strong></p>';
	echo '</div>';
	echo '<div style="width: calc(50% - 5px);">';
	echo '<p style="margin: 0 0 5px;">' . $cd_display . '</p>';
	echo '<p style="margin: 0;">Active Plugins: <strong>' . number_format_i18n($plugin_count) . '</strong></p>';
	echo '</div>';
	echo '</div>';
}

function er_custom_render_tools_and_actions() {
	echo '<div class="cd-gap">';
	er_custom_render_button_row(er_custom_links()['tools'], 'margin-bottom: 10px;'); // SETTINGS
	er_custom_yt_render();
	er_custom_lc_render();
	er_custom_check_script();
	echo '</div>';
}

// ---- Broken YT Links + Broken Links: shared pattern ----
// The browser drives a run, the server checks one portion per request. One request for everything
// would run for minutes and be cut off (Hostinger time limit, see PERFORMANCE below).
// "start" collects the items once (kept in a transient for the run), "batch" checks one portion,
// "finish" stores the result. The previous result stays until a run completes.
// Shared by both: er_custom_check_guard() and the runner script er_custom_check_script().

function er_custom_check_guard() {
	if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
	check_ajax_referer('custom_checks');
	return sanitize_key($_POST['step'] ?? '');
}

// Items found by the browser during the run ({ key: value }), limited to the keys of this run
function er_custom_check_found(array $keys) {
	$found = json_decode(wp_unslash($_POST['found'] ?? '{}'), true);
	return is_array($found) ? array_intersect_key($found, array_flip($keys)) : [];
}

// ---- Broken YT Links ----
// Every embedded video is asked via YouTube's oEmbed: a removed or private video's page still
// answers 200, oEmbed does not. 20 videos per request, 3 requests at a time.



// Every embedded video => the posts it is in. A block embed writes the same URL twice
// (block settings + wrapper), so each video is listed once per post.
function er_custom_yt_collect() {
	$map      = [];
	$excluded = er_custom_yt_excluded_ids();
	$query    = new WP_Query([
		'post_type'      => ['post', 'page', 'my-interests', 'my-traits'],
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	]);
	foreach ($query->posts as $post) {
		preg_match_all('/https:\/\/(?:www\.)?youtube\.com\/(?:watch\?v=|embed\/)([a-zA-Z0-9_-]+)/', $post->post_content, $matches);
		foreach (array_unique($matches[1]) as $video_id) {
			if (in_array($video_id, $excluded, true)) continue;
			$map['v:' . $video_id][] = $post->ID; // prefixed, so a numeric-looking ID stays a string key
		}
	}
	return $map;
}

// One video: still available? (401 / 403 = exists, embedding restricted)
function er_custom_yt_is_ok($video_id) {
	$url = 'https://www.youtube.com/oembed?url=' . urlencode("https://www.youtube.com/watch?v={$video_id}") . '&format=json';
	$response = wp_remote_get($url, [
		'timeout'    => 10,
		'user-agent' => 'Mozilla/5.0 (compatible; LinkChecker/1.0)',
	]);
	return !is_wp_error($response) && in_array(wp_remote_retrieve_response_code($response), [200, 401, 403], true);
}

add_action('wp_ajax_custom_yt_check', function () {
	$step = er_custom_check_guard();

	if ($step === 'start') {
		$map = er_custom_yt_collect();
		set_transient('custom_yt_run', $map, HOUR_IN_SECONDS);
		wp_send_json_success(['total' => count($map), 'jobs' => count($map), 'batch' => CUSTOM_YT_BATCH]);
	}

	$map = get_transient('custom_yt_run');
	if (!is_array($map)) wp_send_json_error('The run expired - please start it again.');
	$keys = array_keys($map);

	if ($step === 'batch') {
		$slice = array_slice($keys, absint($_POST['offset'] ?? 0), CUSTOM_YT_BATCH);
		$found = [];
		foreach ($slice as $key) {
			if (!er_custom_yt_is_ok(substr($key, 2))) $found[$key] = 1;
		}
		wp_send_json_success(['found' => (object) $found, 'checked' => count($slice)]);
	}

	if ($step === 'finish') {
		$broken_posts = [];
		$broken_links = 0;
		foreach (array_keys(er_custom_check_found($keys)) as $key) {
			foreach ($map[$key] as $post_id) {
				$broken_posts[$post_id][] = substr($key, 2);
				$broken_links++;
			}
		}
		update_option('custom_broken_yt_results', ['broken_count' => $broken_links, 'broken_posts' => $broken_posts]);
		update_option('custom_last_yt_check', time());
		delete_transient('custom_yt_run');
		ob_start();
		er_custom_yt_render();
		wp_send_json_success(['html' => ob_get_clean()]);
	}

	wp_send_json_error('Unknown step');
});

// Button, last result and the list of affected posts. Also sent back by "finish".
function er_custom_yt_render() {
	$results      = get_option('custom_broken_yt_results', []);
	$last_check   = get_option('custom_last_yt_check', 0);
	$broken_count = !empty($results['broken_count']) ? (int) $results['broken_count'] : 0;

	echo '<div class="cd-check">';
	echo '<div class="cd-widget cd-flex" style="align-items: center; gap: 15px;">';
	echo '<button type="button" class="button" data-cd-check="custom_yt_check" data-what="videos" data-parallel="3">Broken YT Links</button>';
	echo '<div style="display: flex; flex-direction: column; line-height: 1.4;">';
	echo '<span>Broken YT Links: <strong class="cd-alert">' . $broken_count . '</strong></span>';
	echo '<span>Last checked: ' . ($last_check ? er_custom_format_date($last_check, true) : '<em class="cd-date">Never</em>') . '</span>';
	echo '<span class="cd-check-error cd-alert"></span>';
	echo '</div>';
	echo '</div>';

	if (!empty($results['broken_posts'])) {
		echo '<details class="cd-details" style="margin-top: 10px;">';
		echo '<summary class="cd-summary" style="margin-bottom: 15px;">Broken Links Locations</summary>';
		echo '<ul>';
		foreach ($results['broken_posts'] as $post_id => $video_ids) {
			echo '<li><a href="' . esc_url(get_edit_post_link($post_id)) . '" target="_blank">' . esc_html(get_the_title($post_id)) . '</a>'
			   . ' <a href="' . esc_url(get_permalink($post_id)) . '" target="_blank" class="cd-muted" style="font-size: 11px;">↗</a>: ';
			echo esc_html(implode(', ', $video_ids)) . '</li>';
		}
		echo '</ul>';
		echo '</details>';
	}
	echo '</div>';
}

// ---- Broken Links ----
// Every link in published content (pages, posts, interests, traits, quotes, synced patterns).
// Internal links to a post need no request. Wikipedia articles are asked via its API, 50 per
// call. YouTube is left to Broken YT Links. All other links: HEAD, and GET once more where the
// answer was not OK (some servers refuse HEAD) - all links of a portion at once, 2 portions at
// a time. Broken = 404 / 410 / domain not found / no Wikipedia article. Unclear = what sites
// often answer a checker although the link works (403, 429, 5xx, timeout): worth a manual click.
// Links in theme files (header, footer, sidebar) are not checked.



// Every link => the posts it is in, plus the jobs to check them
function er_custom_lc_collect() {
	$home  = home_url('/');
	$map   = [];
	$query = new WP_Query([
		'post_type'      => ['post', 'page', 'my-interests', 'my-traits', 'my-quotes', 'wp_block'],
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
	]);
	foreach ($query->posts as $post) {
		preg_match_all('/<a\s[^>]*href=(["\'])(.*?)\1/i', $post->post_content, $m);
		foreach (array_unique($m[2]) as $href) {
			$href = trim(html_entity_decode($href, ENT_QUOTES));
			if ($href === '' || $href[0] === '#' || preg_match('/^(mailto|tel|javascript|data):/i', $href)) continue;
			$url = strtok(WP_Http::make_absolute_url($href, $home), '#');
			if (!$url || !preg_match('#^https?://#i', $url)) continue;
			$host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
			if (preg_match('/(^|\.)(youtube\.com|youtu\.be)$/', $host)) continue;
			foreach (er_custom_lc_excluded() as $part) {
				if (strpos($url, $part) !== false) continue 2;
			}
			$map[$url][] = $post->ID;
		}
	}
	$wiki = [];
	$jobs = [];
	foreach ($map as $url => $ids) {
		$map[$url] = array_values(array_unique($ids));
		$host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
		$path = (string) wp_parse_url($url, PHP_URL_PATH);
		if (preg_match('/^([a-z-]+)(?:\.m)?\.wikipedia\.org$/', $host, $hm) && strpos($path, '/wiki/') === 0 && !wp_parse_url($url, PHP_URL_QUERY)) {
			$wiki[$hm[1] . '.wikipedia.org'][] = $url;
		} else {
			$jobs[] = ['u', $url];
		}
	}
	foreach ($wiki as $wiki_host => $urls) {
		foreach (array_chunk($urls, 50) as $chunk) {
			$jobs[] = ['w', $wiki_host, $chunk];
		}
	}
	return ['map' => $map, 'jobs' => $jobs];
}

// Wikipedia: up to 50 articles of one language in one API call. Returns only the problems.
function er_custom_lc_check_wiki($wiki_host, array $urls) {
	$titles = [];
	foreach ($urls as $url) {
		$titles[$url] = str_replace('_', ' ', rawurldecode(substr((string) wp_parse_url($url, PHP_URL_PATH), 6)));
	}
	$api = 'https://' . $wiki_host . '/w/api.php?' . http_build_query([
		'action' => 'query', 'format' => 'json', 'formatversion' => 2, 'redirects' => 1,
		'titles' => implode('|', array_unique($titles)),
	]);
	$response = wp_remote_get($api, ['timeout' => 15, 'user-agent' => 'ericroth.org link check (https://ericroth.org/)']);
	$data     = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
	$out      = [];
	if (empty($data['query'])) {
		foreach ($urls as $url) $out[$url] = ['unclear', 'Wikipedia not reachable'];
		return $out;
	}
	$normalized = $redirects = $pages = [];
	foreach ($data['query']['normalized'] ?? [] as $n) $normalized[$n['from']] = $n['to'];
	foreach ($data['query']['redirects'] ?? [] as $n) $redirects[$n['from']] = $n['to'];
	foreach ($data['query']['pages'] ?? [] as $p) $pages[$p['title']] = $p;
	foreach ($titles as $url => $title) {
		$title = $normalized[$title] ?? $title;
		$page  = $pages[$redirects[$title] ?? $title] ?? null;
		if (!$page) {
			$out[$url] = ['unclear', 'Wikipedia: no answer'];
		} elseif ((!empty($page['missing']) && empty($page['known'])) || !empty($page['invalid'])) {
			// known = no local page, but shown anyway (e.g. a File: from Commons)
			$out[$url] = ['broken', 'No Wikipedia article'];
		}
	}
	return $out;
}

// All other links of a portion, requested at once. Returns only the problems.
function er_custom_lc_check_urls(array $urls) {
	$todo = [];
	foreach ($urls as $url) {
		if (strpos($url, home_url()) === 0 && url_to_postid($url) > 0) continue; // internal, the post exists
		$todo[] = $url;
	}
	if (!$todo) return [];
	$result = er_custom_lc_request_all($todo, 'HEAD');
	$again  = array_keys(array_filter($result, fn($r) => $r[0] !== 'ok'));
	if ($again) {
		$result = array_merge($result, er_custom_lc_request_all($again, 'GET')); // the GET answer counts
	}
	return array_filter($result, fn($r) => $r[0] !== 'ok');
}

function er_custom_lc_request_all(array $urls, $method) {
	$options = [
		'timeout'          => 10,
		'connect_timeout'  => 10,
		'follow_redirects' => true,
		'redirects'        => 5,
		'max_bytes'        => 16384, // GET: the start of the page is enough
		'useragent'        => 'Mozilla/5.0 (compatible; ericroth.org link check; +https://ericroth.org/)',
		'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
	];
	$requests = [];
	foreach ($urls as $i => $url) {
		$requests[$i] = ['url' => $url, 'type' => $method, 'headers' => ['Accept' => 'text/html,*/*'], 'options' => $options];
	}
	$responses = \WpOrg\Requests\Requests::request_multiple($requests, $options);
	$out = [];
	foreach ($urls as $i => $url) {
		$out[$url] = er_custom_lc_classify($responses[$i] ?? null);
	}
	return $out;
}

// ['ok' | 'broken' | 'unclear', label]
function er_custom_lc_classify($response) {
	if ($response instanceof \WpOrg\Requests\Response) {
		$code = (int) $response->status_code;
		if ($code >= 200 && $code < 400)         return ['ok', ''];
		if ($code === 404 || $code === 410)       return ['broken', 'Not found (' . $code . ')'];
		if ($code === 429)                        return ['unclear', 'Too many requests (429)'];
		if (in_array($code, [401, 403, 999], true)) return ['unclear', 'Blocked (' . $code . ')'];
		if ($code >= 500)                         return ['unclear', 'Server error (' . $code . ')'];
		return ['unclear', 'HTTP ' . $code];
	}
	$message = $response instanceof \Exception ? $response->getMessage() : '';
	if (stripos($message, 'resolve host') !== false)                                   return ['broken', 'Domain not found'];
	if (stripos($message, 'timed out') !== false || stripos($message, 'timeout') !== false) return ['unclear', 'Timeout'];
	if (stripos($message, 'SSL') !== false || stripos($message, 'certificate') !== false)  return ['unclear', 'SSL error'];
	return ['unclear', 'Connection failed'];
}

add_action('wp_ajax_custom_lc_check', function () {
	$step = er_custom_check_guard();

	if ($step === 'start') {
		$run = er_custom_lc_collect();
		set_transient('custom_lc_run', $run, HOUR_IN_SECONDS);
		wp_send_json_success(['total' => count($run['map']), 'jobs' => count($run['jobs']), 'batch' => CUSTOM_LC_BATCH]);
	}

	$run = get_transient('custom_lc_run');
	if (!is_array($run)) wp_send_json_error('The run expired - please start it again.');

	if ($step === 'batch') {
		$found   = [];
		$urls    = [];
		$checked = 0;
		foreach (array_slice($run['jobs'], absint($_POST['offset'] ?? 0), CUSTOM_LC_BATCH) as $job) {
			if ($job[0] === 'w') {
				$found   += er_custom_lc_check_wiki($job[1], $job[2]);
				$checked += count($job[2]);
			} else {
				$urls[] = $job[1];
				$checked++;
			}
		}
		$found += er_custom_lc_check_urls($urls);
		wp_send_json_success(['found' => (object) $found, 'checked' => $checked]);
	}

	if ($step === 'finish') {
		$results = ['broken' => [], 'unclear' => []];
		foreach (er_custom_check_found(array_keys($run['map'])) as $url => $r) {
			if (!is_array($r) || !isset($results[$r[0] ?? ''])) continue;
			$results[$r[0]][$url] = [sanitize_text_field($r[1] ?? ''), $run['map'][$url]];
		}
		ksort($results['broken']);
		ksort($results['unclear']);
		update_option('custom_lc_results', $results, false);
		update_option('custom_lc_last', time(), false);
		delete_transient('custom_lc_run');
		ob_start();
		er_custom_lc_render();
		wp_send_json_success(['html' => ob_get_clean()]);
	}

	wp_send_json_error('Unknown step');
});

// Button, the two counts and the two lists. Also sent back by "finish".
function er_custom_lc_render() {
	$results = get_option('custom_lc_results', []);
	$last    = get_option('custom_lc_last', 0);
	$broken  = $results['broken'] ?? [];
	$unclear = $results['unclear'] ?? [];

	echo '<div class="cd-check" style="margin-top: 10px;">';
	echo '<div class="cd-widget cd-flex" style="align-items: center; gap: 15px;">';
	echo '<button type="button" class="button" data-cd-check="custom_lc_check" data-what="links" data-parallel="2">Broken Links</button>';
	echo '<div style="display: flex; flex-direction: column; line-height: 1.4;">';
	echo '<span>Broken Links: <strong class="cd-alert">' . count($broken) . '</strong>'
	   . ' <span class="cd-muted">·</span> Unclear: <strong class="cd-warning">' . count($unclear) . '</strong></span>';
	echo '<span>Last checked: ' . ($last ? er_custom_format_date($last, true) : '<em class="cd-date">Never</em>') . '</span>';
	echo '<span class="cd-check-error cd-alert"></span>';
	echo '</div>';
	echo '</div>';
	er_custom_lc_list('Broken Links (' . count($broken) . ')', $broken);
	er_custom_lc_list('Unclear Links - Check by Hand (' . count($unclear) . ')', $unclear);
	echo '</div>';
}

function er_custom_lc_list($title, array $items) {
	if (!$items) return;
	echo '<details class="cd-details" style="margin-top: 10px;">';
	echo '<summary class="cd-summary" style="margin-bottom: 10px;">' . esc_html($title) . '</summary>';
	echo '<ul style="margin: 0; font-size: 13px;">';
	foreach ($items as $url => [$label, $post_ids]) {
		$short = preg_replace('#^https?://(www\.)?#', '', $url);
		$short = strlen($short) > 70 ? substr($short, 0, 67) . '…' : $short;
		$where = array_map(fn($id) => '<a href="' . esc_url(get_edit_post_link($id)) . '" target="_blank">' . esc_html(get_the_title($id) ?: '#' . $id) . '</a>'
		   . ' <a href="' . esc_url(get_permalink($id)) . '" target="_blank" class="cd-muted" style="font-size: 11px;">↗</a>', $post_ids);
		echo '<li style="margin-bottom: 8px;"><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($short) . '</a>'
		   . ' <span class="cd-muted">- ' . esc_html($label) . '</span><br>'
		   . '<span class="cd-muted">in:</span> ' . implode(', ', $where) . '</li>';
	}
	echo '</ul>';
	echo '</details>';
}

// Runner for both checks: portions in parallel, progress on the button, result swapped in at the end.
function er_custom_check_script() {
	?>
	<script id="er-dashboard-checks-js">
	(function () {
		var NONCE = <?php echo wp_json_encode(wp_create_nonce('custom_checks')); ?>;

		function post(action, data) {
			var body = new FormData();
			body.append('action', action);
			body.append('_ajax_nonce', NONCE);
			Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
			return fetch(ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) { if (!r.ok) throw new Error('Request failed (HTTP ' + r.status + ')'); return r.json(); })
				.then(function (j) { if (!j.success) throw new Error(j.data || 'Request failed'); return j.data; });
		}

		document.addEventListener('click', function (e) {
			var btn = e.target.closest('[data-cd-check]');
			if (!btn || btn.disabled) return;
			var action = btn.dataset.cdCheck, parallel = +btn.dataset.parallel || 1;
			var box = btn.closest('.cd-check'), err = box.querySelector('.cd-check-error');
			var label = btn.textContent, found = {}, next = 0, done = 0, total = 0, jobs = 0, batch = 1;
			var n = function (x) { return x.toLocaleString('en-US'); };
			btn.disabled = true;
			btn.textContent = 'Collecting ' + btn.dataset.what + '…';
			err.textContent = '';

			// Each worker takes the next portion until none is left
			function worker() {
				if (next >= jobs) return Promise.resolve();
				var offset = next;
				next += batch;
				return post(action, { step: 'batch', offset: offset }).then(function (d) {
					Object.assign(found, d.found);
					done = Math.min(total, done + d.checked);
					btn.textContent = 'Checking… ' + n(done) + ' / ' + n(total);
					return worker();
				});
			}

			post(action, { step: 'start' })
				.then(function (d) {
					total = d.total; jobs = d.jobs; batch = d.batch;
					btn.textContent = 'Checking… 0 / ' + n(total);
					var workers = [];
					for (var i = 0; i < parallel; i++) workers.push(worker());
					return Promise.all(workers);
				})
				.then(function () { return post(action, { step: 'finish', found: JSON.stringify(found) }); })
				.then(function (d) { box.outerHTML = d.html; })
				.catch(function (ex) {
					btn.disabled = false;
					btn.textContent = label;
					err.textContent = ex.message + ' - the previous result is unchanged.';
				});
		});
	})();
	</script>
	<?php
}

// ======================================
// 🚀 PERFORMANCE
// ======================================

// Google PageSpeed results of the home page (mobile + desktop), tested on
// demand via "Run PageSpeed".
//
// The browser calls Google directly and only sends the numbers to admin-ajax
// (custom_perf_save). Do not move the call to PHP: a test takes 30-60 s and
// Hostinger cuts such requests off.
//
// Owner of custom_perf_mobile and custom_perf_desktop (wp_options).
// API key: ER_PSI_KEY in wp-config.php.

function er_custom_perf_categories() {
	return [
		'performance'    => 'Performance',
		'accessibility'  => 'Accessibility',
		'best-practices' => 'Best Practices',
		'seo'            => 'SEO',
	];
}

// Lighthouse audit id => [short label, full name for the tooltip]
function er_custom_perf_metrics() {
	return [
		'first-contentful-paint'   => ['FCP',         'First Contentful Paint'],
		'largest-contentful-paint' => ['LCP',         'Largest Contentful Paint'],
		'total-blocking-time'      => ['TBT',         'Total Blocking Time'],
		'cumulative-layout-shift'  => ['CLS',         'Cumulative Layout Shift'],
		'speed-index'              => ['Speed Index', 'Speed Index'],
	];
}

// Stores one result sent by the browser. Only known keys are kept, scores
// are clamped to 0-100 and the metric values are plain text.
add_action('wp_ajax_custom_perf_save', function () {
	if (!current_user_can('manage_options')) wp_send_json_error('Unauthorized', 403);
	check_ajax_referer('custom_perf_run');

	$strategy = (isset($_POST['strategy']) && $_POST['strategy'] === 'desktop') ? 'desktop' : 'mobile';
	$in = json_decode(wp_unslash($_POST['result'] ?? ''), true);
	if (!is_array($in) || !isset($in['scores']['performance'])) {
		wp_send_json_error('Invalid result');
	}

	$score = function ($v) {
		return is_numeric($v) ? max(0, min(100, (int) $v)) : null;
	};
	$scores = [];
	foreach (array_keys(er_custom_perf_categories()) as $cat) {
		$scores[$cat] = $score($in['scores'][$cat] ?? null);
	}
	$metrics = [];
	foreach (array_keys(er_custom_perf_metrics()) as $id) {
		$m = $in['metrics'][$id] ?? [];
		$metrics[$id] = [
			'value' => isset($m['value']) ? substr(sanitize_text_field($m['value']), 0, 20) : '–',
			'score' => $score($m['score'] ?? null),
		];
	}

	// Audits that are not green. Plain text only; the link must be http(s).
	$issues = [];
	foreach (array_slice((array) ($in['issues'] ?? []), 0, 40) as $i) {
		if (!is_array($i) || !isset($i['cat'], $i['title']) || !isset(er_custom_perf_categories()[$i['cat']])) continue;
		$issues[] = [
			'cat'   => $i['cat'],
			'title' => substr(sanitize_text_field($i['title']), 0, 200),
			'value' => substr(sanitize_text_field($i['value'] ?? ''), 0, 60),
			'score' => $score($i['score'] ?? null),
			'desc'  => substr(sanitize_textarea_field($i['desc'] ?? ''), 0, 600),
			'link'  => esc_url_raw($i['link'] ?? '', ['https', 'http']),
		];
	}

	update_option('custom_perf_' . $strategy, [
		'scores'  => $scores,
		'metrics' => $metrics,
		'issues'  => $issues,
		'time'    => time(),
	], false);

	ob_start();
	er_custom_perf_render_item_inner($strategy);
	wp_send_json_success(['html' => ob_get_clean()]);
});

// Colour after Google's thresholds (90+ good, 50+ needs work, below poor).
function er_custom_perf_class($score) {
	if ($score === null) return 'cd-perf-none';
	if ($score >= 90)    return 'cd-perf-good';
	if ($score >= 50)    return 'cd-perf-avg';
	return 'cd-perf-bad';
}

function er_custom_perf_render_item_inner($strategy) {
	$d = get_option('custom_perf_' . $strategy);
	$d = is_array($d) ? $d : [];
	$scores  = $d['scores']  ?? [];
	$metrics = $d['metrics'] ?? [];
	$time    = isset($d['time']) ? er_custom_format_date($d['time'], true) : '<em class="cd-date">Never</em>';
	?>
	<div class="cd-perf-gauges">
		<?php foreach (er_custom_perf_categories() as $cat => $name) :
			$s = $scores[$cat] ?? null; ?>
			<div class="cd-perf-gauge">
				<div class="cd-perf-ring <?php echo esc_attr(er_custom_perf_class($s)); ?>">
					<svg viewBox="0 0 36 36" aria-hidden="true">
						<circle class="cd-perf-fill" cx="18" cy="18" r="16.5"></circle>
						<circle class="cd-perf-bar" cx="18" cy="18" r="15.9155"
							stroke-dasharray="<?php echo (int) $s; ?> 100"></circle>
					</svg>
					<span class="cd-perf-score"><?php echo $s === null ? '–' : (int) $s; ?></span>
				</div>
				<span class="cd-perf-name"><?php echo esc_html($name); ?></span>
			</div>
		<?php endforeach; ?>
	</div>
	<div class="cd-perf-error"></div>

	<div class="cd-perf-mhead">Metrics</div>
	<div class="cd-perf-metrics">
		<?php foreach (er_custom_perf_metrics() as $id => [$short, $full]) :
			$m = $metrics[$id] ?? ['value' => '–', 'score' => null]; ?>
			<div class="cd-perf-metric <?php echo esc_attr(er_custom_perf_class($m['score'])); ?>">
				<span class="cd-perf-mname"><?php echo esc_html($full); ?></span>
				<span class="cd-perf-mval"><?php echo esc_html($m['value']); ?></span>
			</div>
		<?php endforeach; ?>
		<div class="cd-perf-metric cd-perf-stampcell">
			<span class="cd-perf-mname">Last scanned:</span>
			<span class="cd-perf-stamp"><?php echo $time; ?></span>
		</div>
	</div>

	<?php
	if (isset($d['issues']) && is_array($d['issues'])) :
		$issues = $d['issues'];
		usort($issues, function ($a, $b) { return (int) $a['score'] <=> (int) $b['score']; });
		?>
		<details class="cd-perf-issues cd-details">
			<summary>Analysis (<?php echo count($issues); ?>)</summary>
			<?php if (!$issues) : ?>
				<p class="cd-muted">Nothing cost points in this run.</p>
			<?php endif; ?>
			<?php foreach (er_custom_perf_categories() as $cat => $name) :
				$list = array_filter($issues, function ($i) use ($cat) { return $i['cat'] === $cat; });
				if (!$list) continue; ?>
				<div class="cd-perf-cat cd-subhead"><?php echo esc_html($name); ?></div>
				<?php foreach ($list as $i) : ?>
					<details class="cd-perf-issue">
						<summary>
							<span class="cd-perf-dot <?php echo esc_attr(er_custom_perf_class($i['score'])); ?>"></span>
							<span><?php echo esc_html($i['title']); ?><?php if ($i['value'] !== '') : ?>
								<span class="cd-muted"> – <?php echo esc_html($i['value']); ?></span><?php endif; ?></span>
						</summary>
						<p><?php echo esc_html($i['desc']); ?>
							<?php if ($i['link']) : ?><a href="<?php echo esc_url($i['link']); ?>" target="_blank" rel="noopener">Learn more</a><?php endif; ?></p>
					</details>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</details>
	<?php endif; ?>
	<?php
}

// Layout after PageSpeed itself: tabs Mobile | Desktop, four gauges, metrics
// in two columns. "Run PageSpeed" still tests both; the hidden tab is updated too.
function er_custom_perf_render_widget() {
	?>
	<div class="cd-widget cd-perf">
		<div class="cd-perf-tabs" role="tablist">
			<button type="button" class="cd-perf-tab" role="tab" data-tab="mobile">📱 Mobile</button>
			<button type="button" class="cd-perf-tab" role="tab" data-tab="desktop">💻 Desktop</button>
		</div>
		<div class="cd-perf-item" data-strategy="mobile"><?php er_custom_perf_render_item_inner('mobile'); ?></div>
		<div class="cd-perf-item" data-strategy="desktop"><?php er_custom_perf_render_item_inner('desktop'); ?></div>
		<?php $site = urlencode(home_url('/')); ?>
		<div class="cd-perf-foot">
			<button type="button" class="button cd-perf-btn">Run PageSpeed</button>
			<a class="button" target="_blank" rel="noopener"
				href="<?php echo esc_url('https://pagespeed.web.dev/report?url=' . $site . '&hl=en'); ?>">PageSpeed Full</a>
		</div>
		<p class="cd-muted cd-perf-status"></p>
	</div>
	<style id="er-dashboard-perf-css">
		/* CUSTOM DASHBOARD STYLES (1/2): the Performance widget */
		/* Tabs */
		.cd-perf-tabs { display: flex; justify-content: center; gap: 4px; margin-bottom: 12px; }
		.cd-perf-tab { padding: 6px 14px; border: 0; border-bottom: 3px solid transparent; border-radius: 4px 4px 0 0;
			background: none; color: #5f6368; font-weight: 600; cursor: pointer; }
		.cd-perf-tab[aria-selected="true"] { color: #1a73e8; border-bottom-color: #1a73e8; background: #e8f0fe; }
		.cd-perf-item:not(.is-on) { display: none; }

		/* Gauges */
		.cd-perf-gauges { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4px; text-align: center; }
		.cd-perf-gauge { display: flex; flex-direction: column; align-items: center; gap: 6px; font-size: 11.5px; line-height: 1.2; }
		.cd-perf-ring { position: relative; width: 52px; height: 52px; flex: none; }
		.cd-perf-ring svg { width: 100%; height: 100%; transform: rotate(-90deg); }
		.cd-perf-fill { fill: #f1f3f4; }
		.cd-perf-bar { fill: none; stroke-width: 3; stroke: transparent; transition: stroke-dasharray .6s ease; }
		.cd-perf-score { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
			font: 600 16px/1 "Roboto Mono", ui-monospace, Menlo, Consolas, monospace; }
		.cd-perf-good .cd-perf-fill { fill: #e5faef; } .cd-perf-good .cd-perf-bar { stroke: #0c6; } .cd-perf-good .cd-perf-score { color: #080; }
		.cd-perf-avg  .cd-perf-fill { fill: #fff3e0; } .cd-perf-avg  .cd-perf-bar { stroke: #fa3; } .cd-perf-avg  .cd-perf-score { color: #c33300; }
		.cd-perf-bad  .cd-perf-fill { fill: #fdecea; } .cd-perf-bad  .cd-perf-bar { stroke: #f33; } .cd-perf-bad  .cd-perf-score { color: #c00; }
		.cd-perf-none .cd-perf-score { color: var(--cd-muted); }
		.cd-perf-busy svg { animation: cd-perf-spin 1s linear infinite; }
		.cd-perf-busy .cd-perf-bar { stroke: #8da6b9; stroke-dasharray: 25 100; }
		@keyframes cd-perf-spin { to { transform: rotate(270deg); } }
		.cd-perf-metric:nth-last-child(-n+2) { border-bottom: 0; } /* last row: no line above Analysis */
		.cd-perf-metric.cd-perf-stampcell::before { display: none; }
		.cd-perf-stamp { display: block; margin-top: 6px; }
		.cd-perf-error { color: var(--cd-red); font-size: 12px; text-align: center; }

		/* Metrics */
		.cd-perf-mhead { margin-top: 20px;
			font-size: 11px; letter-spacing: .06em; text-transform: uppercase; color: #5f6368; }
		.cd-perf-metrics { display: grid; grid-template-columns: 1fr 1fr; column-gap: 16px; }
		.cd-perf-metric { position: relative; padding: 8px 0 8px 18px; border-bottom: 1px solid #ebebeb; }
		.cd-perf-metric::before { content: ""; position: absolute; left: 2px; top: 13px; width: 8px; height: 8px; background: var(--cd-muted); border-radius: 50%; }
		.cd-perf-mname { display: block; color: #202124; }
		.cd-perf-mval { display: block; font-size: 22px; line-height: 1.3; margin-top: 2px; color: var(--cd-muted); }
		.cd-perf-metric.cd-perf-good::before { background: #0c6; }
		.cd-perf-metric.cd-perf-good .cd-perf-mval { color: #080; }
		.cd-perf-metric.cd-perf-avg::before { background: #fa3; border-radius: 0; }
		.cd-perf-metric.cd-perf-avg .cd-perf-mval { color: #c33300; }
		.cd-perf-metric.cd-perf-bad::before { width: 0; height: 0; left: 1px; background: none; border-radius: 0;
			border-left: 5px solid transparent; border-right: 5px solid transparent; border-bottom: 9px solid #f33; }
		.cd-perf-metric.cd-perf-bad .cd-perf-mval { color: #c00; }

		/* Analysis */
		.cd-perf-issues { margin-top: 10px; padding-top: 4px; }
		.cd-perf-issues > summary { font-weight: bold; }
		.cd-perf-cat { margin: 8px 0 2px; }
		.cd-perf-issue > summary { display: flex; gap: 6px; align-items: baseline; cursor: pointer; list-style: none; padding: 2px 0; }
		.cd-perf-issue > summary::-webkit-details-marker { display: none; }
		.cd-perf-issue p { margin: 2px 0 6px 14px; color: var(--cd-muted); font-size: 12px; }
		.cd-perf-dot { flex: none; width: 8px; height: 8px; border-radius: 50%; position: relative; top: -1px; }
		.cd-perf-dot.cd-perf-avg { background: var(--cd-orange); }
		.cd-perf-dot.cd-perf-bad { background: var(--cd-red); }
		.cd-perf-dot.cd-perf-none { background: var(--cd-muted); }
		.cd-perf-foot { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 16px; }
		.cd-perf-status { margin: 6px 0 0; }
		.cd-perf-status:empty { display: none; }
	</style>
	<script id="er-dashboard-perf-js">
	(function () {
		var root  = document.currentScript.parentNode;
		var btn   = root.querySelector('.cd-perf-btn');
		var stat  = root.querySelector('.cd-perf-status');
		var cfg   = <?php echo wp_json_encode([
			'nonce'      => wp_create_nonce('custom_perf_run'),
			'key'        => defined('ER_PSI_KEY') ? ER_PSI_KEY : '',
			'url'        => home_url('/'),
			'categories' => array_keys(er_custom_perf_categories()),
			'metrics'    => array_keys(er_custom_perf_metrics()),
		]); ?>;
		var TIMEOUT = 120000; // ms; Google itself needs 30-60 s

		// Tabs: the last choice is remembered in this browser (convenience only).
		function show(tab) {
			root.querySelectorAll('.cd-perf-tab').forEach(function (b) {
				b.setAttribute('aria-selected', b.dataset.tab === tab ? 'true' : 'false');
			});
			root.querySelectorAll('.cd-perf-item').forEach(function (i) {
				i.classList.toggle('is-on', i.dataset.strategy === tab);
			});
			try { localStorage.setItem('cd_perf_tab', tab); } catch (e) {}
		}
		root.querySelectorAll('.cd-perf-tab').forEach(function (b) {
			b.addEventListener('click', function () { show(b.dataset.tab); });
		});
		var start = 'mobile';
		try { start = localStorage.getItem('cd_perf_tab') === 'desktop' ? 'desktop' : 'mobile'; } catch (e) {}
		show(start);

		// Calls Google directly from the browser - the server never waits.
		function psi(strategy) {
			var q = new URLSearchParams({ url: cfg.url, strategy: strategy, key: cfg.key });
			cfg.categories.forEach(function (c) { q.append('category', c); });
			var ctrl = new AbortController();
			var t = setTimeout(function () { ctrl.abort(); }, TIMEOUT);
			return fetch('https://www.googleapis.com/pagespeedonline/v5/runPagespeed?' + q, { signal: ctrl.signal })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					clearTimeout(t);
					if (j.error) throw new Error('Google: ' + j.error.message);
					var lh = j.lighthouseResult;
					if (!lh || !lh.categories || !lh.categories.performance) throw new Error('Google: no score in the response');
					var pct = function (v) { return typeof v === 'number' ? Math.round(v * 100) : null; };
					var res = { scores: {}, metrics: {} };
					cfg.categories.forEach(function (c) { res.scores[c] = lh.categories[c] ? pct(lh.categories[c].score) : null; });
					cfg.metrics.forEach(function (id) {
						var a = lh.audits[id] || {};
						res.metrics[id] = { value: (a.displayValue || '–').replace(/\u00a0/g, ' '), score: pct(a.score) };
					});
					// Only what cost points in this run: performance points that slow a non-green
					// metric, other categories only points that count in their score.
					var skipMode = ['notApplicable', 'informative', 'manual', 'error'];
					var metricOf = {
						FCP: 'first-contentful-paint', LCP: 'largest-contentful-paint',
						TBT: 'total-blocking-time',    CLS: 'cumulative-layout-shift'
					};
					var weak = {};
					Object.keys(metricOf).forEach(function (k) {
						var m = lh.audits[metricOf[k]];
						if (m && typeof m.score === 'number' && m.score < 0.9) weak[k] = true;
					});
					var seen = {};
					res.issues = [];
					cfg.categories.forEach(function (c) {
						var cat = lh.categories[c];
						if (!cat) return;
						cat.auditRefs.forEach(function (ref) {
							var a = lh.audits[ref.id];
							if (!a || seen[ref.id] || ref.group === 'metrics' || ref.group === 'hidden') return;
							if (a.score === null || a.score >= 0.9 || skipMode.indexOf(a.scoreDisplayMode) >= 0) return;
							if (c === 'performance') {
								var sv = a.metricSavings || {};
								if (!Object.keys(sv).some(function (k) { return weak[k] && sv[k] > 0; })) return;
							} else if (!ref.weight) {
								return;
							}
							seen[ref.id] = true;
							var desc = a.description || '';
							// "Learn more" links become the link below the text; any other
							// inline link keeps its text.
							var learn = /\[Learn[^\]]*\]\((https?:[^)\s]+)\)/.exec(desc);
							var link  = learn ? learn[1] : ((/\]\((https?:[^)\s]+)\)/.exec(desc) || [])[1] || '');
							res.issues.push({
								cat:   c,
								title: (a.title || '').replace(/`/g, ''),
								value: (a.displayValue || '').replace(/\u00a0/g, ' '),
								score: pct(a.score),
								desc:  desc.replace(/\s*\[Learn[^\]]*\]\([^)]*\)\.?/g, '')
								           .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
								           .replace(/`/g, '').trim(),
								link:  link
							});
						});
					});
					return res;
				}, function (e) {
					clearTimeout(t);
					throw new Error(e.name === 'AbortError' ? 'Google did not answer within 2 minutes' : 'Google not reachable');
				});
		}

		// Stores the numbers on the server and returns the re-rendered column.
		function save(strategy, res) {
			var body = new FormData();
			body.append('action', 'custom_perf_save');
			body.append('strategy', strategy);
			body.append('result', JSON.stringify(res));
			body.append('_ajax_nonce', cfg.nonce);
			return fetch(ajaxurl, { method: 'POST', body: body, credentials: 'same-origin' })
				.then(function (r) {
					if (!r.ok) throw new Error('Saving failed (HTTP ' + r.status + ')');
					return r.json();
				})
				.then(function (j) {
					if (!j.success) throw new Error('Saving failed: ' + (j.data || 'unknown error'));
					return j.data.html;
				});
		}

		function run(item) {
			var strategy = item.dataset.strategy;
			var ring = item.querySelector('.cd-perf-ring');
			var err  = item.querySelector('.cd-perf-error');
			var old  = ring.className;
			ring.className = 'cd-perf-ring cd-perf-busy';
			err.textContent = '';
			return psi(strategy)
				.then(function (res) { return save(strategy, res); })
				.then(function (html) { item.innerHTML = html; })
				.catch(function (e) {
					ring.className = old;
					err.textContent = e.message;
				});
		}

		btn.addEventListener('click', function () {
			if (!cfg.key) { stat.textContent = 'ER_PSI_KEY is missing in wp-config.php'; return; }
			btn.disabled = true;
			stat.textContent = 'Testing… (about 40 s)';
			Promise.all([].map.call(root.querySelectorAll('.cd-perf-item'), run))
				.then(function () { btn.disabled = false; stat.textContent = ''; });
		});
	})();
	</script>
	<?php
}

// ======================================
// 🧹 OPTIMIZE & CLEAN-UP
// ======================================

// Layout of this section:
//   1. Widget assembly      — what the dashboard box prints, top to bottom
//   2. 👆 Manual trigger    — the "InnoDB Cleanup" button
//   3. Buttons & links      — includes two external tools unrelated to the engine
//   4. Stats & health       — the row counts and their green / orange / red labels
//   5. History readout      — the "Last cleanup" line
//
// The cleanup engine and the weekly schedule live in the "Database
// Maintenance" snippet (scope: everywhere). They must stay there: wp-cron.php
// runs with is_admin() === false, so a callback registered from this
// admin-only snippet is invisible to the scheduler.

// --------------------------------------
// 1. WIDGET ASSEMBLY
// --------------------------------------

function er_custom_render_innodb_cleanup() {
	er_custom_handle_cleanup_submission();
	er_custom_render_action_buttons();
	er_custom_render_database_stats();
	er_custom_render_cleanup_history();
}

// --------------------------------------
// 2. 👆 MANUAL TRIGGER
// --------------------------------------

// Fires only when the "InnoDB Cleanup" button was actually submitted.
// Without a click this returns immediately and nothing is deleted.
function er_custom_handle_cleanup_submission() {
	if (!isset($_POST['er_run_full_cleanup'])) return;
	if (!current_user_can('manage_options')) {
		wp_die('Unauthorized access');
	}
	check_admin_referer('custom_cleanup_action', 'custom_cleanup_nonce');
	if (function_exists('er_dbm_run_cleanup')) {
		er_dbm_run_cleanup(); // Database Maintenance; it records the result itself (read in 5)
	}
}

// --------------------------------------
// 3. BUTTONS & EXTERNAL TOOLS
// --------------------------------------

// Only the first button runs the engine above. The others are plain links and
// have nothing to do with this cleanup. "Purge All" empties LiteSpeed only;
// the Hostinger CDN in front of it keeps its copy until flushed in hPanel
// (Performance → CDN, via the "Login" link under "Hosting & Code Repos").
function er_custom_render_action_buttons() {
	echo '<div class="cd-widget cd-flex" style="align-items: center;">';
	echo '<form method="post" class="cd-form">';
	wp_nonce_field('custom_cleanup_action', 'custom_cleanup_nonce');
	echo '<button type="submit" name="er_run_full_cleanup" class="button">InnoDB Cleanup</button>';
	echo '</form>';
	echo '<a href="' . esc_url(admin_url('admin.php?page=litespeed-db_optm')) . '" class="button" target="_blank">LiteSpeed DB</a>';
	$purge = admin_url('index.php?LSCWP_CTRL=purge&LSCWP_NONCE=' . wp_create_nonce('purge') . '&litespeed_type=purge_all');
	echo '<a href="' . esc_url($purge) . '" class="button">Purge All</a>';
	echo '</div>';
}

// --------------------------------------
// 4. STATS & HEALTH
// --------------------------------------

function er_custom_render_database_stats() {
	global $wpdb;
	$rows = [
		['Content Meta Rows', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta}"), 'meta'],
		['Term Meta Rows',    (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->termmeta}"), 'meta'],
		['User Meta Rows',    (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->usermeta}"), 'meta'],
		['Post Stats Rows',   (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}er_post_stats"), 'post_stats'],
		['Map View Rows',     (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}er_map_views"), 'map_views'],
	];
	// Rows the owners' daily cleanup should have removed (dates in site time, as stored)
	$days  = defined('ER_TRK_DAYS') ? ER_TRK_DAYS : 90; // Visitor Tracking keeps this many days
	$stale = [
		'post_stats' => (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}er_post_stats WHERE row_type = 'event' AND created_at < %s",
			wp_date('Y-m-d 00:00:00', time() - DAY_IN_SECONDS) // only today's events are kept
		)),
		'map_views'  => (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}er_map_views WHERE viewed_at < %s",
			wp_date('Y-m-d H:i:s', time() - ($days + 1) * DAY_IN_SECONDS)
		)),
	];
	$total = 0;

	echo '<div class="cd-gap">';
	foreach ($rows as [$label, $count, $profile]) {
		$total += $count;
		$status = isset($stale[$profile])
			? ($stale[$profile]
				? ['cd-alert', sprintf('%s rows the daily cleanup should have removed: check that it runs.', number_format_i18n($stale[$profile]))]
				: ['cd-success', 'Healthy state.'])
			: er_custom_get_health_status($count, $profile);
		echo '<p style="margin: 5px 0;">' . esc_html($label) . ': <strong>' . number_format_i18n($count) . '</strong> ';
		echo '<span class="' . esc_attr($status[0]) . '">— ' . esc_html($status[1]) . '</span></p>';
	}
	echo '<p style="margin: 5px 0;">TOTAL Meta Rows: <strong>' . number_format_i18n($total) . '</strong></p>';
	echo '</div>';
}

// HEALTH STATUS. The cutoffs: er_custom_health_cutoffs() in SETTINGS.
function er_custom_get_health_status($count, $profile = 'meta') {
	$cutoffs = er_custom_health_cutoffs();
	[$orange, $red] = $cutoffs[$profile] ?? $cutoffs['meta'];
	if ($count > $red)    return ['cd-alert',   'Consider running a cleanup.'];
	if ($count > $orange) return ['cd-warning', 'Moderate bloat detected.'];
	return                       ['cd-success', 'Healthy state.'];
}

// --------------------------------------
// 5. HISTORY READOUT
// --------------------------------------

// Recorded by Database Maintenance after every run, weekly or by the button, so this line cannot tell you which one ran.
function er_custom_render_cleanup_history() {
	$last_cleanup = get_option('er_dbm_last_cleanup');
	if (!$last_cleanup) return;

	$last_result  = get_option('er_dbm_last_cleanup_result');
	$last_success = get_option('er_dbm_last_cleanup_success', true);
	echo '<div class="cd-section">';
	if ($last_result) {
		$result_class = $last_success ? 'cd-success' : 'cd-warning';
		echo '<p style="margin: 0 0 5px;" class="' . esc_attr($result_class) . '"><strong>' . esc_html($last_result) . '</strong></p>';
	}
	echo '<p style="margin: 0;">Last cleanup: ' . er_custom_format_date($last_cleanup, true) . '</p>';
	echo '</div>';
}

// ======================================
// 📰 RSS FEED
// ======================================

// One box, one section per feed (SETTINGS). Each section pages on its own.
function er_custom_render_rss_feeds_widget() {
	$first = true;
	foreach (er_custom_links()['feeds'] as $heading => $feed_url) {
		er_custom_render_rss_widget($heading, $feed_url, $first ? '' : 'cd-gap');
		$first = false;
	}
}

// Shared renderer. Prints every item; the JavaScript pages through them.
function er_custom_render_rss_widget($heading, $feed_url, $class = '') {
	echo '<div class="rss-widget' . ($class ? ' ' . esc_attr($class) : '') . '">';
	echo '<div class="rss-nav" style="display: flex; align-items: center; margin: 0 0 10px;">';
	echo '<span class="cd-subhead" style="margin-right: 8px;">' . esc_html($heading) . '</span><span class="rss-counter cd-muted"></span>';
	echo '</div>';
	echo '<div class="rss-items" style="display: none;">';

	$items = er_custom_get_rss_items($feed_url, CUSTOM_RSS_ITEMS);
	if (is_wp_error($items)) {
		echo '<p>Error fetching feed: ' . esc_html($items->get_error_message()) . '</p>';
	} else {
		foreach ($items as $item) {
			$desc = wp_strip_all_tags($item->get_description());
			// Feeds end on a stray trailing word from the "read more" link — drop it.
			$desc      = preg_replace('/\s+\b\w{1,10}\b$/u', '', $desc);
			$excerpt   = $desc ? wp_trim_words($desc, 30) : 'No description available';
			$timestamp = $item->get_date('U');
			$date      = $timestamp ? er_custom_format_date($timestamp) : '<em class="cd-date">Unknown date</em>';

			$edit_link = '';
			if (preg_match('/p=(\d+)/', $item->get_id(), $matches)) {
				$edit_link = get_edit_post_link((int) $matches[1]);
			}

			echo '<div class="rss-item" style="display: none;">';
			echo '<div><a href="' . esc_url($item->get_link()) . '" target="_blank" class="cd-link">' . esc_html($item->get_title()) . '</a> – ';
			echo '<span class="cd-muted">Published:</span> ' . $date;
			if ($edit_link) {
				echo ' – <a href="' . esc_url($edit_link) . '" target="_blank" class="cd-link">Edit</a>';
			}
			echo '</div>';
			echo '<p style="margin: 5px 0 0;">' . esc_html($excerpt) . '</p>';
			echo '</div>';
		}
	}

	echo '</div>';
	echo '</div>';
}

function er_custom_get_rss_items($feed_url, $max_items) {
	if (!function_exists('fetch_feed')) {
		require_once ABSPATH . WPINC . '/feed.php';
	}
	$rss = fetch_feed($feed_url);
	if (is_wp_error($rss)) return $rss;
	$rss->set_cache_duration(1800);
	return $rss->get_items(0, $max_items);
}

// ======================================
// INLINE CSS & JAVASCRIPT
// ======================================

add_action('admin_footer', 'er_custom_dashboard_inline_assets');
function er_custom_dashboard_inline_assets() {
	$screen = get_current_screen();
	if (!$screen || $screen->id !== 'dashboard') return;

	echo '<style id="er-dashboard-css">
		/* CUSTOM DASHBOARD STYLES (2/2): everything else on the dashboard */
		/* === Root Colour Variables === */
		#wpwrap {
			--cd-blue:   #1e73be;
			--cd-red:    #c53030;
			--cd-muted:  #808080;
			--cd-green:  #0c9d58;
			--cd-orange: #e67700;
			--cd-line:   #f0f0f1;
		}
		/* One text size for every widget body, so the boxes match each other. */
		#dashboard-widgets .inside { font-size: 14px; }
		#dashboard-widgets .inside strong { font-weight: bold; }
		#dashboard-widgets a { color: var(--cd-blue); text-decoration: none; }
		#dashboard-widgets a:hover { color: var(--cd-red); }
		/* === Buttons === */
		.cd-widget {
			--cd-btn-bg-top:    #fafbfc;
			--cd-btn-bg-bottom: #e1e8ed;
			--cd-btn-border:    #8da6b9;
			--cd-btn-hover:     #fafbfc;
			--cd-btn-shadow:    rgba(0,0,0,.08);
		}
		#dashboard-widgets .cd-widget .button,
		#dashboard-widgets .cd-widget button.button {
			background: linear-gradient(to bottom, var(--cd-btn-bg-top), var(--cd-btn-bg-bottom));
			border: 1px solid var(--cd-btn-border);
			border-radius: 4px;
			color: var(--cd-blue);
			min-height: 30px;
			padding: 0 12px;
			font-weight: normal;
			line-height: 24px;
			box-shadow: inset 0 1px 0 rgba(255,255,255,.7), 0 1px 2px var(--cd-btn-shadow);
			transition: background .15s ease, border-color .15s ease, box-shadow .15s ease;
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 5px;
			cursor: pointer;
		}
		#dashboard-widgets .cd-widget .button:hover,
		#dashboard-widgets .cd-widget button.button:hover {
			color: var(--cd-red);
			background: var(--cd-btn-hover);
			border-color: var(--cd-btn-border);
			box-shadow: inset 0 1px 0 rgba(255,255,255,.8), 0 1px 3px rgba(0,0,0,.12);
		}
		#dashboard-widgets .cd-widget .button:focus:not(:focus-visible),
		#dashboard-widgets .cd-widget button.button:focus:not(:focus-visible) {
			border-color: var(--cd-btn-border);
			box-shadow: inset 0 1px 0 rgba(255,255,255,.7), 0 1px 2px var(--cd-btn-shadow);
			outline: none;
		}
		/* === Utility Classes === */
		.cd-link          { color: var(--cd-blue); text-decoration: none; font-weight: bold; }
		.cd-link:hover    { color: var(--cd-red); }
		.cd-summary       { color: var(--cd-blue); font-weight: bold; cursor: pointer; }
		.cd-summary:hover { color: var(--cd-red); }
		.cd-alert         { color: var(--cd-red); }
		.cd-success       { color: var(--cd-green); }
		.cd-warning       { color: var(--cd-orange); }
		.cd-muted         { color: var(--cd-muted); }
		.cd-bold          { font-weight: bold; }
		.cd-date          { font-size: 12px; font-style: italic; font-weight: 600; }
		.cd-subhead       { color: var(--cd-muted); font-size: 13px; font-weight: bold; }
		.cd-row-label     { min-width: 70px; align-self: center; }
		.cd-gap           { margin-top: 15px; }
		.cd-section       { margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--cd-line); }
		/* Same space above and below every line: no extra margins at its edges. */
		.cd-section > :first-child { margin-top: 0 !important; }
		.cd-section > :last-child  { margin-bottom: 0 !important; }
		.rss-items        { flex-direction: column; gap: 15px; }
		/* Fold toggles and RSS buttons use the Dashicons arrows of the box headers. */
		.cd-details > summary { display: flex; align-items: center; gap: 2px; list-style: none; cursor: pointer; }
		.cd-details > summary::-webkit-details-marker { display: none; }
		.cd-details > summary::before { font: 16px/1 dashicons; content: "\f345"; }
		.cd-details[open] > summary::before { content: "\f347"; }
		.cd-arrow-prev::before, .cd-arrow-next::before { font: 16px/1 dashicons; }
		.cd-arrow-prev::before { content: "\f341"; }
		.cd-arrow-next::before { content: "\f345"; }
		.cd-flex          { display: flex; gap: 6px; flex-wrap: wrap; }
		.cd-form          { margin: 0; }
		/* === At a Glance === */
		#dashboard_right_now li .cd-glance:before, #dashboard_right_now .cd-notes > ::before { content: none; }
		#dashboard_right_now .cd-glance .dashicons { color: #646970; margin-right: 5px; }
		#dashboard_right_now li:has(.cd-notes) { width: 100%; margin-top: 10px; }
		/* === Widget Header === */
		#dashboard-widgets .postbox-header .hndle {
			display: flex;
			justify-content: flex-start;
			align-items: center;
			gap: 5px;
		}
	</style>';

	echo <<<HTML
<script id="er-dashboard-js">
document.addEventListener('DOMContentLoaded', function () {

	// RSS Feed sections: paged navigation, 2 items at a time, wrapping at both ends.
	document.querySelectorAll('.rss-widget').forEach(widget => {
		const nav     = widget.querySelector('.rss-nav');
		const list    = widget.querySelector('.rss-items');
		const counter = widget.querySelector('.rss-counter');
		if (!nav || !list) return;

		const items = list.querySelectorAll('.rss-item');
		if (items.length === 0) {
			if (counter) counter.textContent = 'No items found';
			return;
		}

		// Build the back / forward Buttons and put them in the nav Bar.
		// Both stay visible on every Page, so neither can shift under the cursor.
		const group = document.createElement('div');
		group.className = 'cd-widget cd-flex';
		group.style.marginLeft = 'auto';
		const makeBtn = (dir, title) => {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button cd-arrow-' + dir;
			btn.title = title;
			btn.setAttribute('aria-label', title);
			group.appendChild(btn);
			return btn;
		};
		const prevBtn = makeBtn('prev', 'Previous');
		const nextBtn = makeBtn('next', 'Next');
		nav.appendChild(group);

		const batchSize = 2;
		const lastStart = Math.floor((items.length - 1) / batchSize) * batchSize;
		let currentStart = 0;

		function renderBatch(start) {
			currentStart = start;
			items.forEach((item, i) => {
				item.style.display = (i >= start && i < start + batchSize) ? 'block' : 'none';
			});
			if (counter) {
				const endItem = Math.min(start + batchSize, items.length);
				counter.textContent = 'Showing ' + (start + 1) + '-' + endItem + ' of ' + items.length;
			}
		}

		prevBtn.addEventListener('click', () => {
			const prevStart = currentStart - batchSize;
			renderBatch(prevStart < 0 ? lastStart : prevStart);
		});
		nextBtn.addEventListener('click', () => {
			const nextStart = currentStart + batchSize;
			renderBatch(nextStart >= items.length ? 0 : nextStart);
		});

		renderBatch(0);
		list.style.display = 'flex';
	});

});

// Recent Site Activity: fold / unfold the Likes and Dislikes Lists.
// Runs outside the page-ready wrapper so a folded Row does not flash open first.
// The Widget markup sits above this Script, so the Elements already exist.
// A Row with real Votes opens by itself, but stays folded once it gots folded —
// until a different Post shows up in the List, which changes the signature.
document.querySelectorAll('.cd-toggle').forEach(trigger => {
	const target = document.getElementById(trigger.dataset.target);
	if (!target) return;
	const key = 'cdFolded_' + trigger.dataset.target;
	const signature = target.dataset.signature || '';
	if (signature === '') {
		localStorage.removeItem(key);
	} else if (localStorage.getItem(key) === signature) {
		target.style.display = 'none';
	}
	trigger.addEventListener('click', () => {
		const opening = target.style.display === 'none';
		target.style.display = opening ? 'block' : 'none';
		if (opening) {
			localStorage.removeItem(key);
		} else {
			localStorage.setItem(key, signature);
		}
	});
});
</script>
HTML;
}

// ======================================
// HOOK REGISTRATION
// ======================================

add_action('wp_dashboard_setup', function () {
	if (!current_user_can('manage_options')) return;

	// 📇 At a Glance — Rename Title
	global $wp_meta_boxes;
	if (isset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_right_now'])) {
		$wp_meta_boxes['dashboard']['normal']['core']['dashboard_right_now']['title'] = '📇 At a Glance';
	}

	// Register all Widgets (titles and order: er_custom_widgets() in SETTINGS)
	foreach (er_custom_widgets() as $id => [$title, $render]) {
		wp_add_dashboard_widget($id, $title, $render);
	}
});
