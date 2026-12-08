<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// =====================================
// SELECT DROPDOWN FUNCTIONALITY
// =====================================

/* Open Select Wrapper with accessibility Features */
function er_be_dps_select_open( $output, $atts ) {
    if ( empty( $atts['wrapper'] ) || 'select' !== $atts['wrapper'] ) {
        return $output;
    }
    $unique_id = uniqid( 'dps_', true );
    $desc_id   = "{$unique_id}_desc";
    $live_id   = "{$unique_id}_live";
    return sprintf(
        '<p id="%1$s" class="screen-reader-text">Selecting an option will take you to that post.</p>
        <p id="%2$s" aria-live="polite" class="screen-reader-text"></p>
        <select class="display-posts-listing" data-live-id="%2$s" aria-label="Select a post" aria-describedby="%1$s">
        <option value="" selected disabled>Make Your Choice</option>',
        esc_attr( $desc_id ),
        esc_attr( $live_id )
    );
}
add_filter( 'display_posts_shortcode_wrapper_open', 'er_be_dps_select_open', 10, 2 );

/* Preload Taxonomy Term Caches for Select Wrapper Queries */
add_action( 'the_posts', function( $posts, $query ) {
    if ( is_admin() || $query->is_main_query() || 'select' !== $query->get( 'wrapper' ) || empty( $posts ) ) {
        return $posts;
    }
    $post_ids = wp_list_pluck( $posts, 'ID' );
    update_post_term_cache( $post_ids, [ 'category', 'topics', 'groups' ] );
    update_post_cache( $posts );
    return $posts;
}, 10, 2 );

// =====================================
// MENU-ORDER HELPER FOR PAGES
// =====================================

function er_dps_get_page_menu_groups( $menu_location = 'menu_1' ) {
	// Block-theme nav: parse the wp_navigation post and map each page ID to its
	// top-level section (About Me / Personal / Professional / This Site). Labels
	// may contain HTML, so strip to text. $menu_location kept for compat, unused
	static $cache = null;
	if ( $cache !== null ) {
		return $cache;
	}

	$nav_post_id = 158986; // wp_navigation post backing the primary nav block
	$nav         = get_post( $nav_post_id );
	if ( ! $nav || empty( $nav->post_content ) ) {
		return $cache = [];
	}

	$blocks = parse_blocks( $nav->post_content );
	$result = [];

	// Recursive walker: carries the active top-level label down through nesting.
	$walk = function ( $blocks, $top_label, $top_order ) use ( &$walk, &$result ) {
		foreach ( $blocks as $block ) {
			$name  = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? [];

			if ( $name === 'core/navigation-submenu' ) {
				$is_top = ! empty( $attrs['isTopLevelItem'] );

				if ( $is_top || $top_label === null ) {
					// Establish (or re-establish) the top-level section here.
					$label = trim( wp_strip_all_tags( $attrs['label'] ?? '' ) );
					$order = isset( $attrs['id'] ) ? (int) $attrs['id'] : PHP_INT_MAX;
					$top_label = $label;
					$top_order = $order;
				}

				// A submenu that is itself a page belongs to the current top section.
				if ( ( $attrs['type'] ?? '' ) === 'page' && isset( $attrs['id'] ) ) {
					$result[ (int) $attrs['id'] ] = [ 'label' => $top_label, 'order' => $top_order ];
				}

				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'], $top_label, $top_order );
				}

			} elseif ( $name === 'core/navigation-link' ) {
				if ( ( $attrs['type'] ?? '' ) === 'page' && isset( $attrs['id'] ) && $top_label !== null ) {
					$result[ (int) $attrs['id'] ] = [ 'label' => $top_label, 'order' => $top_order ];
				}
			}
		}
	};

	$walk( $blocks, null, PHP_INT_MAX );

	return $cache = $result;
}

// =====================================
// GROUPED COLLECTOR CLASS
// =====================================

