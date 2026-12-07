<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ======================================
// SETTINGS: CHANGE THINGS HERE
// ======================================
// Numbers, wording and redirects, all in one place.
// Styles (cookie banner, scroll bar, back-to-top): search for "SITE ESSENTIALS STYLES".
// Reading speed for "min read": ER_READING_WPM in Eric Companion PHP (used everywhere).

// Content & SEO
define('ALT_TEXT_MAX_LENGTH', 100);          // Maximum Characters for Image ALT Text
define('ER_LLMS_SUMMARY', 'Personal website of Eric Roth: Senior Manager for Business Excellence & SCM ("Ninja Services"), plus his blog, interests, quotes, media and travels. English; a few items also in German.'); // llms.txt summary line

// Cache Durations (in Seconds)
define('CACHE_POST_STATS', 3600);            // 1 hour - Post Statistics Cache

// Cookie & Analytics
define('COOKIE_MAX_AGE', 31536000);          // 1 year in Seconds
define('CLARITY_ID', 'eic7b2e9o1');          // Microsoft Clarity ID

// Regex Patterns (compiled once for Performance)
define('REGEX_DECORATIVE_IMAGES', '/(divider|icon|bg|decor|spacer)/i');
define('REGEX_LOGO_PATTERNS', '/logo|icon|avatar|emoji|placeholder|data:image\/svg/i');

// Every text this snippet writes, grouped by where it shows (keep %d / %s)
function er_essentials_texts() {
    return [
        // Cookie banner
        'cookieText'        => 'We serve <strong>cookies</strong> to enhance your browsing experience. Learn more in our', // may contain <strong>
        'cookiePolicy'      => 'Site Policies',
        'cookiePolicyUrl'   => '/this-site/site-policies/',
        'cookieAccept'      => 'Accept',
        'cookieReject'      => 'Essentials',
        'cookieLabel'       => 'Cookie notice',            // screen readers
        'cookieClose'       => 'Close cookie notice',      // screen readers
        'cookieAcceptLabel' => 'Accept all cookies',       // screen readers
        'cookieRejectLabel' => 'Reject optional cookies',  // screen readers
        // [post_stats] in the sidebar (cached 1 hour per entry: CACHE_POST_STATS)
        'psMinutes'         => '%d min',
        'psRead'            => 'Read · %s Words',
        'psChars'           => 'Characters',
        'psParagraphs'      => 'Paragraphs',
        'psSentences'       => 'Sentences',
        'psWordsPer'        => 'Words / Sentence',
        'psInternal'        => 'Internal Links',
        'psExternal'        => 'External Links',
        'psTitles'          => 'Titles',
        'psImages'          => 'Images',
        'psVideos'          => 'Videos',
        // Tag cloud
        'noTags'            => 'No tags found.',
        // Screen readers and tooltips
        'linkTo'            => 'Link to %s',               // an image link without a name: "Link to example.com"
        'linkToImage'       => 'Link to image',
        'newTab'            => 'Opens in a new tab',
        'scrollProgress'    => 'Page scroll progress',
        'toTop'             => 'Go to top',
    ];
}

// Old addresses => new ones (301). Both with trailing slash.
function er_essentials_redirects() {
    return [
        '/contact-me/'    => '/about-me/contact/',
        '/services/'      => '/professional/',
        '/my-background/' => '/professional/my-background/',
        '/my-traits/'     => '/professional/my-background/my-traits/',
        '/my-blog/'       => '/personal/my-blog/',
        '/my-interests/'  => '/personal/my-interests/',
        '/my-quotes/'     => '/about-me/my-quotes/',
    ];
}

// ======================================
// WP CORE OPTIMIZATIONS
// ======================================

// Load Block CSS individually (only Blocks actually used on Page)
add_filter('should_load_separate_core_block_assets', '__return_true');

// Disable WordPress emoji Scripts and Styles
add_action('init', function() {
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_styles', 'print_emoji_styles');
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
    remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
    add_filter('tiny_mce_plugins', fn($plugins) => is_array($plugins) ? array_diff($plugins, ['wpemoji']) : []);
    add_filter('wp_resource_hints', function($urls, $relation_type) {
        if ($relation_type === 'dns-prefetch') {
            $emoji_url = apply_filters('emoji_svg_url', 'https://s.w.org/images/core/emoji/2/svg/');
            $urls = array_diff($urls, [$emoji_url]);
        }
        return $urls;
    }, 10, 2);
});

// Disable Pingbacks and Trackbacks
add_filter('pings_open', '__return_false');
add_filter('pre_ping', '__return_empty_array');

// Tag Cloud blocks: No inline font-size from core; the pill rule (Eric Companion CSS B2) sets the size
add_filter('render_block_core/tag-cloud', function ($html) {
    return preg_replace('/ style="font-size:[^"]*"/', '', $html);
});

// ======================================
// PERFORMANCE & ASSET LOADING
// ======================================

// Stamp filemtime on theme assets/ and code-snippets files so edits bust cache.
// Everything else keeps its own version string untouched.
// Active theme's assets/ folder, resolved via get_stylesheet().
add_filter('style_loader_src', 'er_version_assets', 10, 2);
add_filter('script_loader_src', 'er_version_assets', 10, 2);
function er_version_assets($src, $handle = '') {
    if (strpos($src, '/wp-content/code-snippets/') !== false
        || strpos($src, '/themes/' . get_stylesheet() . '/assets/') !== false) {
        $path = WP_CONTENT_DIR . substr($src, strpos($src, '/wp-content') + strlen('/wp-content'));
        $path = strtok($path, '?');
        return file_exists($path) ? add_query_arg('ver', filemtime($path), $src) : $src;
    }
    return $src;
}

// ======================================
// LCP OPTIMIZATIONS
// ======================================

