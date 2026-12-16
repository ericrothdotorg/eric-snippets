<?php
// NOTE: When in mu-plugins, add: defined('ABSPATH') || exit;

// ======================================
// DEFINE OUTPUT PAGES
// ======================================

$counter_pages = [
    '179'    => 'ericroth.org',
    '100674' => 'My Competencies',
    '150120' => 'Meine Kompetenzen',
	'67784'  => 'This Site',
    '51969'  => 'Site Overview',
    '26874'  => 'Site Updates'
];

$counter_posts = [
    '163531' => 'Ten Laps Around The Sun'
];

// ===========================================
// STYLES → Head (critical, prevents CLS)
// ===========================================

add_action('wp_head', function() use ($counter_pages, $counter_posts) {
    if (!is_page($counter_pages) && !is_single(array_keys($counter_posts))) return;
    ?>
    <style id="er-counter-css">
		:root {--disc-size: 185px;}
        .counter-grid {display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px; justify-content: center;}
        .counter-grid .counter-card {margin: 10px auto; border-radius: 50%; display: flex; align-items: center; justify-content: center; width: var(--disc-size); max-width: 100%; aspect-ratio: 1 / 1; transition: transform 0.2s ease, background 0.2s ease;}
        .counter-card:hover {transform: scale(1.05); background: var(--er-card-bg-hover);} /* card colours, light + dark: theme tokens */
        .counter-card .counter-body {text-align: center; color: var(--color-3); transform: translateY(-5px);}
        .counter-body img {margin-bottom: 0.25em;}
        .counter-card a small {color: var(--er-link);} /* a linked title line: link colours (light + dark: theme tokens); unlinked counters (My Competencies) keep their grey */
        .counter-card a:hover small, .counter-card a:focus-visible small {color: var(--er-link-hover);}
        .counter-value {color: var(--er-purple); font-size: var(--er-fs-xl); font-weight: var(--er-fw-bold);}
        .counter-value, .counter-label {vertical-align: middle;}
        .counter-label {padding-left: 10px; font-size: var(--er-fs-md); font-weight: var(--er-fw-normal);}

        @media (max-width: 1279px) {.counter-grid {grid-template-columns: repeat(auto-fit, minmax(var(--disc-size), 1fr));}}
        @media (max-width: 599px) {:root {--disc-size: 160px;} .counter-grid {grid-template-columns: repeat(2, 1fr);} .counter-value {font-size: var(--er-fs-xl);} .counter-label {font-size: var(--er-fs-body);}}
        /* Posts with sidebar (single.html: post content inside a column): rectangular tiles instead of discs, at every width.
           Pages keep the discs above. Card look: Eric Companion CSS tokens (light + dark). <br> hidden: the tile is a grid. */
        .wp-block-column > .wp-block-post-content .counter-grid {grid-template-columns: repeat(3, 1fr); gap: 15px;}
        .wp-block-column > .wp-block-post-content .counter-card {margin: 0; width: auto; aspect-ratio: auto; border-radius: var(--er-card-radius); justify-content: flex-start; padding: 15px 20px;}
        .wp-block-column > .wp-block-post-content .counter-card:hover {transform: translateY(-3px);}
        .wp-block-column > .wp-block-post-content .counter-card > a {display: block; width: 100%;}
        .wp-block-column > .wp-block-post-content .counter-body {display: grid; grid-template-columns: 55px auto 1fr; column-gap: 0; align-items: center; text-align: left; transform: none;}
        .wp-block-column > .wp-block-post-content .counter-body br {display: none;}
        .wp-block-column > .wp-block-post-content .counter-body img {grid-row: 1 / 3; width: 40px; height: 40px; margin: 0;}
        .wp-block-column > .wp-block-post-content .counter-value {font-size: var(--er-fs-xl); line-height: 1.1;}
        .wp-block-column > .wp-block-post-content .counter-label {padding-left: 14px; font-size: var(--er-fs-body);}
        .wp-block-column > .wp-block-post-content .counter-body small {grid-column: 2 / 4; line-height: 1.3;}
        @media (max-width: 959px) {.wp-block-column > .wp-block-post-content .counter-grid {grid-template-columns: repeat(2, 1fr);}}
        @media (max-width: 599px) {.wp-block-column > .wp-block-post-content .counter-grid {grid-template-columns: 1fr;}}

        body.dark-mode .counter-card {border: var(--er-card-border); background: var(--er-card-bg);} /* dark mode: the disc gets the card look */
        body.dark-mode .counter-body {color: var(--color-5);}

        /* White Icons: Dark Mode */
        body.dark-mode .counter-body img {filter: brightness(0) invert(1) brightness(0.95) !important;}
    </style>
    <?php
}, 5);

// ===========================================
// SCRIPT → Footer (fine here, no CLS impact)
// ===========================================
						
add_action('wp_footer', function() use ($counter_pages, $counter_posts) {
    if (!is_page($counter_pages) && !is_single(array_keys($counter_posts))) return;
    ?>
	<script id="er-counter-js">
	(function () { // own scope: no global init()
	function init() {
		var counters = document.querySelectorAll('.counter-value');
		if (!counters.length) return;
		if (navigator.webdriver || /lighthouse|headlesschrome/i.test(navigator.userAgent)) {
			counters.forEach(function (c) { c.textContent = c.getAttribute('data-count'); });
			return;
		}
		
		var observer = new IntersectionObserver(function(entries, obs) {
			entries.forEach(function(entry) {
				if (!entry.isIntersecting) return;
				var counter = entry.target;
				obs.unobserve(counter);

				var countTo = parseFloat(counter.getAttribute('data-count'));
				var countNum = 0;
				var step = countTo / (7500 / 16);

				function update() {
					countNum += step;
					if (countNum < countTo) {
						counter.textContent = Math.floor(countNum);
						requestAnimationFrame(update);
					} else {
						counter.textContent = countTo;
					}
				}
				requestAnimationFrame(update);
			});
		}, { threshold: 0.3 });

		counters.forEach(function(c) { observer.observe(c); });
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