class DPS_Grouped_Collector {
    public static $instances = [];
    /* Taxonomy Mapping for Post Types */
    public static function get_group_config( $post_type ) {
        $configs = [
            'page'          => [ 'menu_location' => 'menu_1' ],
            'my-traits'     => [ 'term_id' => -200, 'label' => 'My Traits' ],
            'post'          => [ 'taxonomy' => 'category' ],
            'my-interests'  => [ 'taxonomy' => 'topics' ],
            'my-quotes'     => [ 'taxonomy' => 'groups' ],
        ];
        return $configs[ $post_type ] ?? [];
    }
    /* Add Post to grouped Collection */
    public static function add_post( $atts, $post ) {
        $instance_id = md5( json_encode( $atts ) );
        if ( ! isset( self::$instances[ $instance_id ] ) ) {
            self::$instances[ $instance_id ] = [];
        }
        $config = self::get_group_config( $post->post_type );
        // Handle menu-based Grouping (pages)
        if ( isset( $config['menu_location'] ) ) {
            $page_groups = er_dps_get_page_menu_groups( $config['menu_location'] );
            if ( isset( $page_groups[ $post->ID ] ) ) {
                $group_info = $page_groups[ $post->ID ];
                $term_id    = 'menu_' . sanitize_title( $group_info['label'] );
                $label      = $group_info['label'];
                $order      = $group_info['order'];
			} else {
				// Page exists but isn't in the Menu
				$term_id = 'menu_unlisted';
				$label   = 'Others';
				$order   = 9999;
			}
        }
        // Handle manual Grouping (traits)
        elseif ( isset( $config['term_id'] ) ) {
            $term_id = $config['term_id'];
            $label   = $config['label'];
            $order   = 0;
        }
        // Handle taxonomy-based Grouping (categories, topics, groups)
        elseif ( isset( $config['taxonomy'] ) ) {
            $terms = get_the_terms( $post->ID, $config['taxonomy'] );
            if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
                $term    = $terms[0];
                $term_id = $term->term_id;
                $label   = $term->name;
                $order   = 0;
            } else {
                $term_id = -1;
                $label   = 'Uncategorized';
                $order   = 9998;
            }
        }
        // Default Fallback
        else {
            $term_id = -999;
            $label   = 'Uncategorized';
            $order   = 9999;
        }
        // Initialize Group if needed
        if ( ! isset( self::$instances[ $instance_id ][ $term_id ] ) ) {
            self::$instances[ $instance_id ][ $term_id ] = [
                'label' => $label,
                'order' => $order,
                'posts' => [],
            ];
        }
        // Add Post Data
        self::$instances[ $instance_id ][ $term_id ]['posts'][] = [
            'title' => get_the_title( $post ),
            'link'  => get_permalink( $post ),
        ];
    }
    /* Render grouped Select Options */
    public static function render_grouped( $atts ) {
        $instance_id = md5( json_encode( $atts ) );
        $grouped     = self::$instances[ $instance_id ] ?? [];
        // Sort by Menu Order (for pages), fall back to alphabetical for Taxonomy Groups
        uasort( $grouped, function( $a, $b ) {
            $ao = $a['order'] ?? PHP_INT_MAX;
            $bo = $b['order'] ?? PHP_INT_MAX;
            if ( $ao !== $bo ) {
                return $ao <=> $bo;
            }
            return strcasecmp( $a['label'] ?? '', $b['label'] ?? '' );
        } );
        $output = '';
        foreach ( $grouped as $group ) {
            $label     = $group['label'] ?? '';
            $has_label = is_string( $label ) && trim( $label ) !== '';
            if ( $has_label ) {
                $output .= sprintf( '<optgroup label="%s">', esc_attr( $label ) );
            }
            foreach ( $group['posts'] as $post ) {
                $output .= sprintf(
                    '<option value="%s">%s</option>',
                    esc_url( $post['link'] ),
                    esc_html( $post['title'] )
                );
            }
            if ( $has_label ) {
                $output .= '</optgroup>';
            }
        }
        // Cleanup Memory
        unset( self::$instances[ $instance_id ] );
        return $output;
    }
}

/* Close Select Wrapper with grouped Output */
function er_be_dps_select_close_grouped( $output, $atts ) {
    if ( ! empty( $atts['wrapper'] ) && 'select' === $atts['wrapper'] ) {
        return DPS_Grouped_Collector::render_grouped( $atts ) . '</select>';
    }
    return $output;
}
add_filter( 'display_posts_shortcode_wrapper_close', 'er_be_dps_select_close_grouped', 10, 2 );

