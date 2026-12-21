<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ============================================================
// SITE NOTES: the private page Site Notes (admin only). Nothing here shows on visitors' pages.
//
// CONTENTS
//
//   0. SETTINGS                the page's slug and the texts: change things here
//   0b. STYLES                 the page's look, only on this page (search "SITE NOTES STYLES")
//   1. PLANNED ENTRIES         the block "Planned entries" (er/planned)
//   2. TO DO                   what is up to me [er_notes_todo]
//   2b. STANDALONE             entries without any link, for a look, not a to-do [er_notes_standalone type]
//   3. COLOURS                 colour table [er_palette]
//   4. VARIABLES               the other variables, by what they do [er_tokens]
//
// Everything the page needs is in this snippet: delete it and nothing of Site Notes is left anywhere.
// It uses Eric Companion PHP's building blocks (collections, What counts 1d, connections 1g), so it
// runs after it (priority 15); without it, this snippet does nothing. Custom Dashboard reads the slug
// (SETTINGS) for its Site Notes buttons.
// ============================================================

if ( ! function_exists( 'er_links_to' ) ) {
	return;
}

// ======================================
// 0. SETTINGS: CHANGE THINGS HERE
// ======================================

function er_notes_settings() {
	return array(
		'slug'  => 'site-notes',	// the private page
		'texts' => array(
			// Planned entries block (er/planned, 1)
			'planNone'       => 'Nothing planned yet.',
			'planNoTopic'    => 'no topic',				// a row whose topic is not picked or was deleted
			// To-do list [er_notes_todo] (2)
			'todoNone'       => 'Nothing to do.',
			'todoPlanned'    => 'Published, delete its row below: %s',		// one title
			'todoPlannedN'   => 'Published, delete their rows below: %s',	// more than one
			'todoMoved'      => 'In %1$s, the link to %2$s should be %3$s (the old address does not count as a connection).',
			'todoCard'       => 'In %1$s, the card of %2$s shows nothing (%3$s).',
			'todoCardDraft'  => 'not published',
			'todoCardGone'   => 'deleted',
			'todoNoTerm'     => 'Not in The Index, no %1$s: %2$s',
			// Standalone entries [er_notes_standalone] (2b): no Links Here, no Links Out
			'standaloneNone' => 'Nothing standalone.',
		),
	);
}

// ======================================
// 0b. STYLES: only on the page itself
// ======================================

add_action( 'wp_head', function () {
	if ( ! is_page( er_notes_settings()['slug'] ) ) {
		return;
	}
	?>
	<style id="er-site-notes-css">
		/* SITE NOTES STYLES */
		/* Planned (1): a row without topic (the editor sets its own look) */
		.er-planned-none {color: var(--color-2);}
		/* Colours [er_palette] (3): a chip before each value; chip + value and the ratios on one line, the note wraps */
		.er-palette td {vertical-align: middle;}
		.er-palette td:not(:last-child) {white-space: nowrap;}
		.er-palette td:last-child {width: 100%;}
		.er-palette-chip {display: inline-block; width: 1.4em; height: 1.4em; margin-right: 0.6em; vertical-align: middle; border: 1px solid var(--color-5); border-radius: var(--er-radius-sm);}
		/* Variables [er_tokens] (4): a variable's name on one line */
		.er-tokens td:first-child {white-space: nowrap;}
	</style>
	<?php
} );

