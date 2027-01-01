<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// =================================================
// ADMIN INTERFACE (scope: administration area only)
// =================================================
// How the admin and the editor look, are ordered and list entries;
// nothing for visitors. Self-contained: deleting this snippet removes all
// of it, no other file holds or mentions anything for it.
//
// Three parts, each removable on its own (delete from its PART line to the
// next PART line, or to the end):
//   PART 1  LOOK & ORDER     editor, snippet editor, menu, term edit screens
//   PART 2  ADMIN COLUMNS    extra and sortable columns in the admin lists
//   PART 3  TERM IMAGES      the image field on the category / tag screens

// ######################################################################
// PART 1  LOOK & ORDER
// ######################################################################

// ======================================
// BLOCK EDITOR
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

// ======================================
// SNIPPET EDITOR (CODE SNIPPETS)
// ======================================

add_action('admin_head', function () {
    echo '<style id="er-admin-interface-codemirror-css">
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
// EDITOR LOOK, WIDGETS, ADMIN MENU
// ======================================

// Style Gutenberg UI
function er_gutenberg_admin_styles() {
    echo '<style id="er-admin-interface-editor-css" type="text/css">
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

// LiteSpeed Cache dashboard: only Cache Status and Crawler Status, no QUIC.cloud advert and statistics. While the
// advert shows, the two stand above that part; after the plugin's "Do not show this again" (90 days, one browser) in it.
add_action('admin_head-toplevel_page_litespeed', function () {
    echo '<style id="er-admin-interface-litespeed-css">
        .litespeed-dashboard-unlock,
        .litespeed-dashboard-unlock + .litespeed-dashboard-qc-enable,
        .litespeed-dashboard-qc-enable > :not(.litespeed-dashboard-group),
        .litespeed-dashboard-qc-enable hr,
        .litespeed-dashboard-qc-enable .postbox:not(.litespeed-postbox-cache, .litespeed-postbox-crawler) {display: none;}
    </style>';
});

// =======================================
// FIX TERM DESCRIPTION CACHE ISSUE
// =======================================

// Clear Term Cache after save to prevent stale Data
add_action('edit_term', function($term_id) {
    wp_cache_delete($term_id, 'terms');
    wp_cache_delete($term_id, 'term_taxonomy');
});

// Force Description to load from Database — ONLY on the term edit screens.
// Elsewhere in wp-admin this bypassed the term cache and fired one raw query
// per term object (list tables with taxonomy columns pull dozens per page load).
add_filter('get_term', function($term) {
    if (!is_admin() || !$term || !isset($term->term_id)) {
        return $term;
    }
    if (!function_exists('get_current_screen')) {
        return $term;
    }
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'edit-tags') {
        return $term;
    }
    global $wpdb;
    $description = $wpdb->get_var($wpdb->prepare(
        "SELECT description FROM {$wpdb->term_taxonomy} 
         WHERE term_id = %d AND taxonomy = %s",
        $term->term_id,
        $term->taxonomy
    ));
    if ($description !== null) {
        $term->description = $description;
    }
    return $term;
}, 10, 1);

// ######################################################################
// PART 2  ADMIN COLUMNS
// ######################################################################

// =======================================
// PREPARE ADMIN COLUMNS
// =======================================

function er_initialize_custom_admin_columns() {
    if (!is_admin() || !current_user_can('manage_options')) {
    return;
    }

    // === CUSTOM ADMIN COLUMNS ===

    function er_define_custom_columns_clean($type) {
        $columns = [];
        $columns['cb'] = '<input type="checkbox" />';
        $columns['id'] = __('ID');
        $columns['featured_image'] = __('Featured Image');
        $columns['title'] = __('Title');
        $columns['er_language'] = __('LANG'); // German items (Eric Companion PHP 1d)

        if ($type === 'page') {
            $columns['things'] = __('Things');
            $columns['depth'] = __('Depth');
            $columns['parent'] = __('Parent');
        } elseif ($type === 'post') {
            $columns['post_categories'] = __('Categories');
			$columns['post_tags'] = __('Tags');
        } elseif ($type === 'my-interests') {
            $columns['topics'] = __('Topics');
			$columns['interest_tags'] = __('Tags');
        } elseif ($type === 'my-traits') {
            $columns['types'] = __('Types');
        } elseif ($type === 'my-quotes') {
			$columns['q_related'] = __('Linked Content');
            $columns['groups'] = __('Groups');
        }

        $columns['custom_excerpt'] = __('Excerpt');
        $columns['word_count'] = __('Word Count');
        $columns['read_time'] = __('Read Time');
        $columns['date'] = __('Date');
        return $columns;
    }

    add_filter('manage_page_posts_columns', fn() => er_define_custom_columns_clean('page'));
    add_filter('manage_post_posts_columns', fn() => er_define_custom_columns_clean('post'));
    add_filter('manage_my-interests_posts_columns', fn() => er_define_custom_columns_clean('my-interests'));
    add_filter('manage_my-traits_posts_columns', fn() => er_define_custom_columns_clean('my-traits'));
    add_filter('manage_my-quotes_posts_columns', fn() => er_define_custom_columns_clean('my-quotes'));

    // === RENDER CONTENT ===

    function er_render_column_content($column, $post_id) {
        static $word_counts = [];
        
        switch ($column) {
            case 'id':
                echo esc_html($post_id);
                break;
            case 'featured_image':
                echo get_the_post_thumbnail($post_id, [65, 65], ['style' => 'border-radius:4px;']);
                break;
			case 'custom_excerpt':
				// get_the_excerpt() runs the full the_content pipeline (do_blocks plus every attached filter) for any post without a manual excerpt.
				// Per row. This reads the stored excerpt and otherwise trims raw content.
				$raw = get_post_field('post_excerpt', $post_id);
				if ($raw) {
					echo esc_html($raw);
				} else {
					echo esc_html(wp_trim_words(
						strip_shortcodes(wp_strip_all_tags(get_post_field('post_content', $post_id))),
						25
					));
				}
				break;
            case 'word_count':
                if (!isset($word_counts[$post_id])) {
                    $word_counts[$post_id] = str_word_count(strip_tags(get_post_field('post_content', $post_id)));
                }
                echo esc_html($word_counts[$post_id]);
                break;
            case 'read_time':
                if (!isset($word_counts[$post_id])) {
                    $word_counts[$post_id] = str_word_count(strip_tags(get_post_field('post_content', $post_id)));
                }
                echo ceil($word_counts[$post_id] / 200) . ' min';
                break;
            case 'er_language':
            case 'things':
            case 'topics':
            case 'types':
            case 'groups':
            case 'post_categories':
			case 'post_tags':
			case 'interest_tags':
                $taxonomy = match ($column) {
                    'er_language' => 'er_language',
                    'things' => 'things',
                    'topics' => 'topics',
                    'types' => 'types',
                    'groups' => 'groups',
                    'post_categories' => 'category',
					'post_tags' => 'post_tag',
					'interest_tags' => 'interest_tag',
                };
                $terms = get_the_terms($post_id, $taxonomy);
                if ($terms && !is_wp_error($terms)) {
                    $links = array_map(function ($term) use ($taxonomy) {
                        $url = admin_url("edit-tags.php?action=edit&taxonomy=$taxonomy&tag_ID={$term->term_id}");
                        return '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($term->name) . '</a>';
                    }, $terms);
                    echo implode(', ', $links);
                } else {
                    echo '—';
                }
                break;
            case 'depth':
                echo count(get_post_ancestors($post_id));
                break;
            case 'parent':
                $parent = wp_get_post_parent_id($post_id);
                if ($parent) {
                    $title = get_the_title($parent);
                    $url = get_edit_post_link($parent);
                    echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($title) . '</a>';
                } else {
                    echo __('(None)');
                }
                break;
			case 'q_related':
				$related = get_post_meta( $post_id, 'related_content', true );
				echo $related
					? sprintf( '<a href="%s">%s</a>', esc_url( get_edit_post_link( $related ) ), esc_html( get_the_title( $related ) ) )
					: '&mdash;';
				break;
        }
    }

    add_action('manage_page_posts_custom_column', 'er_render_column_content', 10, 2);
    add_action('manage_post_posts_custom_column', 'er_render_column_content', 10, 2);
    add_action('manage_my-interests_posts_custom_column', 'er_render_column_content', 10, 2);
    add_action('manage_my-traits_posts_custom_column', 'er_render_column_content', 10, 2);
    add_action('manage_my-quotes_posts_custom_column', 'er_render_column_content', 10, 2);

    // === MAKE COLUMNS SORTABLE ===

    function er_set_sortables($columns) {
        $columns['id'] = 'ID';
        $columns['post_categories'] = 'post_categories';
        $columns['topics'] = 'topics';
        return $columns;
    }

    add_filter('manage_edit-page_sortable_columns', 'er_set_sortables');
    add_filter('manage_edit-post_sortable_columns', 'er_set_sortables');
    add_filter('manage_edit-my-interests_sortable_columns', 'er_set_sortables');
    add_filter('manage_edit-my-traits_sortable_columns', 'er_set_sortables');
    add_filter('manage_edit-my-quotes_sortable_columns', 'er_set_sortables');

	add_filter('posts_clauses', function($clauses, $query) {
		global $wpdb;
		if (!is_admin() || !$query->is_main_query()) {
			return $clauses;
		}
		$orderby = $query->get('orderby');
		$taxonomy_map = [
			'post_categories' => 'category',
			'topics'          => 'topics',
		];
		if (!isset($taxonomy_map[$orderby])) {
			return $clauses;
		}
		$allowed_orderbys = ['post_categories', 'topics'];
		if (!in_array($orderby, $allowed_orderbys, true)) {
			return $clauses;
		}
		$taxonomy = $taxonomy_map[$orderby];
		$order    = strtoupper($query->get('order')) === 'ASC' ? 'ASC' : 'DESC';
		if (strpos($clauses['join'], $wpdb->term_relationships) === false) {
			$clauses['join'] .= "
				LEFT JOIN {$wpdb->term_relationships} tr ON {$wpdb->posts}.ID = tr.object_id
				LEFT JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				LEFT JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
			";
		}
		$clauses['where'] .= $wpdb->prepare(" AND (tt.taxonomy = %s OR tt.taxonomy IS NULL) ", $taxonomy);
		$clauses['distinct'] = 'DISTINCT';
		$clauses['orderby'] = " CASE WHEN t.name IS NULL THEN 1 ELSE 0 END, t.name $order ";
		return $clauses;
	}, 10, 2);

    // === DEFAULT POST ORDER ===

    add_action('pre_get_posts', function($query) {
        if (!is_admin() || !$query->is_main_query()) return;
        $post_types = array_merge(
            get_post_types(['_builtin' => true], 'names'),
            ['my-interests']
        );
        $post_type = $query->get('post_type');
        if (in_array($post_type, $post_types)) {
            if ($query->get('orderby') === '') {
                $query->set('orderby', 'title');
            }
            if ($query->get('order') === '') {
                $query->set('order', 'ASC');
            }
        }
    });

    // === SET COLUMNS WIDTHS ===

    // Widths shared by all five lists first; each type below only sets its own
    // columns and its exceptions (printed later, so they win at equal specificity).
    add_action('admin_head-edit.php', function () {
        global $typenow;
        $shared = '
            .wp-list-table { width: 100%; }
            .wp-list-table .column-id { width: 5%; }
            .wp-list-table .column-featured_image { width: 8%; }
            .wp-list-table .column-title { width: 12%; }
            .wp-list-table .column-er_language { width: 4%; }
            .wp-list-table .column-custom_excerpt { width: 21%; }
            .wp-list-table .column-word_count { width: 5%; }
            .wp-list-table .column-read_time { width: 5%; }
            .wp-list-table .column-date { width: 10%; }
        ';
        $styles = [
            'page' => '
                .post-type-page .column-featured_image { width: 7%; }
                .post-type-page .column-things { width: 9%; }
                .post-type-page .column-depth { width: 3%; }
                .post-type-page .column-parent { width: 7%; }
                .post-type-page .column-date { width: 8%; }
            ',
            'post' => '
                .post-type-post .column-post_categories { width: 8%; }
                .post-type-post .column-post_tags { width: 8%; }
            ',
            'my-interests' => '
                .post-type-my-interests .column-topics { width: 8%; }
                .post-type-my-interests .column-interest_tags { width: 8%; }
            ',
            'my-traits' => '
                .post-type-my-traits .column-types { width: 10%; }
                .post-type-my-traits .column-custom_excerpt { width: 26%; }
                .post-type-my-traits .column-word_count { width: 6%; }
            ',
            'my-quotes' => '
                .post-type-my-quotes .column-q_related { width: 10%; }
                .post-type-my-quotes .column-groups { width: 8%; }
            ',
        ];
        if (!isset($styles[$typenow])) {
            return; // only the five content lists
        }
        echo '<style id="er-admin-columns-lists-css">' . $shared . $styles[$typenow] . '</style>';
    });

	// =======================================
	// MEDIA CUSTOM COLUMNS
	// =======================================

    add_filter('manage_upload_columns', function ($columns) {
        $new = [];
        $new['cb'] = $columns['cb'];
        $new['id'] = __('ID');
        $new['icon'] = $columns['icon'];
        $new['title'] = $columns['title'];
        $new['uploaded_to'] = __('Uploaded To');
        $new['dimensions'] = __('Dimensions');
        $new['file_size'] = __('File Size');
        $new['available_sizes'] = __('Available Sizes');
        $new['file_format'] = __('File Format');
        $new['date'] = $columns['date'];
        return $new;
    });

    add_action('manage_media_custom_column', function ($column, $post_id) {
        switch ($column) {
            case 'id':
                echo esc_html($post_id);
                break;
			case 'uploaded_to':
				$parent_id = wp_get_post_parent_id($post_id);
				if ($parent_id) {
					$title = get_the_title($parent_id) ?: __('(no title)');
					$url = get_edit_post_link($parent_id);
					echo '<strong><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($title) . '</a></strong>';
					if (current_user_can('edit_post', $post_id)) {
						echo '<br><a class="hide-if-no-js" onclick="findPosts.open(\'media[]\', \'' . esc_attr($post_id) . '\');return false;" href="#">' . __('Re-attach') . '</a>';
					}
				} else {
					echo '<em>' . __('(Unattached)') . '</em>';
					if (current_user_can('edit_post', $post_id)) {
						$url = admin_url('upload.php?attach=' . $post_id);
						echo '<br><a class="hide-if-no-js" onclick="findPosts.open(\'media[]\', \'' . esc_attr($post_id) . '\');return false;" href="' . esc_url($url) . '">' . __('Attach') . '</a>';
					}
				}
				break;
            case 'dimensions':
                $meta = wp_get_attachment_metadata($post_id);
                echo isset($meta['width']) ? esc_html("{$meta['width']}×{$meta['height']}") : '—';
                break;
            case 'file_size':
                $file = get_attached_file($post_id);
                echo file_exists($file) ? size_format(filesize($file)) : '—';
                break;
            case 'available_sizes':
                $meta = wp_get_attachment_metadata($post_id);
                echo !empty($meta['sizes']) ? esc_html(implode(', ', array_keys($meta['sizes']))) : '—';
                break;
            case 'file_format':
                $file = get_attached_file($post_id);
                if (!$file || !file_exists($file)) {
                    echo '—';
                    break;
                }
                $formats = [];
                $original_ext = strtoupper(pathinfo($file, PATHINFO_EXTENSION));
                if ($original_ext) {
                    $formats[] = $original_ext;
                }
                $webp_file = $file . '.webp';
                if (file_exists($webp_file)) {
                    $formats[] = 'WEBP';
                }
                echo $formats ? esc_html(implode(', ', $formats)) : '—';
                break;
        }
    }, 10, 2);

    add_filter('manage_upload_sortable_columns', function ($columns) {
        $columns['id'] = 'ID';
        $columns['date'] = 'date';
        return $columns;
    });

    add_action('admin_head-upload.php', function () {
        echo '<style id="er-admin-columns-media-css">
            .upload-php .column-id { width: 5%; }
            .upload-php .column-icon { width: 8%; }
            .upload-php .column-title { width: 22%; }
            .upload-php .column-uploaded_to { width: 12%; }
            .upload-php .column-dimensions { width: 10%; }
            .upload-php .column-file_size { width: 8%; }
            .upload-php .column-available_sizes { width: 15%; }
            .upload-php .column-file_format { width: 10%; }
            .upload-php .column-date { width: 10%; }
            .wp-list-table { width: 100%; }
        </style>';
    });

	// =======================================
	// TAXONOMY COLUMNS
	// =======================================

	$taxonomies = ['category', 'post_tag', 'things', 'types', 'topics', 'interest_tag', 'groups'];
	
	// Add featured IMG Column
	foreach ($taxonomies as $tax) {
		add_filter("manage_edit-{$tax}_columns", function($columns) {
			$new = [];
			$new['cb'] = $columns['cb'];
			$new['id'] = __('ID');
			$new['featured_image'] = __('Image');
			foreach ($columns as $key => $value) {
				if ($key !== 'cb') {
					$new[$key] = $value;
				}
			}
			return $new;
		});
	}
	
	// Render featured IMG Column Content
	foreach ($taxonomies as $tax) {
		add_filter("manage_{$tax}_custom_column", function($content, $column, $term_id) {
			if ($column === 'id') {
			echo esc_html($term_id);
			}
			if ($column === 'featured_image') {
			$img_id = get_term_meta($term_id, 'er_term_image_id', true);
			if (!$img_id) {
				global $wpdb;
				$img_id = (int) $wpdb->get_var($wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->termmeta} 
					 WHERE term_id = %d AND meta_key = 'er_term_image_id'",
					$term_id
				));
			}
			if ($img_id) {
				echo wp_get_attachment_image($img_id, [65, 65], false, ['style' => 'border-radius: 4px;']);
			} else {
					echo '—';
				}
			}
			return $content;
		}, 10, 3);
	}
	
	// Set Columns Width in Tax Columns
	add_action('admin_head-edit-tags.php', function () {
		$screen = get_current_screen();
		if ($screen && in_array($screen->taxonomy, ['category', 'post_tag', 'things', 'types', 'topics', 'interest_tag', 'groups'])) {
			echo '<style id="er-admin-columns-terms-css">
				.column-cb { width: 5%; }
				.column-id { width: 3%; }
				.column-featured_image { width: 12%; }
				.column-name { width: 15%; }
				.column-description { width: 35%; }
				.column-slug { width: 8%; }
				.column-posts { width: 7%; }
				.wp-list-table { width: 100%; }
			</style>';
		}
	});
}