/* Collect Post Data during Output */
function er_be_dps_option_output_grouped( $output, $atts ) {
    if ( empty( $atts['wrapper'] ) || 'select' !== $atts['wrapper'] ) {
        return $output;
    }
    $post = get_post();
    if ( $post ) {
        DPS_Grouped_Collector::add_post( $atts, $post );
    }
    return '';
}
add_filter( 'display_posts_shortcode_output', 'er_be_dps_option_output_grouped', 10, 2 );

// =====================================
// FAQ CARDS
// =====================================

/* FAQ listings = [display-posts] with wrapper_class "display-posts-faqs" */
function er_dps_is_faqs( $atts ) {
    return ! empty( $atts['wrapper_class'] ) && in_array( 'display-posts-faqs', explode( ' ', $atts['wrapper_class'] ), true );
}

/* Whole-card click: marks each item .is-clickable-card; the click comes from Eric Companion PHP 9f */
add_filter( 'display_posts_shortcode_post_class', function( $class, $post, $listing, $atts ) {
    if ( er_dps_is_faqs( $atts ) ) {
        $class[] = 'is-clickable-card';
    }
    return $class;
}, 10, 4 );

/* Image sizes: tells the browser the real display width (150px beside the text, up to full width
   when stacked), so it picks a fitting file from srcset instead of the full 1024px one */
add_filter( 'display_posts_shortcode_output', function( $output, $atts ) {
    if ( ! er_dps_is_faqs( $atts ) ) {
        return $output;
    }
    return preg_replace( '/\ssizes="(auto,\s*)?[^"]*"/', ' sizes="$1(max-width: 781px) 100vw, (max-width: 1200px) 50vw, 150px"', $output, 1 );
}, 10, 2 );

// =====================================
// GERMAN CONTENT
// =====================================

/* LANGUAGE RULES FOR [display-posts]
   - Normal: German items are left out of every automatic listing (random slider,
     dropdown, by type or topic). Site-wide rule from Eric Companion PHP 1d
     (er_uncounted_ids).
   - Exception: With id="..." you get exactly the items you list, German or not.
   - With language="german": You get only German items. Use it on German pages.
   - This also works when the shortcode uses tax_relation="OR". */
add_filter( 'display_posts_shortcode_args', function( $args, $atts ) {
    if ( is_array( $atts ) && ( $atts['language'] ?? '' ) === 'german' ) {
        $german = [ 'taxonomy' => 'er_language', 'field' => 'slug', 'terms' => 'german' ];
        $args['tax_query'] = empty( $args['tax_query'] )
            ? [ $german ]
            : [ 'relation' => 'AND', $args['tax_query'], $german ];
    } elseif ( empty( $args['post__in'] ) && function_exists( 'er_uncounted_ids' ) ) {
        $args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? [] ), er_uncounted_ids() );
    }
    return $args;
}, 10, 2 );

// =====================================
// DPS FOR TAXONOMIES
// =====================================

