<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ======================================
// HELPER: Render a private Page
// ======================================

function er_render_private_page( $slug, $loop_html = '' ) {
    $pages = get_posts([
        'name'        => $slug,
        'post_type'   => 'page',
        'post_status' => 'private',
        'numberposts' => 1,
    ]);
    $page = $pages ? $pages[0] : null;

    if ( ! $page ) {
        return false;
    }

    // Strip the "Private: " prefix WP adds to private Page Titles
    $page->post_title = preg_replace( '/^Private:\s*/i', '', $page->post_title );
    $remove_private_prefix = fn( $format ) => '%s';
    add_filter( 'private_title_format', $remove_private_prefix );

    // If Search Results: Inject Loop into Content before anything renders
    if ( $loop_html ) {
        $page->post_content = str_replace( '<!--SEARCH RESULTS-->', $loop_html, $page->post_content );
    }

    // Override the main Query so Page renders as if it were a normal published Page
    global $wp_query, $post;
    $page->post_status   = 'publish';
    $page->post_password = '';
    $post                = $page;
    setup_postdata( $post );
    $wp_query->posts              = [ $page ];
    $wp_query->post               = $page;
    $wp_query->found_posts        = 1;
    $wp_query->post_count         = 1;
    $wp_query->is_404             = false;
	$GLOBALS['er_synthetic_page'] = $page->ID;
    $wp_query->is_page            = true;
    $wp_query->is_singular        = true;
    $wp_query->is_search          = false;
    $wp_query->queried_object     = $page;
    $wp_query->queried_object_id  = $page->ID;

    $template = get_page_template();
    if ( ! $template ) {
        $template = get_template_directory() . '/index.php';
    }

    load_template( $template );
	remove_filter( 'private_title_format', $remove_private_prefix );
    exit;
}

// ======================================
// 404 ERROR PAGE (set to PRIVATE)
// ======================================

add_filter( 'template_include', function( $template ) {
    if ( ! is_404() ) {
        return $template;
    }
    er_render_private_page( '404-error' );
    return $template;
}, 99 );

// ======================================
// SEARCH RESULTS PAGE (set to PRIVATE)
// ======================================

add_filter( 'template_include', function( $template ) {
    if ( ! is_search() ) {
        return $template;
    }
    if ( have_posts() ) {
        $limit = 12;
        // Cards first, so the offset is the number actually shown (the main query holds posts_per_page, not $limit)
        ob_start();
        $shown = 0;
        while ( have_posts() && $shown < $limit ) {
            the_post();
            if ( function_exists( 'er_render_card' ) && function_exists( 'er_taxonomy_for_post' ) ) {
                er_render_card( get_the_ID(), er_taxonomy_for_post( get_the_ID() ) );
            } else {
                echo '<article class="entry-card"><h2 class="entry-title"><a href="' . esc_url( get_permalink() ) . '">' . esc_html( get_the_title() ) . '</a></h2></article>';
            }
            $shown++;
        }
        $cards = ob_get_clean();
        global $wp_query;
        $loop_html = '<div class="er-cpt-grid" data-search="' . esc_attr( get_search_query() ) . '"'
                   . ' data-limit="' . esc_attr( $limit ) . '" data-offset="' . esc_attr( $shown ) . '">'
                   . $cards . '</div>';
        if ( intval( $wp_query->found_posts ) > $shown ) {
            $loop_html .= '<div class="er-load-more-sentinel"></div>';
        }
        er_render_private_page( 'search-results', $loop_html );
    } else {
        er_render_private_page( 'search-no-results' );
    }
    return $template;
}, 99 );

// ======================================
// WHAT THE SEARCH LOOKS THROUGH
// ======================================

// WordPress searches the stored code of an entry: it finds class names and block settings, and misses the text of
// synced patterns. So each entry's readable text is kept beside its content (posts column post_content_filtered,
// unused by WordPress) and searched instead. Not in it: what shortcodes put in (cards, quotes, numbers), as that
// belongs to other entries, which are found themselves. Searches in the admin and the editor stay WordPress's own.
// Needs scope "global": entries are saved in the admin, more results on scroll come through admin-ajax.
// To build all again (e.g. after a change in the database): delete the option er_search_built, open an admin page.

function er_search_types() {
    return array_diff( get_post_types( [ 'exclude_from_search' => false ] ), [ 'attachment' ] );
}

// Curly quotes count as straight ones: phones type them, entries hold both
function er_search_quotes( $text, $single = "'", $double = '"' ) {
    return str_replace( [ '’', '‘', '“', '”', '„' ], [ $single, $single, $double, $double, $double ], $text );
}

