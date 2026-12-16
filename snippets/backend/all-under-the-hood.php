<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ======================================
// WORDPRESS CORE OPTIMIZATIONS
// ======================================

// Editor: Content and post title at 90% width, centred
add_action( 'enqueue_block_assets', function() {
    if ( is_admin() ) {
        wp_add_inline_style(
            'wp-block-library',
            '.editor-styles-wrapper .block-editor-block-list__layout.is-root-container > :where(:not(.alignleft):not(.alignright):not(.alignfull)),
             .editor-styles-wrapper .edit-post-visual-editor__post-title-wrapper > :where(:not(.alignleft):not(.alignright):not(.alignfull)) {
                max-width: 90% !important;
                margin-left: auto !important;
                margin-right: auto !important;
            }'
        );
    }
} );


// Captions: Strip leading / trailing line breaks on save
add_filter( 'wp_insert_post_data', function ( $data ) {
	$data['post_content'] = preg_replace(
		[ '#(<figcaption\b[^>]*>)(?:\s|&nbsp;|<br\s*/?>)+#i', '#(?:\s|&nbsp;|<br\s*/?>)+(</figcaption>)#i' ],
		'$1',
		$data['post_content']
	);
	return $data;
} );

// ======================================
// AUTHENTICATION & SECURITY
// ======================================

// Stay logged in longer
function er_stay_logged_in($expiration, $user_id) {
    $user = get_userdata($user_id);
    if (in_array('administrator', (array) $user->roles)) {
        return 365 * DAY_IN_SECONDS; // 1 year
    }
    return $expiration; // Default for others
}
add_filter('auth_cookie_expiration', 'er_stay_logged_in', 99, 2);

// Remove Site Health Access
remove_filter('user_has_cap', 'wp_maybe_grant_site_health_caps', 1, 4);

// ======================================
// EMAIL (SMTP)
// ======================================

// Single SMTP Configuration for all outgoing Mail → Reads Credentials from wp-config.php Constants
// Here (scope everywhere) and not in Site Essentials (front-end): mail sent via admin-ajax
// (contact form, subscription) and wp-cron (subscriber notifications) needs it too.
add_action( 'phpmailer_init', function ( $phpmailer ) {
    $phpmailer->isSMTP();
    $phpmailer->Host       = defined( 'SMTP_HOST' )     ? SMTP_HOST     : '';
    $phpmailer->SMTPAuth   = true;
    $phpmailer->Port       = defined( 'SMTP_PORT' )     ? SMTP_PORT     : 465;
    $phpmailer->Username   = defined( 'SMTP_USER' )     ? SMTP_USER     : '';
    $phpmailer->Password   = defined( 'SMTP_PASS' )     ? SMTP_PASS     : '';
    $phpmailer->SMTPSecure = 'ssl';
    $phpmailer->From       = defined( 'SMTP_FROM' )     ? SMTP_FROM     : '';
    $phpmailer->FromName   = defined( 'SMTP_FROMNAME' ) ? SMTP_FROMNAME : '';
} );

// ======================================
// CACHE MANAGEMENT
// ======================================

// Prevent cached Previews (with timestamp)
add_filter('preview_post_link', function($url){
    return add_query_arg('ts', time(), $url);
});

// Editors always see the live page, never a cached copy
// (LiteSpeed API hooks: do nothing when LiteSpeed is inactive)
add_action('template_redirect', function () {
    if (current_user_can('edit_posts')) {
        do_action('litespeed_control_set_nocache', 'logged-in editor');
    }
});

// Empty the whole LiteSpeed cache whenever content is saved
add_action('save_post', function ($post_id) {
    if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
        return;
    }
    do_action('litespeed_purge_all');
}, 999);

// Force Empty Entire Cache on Core, Theme & Plugin Updates
add_action( 'upgrader_process_complete', function( $upgrader, $options ) {
    if ( in_array( $options['type'], array( 'theme', 'plugin', 'core' ) ) ) {
        do_action( 'litespeed_purge_all_object' );
    }
}, 10, 2 );

// ======================================
// EDITOR (THIS ONE HERE) INTERFACE
// ======================================

add_action('admin_head', function () {
    echo '<style id="er-hood-codemirror-css">
        .CodeMirror .cm-matchhighlight,
        .CodeMirror .CodeMirror-selectedtext {
            background-color: rgba(255, 255, 0, 0.5) !important;
            color: inherit !important; /* Keep original Font Color */
        }
        /* Snippets list: titles bold again (lost in a Code Snippets update) */
        .toplevel_page_snippets .column-name > a:first-child,
        .toplevel_page_snippets .snippet-name {font-weight: 600;}
        /* Snippet editor: Save buttons stay at the bottom of the screen instead of scrolling out of view */
        .snippet-editor-sidebar > p.submit {position: sticky; bottom: 0; z-index: 10; margin-block-start: 5px; padding-block: 15px; background: #f0f0f1;}
    </style>';
});

// ======================================
// ADMIN INTERFACE CUSTOMIZATION
// ======================================

// Style Gutenberg UI
function er_gutenberg_admin_styles() {
    echo '<style id="er-hood-editor-css" type="text/css">
        .wp-block { max-width: 1024px !important; }
        .blocks-widgets-container .editor-styles-wrapper { max-width: 1024px; }
        .block-editor-block-list__block.wp-block:hover { background-color: #e6f2ff; }
        .wp-block-group.block-editor-block-list__block.wp-block:hover { background-color: #e6f2ff; }
        .components-button:not(.is-primary):hover,
        .components-button:not(.is-primary):focus,
        .components-button:not(.is-primary):active {
            background-color: #f2f2f2;
        }
    </style>';
}
add_action("admin_head", "er_gutenberg_admin_styles");

// Keep old Widgets Editor
add_filter('use_widgets_block_editor', '__return_false');

// Custom Admin-Menu Order
add_filter('custom_menu_order', '__return_true');
add_filter('menu_order', function ($menu_order) {
    return [
        'hostinger',
        'index.php',
        'edit.php?post_type=page',
        'edit.php',
        'edit.php?post_type=my-interests',
        'edit.php?post_type=my-traits',
		'edit.php?post_type=my-quotes',
        'upload.php',
        'themes.php',
        'plugins.php',
        'users.php',
        'tools.php',
        'options-general.php',
        'contact-form',
		'er-subscribers',
        'theseoframework-settings',
		'snippets',
        'litespeed',
    ];
});

// Remove Comments from Menu
function er_remove_comments_menu() {
    remove_menu_page('edit-comments.php');
}
add_action('admin_menu', 'er_remove_comments_menu');

// ======================================
// OWNER-ONLY UI CLEANUP
// ======================================

// Remove "Edit" Link in Frontend (only ever shown to the logged-in owner)
add_filter('edit_post_link', '__return_false', 10, 1);

// Hostinger Agent (Kodee Chatbot): not needed — only the AI Content Generation in the Editor stays.
// dequeue only (no deregister): should the Generator depend on these Handles, WordPress still loads them for it.
function er_dequeue_hostinger_chatbot() {
    foreach (['hostinger_chatbot', 'hostinger_chatbot_vendor'] as $handle) {
        wp_dequeue_script($handle);
        wp_dequeue_style($handle);
    }
}
add_action('wp_enqueue_scripts', 'er_dequeue_hostinger_chatbot', 100);
add_action('admin_enqueue_scripts', 'er_dequeue_hostinger_chatbot', 100);