add_action('admin_init', 'er_initialize_custom_admin_columns');

// ######################################################################
// PART 3  TERM IMAGES (to the end)
// ######################################################################
// Pages read the image themselves (term meta er_term_image_id), so removing
// this part keeps every image; only picking or changing one goes.

// =====================================
// REGISTER TERM META
// =====================================

add_action('init', function() {
    register_term_meta('', 'er_term_image_id', [
        'type'              => 'integer',
        'single'            => true,
        'sanitize_callback' => 'absint',
    ]);
});

// =====================================
// ADD AND EDIT FIELD
// =====================================

function er_term_image_add_field() {
    ?>
    <div class="form-field er-term-image-wrap">
        <label>Term Image</label>
        <div class="er-term-image-preview"></div>
        <input type="hidden" name="er_term_image_id" class="er-term-image-id" value="">
        <button type="button" class="button er-term-image-btn">Select Image</button>
        <button type="button" class="button er-term-image-remove" style="display:none;">Remove</button>
    </div>
    <?php
}

function er_term_image_edit_field($term) {
    $img_id = (int) get_term_meta($term->term_id, 'er_term_image_id', true);
    // Fallback to direct Query if Cache fails
    if (!$img_id) {
        global $wpdb;
        $img_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->termmeta} 
             WHERE term_id = %d AND meta_key = 'er_term_image_id'",
            $term->term_id
        ));
    }
    $img = $img_id ? wp_get_attachment_image($img_id, 'medium') : '';
    ?>
    <tr class="form-field er-term-image-wrap">
        <th><label>Term Image</label></th>
        <td>
            <div class="er-term-image-preview"><?php echo $img; ?></div>
            <input type="hidden" name="er_term_image_id" class="er-term-image-id" value="<?php echo esc_attr($img_id); ?>">
            <button type="button" class="button er-term-image-btn">Select Image</button>
            <button type="button" class="button er-term-image-remove" <?php if (!$img_id) echo 'style="display: none;"'; ?>>Remove</button>
        </td>
    </tr>
    <?php
}