// ---- 1. Planned entries block (er/planned) on the private page Site Notes ----
// Planned entries: the block "Planned entries" (er/planned) on the private page Site Notes (its slug:
// SETTINGS), one per collection (its taxonomy: the block's setting).
// Each row: a name and a topic, picked from the existing topics and kept by its id, so a renamed
// or moved topic follows by itself.
// Editor and site show the same list: "Name | Topic", sorted by topic, then name, the topic linked.
// A new topic is added in the dashboard first, then picked. Used for the to-do list (2), which says
// when an entry with the same name is published. Returns type => [ "Name | Topic", … ]
function er_notes_planned() {
	static $plan = null;
	if ( null !== $plan ) {
		return $plan;
	}
	$plan = array();
	$page = get_posts( array(
		'name'        => er_notes_settings()['slug'],
		'post_type'   => 'page',
		'post_status' => array( 'private', 'publish', 'draft' ),
		'numberposts' => 1,
	) );
	if ( ! $page ) {
		return $plan;
	}
	$types = array_flip( er_taxonomy_map() ); // category => post …
	$walk  = function ( $blocks ) use ( &$walk, &$plan, $types ) {
		foreach ( $blocks as $block ) {
			if ( 'er/planned' === $block['blockName'] ) {
				$type = $types[ $block['attrs']['taxonomy'] ?? '' ] ?? null;
				foreach ( $type ? er_planned_rows( $block['attrs'] ) : array() as $row ) {
					$plan[ $type ][] = $row['title'] . ' | ' . $row['topic'];
				}
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$walk( $block['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $page[0]->post_content ) );
	return $plan;
}

// The rows of one block, sorted by topic, then name: [ title, topic name ('' if none), topic link ]
function er_planned_rows( $attrs ) {
	$taxonomy = sanitize_key( $attrs['taxonomy'] ?? '' );
	$rows     = array();
	foreach ( (array) ( $attrs['items'] ?? array() ) as $item ) {
		$title = trim( (string) ( $item['title'] ?? '' ) );
		if ( '' === $title ) {
			continue;
		}
		$term = ( $taxonomy && ! empty( $item['term'] ) ) ? get_term( (int) $item['term'], $taxonomy ) : null;
		$link = ( $term && ! is_wp_error( $term ) ) ? get_term_link( $term ) : '';
		$rows[] = array(
			'title' => $title,
			'topic' => ( $term && ! is_wp_error( $term ) ) ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : '',
			'link'  => is_wp_error( $link ) ? '' : $link,
		);
	}
	usort( $rows, function ( $a, $b ) {
		return ( '' === $a['topic'] ) - ( '' === $b['topic'] ) ?: strnatcasecmp( $a['topic'], $b['topic'] ) ?: strnatcasecmp( $a['title'], $b['title'] ); // no topic: last
	} );
	return $rows;
}

// The block: rendered by PHP on the site (and nowhere else); the editor script below shows the same list
// and, while the block is selected, the rows to edit. Look on the site: STYLES (0b).
add_action( 'init', function () {
	register_block_type( 'er/planned', array(
		'api_version'     => 3,
		'attributes'      => array(
			'taxonomy' => array( 'type' => 'string', 'default' => '' ),
			'items'    => array( 'type' => 'array', 'default' => array() ),
		),
		'supports'        => array( 'html' => false ),
		'render_callback' => function ( $attrs ) {
			$t    = er_notes_settings()['texts'];
			$rows = er_planned_rows( $attrs );
			if ( ! $rows ) {
				return '<p ' . get_block_wrapper_attributes() . '><em>' . esc_html( $t['planNone'] ) . '</em></p>';
			}
			$html = '';
			foreach ( $rows as $row ) {
				$html .= '<li>' . esc_html( $row['title'] ) . ' | '
					. ( $row['link'] ? '<a href="' . esc_url( $row['link'] ) . '">' . esc_html( $row['topic'] ) . '</a>' : '<em class="er-planned-none">' . esc_html( $t['planNoTopic'] ) . '</em>' )
					. '</li>';
			}
			return '<ul ' . get_block_wrapper_attributes( array( 'class' => 'wp-block-list two-columns-text' ) ) . '>' . $html . '</ul>';
		},
	) );
} );

// Editor script (no build step: plain wp.element). Collections from Eric Companion PHP SETTINGS, texts from SETTINGS (0).
add_action( 'enqueue_block_editor_assets', function () {
	$collections = array();
	foreach ( er_companion_links()['overviews'] as $taxonomy => $overview ) {
		$collections[] = array( 'value' => $taxonomy, 'label' => $overview[1] );
	}
	$t = er_notes_settings()['texts'];
	wp_register_script( 'er-planned-editor', false, array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-data', 'wp-core-data', 'wp-html-entities' ), null, true );
	wp_enqueue_script( 'er-planned-editor' );
	wp_add_inline_script( 'er-planned-editor', 'window.erPlanned = ' . wp_json_encode( array(
		'collections' => $collections,
		'none'        => $t['planNone'],
		'noTopic'     => $t['planNoTopic'],
	) ) . ';' . <<<'JS'
( function ( wp ) {
	var el = wp.element.createElement, C = wp.components, BE = wp.blockEditor, cfg = window.erPlanned;
	var decode = wp.htmlEntities.decodeEntities;
	var cmp = function ( a, b ) { return a.localeCompare( b, undefined, { numeric: true, sensitivity: 'base' } ); };

	wp.blocks.registerBlockType( 'er/planned', {
		apiVersion: 3,
		title: 'Planned entries',
		description: 'Planned entries of one collection: a name and a topic per row.',
		icon: 'list-view',
		category: 'widgets',
		attributes: { taxonomy: { type: 'string', default: '' }, items: { type: 'array', default: [] } },
		supports: { html: false },
		edit: function ( props ) {
			var a = props.attributes, items = a.items || [];
			var blockProps = BE.useBlockProps();
			var terms = wp.data.useSelect( function ( select ) {
				return a.taxonomy ? select( 'core' ).getEntityRecords( 'taxonomy', a.taxonomy, { per_page: -1, _fields: 'id,name,link' } ) : null;
			}, [ a.taxonomy ] );
			var byId = {};
			( terms || [] ).forEach( function ( t ) { byId[ t.id ] = t; } );
			var setItem = function ( i, key, value ) {
				var next = items.map( function ( it, j ) { if ( j !== i ) return it; var c = Object.assign( {}, it ); c[ key ] = value; return c; } );
				props.setAttributes( { items: next } );
			};
			var collection = el( C.SelectControl, {
				label: 'Collection', value: a.taxonomy, __nextHasNoMarginBottom: true,
				options: [ { value: '', label: '— Choose —' } ].concat( cfg.collections ),
				onChange: function ( v ) { props.setAttributes( { taxonomy: v } ); }
			} );
			var sidebar = el( BE.InspectorControls, null, el( C.PanelBody, { title: 'Planned entries' }, collection ) );

			if ( ! a.taxonomy ) {
				return el( 'div', blockProps, sidebar, el( C.Placeholder, { icon: 'list-view', label: 'Planned entries' }, collection ) );
			}

			// Selected: the rows to edit, in the order entered
			if ( props.isSelected ) {
				var options = [ { value: 0, label: '— Topic —' } ].concat( ( terms || [] ).map( function ( t ) { return { value: t.id, label: decode( t.name ) }; } ).sort( function ( x, y ) { return cmp( x.label, y.label ); } ) );
				return el( 'div', blockProps, sidebar,
					items.map( function ( it, i ) {
						return el( 'div', { key: i, style: { display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '6px' } }, // editor only: styles inline
							el( 'div', { style: { flex: 2 } }, el( C.TextControl, { value: it.title || '', placeholder: 'Name', __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) { setItem( i, 'title', v ); } } ) ),
							el( 'div', { style: { flex: 1 } }, el( C.SelectControl, { value: it.term || 0, options: options, __nextHasNoMarginBottom: true, __next40pxDefaultSize: true, onChange: function ( v ) { setItem( i, 'term', parseInt( v, 10 ) || 0 ); } } ) ),
							el( C.Button, { icon: 'no-alt', label: 'Remove', onClick: function () { props.setAttributes( { items: items.filter( function ( x, j ) { return j !== i; } ) } ); } } )
						);
					} ),
					el( C.Button, { variant: 'secondary', icon: 'plus', onClick: function () { props.setAttributes( { items: items.concat( [ { title: '', term: 0 } ] ) } ); } }, 'Add Entry' )
				);
			}

			// Not selected: the list as on the site
			var rows = items.filter( function ( it ) { return ( it.title || '' ).trim(); } ).map( function ( it ) {
				var t = byId[ it.term ];
				return { title: it.title.trim(), topic: t ? decode( t.name ) : '', link: t ? t.link : '' };
			} ).sort( function ( x, y ) { return ( !x.topic - !y.topic ) || cmp( x.topic, y.topic ) || cmp( x.title, y.title ); } );
			if ( ! rows.length ) {
				return el( 'p', blockProps, sidebar, el( 'em', null, cfg.none ) );
			}
			return el( 'ul', Object.assign( {}, blockProps, { className: blockProps.className + ' wp-block-list two-columns-text' } ), sidebar,
				rows.map( function ( r, i ) {
					return el( 'li', { key: i }, r.title + ' | ', r.link ? el( 'a', { href: r.link, onClick: function ( e ) { e.preventDefault(); } }, r.topic ) : el( 'em', { style: { color: '#c53030' } }, cfg.noTopic ) );
				} )
			);
		},
		save: function () { return null; }
	} );
} )( window.wp );
JS
	);
} );

// ---- 2. [er_notes_todo]: what is up to me, on the private page Site Notes ----
// Only what concerns connections (Eric Companion PHP 1g) and the Index (Site Atlas); anything else broken is for the broken-link
// checks. Lists, each entry linked to the editor:
//   planned rows whose entry is published by now (delete them),
//   links to an entry's old address (renamed or moved: often still redirected, but not a connection),
//   cards that show nothing (their entry is not published or deleted),
//   entries left out of the Index (no category, topic …).
// Worked out when the page opens, then kept until anything is saved (transient er_notes_todo).
// Texts: Eric Companion PHP SETTINGS (todo…).

// Old names: WordPress keeps them for posts and the own types, not for pages, so they are kept here
// for every type (er_old_slug); used to find where an old address leads now.
add_action( 'post_updated', function ( $post_id, $after, $before ) {
	if ( 'publish' === $before->post_status && $before->post_name !== $after->post_name && isset( er_taxonomy_map()[ $after->post_type ] ) ) {
		add_post_meta( $post_id, 'er_old_slug', $before->post_name );
	}
}, 10, 3 );
foreach ( array( 'save_post', 'deleted_post', 'edited_term', 'delete_term' ) as $er_hook ) {
	add_action( $er_hook, function () { delete_transient( 'er_notes_todo' ); } );
}
unset( $er_hook );

// An address of this site that is something other than an entry (start, file, topic page, feed …)
function er_notes_todo_not_entry( $path ) {
	$path = '/' . trim( $path, '/' ) . '/';
	if ( '//' === $path || preg_match( '~^/(wp-content|wp-json|wp-admin)/|/feed/$|\.[a-z0-9]{2,5}/$~i', $path ) ) {
		return true;
	}
	if ( preg_match( '~^/author/~', $path ) ) {
		return true;
	}
	foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
		if ( is_array( $tax->rewrite ) && ! empty( $tax->rewrite['slug'] ) && 0 === strpos( $path, '/' . trim( $tax->rewrite['slug'], '/' ) . '/' ) ) {
			return true;
		}
	}
	foreach ( get_post_types( array( 'has_archive' => true ), 'names' ) as $type ) {
		if ( $path === trailingslashit( (string) wp_parse_url( (string) get_post_type_archive_link( $type ), PHP_URL_PATH ) ) ) {
			return true;
		}
	}
	return false;
}

// The entry an old address meant, found by its name (the last part of the address): current name or
// an old one. Returns the entry's id or 0.
function er_notes_todo_moved( $path ) {
	$slug = sanitize_title( rawurldecode( basename( untrailingslashit( preg_replace( '~/\d+/?$~', '/', $path ) ) ) ) );
	if ( '' === $slug ) {
		return 0;
	}
	$base  = array( 'post_type' => array_keys( er_taxonomy_map() ), 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => true );
	$found = get_posts( $base + array( 'name' => $slug ) );
	if ( ! $found ) {
		$found = get_posts( $base + array( 'meta_query' => array( 'relation' => 'OR', array( 'key' => '_wp_old_slug', 'value' => $slug ), array( 'key' => 'er_old_slug', 'value' => $slug ) ) ) );
	}
	return $found ? (int) $found[0] : 0;
}

// The items of the list, as HTML
function er_notes_todo_items() {
	$items = get_transient( 'er_notes_todo' );
	if ( is_array( $items ) ) {
		return $items;
	}
	$t     = er_notes_settings()['texts'];
	$map   = er_taxonomy_map();
	$items = array();
	$edit  = function ( $id ) {
		return '<a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
	};

	// 1. Planned rows whose entry is published by now
	$done = array();
	foreach ( er_notes_planned() as $type => $plan ) {
		$names = array();
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => -1, 'no_found_rows' => true ) ) as $p ) {
			$names[ er_notes_key( $p->post_title ) ] = true;
		}
		foreach ( $plan as $line ) {
			$title = trim( explode( '|', $line, 2 )[0] );
			if ( '' !== $title && isset( $names[ er_notes_key( $title ) ] ) ) {
				$done[] = esc_html( $title );
			}
		}
	}
	if ( $done ) {
		$items[] = sprintf( esc_html( $t[ 1 === count( $done ) ? 'todoPlanned' : 'todoPlannedN' ] ), implode( ', ', $done ) );
	}

	// 2. + 3. Links to an old address, cards that show nothing (read as in er_links_scan, 1g)
	$host    = wp_parse_url( home_url(), PHP_URL_HOST );
	$checked = array(); // path => id of the entry it meant, or 0
	$ids     = get_posts( array( 'post_type' => array_keys( $map ), 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'post__not_in' => er_links_skip() ) );
	foreach ( $ids as $id ) {
		$content = (string) get_post_field( 'post_content', $id );
		if ( preg_match_all( '/\[display-posts\b[^\]]*?(?<![\w-])id=["\']?([\d,\s]+)/', $content, $m ) ) {
			foreach ( $m[1] as $list ) {
				foreach ( preg_split( '/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY ) as $card ) {
					$status = get_post_status( (int) $card );
					if ( 'publish' !== $status ) {
						$items[] = sprintf( esc_html( $t['todoCard'] ), $edit( $id ), $status ? '“' . esc_html( get_the_title( (int) $card ) ) . '”' : '#' . (int) $card, esc_html( $status ? $t['todoCardDraft'] : $t['todoCardGone'] ) );
					}
				}
			}
		}
		if ( ! preg_match_all( '/href=["\']([^"\'#?]+)/i', $content, $m ) ) {
			continue;
		}
		foreach ( array_unique( $m[1] ) as $url ) {
			if ( '/' === $url[0] && '/' !== ( $url[1] ?? '' ) ) {
				$url = home_url( $url );
			}
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
				continue;
			}
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( ! isset( $checked[ $path ] ) ) {
				$checked[ $path ] = ( er_url_to_id( $url ) || er_url_to_id( home_url( preg_replace( '~/\d+/?$~', '/', $path ) ) ) || er_notes_todo_not_entry( $path ) ) ? 0 : er_notes_todo_moved( $path );
			}
			if ( $checked[ $path ] && $checked[ $path ] !== $id ) {
				$now     = (string) wp_parse_url( get_permalink( $checked[ $path ] ), PHP_URL_PATH );
				$items[] = sprintf( esc_html( $t['todoMoved'] ), $edit( $id ), '<code>' . esc_html( $path ) . '</code>', '<code>' . esc_html( $now ) . '</code>' );
			}
		}
	}

	// 4. Entries left out of the Index: no term (as in Site Atlas: German items, My Pages and the front page aside)
	$skip = array_merge( er_uncounted_ids(), array( er_things_hub_id(), (int) get_option( 'page_on_front' ) ) );
	foreach ( $map as $type => $taxonomy ) {
		$none = array();
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'post__not_in' => $skip ) ) as $id ) {
			if ( ! has_term( '', $taxonomy, $id ) ) {
				$none[] = $edit( $id );
			}
		}
		if ( $none ) {
			$tax     = get_taxonomy( $taxonomy );
			$items[] = sprintf( esc_html( $t['todoNoTerm'] ), esc_html( $tax ? strtolower( $tax->labels->singular_name ) : $taxonomy ), implode( ', ', $none ) );
		}
	}

	set_transient( 'er_notes_todo', $items, WEEK_IN_SECONDS );
	return $items;
}