function er_display_taxonomies_shortcode( $atts ) {
    $atts = shortcode_atts( [
        'taxonomy'      => 'category',
        'show_count'    => 'false',
        'image_size'    => '',
        'orderby'       => 'name',
        'order'         => 'ASC',
        'hide_empty'    => 'true',
        'wrapper'       => 'ul',
        'wrapper_class' => '',
        'wrapper_id'    => '',
        'include_id'       => '',
    ], $atts, 'display-taxonomies' );
    // Validate Taxonomy
    if ( ! taxonomy_exists( $atts['taxonomy'] ) ) {
        return '';
    }
    // Sanitize Wrapper Tag
    $tag = in_array( $atts['wrapper'], [ 'ul', 'ol', 'div' ], true ) ? $atts['wrapper'] : 'ul';
    $terms = get_terms( [
        'taxonomy'   => $atts['taxonomy'],
        'orderby'    => $atts['orderby'],
        'order'      => strtoupper( $atts['order'] ),
        'hide_empty' => 'true' === $atts['hide_empty'],
        'include'    => ! empty( $atts['include_id'] )
                        ? array_map( 'intval', array_filter( array_map( 'trim', explode( ',', $atts['include_id'] ) ) ) )
                        : [],
    ] );
    if ( empty( $terms ) || is_wp_error( $terms ) ) {
        return '';
    }
	// Wrapper Attributes
    $classes = trim( 'display-taxonomies ' . $atts['wrapper_class'] );
    $id_attr = $atts['wrapper_id'] ? sprintf( ' id="%s"', esc_attr( $atts['wrapper_id'] ) ) : '';
    $items   = '';
    global $wpdb;
    foreach ( $terms as $term ) {
        $link = get_term_link( $term );
        if ( is_wp_error( $link ) ) continue;
        $image = '';
        if ( ! empty( $atts['image_size'] ) ) {
            $img_id = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = 'er_term_image_id'",
                $term->term_id
            ) );
            if ( $img_id ) {
                $img_html = wp_get_attachment_image( $img_id, $atts['image_size'] );
                if ( $img_html ) {
                    $image = sprintf( '<a href="%s" class="image">%s</a>', esc_url( $link ), $img_html );
                }
            }
        }
        $count = 'true' === $atts['show_count']
            ? sprintf( ' <span class="term-count">(%d)</span>', (int) $term->count )
            : '';
        $items .= sprintf(
            '<div class="listing-item is-clickable-card">%1$s<div class="title"><a href="%2$s">%3$s</a>%4$s</div></div>',
            $image,
            esc_url( $link ),
            esc_html( $term->name ),
            $count
        );
    }
    return sprintf(
        '<%1$s class="%2$s"%3$s>%4$s</%1$s>',
        $tag,
        esc_attr( $classes ),
        $id_attr,
        $items
    );
}
add_shortcode( 'display-taxonomies', 'er_display_taxonomies_shortcode' );

// =====================================
// CACHED SHORTCODE WRAPPER
// =====================================

/* Wraps any shortcode in a transient so a heavy query runs once per cache period
   instead of once per page view. Built for the sidebar's two posts_per_page="-1"
   selects: every entry stays selectable, but the query no longer runs on every hit.

   The cache key carries a version stamp that is bumped on every post save, trash,
   untrash or delete, so new or renamed posts appear at once and a stale list is
   impossible. Old transients are orphaned, expire on their own and get swept by
   the Custom Dashboard's transient cleanup.

   Lives here (scope: everywhere) and not in Site Essentials (scope: front-end)
   because the shortcode must also exist in the admin for Editor Live Previews.

   Usage:  [er_cached key="blog-select"][display-posts ...][/er_cached] */

add_shortcode( 'er_cached', function ( $atts, $content = '' ) {
	$atts = shortcode_atts( [
		'key' => '',
		'ttl' => 12 * HOUR_IN_SECONDS,
	], $atts, 'er_cached' );

	if ( '' === trim( (string) $content ) ) {
		return '';
	}

	$version   = (int) get_option( 'er_cached_version', 0 );
	$cache_key = 'er_cached_' . md5( $version . '|' . $atts['key'] . '|' . $content );

	$out = get_transient( $cache_key );
	if ( false === $out ) {
		$out = do_shortcode( $content );
		set_transient( $cache_key, $out, (int) $atts['ttl'] );
	}

	return $out;
} );

/* Version stamp: one small autoloaded integer, read on every page view,
   written only when content actually changes. */
function er_cached_bump_version( $post_id = 0 ) {
	if ( $post_id && ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) ) {
		return;
	}
	update_option( 'er_cached_version', time(), true );
}
add_action( 'save_post',      'er_cached_bump_version' );
add_action( 'deleted_post',   'er_cached_bump_version' );
add_action( 'trashed_post',   'er_cached_bump_version' );
add_action( 'untrashed_post', 'er_cached_bump_version' );

// =====================================
// INLINE STYLES (in Head)
// =====================================