// LiteSpeed rewrites image URLs to .webp in the body but not in our preloads,
// so a preload for "photo.jpg" misses. Returns .webp when accepted and present.
function er_webp_url( $url ) {
    if ( ! $url ) return $url;
    if ( strpos( $_SERVER['HTTP_ACCEPT'] ?? '', 'image/webp' ) === false ) return $url;
    $uploads = wp_get_upload_dir();
    if ( strpos( $url, $uploads['baseurl'] ) !== 0 ) return $url;
    $path = $uploads['basedir'] . substr( $url, strlen( $uploads['baseurl'] ) ) . '.webp';
    return file_exists( $path ) ? $url . '.webp' : $url;
}

// Preload LCP Images in <head> (early Priority for maximum Impact)
add_action('wp_head', function() {
    global $post;
    // Only on single Posts / Pages
    if (!is_singular() || !$post) return;
    $preload_images = [];
    
    // 1. Add featured Image to preload List
    if (has_post_thumbnail() && !is_front_page()) {
        $image_id = get_post_thumbnail_id();
        $mobile_url = wp_get_attachment_image_url($image_id, 'large');
        $desktop_url = wp_get_attachment_image_url($image_id, 'full');
        if ($mobile_url && $desktop_url) {
            $preload_images[] = [
                'mobile' => $mobile_url,
                'desktop' => $desktop_url,
                'type' => 'responsive'
            ];
        }
    }
    
    // 2. Find Images with priority-high Class in Content (recursively)
    if (has_blocks($post->post_content)) {
        $blocks = parse_blocks($post->post_content);
        $priority_images = er_find_priority_high_images($blocks);
        foreach ($priority_images as $url) {
            $preload_images[] = [
                'url' => $url,
                'type' => 'single'
            ];
        }
    }
    // 3. Output preload Links for all collected Images
    foreach ($preload_images as $img) {
        if ($img['type'] === 'responsive') {
            // Preload 'large' for Mobile, 'full' for Desktop
            echo '<link rel="preload" as="image" href="' . esc_url(er_webp_url($img['mobile'])) . '" media="(max-width: 768px)" fetchpriority="high">' . "\n";
            echo '<link rel="preload" as="image" href="' . esc_url(er_webp_url($img['desktop'])) . '" media="(min-width: 769px)" fetchpriority="high">' . "\n";
        } else {
            // For priority-high Images, use single URL (already in content)
            echo '<link rel="preload" as="image" href="' . esc_url(er_webp_url($img['url'])) . '" fetchpriority="high">' . "\n";
        }
    }
}, 1);

// Add fetchpriority="high" and loading="eager" to priority-high Images in HTML
add_filter('render_block', function($html, $block) {
    if ($block['blockName'] !== 'core/image') return $html;
    $cls = $block['attrs']['className'] ?? '';
    if (strpos($cls, 'priority-high') === false) return $html;
    // Remove lazy loading first, then add eager + fetchpriority
    $html = preg_replace('/\s*loading=["\']lazy["\']/', '', $html);
    return preg_replace(
        '/<img(?![^>]*fetchpriority)([^>]+)>/',
        '<img$1 fetchpriority="high" loading="eager">',
        $html, 1
    );
}, 10, 2);

// Load the logo eagerly at high priority, and give it an explicit height if the
// block didn't (it sets width="50" but the height can be missing). The logo is
// square and displays at 50px.
add_filter('get_custom_logo', function($html) {
    if (strpos($html, 'height=') === false) {
        $html = preg_replace('/<img /', '<img height="50" ', $html, 1);
    }
    // data-no-lazy="1" tells LiteSpeed not to lazy-load just this image. Keeping the
    // logo out of lazy-load stops it shifting the layout as it loads.
    return preg_replace(
        '/<img(?![^>]*fetchpriority)([^>]+)>/',
        '<img$1 data-no-lazy="1" fetchpriority="high" loading="eager">',
        $html, 1
    );
});

// ======================================
// FRONTEND ASSETS
// ======================================

// Enable Dashicons on Frontend (for Icons in Content)
add_action('wp_enqueue_scripts', function () {
    global $post;
    if ($post && strpos($post->post_content, 'dashicons-') !== false) {
        wp_enqueue_style('dashicons');
    }
});

// DNS lookup for Clarity ahead of its first-interaction start.
// No preconnect: Clarity loads only after the first interaction, and its script
// (no crossorigin) could not reuse a crossorigin preconnect anyway.
add_action('wp_head', function () {
    echo '<link rel="dns-prefetch" href="https://www.clarity.ms">' . "\n";
}, 10);

// Lightbox Fix for Image Enlargement
// vh first, dvh after: dvh is the visible height on phones (toolbar shown), browsers without it keep vh.
// Only on pages with a lightbox image: core hooks its overlay into wp_footer
// exactly when such an image was rendered.
function er_fix_wp_lightbox_js() {
    if (!has_action('wp_footer', 'block_core_image_print_lightbox_overlay')) return;
    echo '<script>
    document.addEventListener("click", function() {
        setTimeout(function() {
            var overlay = document.querySelector(".wp-lightbox-overlay");
            if (!overlay) return;
            overlay.classList.remove("zoom");
            overlay.style.cssText += "position:fixed!important;top:0!important;left:0!important;width:100vw!important;height:100vh!important;height:100dvh!important;";
            var containers = document.querySelectorAll(".lightbox-image-container");
            containers.forEach(function(container) {
                container.style.cssText += "width:95vw!important;max-width:95vw!important;height:90vh!important;max-height:90vh!important;height:90dvh!important;max-height:90dvh!important;";
                var img = container.querySelector("img");
                if (img) {
                    img.style.cssText += "object-fit:contain!important;width:100%!important;height:100%!important;";
                }
            });
        }, 300);
    });
    </script>';
}
add_action( 'wp_footer', 'er_fix_wp_lightbox_js' );