function er_search_text( $content, $depth = 0 ) {
    // Synced patterns: a block with "ref", or [reusable id="…"]
    $content = preg_replace_callback( '~(?|<!-- wp:block \{[^>]*?"ref":(\d+)[^>]*-->|\[reusable id="?(\d+)[^\]]*\])~', function( $m ) use ( $depth ) {
        $pattern = $depth < 3 ? get_post( (int) $m[1] ) : null;
        return $pattern && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && '' === $pattern->post_password
            ? ' ' . er_search_text( $pattern->post_content, $depth + 1 ) . ' ' : ' ';
    }, $content );
    if ( $depth ) {
        return $content;
    }
    $content = preg_replace( '~<!--.*?-->~s', ' ', $content );
    // Shortcodes by their form (an underscore or an attribute), as not all are registered in the admin; [sic] stays
    $content = preg_replace( '~\[/?[a-z][\w-]*(?:_|\s[^\]=]*=)[^\]]*\]~i', ' ', $content );
    // A space where a new line or box starts, so that words don't run together
    $content = preg_replace( '~<(?=/?(?:br|p|div|li|h[1-6]|t[dhr]|d[dt]|figcaption|summary|blockquote|cite|option|button)\b)~i', ' <', $content );
    $content = html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $content = str_replace( "\u{00AD}", '', $content ); // soft hyphens
    return trim( preg_replace( '~\s+~u', ' ', er_search_quotes( $content ) ) );
}

// An entry is saved: its text goes in with the same save
add_filter( 'wp_insert_post_data', function( $data ) {
    if ( in_array( $data['post_type'], er_search_types(), true ) ) {
        $data['post_content_filtered'] = wp_slash( er_search_text( wp_unslash( $data['post_content'] ) ) );
    }
    return $data;
}, 99 );

// Every entry; writes only what changed
function er_search_build() {
    global $wpdb;
    $types = "'" . implode( "','", array_map( 'esc_sql', er_search_types() ) ) . "'";
    foreach ( $wpdb->get_results( "SELECT ID, post_content, post_content_filtered FROM {$wpdb->posts} WHERE post_type IN ($types) AND post_status <> 'auto-draft'" ) as $entry ) {
        $text = er_search_text( $entry->post_content );
        if ( $text !== $entry->post_content_filtered ) {
            $wpdb->update( $wpdb->posts, [ 'post_content_filtered' => $text ], [ 'ID' => $entry->ID ] );
        }
    }
    wp_cache_set_posts_last_changed(); // WordPress keeps search results in its object cache
}

// A synced pattern is saved, trashed or deleted: the entries that use it
add_action( 'save_post_wp_block', 'er_search_build', 10, 0 );
add_action( 'after_delete_post', function( $id, $post ) {
    if ( 'wp_block' === $post->post_type ) {
        er_search_build();
    }
}, 10, 2 );

// First build: once, the first time an admin page opens after this code is saved
add_action( 'admin_init', function() {
    if ( get_option( 'er_search_built' ) || wp_doing_ajax() || ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    er_search_build();
    update_option( 'er_search_built', '1' );
    do_action( 'litespeed_purge_all' );
} );

// The visitors' search (results page, and more on scroll: Eric Companion PHP 5c) reads that text
function er_search_use_text( $sql, $query ) {
    $visitor = is_admin() ? wp_doing_ajax() && 'er_load_more' === ( $_POST['action'] ?? '' ) : $query->is_main_query();
    if ( ! $visitor || ! get_option( 'er_search_built' ) ) {
        return $sql;
    }
    global $wpdb;
    return preg_replace_callback(
        "/{$wpdb->posts}\.post_content ((?:NOT )?LIKE) ('(?:[^'\\\\]|\\\\.)*')/s",
        fn( $m ) => "{$wpdb->posts}.post_content_filtered {$m[1]} " . er_search_quotes( $m[2], "\\'", '\\"' ),
        $sql
    ) ?? $sql;
}
add_filter( 'posts_search', 'er_search_use_text', 10, 2 );
add_filter( 'posts_search_orderby', 'er_search_use_text', 10, 2 );

// ======================================
// SEO TITLE for the synthetic Pages
// ======================================

// The SEO Framework reads the query on template_redirect, before the swap above
// (template_include), and keeps that state: it then sees neither the search / 404
// nor the page and falls back to "Untitled". Give it the private page's title.

add_filter( 'the_seo_framework_title_from_generation', function( $title, $args ) {
    if ( null === $args && ! empty( $GLOBALS['er_synthetic_page'] ) ) {
        return get_the_title( $GLOBALS['er_synthetic_page'] );
    }
    return $title;
}, 10, 2 );

// ======================================
// NOINDEX for the synthetic Pages
// ======================================

// Same cause as the title above: The SEO Framework no longer sees the search / 404,
// so its default noindex for them is missing. Set it back.

add_filter( 'the_seo_framework_robots_meta_array', function( $meta, $args ) {
    if ( null === $args && ! empty( $GLOBALS['er_synthetic_page'] ) ) {
        $meta['noindex'] = 'noindex';
    }
    return $meta;
}, 10, 2 );
