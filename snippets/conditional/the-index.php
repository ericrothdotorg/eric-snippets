<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ============================================================
// THE INDEX: every entry of one type by topic, with its connections [er_index]. Works on any page
// that shows the shortcode (content, synced pattern, template part).
//
// CONTENTS
//
//   1. THE INDEX               the cards, pills and lists [er_index]
//   2. FRESH AFTER A SAVE      pages showing The Index leave the LiteSpeed cache
//
// Built on Eric Companion PHP: its SETTINGS (texts ix…, ER_INDEX_SHOWN) and building blocks
// (taxonomy map 1a, counting rule 1d, connections 1g, Things hub). Priority 15, after Eric Companion
// PHP; without it, this snippet does nothing. Styles: Eric Companion CSS ("Index").
// ============================================================

if ( ! function_exists( 'er_companion_texts' ) ) {
	return;
}

// ======================================
// 1. THE INDEX
// ======================================
// [er_index post_type="my-interests"] (post, page, my-interests, my-quotes, my-traits): one card per
// topic, closed until tapped, listing its published entries. Next to each entry the number of entries
// that link to it or that it links to (1g), set by the links Linked From | Linked To above the numbers
// (one direction per type: choosing it in any card sets all cards of that type). Tapping a number lists
// those entries below the row (so does the empty part of the row; the entry's own link is only as wide
// as its title), one list open per card: the first ER_INDEX_SHOWN, then "Show … more".
// Above the cards: the pills All / Linked / Standalone (published, no connection yet). Cards stay closed
// under every pill; a pill hides the cards without such entries and sets each card's line to its count.
// The text above the pills is in the page itself (editor). Entries without a topic and planned entries
// are not shown. Same entries as the collection grids (Eric Companion PHP 5b): German items and My Pages
// itself left out; the linked entries are those that count (1d). An entry in two topics shows in both.
// Light page: the cards hold only their data (data-items: title, address, ids linked from, ids linked to);
// the linked entries' titles and addresses come once per page, with the texts (footer, er-ix-data). The
// script builds a card's list when the card opens.
// Section numbers (1a, 1d, 1g, 5b, 9e) point to Eric Companion PHP.

add_shortcode( 'er_index', function ( $atts ) {
	$atts      = shortcode_atts( array( 'post_type' => 'my-interests' ), $atts, 'er_index' );
	$post_type = sanitize_key( $atts['post_type'] );
	$map       = er_taxonomy_map();
	if ( ! isset( $map[ $post_type ] ) ) {
		return '';
	}
	$taxonomy = $map[ $post_type ];
	$t        = er_companion_texts();
	do_action( 'litespeed_tag_add', 'er_index' ); // this page holds The Index: purged by tag after a save (2)

	// All published entries of every type that count, once per page (id => post): only these are linked entries
	static $live = null;
	if ( null === $live ) {
		$live = array();
		foreach ( get_posts( array(
			'post_type'              => array_keys( $map ),
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'post__not_in'           => er_uncounted_ids(),
		) ) as $p ) {
			$live[ $p->ID ] = $p;
		}
	}
	$GLOBALS['er_index'] = $GLOBALS['er_index'] ?? array(); // id => [ title, address ] of the linked entries; footer below
	$name   = function ( $p ) {
		return html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' );
	};
	// The linked entries among $ids: those that count, without the entry itself, sorted by title
	$linked = function ( $ids, $self ) use ( $live, $name ) {
		$ids = array_keys( array_diff_key( array_intersect_key( array_flip( $ids ), $live ), array( $self => 0 ) ) );
		foreach ( $ids as $id ) {
			$GLOBALS['er_index'][ $id ] = $GLOBALS['er_index'][ $id ] ?? array( $name( $live[ $id ] ), get_permalink( $live[ $id ] ) );
		}
		usort( $ids, function ( $a, $b ) { return strnatcasecmp( $GLOBALS['er_index'][ $a ][0], $GLOBALS['er_index'][ $b ][0] ); } );
		return $ids;
	};

	// Published entries of this type, by topic
	$posts = get_posts( array(
		'post_type'      => $post_type,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'no_found_rows'  => true,
		'post__not_in'   => 'page' === $post_type ? array_merge( er_uncounted_ids(), array( er_things_hub_id() ) ) : er_uncounted_ids(), // as Eric Companion PHP 5b
	) );
	$cards = array(); // topic name => [ [ title, address, ids linked from, ids linked to ], … ]
	foreach ( $posts as $p ) {
		$row   = array( $name( $p ), get_permalink( $p ), $linked( er_links_from( $p->ID ), $p->ID ), $linked( er_links_to( $p->ID ), $p->ID ) );
		$terms = get_the_terms( $p, $taxonomy );
		foreach ( ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : array() as $topic ) { // no topic: left out
			$cards[ html_entity_decode( $topic ) ][] = $row;
		}
	}
	if ( ! $cards ) {
		return '';
	}
	uksort( $cards, 'strnatcasecmp' );

	$sum  = array( 'pub' => 0, 'solo' => 0 ); // linked = pub - solo
	$html = '';
	foreach ( $cards as $topic => $items ) {
		usort( $items, function ( $a, $b ) { return strnatcasecmp( $a[0], $b[0] ); } );
		$n_solo       = count( array_filter( $items, function ( $it ) { return ! $it[2] && ! $it[3]; } ) );
		$sum['pub']  += count( $items );
		$sum['solo'] += $n_solo;
		$html .= '<details class="er-ix-card card-highlight" data-all="' . count( $items ) . '" data-linked="' . ( count( $items ) - $n_solo ) . '" data-solo="' . $n_solo . '" data-items="' . esc_attr( wp_json_encode( $items ) ) . '">'
			. '<summary><span class="er-ix-topic">' . esc_html( $topic ) . '</span>'
			. '<span class="er-ix-meta">' . esc_html( sprintf( $t['ixCount'], count( $items ) ) ) . '</span></summary></details>';
	}

	$pill = function ( $show, $label, $n, $on = false ) {
		return '<button type="button" class="er-filter-tab' . ( $on ? ' er-active' : '' ) . '" data-show="' . $show . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">'
			. esc_html( $label ) . ' <span>(' . (int) $n . ')</span></button>';
	};
	return '<div class="er-ix" data-show="all" data-dir="from">'
		. '<div class="er-archive-filter er-ix-filter">'
		. $pill( 'all', $t['ixAll'], $sum['pub'], true )
		. ( $sum['pub'] - $sum['solo'] ? $pill( 'linked', $t['ixLinked'], $sum['pub'] - $sum['solo'] ) : '' )
		. ( $sum['solo'] ? $pill( 'solo', $t['ixStandalone'], $sum['solo'] ) : '' )
		. '</div><div class="er-ix-grid">' . $html . '</div></div>';
} );