// ======================================
// SHORTCODES
// ======================================

// Enable Shortcodes in Widgets and Blocks
add_filter('widget_text', 'do_shortcode');
add_filter('widget_block_content', 'do_shortcode');
add_filter('render_block_core/block', 'do_shortcode');          // Synced patterns (wp:block ref)
add_filter('render_block_core/html', 'do_shortcode');           // Custom HTML blocks (wp:html) in template parts and templates

// Drop wpautop's stray <p> wrapping around block-level shortcode <div>s (both sides)
add_filter('the_content', function ($content) {
    $content = preg_replace('#<p>(\s*<div)#', '$1', $content);   // opening: <p> before <div>
    $content = preg_replace('#(</div>\s*)</p>#', '$1', $content); // closing: </p> after </div>
    $content = preg_replace('#(</div>\s*)<p>\s*</p>#', '$1', $content); // trailing empty <p></p>
    return $content;
}, 20);

// [reusable id="123"] - Display reusable Content Blocks
add_shortcode('reusable', 'er_get_reusable_block');
function er_get_reusable_block($atts) {
    $atts = shortcode_atts(['id' => ''], $atts);
    $id = absint($atts['id']);
    if (!$id) return '';
    // Additional Security: Check Post Type
    $post = get_post($id);
    if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'wp_block') return '';
    return apply_filters('the_content', $post->post_content);
}

// [total_post], [total_page], etc. - Display Post Type Counts: what counts (German items do not)
// comes from Eric Companion PHP 1d. LiteSpeed caches the page, so no cache of its own.
if (!is_admin()) {
    add_action('init', function() {
        foreach (['post', 'page', 'my-interests', 'my-quotes', 'my-traits'] as $type) {
            add_shortcode('total_' . str_replace('-', '_', $type), function() use ($type) {
                return function_exists('er_counted_total') ? er_counted_total($type) : (int) wp_count_posts($type)->publish;
            });
        }
    });
}

// [total_media] - Publications: a mix of pages, posts and PDFs, so counted by hand.
// The number lives here only: front page and number discs both show [total_media].
add_shortcode('total_media', fn() => 38);

// [post_stats] - Comprehensive Content Statistics
add_shortcode('post_stats', function() {
    global $post;
    if (!$post) return '';
    // Check Cache first
    $cache_key = 'post_stats_' . $post->ID;
    $cached_output = get_transient($cache_key);
    if ($cached_output !== false) {
        return $cached_output;
    }
    // Get the RAW Post Content
    $raw_content = $post->post_content;
    // Get the RENDERED Content for Text / HTML counting
    $content = apply_filters('the_content', $post->post_content);
    $text = wp_strip_all_tags($content);
    // Calculate Statistics
    $word_count = str_word_count($text);
    $stats = [
        'words' => $word_count,
        'minutes' => ceil($word_count / (defined('ER_READING_WPM') ? ER_READING_WPM : 200)), // owner: Eric Companion PHP
        'chars' => strlen($text),
        'paragraphs' => substr_count($content, '</p>'),
    ];
    // Count Images from rendered Content
    $stats['images'] = substr_count($content, '<img');
    // Count Videos - Simply count Figures with is-type-video Class
    $stats['videos'] = substr_count($raw_content, 'is-type-video');
    // Count Titles
    $title_matches = [];
    $stats['titles'] = preg_match_all('/<h[1-6][^>]*>.*?<\/h[1-6]>/s', $content, $title_matches);
    // Count Links
    preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\']/i', $content, $matches);
    $site_url = home_url();
    $internal = $external = 0;
    foreach ($matches[1] ?? [] as $url) {
        (strpos($url, $site_url) === 0 || strpos($url, '/') === 0) ? $internal++ : $external++;
    }
    // Sentence Analysis
    $sentences = preg_split('/[.!?]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
    $sentence_count = count($sentences);
    $avg_words = $sentence_count > 0 ? round($stats['words'] / $sentence_count, 1) : 0;
    // Format Output with Thousands Separators
    $fmt = fn($n) => number_format($n, 0, '.', ",");
    // Sidebar hero (Read Time + Words) + 9-cell metric grid. Numbers unchanged; only markup restructured.
    $cell = fn( $num, $label ) => '<div class="ps-cell"><span class="ps-num">' . $num . '</span><span class="ps-lbl">' . $label . '</span></div>';
    $T = er_essentials_texts();
	$output = '<div class="post-stats">'
		 . '<div class="ps-cell ps-readtime">'
		 .     '<span class="ps-num">' . esc_html(sprintf($T['psMinutes'], $stats['minutes'])) . '</span>'
		 .     '<span class="ps-lbl">' . esc_html(sprintf($T['psRead'], $fmt($stats['words']))) . '</span>'
		 . '</div>'
		 . '<div class="ps-grid">'
		 .     $cell( $fmt($stats['chars']),      esc_html($T['psChars']) )
		 .     $cell( $fmt($stats['paragraphs']), esc_html($T['psParagraphs']) )
		 .     $cell( $fmt($sentence_count),      esc_html($T['psSentences']) )
		 .     $cell( $avg_words,                 esc_html($T['psWordsPer']) )
		 .     $cell( $fmt($internal),            esc_html($T['psInternal']) )
		 .     $cell( $fmt($external),            esc_html($T['psExternal']) )
		 .     $cell( $fmt($stats['titles']),     esc_html($T['psTitles']) )
		 .     $cell( $fmt($stats['images']),     esc_html($T['psImages']) )
		 .     $cell( $fmt($stats['videos']),     esc_html($T['psVideos']) )
		 . '</div>'
		 . '</div>';
    set_transient($cache_key, $output, CACHE_POST_STATS);
    return $output;
});

