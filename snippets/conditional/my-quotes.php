<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// =======================================
// QUOTE TYPES — WHERE THEIR CODE LIVES
// =======================================
// Every piece of quote code on the site carries one of these tags. Search for the
// tag (e.g. "[Q3]") in this snippet, the theme's style.css and Eric Companion CSS.
//
//   [Q1] External quote       core/quote block typed in content (someone else's words)
//                              → style.css §8 (+ §5 lists). No code here.
//   [Q2] Eric's quote, inline  [quote_text] or [quote_text id="…"] in a post / page / interest / trait
//                              → this snippet (shortcode incl. "See all" link, styles) + style.css §8
//   [Q3] Slider                [quotes_slider layout="horizontal" category="…"] — About Me, Professional,
//                              Personal, Publications (+ German twins);
//                              [quotes_slider_context layout="horizontal"] — synced pattern
//                              'single-quote-appendix' (My Quotes page, single quote pages)
//                              → this snippet (shortcodes, styles, font-fit script) + style.css §8
//                              + Eric Slider profile 'slideshow-quotes' (eric-slider-init)
//   [Q5] Single quote page     /my-quotes/…/ — quote shown as pullquote in .my-quote-single-content,
//                              linked-content heading on top, pattern 'single-quote-appendix' below
//                              → this snippet (the_content filter, styles) + style.css §9
//                              + Eric Companion CSS (entry footer gap) + Eric Companion PHP §10 (template)
//   [Q6] Pullquote in content  core/pullquote block typed in content (My Quotes page, "About my Quotes")
//                              → style.css §9 + animate.js (zoomIn). No code here.
//   [Q7] Quote marker          ring icon on my-quotes cards and Site Journey quote groups
//                              → Eric Companion CSS. No code here.
//   [Q8] Random quote          [quote_random] in the theme's sidebar: a random quote's Display Posts card,
//                              one of its quotes below as [Q2], sized for the sidebar
//                              → this snippet (shortcode, styles) + style.css §8
//
// The quote content itself is a my-quotes post holding one core/quote block (cite "Eric Roth").
// [Q2]–[Q5] render that block; [Q1]–[Q3] therefore share the base look in style.css §8.
// [Q2]–[Q3] run it through wptexturize() like the_content does: curly quotes, – before the name.

// =======================================
// SHARED [Q2]–[Q5] · META BOX: LINKED CONTENT
// =======================================
// The page / post / interest / trait a quote belongs to. Read by [Q2] (lookup),
// [Q3] (image card beside the quote) and [Q5] (heading link).

function er_q_add_metabox() {
    add_meta_box(
        'q_related_content',
        esc_html__( 'Linked Content', 'textdomain' ),
        'er_q_metabox_callback',
        'my-quotes',
        'side',
        'default'
    );
}
add_action( 'add_meta_boxes', 'er_q_add_metabox' );