add_shortcode( 'er_notes_todo', function () {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return ''; // the page is private anyway
	}
	$items = er_notes_todo_items();
	return $items
		? '<ul class="er-notes-todo"><li>' . implode( '</li><li>', $items ) . '</li></ul>'
		: '<p class="er-notes-todo">' . esc_html( er_notes_settings()['texts']['todoNone'] ) . '</p>';
} );

// ---- 2b. [er_notes_standalone type="my-interests"]: entries without any link, on the private page Site Notes ----
// Entries of one type in the Index (Site Atlas) with no Links Here and no Links Out: nothing links to them, they
// link nowhere. Standalone can be on purpose, so this is a list to look at, not a to-do. Shown like the planned
// entries (1): "Name | Topic", sorted by topic, then name, the topic linked to its page.
// Connections count only between published, counted entries (1d, 1g), as in Site Atlas. Worked out when the page
// opens, then kept until anything is saved (transient er_notes_standalone_rows).
foreach ( array( 'save_post', 'deleted_post', 'edited_term', 'delete_term' ) as $er_hook ) {
	add_action( $er_hook, function () { delete_transient( 'er_notes_standalone_rows' ); } );
}
unset( $er_hook );

// type => [ [ title, topic, topic link ], … ]
function er_notes_standalone_rows() {
	$all = get_transient( 'er_notes_standalone_rows' );
	if ( is_array( $all ) ) {
		return $all;
	}
	$all     = array();
	$map     = er_taxonomy_map();
	$base    = array( 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'has_password' => false );
	$counted = array_flip( get_posts( $base + array( 'post_type' => array_keys( $map ), 'post__not_in' => er_uncounted_ids() ) ) );
	$linked  = function ( $ids, $self ) use ( $counted ) { return (bool) array_diff_key( array_intersect_key( array_flip( $ids ), $counted ), array( $self => 0 ) ); };
	$skip    = array_merge( er_uncounted_ids(), array( er_things_hub_id(), (int) get_option( 'page_on_front' ) ) );
	foreach ( $map as $type => $taxonomy ) {
		foreach ( get_posts( $base + array( 'post_type' => $type, 'post__not_in' => $skip ) ) as $id ) {
			$terms = get_the_terms( $id, $taxonomy );
			if ( ! $terms || is_wp_error( $terms ) || $linked( er_links_to( $id ), $id ) || $linked( er_links_from( $id ), $id ) ) {
				continue;
			}
			foreach ( $terms as $term ) { // in each of its topics, as in the Index
				$link           = get_term_link( $term );
				$all[ $type ][] = array( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ), is_wp_error( $link ) ? '' : $link );
			}
		}
		if ( ! empty( $all[ $type ] ) ) {
			usort( $all[ $type ], function ( $a, $b ) { return strnatcasecmp( $a[1], $b[1] ) ?: strnatcasecmp( $a[0], $b[0] ); } );
		}
	}
	set_transient( 'er_notes_standalone_rows', $all, WEEK_IN_SECONDS );
	return $all;
}