// [post_stats] - Clear Cache when Post is updated
add_action('save_post', function($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    delete_transient('post_stats_' . $post_id);
});

// [merged_tag_cloud] - Terms of several taxonomies in one alphabetical cloud (footer)
// No cache of its own: LiteSpeed caches the whole page and every save purges it,
// so new terms and changed counts show on the next page view.
function er_merged_tag_cloud_shortcode( $atts ) {
    $atts = shortcode_atts([
        'taxonomies' => 'things, topics, interest_tag, groups, types, category, post_tag',
        'number'     => 45,
        'size'       => '',        // empty: the size of where the cloud sits (footer: Eric Companion CSS)
        'class'      => 'is-style-default',
        'style'      => 'text-align: center;',
        'separator'  => '',
    ], $atts );
    $terms = [];
    foreach ( array_map( 'trim', explode( ',', $atts['taxonomies'] ) ) as $taxonomy ) {
        $found = get_terms([ 'taxonomy' => $taxonomy, 'hide_empty' => true ]);
        if ( ! is_wp_error( $found ) ) $terms = array_merge( $terms, $found );
    }
    if ( empty( $terms ) ) return '<p>' . esc_html( er_essentials_texts()['noTags'] ) . '</p>';
    // Byte order (strcmp), not the database's: "Über Mich" stays at the end
    usort( $terms, fn( $a, $b ) => strcmp( $a->name, $b->name ) );
    if ( $atts['number'] > 0 ) {
        $terms = array_slice( $terms, 0, (int) $atts['number'] );
    }
    $links = [];
    foreach ( $terms as $term ) {
        $link = get_term_link( $term );
        if ( is_wp_error( $link ) ) continue;
        $links[] = sprintf(
            '<a href="%s"%s title="%s (%d)">%s <span class="tag-count">(%d)</span></a>',
            esc_url( $link ),
            $atts['size'] !== '' ? ' style="font-size: ' . esc_attr( $atts['size'] ) . ';"' : '',
            esc_html( $term->name ),    // Hover Tooltip - Name
            $term->count,               // Hover Tooltip - Count
            esc_html( $term->name ),    // Visible on Page - Name
            $term->count                // Visible on Page - Count
        );
    }
    $separator = $atts['separator'] !== ''
        ? ' <span class="tag-separator">' . esc_html( $atts['separator'] ) . '</span> '
        : ' ';
    return '<div class="' . esc_attr( $atts['class'] ) . '" style="' . esc_attr( $atts['style'] ) . '">'
         . implode( $separator, $links )
         . '</div>';
}
add_shortcode( 'merged_tag_cloud', 'er_merged_tag_cloud_shortcode' );

// ======================================
// SEO & ACCESSIBILITY
// ======================================

// Auto-generate ALT Text for Images (or mark decorative Images)
add_filter('wp_get_attachment_image', function($html, $attachment_id) {
    $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
    $src = wp_get_attachment_url($attachment_id);
    // Mark decorative Images with empty ALT
	if ($src && (preg_match(REGEX_DECORATIVE_IMAGES, $src) || preg_match(REGEX_LOGO_PATTERNS, $src))) {
		$alt = '';
	} elseif (empty($alt)) {
		$alt = get_the_title($attachment_id);
	}
    // Remove ALT if Link has visible Text that matches the ALT (avoids Redundancy)
    if (preg_match('/<a[^>]*>([^<]+)<img/i', $html, $link_text_match)) {
        $link_text = trim(strip_tags($link_text_match[1]));
        if (!empty($link_text) && strcasecmp($link_text, $alt) === 0) {
            $alt = '';
        }
    }
    $alt = esc_attr(mb_substr(wp_strip_all_tags($alt), 0, ALT_TEXT_MAX_LENGTH));
    return preg_replace('/alt=["\'](.*?)["\']/', 'alt="' . $alt . '"', $html, 1);
}, 10, 2);

// Ensure all Image Links have accessible Names
add_filter('the_content', function ($content) {
    // Find all <a> Tags that contain only <img> Tags (Image Links)
    return preg_replace_callback(
        '/<a\s+([^>]*?)>\s*<img\s+([^>]*?)>\s*<\/a>/is',
        function ($matches) {
            $link_attrs = $matches[1];
            $img_attrs = $matches[2];
            // Check if Image has meaningful ALT Text
            $has_alt = preg_match('/alt=(["\'])(?!\s*\1)(.+?)\1/i', $img_attrs, $alt_match);
            // Check if Link already has Aria-Label or Title
            $has_aria_label = preg_match('/aria-label=/i', $link_attrs);
            $has_title = preg_match('/title=/i', $link_attrs);
            // If no accessible Name exists anywhere, add Aria-Label to the Link
            if (!$has_alt && !$has_aria_label && !$has_title) {
                // Extract href to create a meaningful Label
                if (preg_match('/href=(["\'])([^"\']+)\1/i', $link_attrs, $href_match)) {
                    $url = $href_match[2];
                    $domain = parse_url($url, PHP_URL_HOST);
                    $label = $domain ? sprintf(er_essentials_texts()['linkTo'], $domain) : er_essentials_texts()['linkToImage'];
                    $link_attrs = 'aria-label="' . esc_attr($label) . '" ' . $link_attrs;
                }
            }
            // If Image has empty ALT, use it from Link Title or create one
            elseif (preg_match('/alt=(["\'])\s*\1/i', $img_attrs)) {
                if ($has_title && preg_match('/title=(["\'])(.+?)\1/i', $link_attrs, $title_match)) {
                    // Use link title as alt text
                    $img_attrs = preg_replace('/alt=(["\'])\s*\1/i', 'alt="' . esc_attr($title_match[2]) . '"', $img_attrs);
                } elseif (preg_match('/href=(["\'])([^"\']+)\1/i', $link_attrs, $href_match)) {
                    // Generate ALT from URL
                    $url = $href_match[2];
                    $path = parse_url($url, PHP_URL_PATH);
                    $filename = basename($path);
                    $alt_text = ucfirst(str_replace(['-', '_'], ' ', pathinfo($filename, PATHINFO_FILENAME)));
                    $img_attrs = preg_replace('/alt=(["\'])\s*\1/i', 'alt="' . esc_attr($alt_text) . '"', $img_attrs);
                }
            }
            return "<a $link_attrs><img $img_attrs></a>";
        },
        $content
    );
}, 15);

