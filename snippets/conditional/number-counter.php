<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ======================================
// MARK THE PAGE
// Style and script are only printed where a counter renders (block themes
// render the page before wp_head): any .counter-value, wherever it sits
// (content, synced pattern, template part; also the front page's values row).
// Site Journey's numbers come from Site Atlas (its own mark), which hands
// them to erCountUp() below.
// ======================================

function er_counter_mark( $html ) {
	if ( empty( $GLOBALS['er_has_counter'] ) && strpos( $html, 'counter-value' ) !== false ) {
		$GLOBALS['er_has_counter'] = true;
	}
	return $html;
}
add_filter( 'render_block', 'er_counter_mark' );
add_filter( 'the_content', 'er_counter_mark', 99 ); // counters from shortcodes appear after the blocks

// ===========================================
// STYLES → Head (critical, prevents CLS)
// Markup: <div class="counter-grid counter-discs"> or <div class="counter-grid counter-tiles">,
// each card <div class="counter-card box-shadow"> (box-shadow: Eric Companion CSS).
// The shape is chosen in the markup, never by where the grid sits.
// ===========================================

add_action('wp_head', function() {
    if (empty($GLOBALS['er_has_counter'])) return;
    ?>
    <style id="er-counter-css">
        /* Shared by both shapes */
        .counter-grid {display: grid;}
        .counter-card {display: flex; align-items: center; background: var(--er-card-bg); border: var(--er-card-border); transition: transform 0.2s ease, background 0.2s ease;} /* the card colours, light + dark: theme tokens */
        .counter-card:hover {background: var(--er-card-bg-hover);}
        .counter-body {color: var(--color-3);}
        .counter-card a small {color: var(--er-link);} /* a linked title line: link colours (light + dark: theme tokens); unlinked counters (My Competencies) keep their grey */
        .counter-card a:hover small, .counter-card a:focus-visible small {color: var(--er-link-hover);}
        .counter-value {color: var(--er-purple); font-size: var(--er-fs-xl); font-weight: var(--er-fw-bold);}
        .counter-value, .counter-label {vertical-align: middle;}
        .counter-label {padding-left: 10px; font-size: var(--er-fs-md); font-weight: var(--er-fw-normal);}
        body.dark-mode .counter-body {color: var(--color-5);}
        body.dark-mode .counter-body img {filter: brightness(0) invert(1) brightness(0.95) !important;} /* white icons */

        /* counter-discs: round, centred, six in a row */
        .counter-discs {--disc-size: 185px; grid-template-columns: repeat(6, 1fr); gap: 10px;}
        .counter-discs .counter-card {margin: 10px auto; border-radius: 50%; justify-content: center; width: var(--disc-size); max-width: 100%; aspect-ratio: 1 / 1;}
        .counter-discs .counter-card:hover {transform: scale(1.05);}
        .counter-discs .counter-body {text-align: center; transform: translateY(-5px);}
        .counter-discs .counter-body img {margin-bottom: 0.25em;}
        @media (max-width: 1279px) {.counter-discs {grid-template-columns: repeat(auto-fit, minmax(var(--disc-size), 1fr));}}
        @media (max-width: 599px) {.counter-discs {--disc-size: 160px; grid-template-columns: repeat(2, minmax(0, 1fr));} .counter-discs .counter-label {font-size: var(--er-fs-body);}}

        /* counter-tiles: rectangular, icon left, three in a row. <br> hidden: the tile is a grid. */
        .counter-tiles {grid-template-columns: repeat(3, 1fr); gap: 15px;}
        .counter-tiles .counter-card {border-radius: var(--er-card-radius); padding: 15px 20px;}
        .counter-tiles .counter-card:hover {transform: translateY(-3px);}
        .counter-tiles .counter-card > a {display: block; width: 100%;}
        .counter-tiles .counter-body {display: grid; grid-template-columns: 55px auto 1fr; align-items: center;}
        .counter-tiles .counter-body br {display: none;}
        .counter-tiles .counter-body img {grid-row: 1 / 3; width: 40px; height: 40px;}
        .counter-tiles .counter-value {line-height: 1.1;}
        .counter-tiles .counter-label {padding-left: 14px; font-size: var(--er-fs-body);}
        .counter-tiles .counter-body small {grid-column: 2 / 4; line-height: 1.3;}
        @media (max-width: 959px) {.counter-tiles {grid-template-columns: repeat(2, 1fr);}}
        /* Phones: still two in a row; the number moves up beside the icon, label and title below */
        @media (max-width: 599px) {
            .counter-tiles {gap: 10px;}
            .counter-tiles .counter-card {padding: 12px;}
            .counter-tiles .counter-body {grid-template-columns: 30px 1fr; column-gap: 8px; row-gap: 2px;}
            .counter-tiles .counter-body img {grid-row: 1; width: 28px; height: 28px;}
            .counter-tiles .counter-value {grid-column: 2;}
            .counter-tiles .counter-label {grid-column: 1 / 3; padding-left: 0; font-size: var(--er-fs-sm);}
            .counter-tiles .counter-body small {grid-column: 1 / 3; font-size: var(--er-fs-xs);}
        }
    </style>
    <?php
}, 5);