function er_q_metabox_callback( $post ) {
    wp_nonce_field( 'q_save_related_content', 'q_related_content_nonce' );
    $selected      = get_post_meta( $post->ID, 'related_content', true );
    $allowed_types = array( 'page', 'post', 'my-traits', 'my-interests' );
    foreach ( $allowed_types as $type ) {
        $posts = get_posts( array(
            'post_type'      => $type,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        ) );
        if ( empty( $posts ) ) continue;
        $pt_obj = get_post_type_object( $type );
        echo '<label style="display: block; margin-bottom: 4px; font-weight: 600;">' . esc_html( $pt_obj->labels->singular_name ) . '</label>';
        echo '<select name="q_related_content_field[]" style="width: 90%; margin-bottom: 12px;">';
        echo '<option value="">&mdash; None &mdash;</option>';
        foreach ( $posts as $p ) {
            echo '<option value="' . esc_attr( $p->ID ) . '" ' . selected( $selected, $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
        }
        echo '</select>';
    }
}

function er_q_save_related_content( $post_id ) {
    if ( ! isset( $_POST['q_related_content_nonce'] ) ) return;
    if ( ! wp_verify_nonce( $_POST['q_related_content_nonce'], 'q_save_related_content' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;
    $value = '';
    if ( ! empty( $_POST['q_related_content_field'] ) && is_array( $_POST['q_related_content_field'] ) ) {
        foreach ( $_POST['q_related_content_field'] as $v ) {
            $v = sanitize_text_field( $v );
            if ( $v ) { $value = $v; break; }
        }
    }
    if ( $value ) {
        update_post_meta( $post_id, 'related_content', $value );
    } else {
        delete_post_meta( $post_id, 'related_content' );
    }
}
add_action( 'save_post', function( $post_id ) {
    if ( get_post_type( $post_id ) === 'my-quotes' ) er_q_save_related_content( $post_id );
});

// =======================================
// SHARED [Q2]–[Q5] · ASSET GATE + RENDERING
// =======================================

// Styles and scripts load only where quote markup was actually rendered:
// the two shortcodes and the single-quote filter mark the page while rendering.
// Block themes render the template before wp_head, so the mark is set in time —
// wherever the shortcode sits (content, synced pattern, template part).
// Guards er_q_output_styles() — call er_q_mark_assets() in any new output. er_q_output_scripts() has its own mark ([Q3]).
function er_q_mark_assets() {
    $GLOBALS['q_assets_needed'] = true;
}
function er_q_should_load_assets() {
    return ! empty( $GLOBALS['q_assets_needed'] ) || is_singular( 'my-quotes' );
}

// Renders a Quote's Block Content as safe HTML. Handles Gutenberg Blocks via do_blocks()
// wptexturize(): same typography as the_content (“ ” ’ –) — shortcode output comes after the_content's own pass
function er_q_render_content( $post_obj ) {
    if ( empty( $post_obj->post_content ) ) return '';
    return wp_kses_post( wptexturize( do_blocks( $post_obj->post_content ) ) );
}

// =======================================
// [Q2] ERIC'S QUOTE, INLINE · SHORTCODE [quote_text]
// =======================================
// Output: <div class="my-quote-text-content"> + the quote's core/quote block, with a
// "See all of Eric's Quotes" link in the cite (not on single quote pages). Styles: STYLES → [Q2].

// Finds the most recent published Quote linked to a given Content ID
// If the ID itself is a Quote, returns it directly (Edge Case: Shortcode on the Quote Post itself)
function er_q_get_quote_for( $content_id ) {
    $content_id = (int) $content_id;
    if ( ! $content_id ) return null;
    $is_quote = get_post_type( $content_id ) === 'my-quotes';
    $args = array(
        'post_type'      => 'my-quotes',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    );
    if ( $is_quote ) {
        $args['p'] = $content_id;
    } else {
        $args['meta_key']   = 'related_content';
        $args['meta_value'] = $content_id;
    }
    $results = get_posts( $args );
    return ! empty( $results ) ? $results[0] : null;
}

function er_mq_shortcode_quote_text( $atts ) {
    $atts = shortcode_atts( array(
        'id' => 0,
    ), $atts, 'quote_text' );
    $raw_ids = array_filter( array_map( 'intval', explode( ',', $atts['id'] ) ) );
    if ( empty( $raw_ids ) ) {
        $raw_ids = array( get_the_ID() );
    }
    $quote = null;
    foreach ( $raw_ids as $lookup_id ) {
        $quote = er_q_get_quote_for( $lookup_id );
        if ( $quote ) break;
    }
    return $quote ? er_q_quote_html( $quote ) : '';
}
add_shortcode( 'quote_text', 'er_mq_shortcode_quote_text' );

// A quote as [Q2] shows it: its quote block, with "See all of Eric's Quotes" at the end of Eric's cite (not on
// single quote pages). Also [Q8].
function er_q_quote_html( $quote ) {
    er_q_mark_assets();
    $text = er_q_render_content( $quote );
    if ( ! is_singular( 'my-quotes' ) ) {
        $text = preg_replace_callback( '/(<cite\b[^>]*>)(.*?)(<\/cite>)/is', function( $m ) {
            if ( strpos( wp_strip_all_tags( $m[2] ), 'Eric Roth' ) === false ) return $m[0];
            return $m[1] . $m[2] . '<a href="/about-me/my-quotes/" class="q-see-all-link">&gt; See all of Eric&#8217;s Quotes</a>' . $m[3];
        }, $text );
    }
    return '<div class="my-quote-text-content">' . $text . '</div>';
}

// =======================================
// [Q8] RANDOM QUOTE · SHORTCODE [quote_random]
// =======================================
// Output: .my-quote-random > Display Posts card (featured image and title, to the quote's page) + the quote as [Q2].
// Any of the published quotes, English or German; of a quote post holding a list of quotes, one of them
// (er_q_one_quote). As random as the cached page: each cached page keeps its quote.
function er_mq_shortcode_quote_random() {
    $quote = get_posts( array( 'post_type' => 'my-quotes', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'rand', 'no_found_rows' => true ) );
    return $quote ? '<div class="my-quote-random">' . er_q_dps_slider_card( $quote[0]->ID ) . er_q_quote_html( er_q_one_quote( $quote[0] ) ) . '</div>' : '';
}

// A quote post whose quote block holds a list of quotes (core/list): a copy holding one of them, at random, as a
// paragraph, the way a single quote is written. Any other quote post as it is.
function er_q_one_quote( $quote ) {
    $blocks = parse_blocks( $quote->post_content );
    foreach ( $blocks as &$block ) {
        if ( 'core/quote' !== $block['blockName'] ) {
            continue;
        }
        foreach ( $block['innerBlocks'] as &$inner ) {
            if ( 'core/list' !== $inner['blockName'] || ! $inner['innerBlocks'] ) {
                continue;
            }
            $item  = $inner['innerBlocks'][ array_rand( $inner['innerBlocks'] ) ];
            $html  = '<p>' . preg_replace( '#^\s*<li[^>]*>|</li>\s*$#', '', $item['innerHTML'] ) . '</p>';
            $inner = array( 'blockName' => 'core/paragraph', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => $html, 'innerContent' => array( $html ) );
            $one   = clone $quote;
            $one->post_content = serialize_blocks( $blocks );
            return $one;
        }
    }
    return $quote;
}
add_shortcode( 'quote_random', 'er_mq_shortcode_quote_random' );

// =======================================
// [Q3] SLIDER · SHORTCODES [quotes_slider] AND [quotes_slider_context]
// =======================================
// Both: layout="horizontal" (the only layout; without it, no output), the same output (er_q_slider_html).
// [quotes_slider category="…"]: the groups named ("personal", "about-me, personal"); no category → all quotes.
// [quotes_slider_context]: the groups from the page it is on (er_q_slider_context) — for the synced pattern
// 'single-quote-appendix', on the My Quotes page and on every single quote page.
// Output: .slideshow-quotes > .my-quote-slide > .my-quote-slide-inner.layout-horizontal
//         > .my-quote-slide-dps (image card of the linked content) + .my-quote-slide-content (the quote)
// Slider behaviour: Eric Slider profile 'slideshow-quotes'.
// Styles: STYLES → [Q3]. Script: SCRIPTS → [Q3] (font-fit, only where a [Q3] slider rendered).

// Returns all published Quotes, newest first. Optionally filtered by Category Slug, without the ids in $exclude
// Used by both slider shortcodes. No pagination — fine unless Quote Count grows large
// German quotes are never in a slider (Eric Companion PHP 1d)
function er_q_get_quotes_for_slider( $category = '', $exclude = array() ) {
    $args = array(
        'post_type'      => 'my-quotes',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'post__not_in'   => array_merge( function_exists( 'er_uncounted_ids' ) ? er_uncounted_ids() : array(), $exclude ),
    );
    if ( $category ) {
        // Split comma-separated Slugs into an Array
        $terms = array_filter( array_map( 'sanitize_title', explode( ',', $category ) ) );
        $args['tax_query'] = array( array(
            'taxonomy' => 'groups',
            'field'    => 'slug',
            'terms'    => $terms,
            'operator' => 'IN',
        ) );
    }
    return get_posts( $args );
}

// Builds a DPS for a given post ID. Auto-detects Post Type
function er_q_dps_slider_card( $post_id ) {
    $post_type = get_post_type( (int) $post_id );
    if ( ! $post_type ) return '';
    return do_shortcode( sprintf(
        '[display-posts post_type="%s" id="%d" image_size="large" wrapper="div" wrapper_class="display-posts-listing"]',
        esc_attr( $post_type ),
        (int) $post_id
    ) );
}

// The groups [quotes_slider_context] shows, and the quote it leaves out, from the page it is on:
// a quote list filtered by group (My Quotes ?groups=about-me, er_list_term() in Eric Companion PHP 1a) → that group;
// a single quote → its own groups, without itself (shown above the slider); anywhere else → all quotes.
// A filter by another taxonomy (e.g. topics on My Interests) is no quote group: all quotes.
function er_q_slider_context() {
    $term = function_exists( 'er_list_term' ) ? er_list_term() : null;
    if ( $term && 'groups' === $term->taxonomy ) {
        return array( $term->slug, array() );
    }
    if ( is_singular( 'my-quotes' ) ) {
        $slugs = wp_get_post_terms( get_queried_object_id(), 'groups', array( 'fields' => 'slugs' ) );
        return array( is_wp_error( $slugs ) ? '' : implode( ',', $slugs ), array( get_queried_object_id() ) );
    }
    return array( '', array() );
}

function er_mq_shortcode_quotes_slider( $atts ) {
    $atts = shortcode_atts( array(
    'category' => '',
    'layout'   => '',
	), $atts, 'quotes_slider' );
	if ( 'horizontal' !== $atts['layout'] ) return '';
    return er_q_slider_html( er_q_get_quotes_for_slider( $atts['category'] ) );
}
add_shortcode( 'quotes_slider', 'er_mq_shortcode_quotes_slider' );

function er_mq_shortcode_quotes_slider_context( $atts ) {
    $atts = shortcode_atts( array(
    'layout' => '',
	), $atts, 'quotes_slider_context' );
	if ( 'horizontal' !== $atts['layout'] ) return '';
	list( $category, $exclude ) = er_q_slider_context();
    return er_q_slider_html( er_q_get_quotes_for_slider( $category, $exclude ) );
}
add_shortcode( 'quotes_slider_context', 'er_mq_shortcode_quotes_slider_context' );

// The slider of both shortcodes: one slide per quote, its linked content's image card beside the quote
function er_q_slider_html( $quotes ) {
    if ( empty( $quotes ) ) return '';
    er_q_mark_assets();
    $GLOBALS['q_fit_needed'] = true; // [Q3] font-fit script
    ob_start(); ?>
    <div class="slideshow-quotes">
        <?php foreach ( $quotes as $quote_post ) :
            $text       = er_q_render_content( $quote_post );
            $related_id = (int) get_post_meta( $quote_post->ID, 'related_content', true );
            $dps_card   = $related_id ? er_q_dps_slider_card( $related_id ) : '';
            if ( ! $text && ! $dps_card ) continue;
        ?>
            <div class="my-quote-slide">
                <div class="my-quote-slide-inner layout-horizontal">
                    <?php if ( $dps_card ) : ?>
                        <div class="my-quote-slide-dps"><?php echo wp_kses_post( $dps_card ); ?></div>
                    <?php endif; ?>
                    <?php if ( $text ) : ?>
                        <div class="my-quote-slide-content"><?php echo $text; ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php return ob_get_clean();
}

// =======================================
// [Q5] SINGLE QUOTE PAGE · /my-quotes/…/
// =======================================
// Rewrites the quote's core/quote into a core/pullquote (look: style.css §9), puts the
// linked content as <h3> on top and appends the synced pattern 'single-quote-appendix'
// (which holds the [Q3] slider [quotes_slider_context]). Wrapper: .my-quote-single-content. Styles: STYLES → [Q5].

// Appends the quotes slider markup to the content of a single my-quotes post
function er_q_append_slider_on_single_quote( $content ) {
    if ( ! is_singular( 'my-quotes' ) || ! in_the_loop() || ! is_main_query() ) {
        return $content;
    }
    er_q_mark_assets();
    $related_id = (int) get_post_meta( get_the_ID(), 'related_content', true );
    $prefix     = '';
    if ( $related_id ) {
        $related_url   = get_permalink( $related_id );
        $related_title = get_the_title( $related_id );
        if ( $related_url && $related_title ) {
            $prefix = '<h3><a href="' . esc_url( $related_url ) . '">' . esc_html( $related_title ) . '</a></h3>';
        }
    }
    $output = er_q_render_pattern( 'single-quote-appendix' );
    if ( ! preg_match( '/<blockquote\b[^>]*>(.*)<\/blockquote>/is', $content, $m ) ) {
        return $prefix . '<div class="my-quote-single-content">' . $content . '</div>' . $output;
    }
    $inner = $m[1];
    $pullquote =
        '<div class="wp-block-group has-global-padding is-layout-constrained wp-block-group-is-layout-constrained">'
      . '<figure class="wp-block-pullquote has-text-align-left">'
      .     '<blockquote>' . $inner . '</blockquote>'
      .   '</figure>'
      . '</div>';
    return $prefix . '<div class="my-quote-single-content">' . $pullquote . '</div>' . $output;
}
add_filter( 'the_content', 'er_q_append_slider_on_single_quote' );

// Fetches Block Pattern by Slug and returns its processed HTML
function er_q_render_pattern( $slug ) {
    $pattern_post = get_posts( array(
        'post_type'      => 'wp_block',
        'name'           => $slug,
        'post_status'    => 'publish',
        'posts_per_page' => 1,
    ) );
    if ( empty( $pattern_post ) ) {
        return '<!-- er_q_render_pattern: pattern "' . esc_html( $slug ) . '" not found -->';
    }
    return do_shortcode( do_blocks( $pattern_post[0]->post_content ) );
}

// =======================================
// STYLES [Q2]–[Q5] — MY QUOTES STYLES
// =======================================
// Only what [Q2]–[Q5] add on top of the base look. Base core/quote = style.css §8,
// core/pullquote = style.css §9.

function er_q_output_styles() {
	if ( ! er_q_should_load_assets() ) return;
    ?>
	<style id="er-quotes-css">
		/* ---- [Q3] SLIDER: card, image column, quote size ---- */
		.my-quote-slide-dps .display-posts-listing {margin: 0;}
		.my-quote-slide-dps .display-posts-listing img {display: block; width: 100%; height: auto;}
		.my-quote-slide-content {padding: 1.5em; box-sizing: border-box; background: var(--er-card-bg); border: var(--er-card-border); border-radius: var(--er-card-radius); display: flex; flex-direction: column; justify-content: center;} /* the card look, light + dark: theme tokens (style.css) */
		.my-quote-slide-content .wp-block-quote {margin: 0 auto !important;}
		.my-quote-slide-content .wp-block-quote p,
		.my-quote-slide-content .wp-block-quote ul,
		.my-quote-slide-content .wp-block-quote li {font-size: var(--er-fs-md);}

		/* ---- [Q3] SLIDER HORIZONTAL: image left (33%), quote right (66%); stacked below 769px ---- */
		.my-quote-slide-inner.layout-horizontal {display: flex; flex-direction: row; align-items: stretch; gap: 1.5em;}
		@media (min-width: 782px) {
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-dps {flex: 0 0 33.33%; max-width: 33.33%;}
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-content {flex: 0 0 calc(66.66% - 1.5em); max-width: calc(66.66% - 1.5em);}
		}
		@media (max-width: 781px) {
			.my-quote-slide-inner.layout-horizontal {flex-direction: column;}
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-dps,
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-content {flex: 0 0 100%; max-width: 100%;}
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-content .wp-block-quote {margin-bottom: 0; padding-bottom: 0;}
			.my-quote-slide-inner.layout-horizontal .my-quote-slide-content .wp-block-quote cite {position: static; display: block; text-align: right; margin-top: 0.8em; margin-right: 30px;}
		}

		/* ---- [Q2] ERIC'S QUOTE, INLINE: "See all of Eric's Quotes" link in the cite (text size = style.css §8) ---- */
		.my-quote-text-content .wp-block-quote cite .q-see-all-link {display: inline-block; margin-left: 0.4rem; font-size: var(--er-fs-sm); font-style: italic; font-weight: var(--er-fw-normal); white-space: nowrap; vertical-align: middle;}

		/* ---- [Q2] As the last block of a column / group: 25px below, as a plain quote there (style.css §8), not the base 70px ---- */
		:root :where(.is-layout-flow) > .my-quote-text-content:last-child > .wp-block-quote {margin-block-end: 25px;}

		/* ---- [Q8] RANDOM QUOTE in the sidebar: the quote box as wide as the card, flush left, the sidebar's small size (as This Entry there), the cite below it ---- */
		.my-quote-random .wp-block-quote {width: auto; max-width: none; margin: 16px 0 0; padding: 0 14px;}
		.my-quote-random .wp-block-quote :is(p, ul, li) {text-align: left; font-size: var(--er-fs-sm);}
		.my-quote-random .wp-block-quote cite {position: static; display: block; margin-top: 0.6em; text-align: right;}

		/* ---- [Q5] SINGLE QUOTE PAGE: pullquote text flush left ---- */
		.my-quote-single-content .wp-block-pullquote blockquote p {margin-left: 0 !important;}
	</style>
    <?php
}
add_action( 'wp_head', 'er_q_output_styles' );

// =======================================
// SCRIPTS [Q3]
// =======================================
// Only where a quote slider rendered (mark set in er_q_slider_html)

function er_q_output_scripts() {
	if ( empty( $GLOBALS['q_fit_needed'] ) ) return;
	?>
	<script id="er-quotes-fit-js">
	( function() {
		'use strict';

		// ---- [Q3] SLIDER HORIZONTAL: shrink long quotes to fit the card ----
		var DESKTOP_MIN = 782; // Below this, horizontal cards stack and CSS handles sizing
		var FLOOR_PX    = 14;   // Smallest quote font before shrinking stops (~0.75rem)
		var STEP_PX     = 0.5;
		// Horizontal slider cards have a fixed height (driven by the image column). Shrink a long quote's font until it fits, leaving room for the cite.
		function horizontalQuotes() {
			return document.querySelectorAll(
				'.slideshow-quotes .layout-horizontal .my-quote-slide-content .wp-block-quote'
			);
		}
		function fitQuote( quote ) {
			var card = quote.closest( '.my-quote-slide-content' );
			if ( ! card ) return;
			var cite = quote.querySelector( 'cite' );
			var text = quote.querySelectorAll( 'p, ul, li' );
			if ( ! text.length ) return;
			text.forEach( function( el ) { el.style.fontSize = ''; } );
			var cs     = getComputedStyle( card );
			var budget = card.clientHeight
				- parseFloat( cs.paddingTop )
				- parseFloat( cs.paddingBottom )
				- ( cite ? cite.offsetHeight : 0 )
				- 8; // Breathing gap above the cite
			var size  = parseFloat( getComputedStyle( text[0] ).fontSize );
			var guard = 0;
			while ( quote.scrollHeight > budget && size > FLOOR_PX && guard++ < 200 ) {
				size -= STEP_PX;
				text.forEach( function( el ) { el.style.fontSize = size + 'px'; } );
			}
		}
		function fitAll() {
			var quotes = horizontalQuotes();
			if ( window.innerWidth < DESKTOP_MIN ) {
				// Stacked layout: hand sizing back to CSS
				quotes.forEach( function( quote ) {
					quote.querySelectorAll( 'p, ul, li' ).forEach( function( el ) { el.style.fontSize = ''; } );
				} );
				return;
			}
			quotes.forEach( fitQuote );
		}

		// ---- Start ----
		function init() {
			// Fires once on observe and whenever a card changes size (window resize included)
			var ro = new ResizeObserver( fitAll );
			document.querySelectorAll(
				'.slideshow-quotes .layout-horizontal .my-quote-slide-content'
			).forEach( function( card ) { ro.observe( card ); } );
			document.fonts.ready.then( fitAll ); // card size stays, text size changes
		}
		document.addEventListener( 'DOMContentLoaded', init ); // footer script: the page is still loading
	} )();
	</script>
	<?php
}
add_action( 'wp_footer', 'er_q_output_scripts', 100 );