// Empty ALT for Content Images without any ALT (manual Slideshows in Custom HTML Blocks)
// Every <img> in the Content passes wp_content_img_tag; an existing ALT is never touched.
add_filter('wp_content_img_tag', function ($html) {
    if (!preg_match('/\salt\s*=/i', $html)) {
        $html = preg_replace('/^<img\b/i', '<img alt=""', $html, 1);
    }
    return $html;
});

// Site Logo is the only Content of the Home Link → needs the Site Name as ALT
// (REGEX_LOGO_PATTERNS above empties it as decorative)
add_filter('get_custom_logo', function ($html) {
    return preg_replace('/\salt=""/', ' alt="' . esc_attr(get_bloginfo('name', 'display')) . '"', $html, 1);
});

// Navigation Icons (Hamburger, Close, Chevrons) sit in labelled Buttons → hide the SVGs themselves
add_filter('render_block_core/navigation', function ($html) {
    return preg_replace('/<svg(?![^>]*aria-hidden)/', '<svg aria-hidden="true" focusable="false"', $html);
});

// llms.txt — built from the published pages on every request (LiteSpeed caches it; a save purges it).
// Sections = top-level pages with their subpages; top-level pages without subpages go under "More".
// Text = The SEO Framework's meta description. Left out: front page, German, password, noindex.
// A real llms.txt file in public_html would win over this: there must be none.
add_action('template_redirect', 'er_llms_txt', 1);

function er_llms_txt() {
	global $wp;
	if ('llms.txt' !== trim((string) $wp->request, '/')) {
		return;
	}
	$skip   = function_exists('er_uncounted_ids') ? er_uncounted_ids() : array();
	$skip[] = (int) get_option('page_on_front');
	$pages  = array_filter(get_pages(array(
		'post_status' => 'publish',
		'sort_column' => 'menu_order,post_title',
	)), function ($p) use ($skip) {
		return !in_array((int) $p->ID, array_map('intval', $skip), true)
			&& '' === $p->post_password
			&& '1' !== (string) get_post_meta($p->ID, '_genesis_noindex', true);
	});
	$kids = array();
	foreach ($pages as $p) {
		$kids[(int) $p->post_parent][] = $p;
	}
	$line = function ($p) {
		$title = trim(wp_strip_all_tags(html_entity_decode(get_the_title($p), ENT_QUOTES, 'UTF-8')));
		$out   = '- [' . $title . '](' . get_permalink($p) . ')';
		$desc  = er_llms_description($p->ID);
		return $out . ('' !== $desc ? ': ' . $desc : '') . "\n";
	};
	$tree = function ($p) use (&$tree, $kids, $line) {
		$out = $line($p);
		foreach ($kids[(int) $p->ID] ?? array() as $child) {
			$out .= $tree($child);
		}
		return $out;
	};
	$txt  = '# ' . html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8') . "\n\n> " . ER_LLMS_SUMMARY . "\n";
	$more = '';
	foreach ($kids[0] ?? array() as $top) {
		if (empty($kids[(int) $top->ID])) {
			$more .= $line($top);
			continue;
		}
		$txt .= "\n## " . trim(wp_strip_all_tags(html_entity_decode(get_the_title($top), ENT_QUOTES, 'UTF-8'))) . "\n" . $tree($top);
	}
	$txt .= "\n## More\n" . $more . '- [Sitemap (XML)](' . home_url('/sitemap.xml') . ")\n";
	status_header(200);
	header('Content-Type: text/plain; charset=utf-8');
	echo $txt;
	exit;
}

function er_llms_description($id) {
	$d = '';
	if (function_exists('tsf')) {
		try {
			$tsf = tsf();
			if (method_exists($tsf, 'description')) {
				$d = $tsf->description()->get_description(array('id' => $id), false);
			} elseif (method_exists($tsf, 'get_description')) {
				$d = $tsf->get_description(array('id' => $id), false);
			}
		} catch (\Throwable $e) {
			$d = '';
		}
	}
	return trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(html_entity_decode((string) $d, ENT_QUOTES, 'UTF-8'))));
}

// ======================================
// REDIRECTS
// ======================================