add_shortcode( 'er_notes_standalone', function ( $atts ) {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return ''; // the page is private anyway
	}
	$type = sanitize_key( shortcode_atts( array( 'type' => 'post' ), $atts )['type'] );
	$rows = er_notes_standalone_rows()[ $type ] ?? array();
	if ( ! $rows ) {
		return '<p><em>' . esc_html( er_notes_settings()['texts']['standaloneNone'] ) . '</em></p>';
	}
	$html = '';
	foreach ( $rows as $r ) {
		$html .= '<li>' . esc_html( $r[0] ) . ' | '
			. ( $r[2] ? '<a href="' . esc_url( $r[2] ) . '">' . esc_html( $r[1] ) . '</a>' : esc_html( $r[1] ) ) . '</li>';
	}
	return '<ul class="wp-block-list two-columns-text">' . $html . '</ul>'; // the planned entries' list look (1)
} );

// A title as compared with the published ones (to-do list, 2): no case, straight quotes, plain dashes, single spaces
function er_notes_key( $title ) {
	$title = html_entity_decode( (string) $title, ENT_QUOTES, 'UTF-8' );
	$title = str_replace( array( '’', '‘', '“', '”', '–', '—' ), array( "'", "'", '"', '"', '-', '-' ), $title );
	$title = trim( preg_replace( '/\s+/u', ' ', $title ) );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title ); // mb_: also Ö, É …
}