// =====================================
// SAVE
// =====================================

function er_term_image_save($term_id) {
    if (!isset($_POST['er_term_image_id'])) return;
    $img_id = absint($_POST['er_term_image_id']);
    if ($img_id) {
        update_term_meta($term_id, 'er_term_image_id', $img_id);
    } else {
        delete_term_meta($term_id, 'er_term_image_id');
    }
}

// =====================================
// HOOKS
// =====================================

add_action('init', function() {
    $taxonomies = get_taxonomies([], 'names');
    foreach ($taxonomies as $tax) {
        add_action("{$tax}_add_form_fields",  'er_term_image_add_field');
        add_action("{$tax}_edit_form_fields", 'er_term_image_edit_field');
        add_action("created_{$tax}",          'er_term_image_save', 10, 2);
        add_action("edited_{$tax}",           'er_term_image_save', 10, 2);
    }
}, 99);

// =====================================
// ADMIN JS
// =====================================

add_action('admin_enqueue_scripts', function($hook) {
    global $pagenow;
    if (!in_array($pagenow, ['term.php', 'edit-tags.php'])) return;
    wp_enqueue_media();
    wp_register_script('er-term-image-admin', '');
    wp_enqueue_script('er-term-image-admin');
    wp_add_inline_script('er-term-image-admin', "
        (function($){
            function erInit(c){
                var btn   = c.find('.er-term-image-btn');
                var rem   = c.find('.er-term-image-remove');
                var prev  = c.find('.er-term-image-preview');
                var input = c.find('.er-term-image-id');
                if (!btn.length) return;
                btn.on('click', function(e){
                    e.preventDefault();
                    var frame = wp.media({
                        title: 'Select Image',
                        button: { text: 'Use this image' },
                        multiple: false
                    });
                    frame.on('select', function(){
                        var att = frame.state().get('selection').first().toJSON();
                        var url = (att.sizes && att.sizes.thumbnail && att.sizes.thumbnail.url) ? att.sizes.thumbnail.url : att.url;
                        input.val(att.id);
                        prev.html('<img src=\"' + url + '\" style=\"max-width:100px;height:auto;\" />');
                        rem.show();
                    });
                    frame.open();
                });
                rem.on('click', function(e){
                    e.preventDefault();
                    input.val('');
                    prev.empty();
                    rem.hide();
                });
            }
            $(function(){
                $('.er-term-image-wrap').each(function(){
                    erInit($(this));
                });
            });
        })(jQuery);
    ");
});

// Front-end hero/header injection lives in Eric Companion PHP (er_hero); this snippet only handles term-image meta + admin field.