add_action( 'wp_head', function () {
    ?>
    <style>
		/* Base Styles (.screen-reader-text comes from WordPress core) */
		.display-posts-listing {cursor: pointer;}
		.display-posts-listing .listing-item, .display-posts-faqs .listing-item {clear: both; overflow: hidden; background: var(--color-8); border: 1px solid var(--color-5); border-radius: 25px;}
		.display-posts-listing:not(.grid) .listing-item {display: flex; flex-direction: column;}
		.display-posts-listing .listing-item:hover, .display-posts-faqs .listing-item:hover {background: var(--color-7);}
		.display-posts-listing img {aspect-ratio: 16/9; transition: transform 0.3s ease;}
		.display-posts-listing:not(.grid) img {display: block; width: 100%; object-fit: cover;}
		.display-posts-listing img:hover {transform: scale(1.05);}
		.display-posts-listing .title {display: flex; align-items: center; justify-content: center; padding: 16px 1rem; text-align: center; font-size: var(--er-fs-md); width: 100%;}
		.listing-item .excerpt-dash {display: none;}
		.display-posts-listing .excerpt {clear: right; text-align: center; margin: 0 16px 20px;}
		.display-posts-listing .category-display {display: block; font-size: var(--er-fs-sm); text-align: center; margin: -8px 0 16px; opacity: 0.75;}
		
		/* Grid Layout (2 columns) */
		.display-posts-listing.grid {display: grid; grid-template-columns: repeat(2, 1fr); grid-gap: 1.75rem 1.5rem;}
		.display-posts-listing.grid img {display: block;}
		.display-posts-listing.grid .title {padding: 12px 1rem;}
		@media (max-width: 600px) {.display-posts-listing.grid .excerpt {padding: 0 8px; font-size: var(--er-fs-sm);}}
		@media (min-width: 600px) {.display-posts-listing.grid .excerpt {padding: 0 16px;}}
		
		/* Grid Layout (4 columns) */
		@media (min-width: 992px) {.display-posts-listing.grid#four-columns {grid-template-columns: repeat(4, 1fr);}}
		
		/* Grid Layout (6 columns) */
		.display-posts-listing.grid#six-columns .title {min-height: 0; padding: 8px 0.5rem; font-size: var(--er-fs-sm);}
		@media (min-width: 600px) and (max-width: 992px) {.display-posts-listing.grid#six-columns {grid-template-columns: repeat(3, 1fr);}}
		@media (min-width: 992px) {.display-posts-listing.grid#six-columns {grid-template-columns: repeat(6, 1fr);}}
		
		/* Layout Variations */
		.display-posts-listing#small-version {overflow: hidden;}
		.display-posts-listing.grid#small-version .listing-item {margin-bottom: 0;}
		.display-posts-listing.grid#small-version .title {min-height: 0; padding: 10px 0.5rem; font-size: var(--er-fs-sm);}
		
		/* FAQs Layout (card skin from Base Styles; image left, text beside; image on top when the card is narrower than 450px) */
		.display-posts-faqs {container-type: inline-size;}
		.display-posts-faqs .listing-item {display: grid; grid-template-columns: 150px minmax(0, 1fr); grid-template-rows: auto 1fr; column-gap: 16px; row-gap: 4px; align-items: start; padding: 12px;}
		.display-posts-faqs .image {grid-row: 1 / 3;}
		.display-posts-faqs .image img {display: block; width: 100%; height: auto; border-radius: 13px;}
		.display-posts-faqs .title, .display-posts-faqs .excerpt {text-align: left;}
		@container (width < 450px) {.display-posts-faqs .listing-item {grid-template-columns: minmax(0, 1fr); padding: 0;} .display-posts-faqs .image {grid-row: auto;} .display-posts-faqs .image img {border-radius: 0;} .display-posts-faqs .title, .display-posts-faqs .excerpt {padding: 0 12px;} .display-posts-faqs .title {padding-top: 10px;} .display-posts-faqs .excerpt {padding-bottom: 12px;}}
		.details-accordion[open]:has(.display-posts-faqs) {padding-bottom: 2rem;}
		
		/* Trending Layout */
		.display-posts-trending {display: flex; flex-wrap: wrap; gap: 20px;}
		.display-posts-listing.display-posts-trending .listing-item {flex-direction: row; align-items: center; justify-content: flex-start; flex: 1 1 calc(16.66% - 20px); margin-bottom: 20px; overflow: visible; background: none; border: none;}
		.display-posts-listing.display-posts-trending .listing-item:hover {background: none; border: none;}
		.display-posts-listing.display-posts-trending .image {flex: 0 0 80px; width: 80px; height: 80px; margin: 0 15px 0 0; overflow: hidden; border-radius: 50%; display: flex; justify-content: center; align-items: center;}
		.display-posts-listing.display-posts-trending .image img {aspect-ratio: 1 / 1; border-radius: 50%;}
		.display-posts-listing.display-posts-trending .title {flex-direction: column; align-items: flex-start; min-height: 0; padding: 0; text-align: left; font-size: var(--er-fs-sm); flex: 1; overflow: visible; overflow-wrap: anywhere;}
		@media (min-width: 768px) and (max-width: 1200px) {.display-posts-listing.display-posts-trending .listing-item {flex: 1 1 calc(33.33% - 20px);}}
		@media (max-width: 768px) {.display-posts-listing.display-posts-trending .listing-item {flex: 1 1 calc(50% - 20px);}}

		/* Select Dropdown */
		.display-posts-listing[data-live-id] {flex-grow: 1; flex-basis: 0; min-width: 0;}
		.wp-block-group:has(> .display-posts-listing[data-live-id]) {gap: 0;}
		
		/* Sidebar Widgets */
		.sidebar-content > section > .display-posts-listing:not(.grid) {display: flex; flex-direction: column; gap: var(--er-sidebar-item);} /* stacked lists (Latest): same distance as everything else in a sidebar section */
		.sidebar-content .display-posts-listing.grid {grid-gap: 10px;} /* any grid in the narrow sidebar (e.g. Explore) */
		.sidebar-content .display-posts-listing.grid .title {font-size: var(--er-fs-sm);} /* one step smaller: two titles fit side by side */
		
		/* Traits Conclusion */
		.display-posts-listing.grid.traits-conclusion {grid-gap: 0.25rem;}
		.display-posts-listing.grid.traits-conclusion .title {font-size: var(--er-fs-sm) !important;}
		
		/* DPS for Taxonomies */
		.display-taxonomies .title {flex-wrap: wrap; gap: 0.4em;}
		.display-taxonomies .term-count {font-style: italic;} /* weight + colour inherited (light/dark) */
		
		/* Dark Mode */
		body.dark-mode .display-posts-listing .listing-item, body.dark-mode .display-posts-faqs .listing-item {background: var(--color-10); border-color: var(--color-4);}
    	body.dark-mode .display-posts-listing .listing-item:hover, body.dark-mode .display-posts-faqs .listing-item:hover {background: var(--color-6);}
		body.dark-mode .display-posts-listing.grid#small-version .listing-item {background: var(--color-10); border: 1px solid var(--color-10);}
    	body.dark-mode .display-posts-listing.grid#small-version .listing-item:hover {background: var(--color-6);}
		body.dark-mode .display-posts-trending .listing-item {background: none; border: none;}
    </style>
    <?php
} );

// =====================================
// INLINE JAVASCRIPT (in Footer)
// =====================================

add_action( 'wp_footer', function () {
    ?>
    <script>
		(function() {
			'use strict';
			// Setup ARIA live Announcements for Select Navigation
			function setupSelectAnnouncements() {
				document.querySelectorAll('.display-posts-listing[data-live-id]').forEach(select => {
					const live = document.getElementById(select.dataset.liveId);
					select.addEventListener('change', function() {
						if (this.value) {
							// Announce to Screen Readers
							if (live) {
								live.textContent = `Navigating to ${this.options[this.selectedIndex].text}`;
							}
							// Navigate to the selected URL
							window.location.href = this.value;
						}
					});
				});
			}
			// Initialize on DOM ready
			function init() {
				const runInit = () => {
					setupSelectAnnouncements();
				};
				if ('requestIdleCallback' in window) {
					requestIdleCallback(runInit);
				} else {
					setTimeout(runInit, 100);
				}
			}
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', init);
			} else {
				init();
			}
		})();
    </script>
    <?php
} );