// ---- 3. [er_palette] — the site's colours, for the private page Site Notes ----
// Values read from the theme at the moment of viewing, so they never go out of date: the colour
// variables of style.css (:root; "Dark" = the value on dark backgrounds where the dark-context block
// changes it), palette names (var(--wp--preset--color--…)) resolved via theme.json. Contrast (WCAG),
// worked out for every colour: "On light" = the light value on --color-7 (light page background),
// "On dark" = the dark value (or the light one, if unchanged) on --color-10 (dark card background);
// AAA 7:1, AA 4.5:1 (text), AA large 3:1 (large text, icons, borders). Note = the variable's comment
// on its line in style.css (a leading hex value left out): style.css is the one place to write them.

// The variables of style.css, read once per page view (3, 4): root = the first value in a :root block
// (later :root blocks are media queries); dark = the first value of a :root variable in another block
// (the dark-context block); notes = the comment on the declaration's line, the first one (:root).
// Comments go before the blocks are read: they may hold { }.
function er_notes_css_vars() {
	static $vars = null;
	if ( null !== $vars ) {
		return $vars;
	}
	$vars = array( 'root' => array(), 'dark' => array(), 'notes' => array() );
	$file = get_stylesheet_directory() . '/style.css';
	$css  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	preg_match_all( '#--([\w-]+)\s*:[^;{}]*;[ \t]*/\*(.*?)\*/#', $css, $found, PREG_SET_ORDER );
	foreach ( $found as $f ) {
		if ( ! isset( $vars['notes'][ $f[1] ] ) ) {
			$vars['notes'][ $f[1] ] = trim( preg_replace( '/^#[0-9a-f]{3,8}\s*/i', '', trim( $f[2] ) ) );
		}
	}
	$css = preg_replace( '#/\*.*?\*/#s', '', $css );
	preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER );
	foreach ( $blocks as $block ) {
		preg_match_all( '/--([\w-]+)\s*:\s*([^;]+);/', $block[2], $decls, PREG_SET_ORDER );
		foreach ( $decls as $d ) {
			if ( false !== strpos( $block[1], ':root' ) ) {
				$vars['root'] += array( $d[1] => trim( $d[2] ) ); // the first :root value; later ones are media queries
			} elseif ( isset( $vars['root'][ $d[1] ] ) && ! isset( $vars['dark'][ $d[1] ] ) ) {
				$vars['dark'][ $d[1] ] = trim( $d[2] );
			}
		}
	}
	return $vars;
}