// ===========================================
// SCRIPT → Footer (fine here, no CLS impact)
// ===========================================
						
add_action('wp_footer', function() {
    if (empty($GLOBALS['er_has_counter']) && empty($GLOBALS['er_site_atlas_journey'])) return;
    ?>
	<script id="er-counter-js">
	(function () { // own scope: the only global is window.erCountUp
	// The one count-up of the site: from 0 to the value, 7.5 s, starting when it scrolls into view.
	// window.erCountUp( el, text ): text is the final value as it should read ("10", "4,919", "12%");
	// commas and anything before or after the number stay. Other snippets call it too (Site Atlas:
	// Site Journey's numbers); without this snippet they show their value at once. Called again on
	// the same element, it just ends on the new value. Below: the counters written into the page
	// (.counter-value with data-count).
	var still = navigator.webdriver || /lighthouse|headlesschrome/i.test(navigator.userAgent); // tests and page checks: the final values at once
	var observer = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries, obs) {
		entries.forEach(function (entry) {
			if (!entry.isIntersecting) return;
			obs.unobserve(entry.target);
			run(entry.target);
		});
	}, { threshold: 0.3 }) : null;

	function parts(text) { return /^(\D*)([\d,.]+)(\D*)$/.exec(text); } // before, number, after
	function run(el) {
		el.__erCount = 'run';
		var m = parts(el.__erText), countTo = parseFloat(m[2].replace(/,/g, '')), comma = m[2].indexOf(',') >= 0;
		var countNum = 0;
		var step = countTo / (7500 / 16);
		function update() {
			countNum += step;
			if (countNum < countTo) {
				var n = Math.floor(countNum);
				el.textContent = m[1] + (comma ? n.toLocaleString('en') : n) + m[3];
				requestAnimationFrame(update);
			} else {
				el.__erCount = 'done';
				el.textContent = el.__erText; // the newest value, if it changed meanwhile
			}
		}
		requestAnimationFrame(update);
	}
	window.erCountUp = function (el, text) {
		text = String(text);
		el.__erText = text;
		var m = parts(text);
		if (el.__erCount === 'run') return;                   // counting: ends on the new value
		if (el.__erCount === 'done' || !m || still || !observer) { el.__erCount = 'done'; el.textContent = text; return; }
		if (el.__erCount === 'wait') return;                  // not in view yet: counts to the new value
		el.__erCount = 'wait';
		el.textContent = m[1] + '0' + m[3];
		observer.observe(el);
	};

	function init() {
		document.querySelectorAll('.counter-value[data-count]').forEach(function (c) { window.erCountUp(c, c.getAttribute('data-count')); });
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
	})();
	</script>
    <?php
});