// Footer, once per page with The Index: its data (texts, linked entries' titles and addresses) and script
// (not in the content: the content filters turn the script's && into &#038;&#038;).
// The script builds a card's list when it opens and runs the directions, the numbers, "Show … more" and the
// pills (cards without such entries hidden, all cards closed, each card's line shows its count for the
// pill). The pills share the filter-tab look, so Eric Companion PHP 9e saves open accordions on mousedown:
// cleared here, no page change follows.
add_action( 'wp_footer', function () {
	if ( ! isset( $GLOBALS['er_index'] ) ) {
		return;
	}
	$t = er_companion_texts();
	echo '<script type="application/json" id="er-ix-data">' . wp_json_encode( array(
		'max' => ER_INDEX_SHOWN,
		't'   => array(
			'entry'   => $t['ixColTitle'],
			'from'    => $t['ixFrom'],
			'to'      => $t['ixTo'],
			'numFrom' => $t['ixNumFrom'],
			'numTo'   => $t['ixNumTo'],
			'more'    => $t['ixMore'],
			'count'   => array( 'all' => $t['ixCount'], 'linked' => $t['ixCountLinked'], 'solo' => $t['ixCountSolo'] ),
		),
		'm'   => (object) $GLOBALS['er_index'],
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	?>
	<script id="er-ix-js">
(function () {
	var D; // the data above, read once
	function data() { return D || (D = JSON.parse(document.getElementById('er-ix-data').textContent)); }
	function ids(li, dir) { return li._it[dir === 'from' ? 2 : 3]; }

	// A row's number for the direction: a button that opens its list, or a plain 0
	function num(li, dir) {
		var n = ids(li, dir).length, old = li.querySelector('.er-ix-n'), el = document.createElement(n ? 'button' : 'span');
		el.className = 'er-ix-n' + (n ? '' : ' is-zero');
		el.textContent = n;
		if (n) {
			el.type = 'button';
			el.setAttribute('aria-expanded', String(!!li.querySelector('.er-ix-links')));
			el.setAttribute('aria-label', data().t[dir === 'from' ? 'numFrom' : 'numTo'].replace('%d', n));
		}
		if (old) old.replaceWith(el); else li.append(el);
	}

	// The list below a row: the linked entries, the first "max" or all, then "Show … more"
	function list(li, dir, full) {
		var every = ids(li, dir), box = li.querySelector('.er-ix-links');
		if (!every.length) { if (box) box.remove(); return; }
		if (!box) { box = document.createElement('div'); box.className = 'er-ix-links'; li.append(box); }
		box.textContent = '';
		var shown = full ? every : every.slice(0, data().max);
		shown.forEach(function (id, i) {
			var a = document.createElement('a');
			a.href = data().m[id][1]; a.textContent = data().m[id][0];
			if (i) box.append(', ');
			box.append(a);
		});
		if (shown.length < every.length) {
			var more = document.createElement('button');
			more.type = 'button'; more.className = 'er-ix-more';
			more.textContent = data().t.more.replace('%d', every.length - shown.length);
			box.append(' ', more);
		}
	}

	function build(card) {
		if (card.querySelector('ul')) return; // built already
		var dir = card.closest('.er-ix').dataset.dir, head = document.createElement('div'), l = document.createElement('span'), dirs = document.createElement('span'), ul = document.createElement('ul');
		head.className = 'er-ix-cols';
		l.textContent = data().t.entry;
		dirs.className = 'er-ix-dirs';
		['from', 'to'].forEach(function (d, i) { // the two directions as links: the current one marked
			var b = document.createElement('button');
			b.type = 'button'; b.className = 'er-ix-dir'; b.dataset.dir = d; b.textContent = data().t[d];
			b.setAttribute('aria-pressed', String(d === dir));
			if (i) { var s = document.createElement('span'); s.textContent = '|'; s.setAttribute('aria-hidden', 'true'); dirs.append(s); }
			dirs.append(b);
		});
		head.append(l, dirs);
		JSON.parse(card.dataset.items).forEach(function (it) {
			var li = document.createElement('li'), a = document.createElement('a');
			li._it = it;
			if (!it[2].length && !it[3].length) li.className = 'is-solo';
			a.href = it[1]; a.textContent = it[0];
			li.append(a); num(li, dir); ul.append(li);
		});
		card.append(head, ul);
	}
	document.addEventListener('toggle', function (e) {
		if (e.target.classList && e.target.classList.contains('er-ix-card') && e.target.open) build(e.target);
	}, true);

	document.addEventListener('click', function (e) {
		var x = e.target.closest('.er-ix-dir, .er-ix-n, .er-ix-more, .er-ix-filter [data-show]');
		if (!x) { // the empty part of a row (not its entry, not its list) works as its number
			var row = e.target.closest('.er-ix-card li');
			x = row && !e.target.closest('a, .er-ix-links') && row.querySelector('button.er-ix-n');
			if (!x) return;
		}
		var ix = x.closest('.er-ix'), dir = ix.dataset.dir, li = x.closest('li');
		if (x.matches('.er-ix-dir')) { // a direction: all cards of this type follow, an open list too
			if (x.dataset.dir === dir) return;
			dir = ix.dataset.dir = x.dataset.dir;
			ix.querySelectorAll('.er-ix-dir').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.dir === dir)); });
			ix.querySelectorAll('.er-ix-card li').forEach(function (r) {
				if (r.querySelector('.er-ix-links')) list(r, dir);
				num(r, dir);
			});
		} else if (x.matches('.er-ix-n')) { // a number: its list opens (the card's other one closes) or closes
			var open = li.querySelector('.er-ix-links');
			li.parentElement.querySelectorAll('.er-ix-links').forEach(function (b) {
				b.parentElement.querySelector('.er-ix-n').setAttribute('aria-expanded', 'false');
				b.remove();
			});
			if (!open) { list(li, dir); x.setAttribute('aria-expanded', 'true'); }
		} else if (x.matches('.er-ix-more')) { // the rest of a long list; focus on the first entry added
			list(li, dir, true);
			li.querySelectorAll('.er-ix-links a')[data().max].focus();
		} else { // a pill
			try { sessionStorage.removeItem('er_open_details'); } catch (y) {}
			var s = x.getAttribute('data-show'), count = data().t.count[s];
			ix.setAttribute('data-show', s);
			ix.querySelectorAll('.er-ix-filter [data-show]').forEach(function (p) { var on = p === x; p.classList.toggle('er-active', on); p.setAttribute('aria-pressed', String(on)); });
			ix.querySelectorAll('.er-ix-card').forEach(function (c) {
				var n = +c.getAttribute('data-' + s);
				c.hidden = !n;
				c.open = false;
				c.querySelector('.er-ix-meta').textContent = count.replace('%d', n);
			});
		}
	});
})();
</script>
	<?php
} );

// ======================================
// 2. FRESH AFTER A SAVE
// ======================================
// Saving an entry changes the counts, so every cached page showing The Index is purged: the shortcode
// tags its page 'er_index' (1), wherever it sits; the purge goes by that tag, not by page.
add_action( 'save_post', function ( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ! isset( er_taxonomy_map()[ $post->post_type ] ) ) {
		return;
	}
	do_action( 'litespeed_purge', 'er_index' );
}, 30, 2 );