// A value of style.css followed to what it stands for (3, 4): a theme.json palette name to its
// colour, a :root variable to its value (5 steps at most). Anything else comes back unchanged.
function er_notes_resolve( $value, $depth = 0 ) {
	static $palette = null;
	if ( null === $palette ) {
		$palette = array();
		foreach ( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) as $p ) {
			$palette[ $p['slug'] ] = $p['color'];
		}
	}
	$root = er_notes_css_vars()['root'];
	if ( $depth < 5 && preg_match( '/^var\(--wp--preset--color--([\w-]+)\)$/', $value, $m ) ) {
		return $palette[ $m[1] ] ?? $value;
	}
	if ( $depth < 5 && preg_match( '/^var\(--([\w-]+)\)$/', $value, $m ) && isset( $root[ $m[1] ] ) ) {
		return er_notes_resolve( $root[ $m[1] ], $depth + 1 );
	}
	return $value;
}

// Whether a value of style.css is a colour (3 lists it, 4 leaves it out)
function er_notes_is_colour( $value ) {
	return (bool) preg_match( '/^(#|rgba?\()/i', er_notes_resolve( $value ) );
}

// [er_palette]
add_shortcode( 'er_palette', function () {
	$vars  = er_notes_css_vars();
	$root  = $vars['root'];
	$dark  = $vars['dark'];
	$notes = $vars['notes'];
	// A colour as [ r, g, b, alpha ] (0–255, alpha 0–1), or null
	$rgb = function ( $c ) {
		$c = strtolower( trim( $c ) );
		if ( preg_match( '/^#([0-9a-f]{3,8})$/', $c, $m ) ) {
			$h = $m[1];
			if ( strlen( $h ) <= 4 ) {
				$h = preg_replace( '/(.)/', '$1$1', $h );
			}
			return array( hexdec( substr( $h, 0, 2 ) ), hexdec( substr( $h, 2, 2 ) ), hexdec( substr( $h, 4, 2 ) ), 8 === strlen( $h ) ? hexdec( substr( $h, 6, 2 ) ) / 255 : 1 );
		}
		if ( preg_match( '/^rgba?\(\s*([\d.]+)[\s,]+([\d.]+)[\s,]+([\d.]+)(?:[\s,\/]+([\d.]+)(%?))?/', $c, $m ) ) {
			$a = isset( $m[4] ) && '' !== $m[4] ? (float) $m[4] / ( empty( $m[5] ) ? 1 : 100 ) : 1;
			return array( (float) $m[1], (float) $m[2], (float) $m[3], $a );
		}
		return null;
	};
	// Contrast of a colour on a background (a see-through colour is first laid over the background)
	$contrast = function ( $fg, $bg ) use ( $rgb ) {
		$f = $rgb( $fg );
		$b = $rgb( $bg );
		if ( ! $f || ! $b ) {
			return '';
		}
		$lum = function ( $c ) {
			$l = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$v     = $c[ $i ] / 255;
				$l[]   = $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			}
			return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
		};
		for ( $i = 0; $i < 3; $i++ ) {
			$f[ $i ] = $f[ $i ] * $f[3] + $b[ $i ] * ( 1 - $f[3] );
		}
		$l1 = $lum( $f );
		$l2 = $lum( $b );
		$r  = ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
		$r  = floor( $r * 10 ) / 10; // rounded down: 4.49 never shows as 4.5
		return sprintf( '%.1f:1', $r ) . ( $r >= 7 ? ' AAA' : ( $r >= 4.5 ? ' AA' : ( $r >= 3 ? ' AA large' : '' ) ) );
	};
	$bg_light = isset( $root['color-7'] ) ? er_notes_resolve( $root['color-7'] ) : '';
	$bg_dark  = isset( $root['color-10'] ) ? er_notes_resolve( $root['color-10'] ) : '';
	$rows = '';
	foreach ( $root as $name => $value ) {
		if ( ! er_notes_is_colour( $value ) ) {
			continue; // not a colour (font sizes, spacing …)
		}
		$light   = er_notes_resolve( $value );
		$on_dark = isset( $dark[ $name ] ) ? er_notes_resolve( $dark[ $name ] ) : '';
		$chip    = function ( $c ) { return '<span class="er-palette-chip" style="background:' . esc_attr( $c ) . '"></span>' . esc_html( $c ); };
		$rows   .= '<tr><td><code>var(--' . esc_html( $name ) . ')</code></td><td>' . $chip( $light ) . '</td><td>' . ( $on_dark ? $chip( $on_dark ) : '' ) . '</td>'
			. '<td>' . esc_html( $contrast( $light, $bg_light ) ) . '</td><td>' . esc_html( $contrast( $on_dark ? $on_dark : $light, $bg_dark ) ) . '</td>'
			. '<td>' . esc_html( $notes[ $name ] ?? '' ) . '</td></tr>';
	}
	return $rows ? '<figure class="wp-block-table er-palette"><table><thead><tr><th>Variable</th><th>Light</th><th>Dark</th><th>On light</th><th>On dark</th><th>Note</th></tr></thead><tbody>' . $rows . '</tbody></table></figure>' : '';
} );