// SEO-friendly 301 Redirects for old URLs
add_action('template_redirect', function() {
    $redirects = er_essentials_redirects(); // SETTINGS
    $uri = isset($_SERVER['REQUEST_URI']) ? trailingslashit(sanitize_text_field(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) : '';
    if (isset($redirects[$uri])) {
        wp_redirect($redirects[$uri], 301);
        exit;
    }
});

// ======================================
// HELPER FUNCTIONS
// ======================================

// Helper: Recursively find all Image Blocks with priority-high Class
function er_find_priority_high_images($blocks, &$images = []) {
    foreach ($blocks as $block) {
        // Check if this Block is an Image with priority-high
        if ($block['blockName'] === 'core/image') {
            $class = $block['attrs']['className'] ?? '';
            if (strpos($class, 'priority-high') !== false) {
                // Try to get Image URL from Block Attributes
                $image_id = $block['attrs']['id'] ?? null;
                if ($image_id) {
                    $image_url = wp_get_attachment_image_url($image_id, 'full');
                    if ($image_url) {
                        $images[] = $image_url;
                    }
                }
                // Fallback: Parse HTML for src
                elseif (isset($block['innerHTML']) && preg_match('/src=["\']([^"\']+)["\']/', $block['innerHTML'], $match)) {
                    $images[] = $match[1];
                }
            }
        }
        // Recursively search innerBlocks (for nested Blocks like Columns, Groups, etc.)
        if (!empty($block['innerBlocks'])) {
            er_find_priority_high_images($block['innerBlocks'], $images);
        }
    }
    return $images;
}

// ======================================
// FOOTER SCRIPTS & UI ENHANCEMENTS
// ======================================

add_action('wp_footer', function () {
    $T = er_essentials_texts(); // SETTINGS
    ?>
	
	<!-- Cookie Consent Banner -->
	
	<div id="cookie-notice" role="dialog" aria-label="<?php echo esc_attr($T['cookieLabel']); ?>" aria-hidden="true" aria-modal="false" style="visibility: hidden; text-align: justify; color: var(--color-8); font-family: inherit; background: var(--color-10); padding: 15px 20px 20px 20px; position: fixed; bottom: 15px; left: 15px; width: 100%; max-width: 300px; border-radius: 10px; z-index: 10000; box-sizing: border-box;">
		<button type="button" id="cookie-close" aria-label="<?php echo esc_attr($T['cookieClose']); ?>">
		  <svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
			<path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8z"/>
		  </svg>
		</button>
		<?php echo wp_kses($T['cookieText'], ['strong' => []]) . "\n"; ?>
		<a href="<?php echo esc_url($T['cookiePolicyUrl']); ?>"><?php echo esc_html($T['cookiePolicy']); ?></a><br>
		<span style="display: block; text-align: center;">
			<button type="button" id="cookie-accept" aria-label="<?php echo esc_attr($T['cookieAcceptLabel']); ?>"><span style="font-weight: bold;"><?php echo esc_html($T['cookieAccept']); ?></span></button>
			<button type="button" id="cookie-reject" aria-label="<?php echo esc_attr($T['cookieRejectLabel']); ?>" class="reject-btn"><span style="font-weight: bold;"><?php echo esc_html($T['cookieReject']); ?></span></button>
		</span>
	</div>

	<style>
		/* SITE ESSENTIALS STYLES (1/3): cookie banner */
		#cookie-close {position: absolute; top: -20px; right: -20px; background: transparent !important; border: none !important; color: var(--color-3); font-size: var(--er-fs-lg); line-height: 1; cursor: pointer; padding: 0 !important; margin: 0 !important;} /* SVG x Icon inherits this Color */
		#cookie-notice button:not(#cookie-close) {position: relative; font-weight: var(--er-fw-normal); color: var(--color-8); background: var(--color-4); border-radius: 5px; padding: 8px; margin-top: 15px; width: 48%; cursor: pointer; border: none; margin-left: 2%; display: inline-block; overflow: hidden;}
		#cookie-notice button:not(#cookie-close):first-child {margin-left: 0;}
		#cookie-accept:hover, #cookie-reject:hover {background: var(--color-3) !important;}
		#cookie-notice button:focus-visible {outline: var(--a11y-focus-width) solid var(--a11y-focus-color); outline-offset: var(--a11y-focus-offset);}
		@media (max-width: 480px) {#cookie-notice {max-width: 100%; bottom: 0; left: 0; border-radius: 0;} #cookie-notice button:not(#cookie-close) {font-size: var(--er-fs-sm); padding: 8px 5px;}}
	</style>

	<script>
		// Show the banner with the first paint (not only after all scripts have loaded).
		if (document.cookie.indexOf("cookieaccepted=") < 0) {
			var n = document.getElementById("cookie-notice");
			n.style.visibility = "visible";
			n.setAttribute("aria-hidden", "false");
		}
	</script>

	<!-- Scroll Progress Indicator -->

	<style>
		/* SITE ESSENTIALS STYLES (2/3): scroll progress bar */
		.scroll-indicator-bar {will-change: width; width: 0%; position: fixed; bottom: 0; height: 5px; background: var(--color-2); z-index: 5000}
	</style>


	<div class="scroll-indicator-container" role="progressbar" aria-label="<?php echo esc_attr($T['scrollProgress']); ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
		<div class="scroll-indicator-bar" id="my_scroll_indicator"></div>
	</div>

	<!-- Back to Top Button -->
	<!-- Sits in the fixed bottom-right pill row: a11y widget (right: 125px), language switcher (right: 75px), back-to-top (right: 25px). -->
	<!-- Rocket SVG icon (reproduced once during migration); colors/shape/hover match the sibling pills. Self-contained, no theme dependency. -->
	<!-- href="#top" is the native no-JS fallback: with no element of that id, browsers scroll to the document top. -->

	<a href="#top" class="er-back-to-top" title="<?php echo esc_attr($T['toTop']); ?>" aria-label="<?php echo esc_attr($T['toTop']); ?>">
		<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 20 20" fill="currentColor"><path d="M18.1,9.4c-0.2,0.4-0.5,0.6-0.9,0.6h-3.7c0,0-0.6,8.7-0.9,9.1C12.2,19.6,11.1,20,10,20c-1,0-2.3-0.3-2.7-0.9C7,18.7,6.5,10,6.5,10H2.8c-0.4,0-0.7-0.2-1-0.6C1.7,9,1.7,8.6,1.9,8.3c2.8-4.1,7.2-8,7.4-8.1C9.5,0.1,9.8,0,10,0s0.5,0.1,0.6,0.2c0.2,0.1,4.6,3.9,7.4,8.1C18.2,8.7,18.3,9.1,18.1,9.4z"></path></svg>
	</a>

	<style>
		/* SITE ESSENTIALS STYLES (3/3): back-to-top button */
		.er-back-to-top {position: fixed; bottom: 25px; right: 25px; z-index: 999; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; background: var(--color-3); border-radius: 50%; box-shadow: 0 0 10px rgba(0,0,0,.2); color: var(--color-8); opacity: 0; visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s ease, transform 0.2s ease;}
		.er-back-to-top.er-show {opacity: 1; visibility: visible;}
		.er-back-to-top:hover {transform: scale(1.1);}
		.er-back-to-top:focus-visible {outline: var(--a11y-focus-width) solid var(--a11y-focus-color); outline-offset: var(--a11y-focus-offset);}
		.er-back-to-top svg {display: block; fill: var(--color-8);} /* fill pinned directly: the button is an <a>, so currentColor would inherit the theme's link/hover colors */
	</style>

	<script>
		// Scroll Indicator + Back to Top visibility: one rAF-throttled scroll listener.
		// Runs after both elements exist; the first frame sets the state for pages
		// that load already scrolled (anchor links, back-navigation).
		(function() {
			const indicator = document.getElementById("my_scroll_indicator");
			const container = indicator.parentElement;
			const backToTop = document.querySelector(".er-back-to-top");
			let ticking = false;
			let lastPercentage = -1; // Track last Value to avoid unnecessary Updates
			function updateScroll() {
				// Read ALL Layout Properties ONCE per Frame
				const root = document.documentElement;
				const scrollTop = root.scrollTop || document.body.scrollTop;
				const height = root.scrollHeight - root.clientHeight;
				const percentage = height > 0 ? Math.round((scrollTop / height) * 100) : 0;
				// Only update if Percentage actually changed
				if (percentage !== lastPercentage) {
					indicator.style.width = percentage + "%";
					container.setAttribute("aria-valuenow", percentage);
					lastPercentage = percentage;
				}
				backToTop.classList.toggle("er-show", scrollTop > 500);
				ticking = false;
			}
			window.addEventListener("scroll", () => {
				if (!ticking) {
					requestAnimationFrame(updateScroll);
					ticking = true;
				}
			}, { passive: true });
			ticking = true;
			requestAnimationFrame(updateScroll); // first Frame, no forced Layout while the Page is still parsing
		})();
	</script>

	<!-- Consolidated JavaScript - Single DOMContentLoaded -->

	<script>
		document.addEventListener('DOMContentLoaded', function() {

			// Back to Top Button: smooth scroll (respecting reduced-motion)
			document.querySelector(".er-back-to-top").addEventListener("click", function(event) {
				event.preventDefault();
				const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
				window.scrollTo({ top: 0, behavior: reduceMotion ? "auto" : "smooth" });
			});
		
			// Cookie Consent Banner: shown at first paint by the inline script above while no choice is stored.
			// Any link to #cookie-settings (footer "Cookies") opens it again to change the choice.
			const notice    = document.getElementById("cookie-notice");
			const acceptBtn = document.getElementById("cookie-accept");
			const rejectBtn = document.getElementById("cookie-reject");
			let reopened    = false;
			const setVisible = function(show) {
				notice.style.visibility = show ? "visible" : "hidden";
				notice.setAttribute("aria-hidden", show ? "false" : "true");
			};
			// Store the Choice and hide the Banner
			const decide = function(value) {
				const before = (document.cookie.match(/(?:^|;\s*)cookieaccepted=(\d)/) || [])[1];
				document.cookie = 'cookieaccepted=' + value + '; max-age=<?php echo COOKIE_MAX_AGE; ?>; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
				setVisible(false);
				// Pass the choice on to Clarity (consent signal, see MS Clarity Analytics below)
				if (typeof window.clarity === "function") {
					var c = value ? "granted" : "denied";
					window.clarity("consentv2", {ad_Storage: c, analytics_Storage: c});
				}
				// A changed choice: reload, so videos, Wikipedia previews and tracking follow it at once
				if (reopened && before !== String(value)) location.reload();
				reopened = false;
			};
			// Move Focus to the Accept Button when Banner appears
			if (document.cookie.indexOf("cookieaccepted=") < 0) {
				setTimeout(function() { acceptBtn.focus(); }, 0);
			}
			// Hover Labels (the aria-labels stay as set in the markup)
			acceptBtn.addEventListener("mouseenter", function() { this.querySelector("span").textContent = "All"; });
			acceptBtn.addEventListener("mouseleave", function() { this.querySelector("span").textContent = "Accept"; });
			rejectBtn.addEventListener("mouseenter", function() { this.querySelector("span").textContent = "Only"; });
			rejectBtn.addEventListener("mouseleave", function() { this.querySelector("span").textContent = "Essentials"; });
			acceptBtn.addEventListener("click", function() { decide(1); });
			rejectBtn.addEventListener("click", function() { decide(0); });
			// × on first visit = Essentials; × after reopening = keep the current choice
			document.getElementById("cookie-close").addEventListener("click", function() {
				if (reopened) { reopened = false; setVisible(false); } else { decide(0); }
			});
			document.addEventListener("click", function(e) {
				if (!e.target.closest('a[href="#cookie-settings"]')) return;
				e.preventDefault();
				reopened = true;
				setVisible(true);
				acceptBtn.focus();
			});

			// Auto-insert current Year
			const yearEl = document.getElementById("current-year");
			if (yearEl) yearEl.textContent = new Date().getFullYear();

			// Accordion (one open at a time)
			const details = document.querySelectorAll("details.details-accordion");
			if (details.length) {
				details.forEach(detail => {
					detail.addEventListener("toggle", () => {
						if (detail.open) {
							details.forEach(other => {
								if (other !== detail) other.removeAttribute("open");
							});
						}
					});
				});
			}
			
			// External Link Processing - Client-side Version
				const excludeDomains = [
					'ericroth.org',
					'ericroth-org',
					'1drv.ms',
					'paypal.com',
					'librarything.com',
					'themoviedb.org',
					'facebook.com',
					'github.com',
					'linkedin.com',
					'youtube.com',
					'patreon.com',
					'bsky.app',
					'bsky.social',
					'about.me',
					'buymeacoffee.com'
					// ← Add any other Domains if needed
				];
				document.querySelectorAll('a[href]').forEach(function(link) {
					let href = link.getAttribute('href');
					if (!href) return;
					// Normalize protocol-relative URLs (//example.com → https://example.com or http://)
					if (href.startsWith('//')) {
						href = window.location.protocol + href;
					}
					// Classes read once (getAttribute also works for SVG links)
					const cls = link.getAttribute('class') || '';
					// Skip links we don't want to touch (checks stop at the first match)
					if (
						// Structural / Special Links
						href.startsWith('#') ||
						href.startsWith('/') ||
						href.startsWith('tel:') ||
						href.startsWith('javascript') ||
						href.includes('?cat=') ||
						// Excluded Domains
						excludeDomains.some(domain => href.includes(domain)) ||
						// Exclusion with Class neli (Data attr or Class)
						link.hasAttribute('data-neli') || cls.includes('neli') ||
						// WP UI / Button / Social Links ('button' also covers wp-block-button__link)
						cls.includes('button') ||
						cls.includes('page-numbers') ||
						cls.includes('wp-block-social-link') ||
						// Figure / Embed Links (Image & Video Blocks)
						link.closest('figure.wp-block-image, .wp-block-embed__wrapper') ||
						// Links that wrap iframes (YouTube / Vimeo Embeds etc.)
						link.querySelector('iframe')
					) return;
					// Apply the Changes we actually want
					link.classList.add('external-link');
					// Add Title for new-tab Links if missing
					if (link.target === '_blank' && !link.hasAttribute('title')) {
						link.setAttribute('title', <?php echo wp_json_encode($T['newTab']); ?>);
					}
				});

		});
	</script>

	<!-- Tabs Styles & Script (Conditional Load) -->

	<?php if (is_page(array('17552'))) { ?>
	
	<script>
		document.addEventListener('DOMContentLoaded', function() {
			// Tabs Setup
			function setupTabs(containerId) {
				const container = document.getElementById(containerId);
				if (!container) return;
				const tabs = container.querySelectorAll('.tab-links');
				const tabContents = container.querySelectorAll('.tab-content');
				// Show first Tab by Default and set ARIA
				if (tabContents.length > 0) {
					tabContents[0].style.display = 'block';
					if (tabs.length > 0) {
						tabs[0].setAttribute('aria-selected', 'true');
						tabs[0].setAttribute('tabindex', '0');
					}
				}
				// Initialize remaining Tabs
				for (let i = 1; i < tabs.length; i++) {
					tabs[i].setAttribute('aria-selected', 'false');
					tabs[i].setAttribute('tabindex', '-1');
				}
				function activateTab(tab) {
					const tabId = tab.getAttribute('data-tab');
					// Update Content visibility
					tabContents.forEach(content => {
						content.style.display = (content.id === tabId) ? 'block' : 'none';
					});
					// Update ARIA States
					tabs.forEach(t => {
						if (t === tab) {
							t.setAttribute('aria-selected', 'true');
							t.setAttribute('tabindex', '0');
						} else {
							t.setAttribute('aria-selected', 'false');
							t.setAttribute('tabindex', '-1');
						}
					});
				}
				tabs.forEach(tab => {
					// Mouseover for standard Users
					tab.addEventListener('mouseover', () => activateTab(tab));
					// Click for Accessibility
					tab.addEventListener('click', () => activateTab(tab));
					// Keyboard Support
					tab.addEventListener('keydown', (e) => {
						if (['Enter', ' '].includes(e.key)) {
							e.preventDefault();
							activateTab(tab);
						}
					});
				});
			}
			setupTabs('countries-tabs');
			setupTabs('cities-tabs');
		});
	</script>

	<?php } ?>

	<!-- MS Clarity Analytics -->
	<?php /* Starts on the first interaction (scroll, pointer, key, touch), not on load:
	         page speed tests never interact, so Clarity stays out of their measurement,
	         and real visitors get the first seconds of the page without it. */ ?>

	<?php if (!current_user_can('administrator')) : ?>

	<script>
		(function(){
			function loadClarity(){
				(function(c,l,a,r,i,t,y){
					c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
					t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
										y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
				})(window, document, "clarity", "script", "<?php echo CLARITY_ID; ?>");
				// Consent signal from the banner choice: "granted" only after Accept; Essentials or
				// no choice yet = "denied" (Clarity's no-consent mode: no cookies, per page view only).
				var c = /(?:^|;\s*)cookieaccepted=1(?:;|$)/.test(document.cookie) ? "granted" : "denied";
				window.clarity("consentv2", {ad_Storage: c, analytics_Storage: c});
			}
			var events=['scroll','pointerdown','pointermove','keydown','touchstart'];
			function start(){
				events.forEach(function(e){window.removeEventListener(e,start,true);});
				loadClarity();
			}
			events.forEach(function(e){window.addEventListener(e,start,{passive:true,capture:true});});
		})();
	</script>

	<?php endif; ?>

<?php
});

// Content Signals in robots.txt
add_filter('robots_txt', function ($output) {
	return preg_replace('/^User-agent: \*[ \t]*$/mi', "$0\nContent-Signal: search=yes, ai-train=no", $output, 1);
}, 20);