// ---- 4. [er_tokens] — the site's other variables, for the private page Site Notes ----
// Read like the colours (3), at the moment of viewing, from both files, grouped by what they do:
// style.css = every :root variable that is not a colour (the colours: 3), its value as written and the
// comment on its line; theme.json = what WordPress makes of it for CSS (font sizes: smallest – largest when
// fluid, font families, spacing, shadows, custom values, layout widths), the preset's name as note.
// A variable no group takes shows under "other", so a new one never goes missing. No group: all of them.
// [er_tokens group="font-size"]  font-size, font, spacing, shape, layout, other
function er_notes_token_groups() {
	return array( // group => pattern for the variable's name (without --)
		'font-size' => '/^(er-fs-|wp--preset--font-size--)/',
		'font'      => '/^(er-(ff|fw|lh|ls)-|wp--preset--font-family--|wp--custom--(font-weight|line-height)--)/',
		'spacing'   => '/^(er-(para|list|table-pad)-|wp--preset--spacing--)/',
		'shape'     => '/^(er-radius-|er-card-|wp--custom--radius--|wp--preset--shadow--)/',
		'layout'    => '/^(er-header-h|er-wide-row|hero-|wp--style--global--)/',
	);
}

// Every variable of 4: name (without --) => [ value, note ], style.css first, then theme.json
function er_notes_tokens() {
	static $rows = null;
	if ( null !== $rows ) {
		return $rows;
	}
	$rows = array();
	$vars = er_notes_css_vars();
	foreach ( $vars['root'] as $name => $value ) {
		if ( ! er_notes_is_colour( $value ) ) {
			$rows[ $name ] = array( $value, $vars['notes'][ $name ] ?? '' );
		}
	}
	$presets = array( // CSS name => [ path in theme.json, key of the value ]
		'font-size'   => array( array( 'typography', 'fontSizes', 'theme' ), 'size' ),
		'font-family' => array( array( 'typography', 'fontFamilies', 'theme' ), 'fontFamily' ),
		'spacing'     => array( array( 'spacing', 'spacingSizes', 'theme' ), 'size' ),
		'shadow'      => array( array( 'shadow', 'presets', 'theme' ), 'shadow' ),
	);
	foreach ( $presets as $type => list( $path, $key ) ) {
		foreach ( (array) wp_get_global_settings( $path ) as $p ) {
			$value = empty( $p['fluid']['min'] ) || empty( $p['fluid']['max'] ) ? $p[ $key ] : $p['fluid']['min'] . ' – ' . $p['fluid']['max'];
			$rows[ 'wp--preset--' . $type . '--' . $p['slug'] ] = array( $value, $p['name'] );
		}
	}
	// settings.custom, as WordPress names it: each level joined with --, camelCase written with dashes
	$custom = function ( $tree, $prefix ) use ( &$custom, &$rows ) {
		foreach ( $tree as $key => $value ) {
			$name = $prefix . '--' . strtolower( preg_replace( '/(?<=[a-z0-9])([A-Z])/', '-$1', $key ) );
			if ( is_array( $value ) ) {
				$custom( $value, $name );
			} else {
				$rows[ $name ] = array( (string) $value, '' );
			}
		}
	};
	$custom( (array) wp_get_global_settings( array( 'custom' ) ), 'wp--custom' );
	$layout = (array) wp_get_global_settings( array( 'layout' ) );
	foreach ( array( 'contentSize' => 'content-size', 'wideSize' => 'wide-size' ) as $key => $name ) {
		if ( isset( $layout[ $key ] ) ) {
			$rows[ 'wp--style--global--' . $name ] = array( $layout[ $key ], $key );
		}
	}
	return $rows;
}

add_shortcode( 'er_tokens', function ( $atts ) {
	$group  = shortcode_atts( array( 'group' => '' ), $atts, 'er_tokens' )['group'];
	$groups = er_notes_token_groups();
	$html   = '';
	foreach ( er_notes_tokens() as $name => list( $value, $note ) ) {
		$in = array();
		foreach ( $groups as $g => $pattern ) {
			if ( preg_match( $pattern, $name ) ) {
				$in[] = $g;
			}
		}
		if ( '' === $group || in_array( $group, $in, true ) || ( 'other' === $group && ! $in ) ) {
			$html .= '<tr><td><code>var(--' . esc_html( $name ) . ')</code></td><td><code>' . esc_html( $value ) . '</code></td><td>' . esc_html( $note ) . '</td></tr>';
		}
	}
	return $html ? '<figure class="wp-block-table er-tokens"><table><thead><tr><th>Variable</th><th>Value</th><th>Note</th></tr></thead><tbody>' . $html . '</tbody></table></figure>' : '';
} );
