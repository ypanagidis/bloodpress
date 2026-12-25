<?php
// Writes what stock WordPress does with a set of inputs, for blocks_tests.blood to compare with.
// It runs inside the reference site's container and only reads: posts and terms live in the object
// cache of this process. See golden.sh.
// usage: php golden.php parse|corpus|context|render-list|render NAME|css THEME|settings THEME|defs|shortcodes|php
$_SERVER['HTTP_HOST'] = '127.0.0.1:8472';
$_SERVER['REQUEST_URI'] = '/';
$what = $argv[1];
$arg = $argv[2] ?? '';
$theme = in_array($what, ['css', 'settings'], true) ? $arg : ('defs' === $what ? 'twentytwentyfour' : 'ipsum');
$pick = function () use ($theme) { return $theme; };
$GLOBALS['wp_filter'] = [
	'pre_option_stylesheet' => [10 => ['a' => ['function' => $pick, 'accepted_args' => 0]]],
	'pre_option_template' => [10 => ['b' => ['function' => $pick, 'accepted_args' => 0]]],
];
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/post.php';
$json = fn($x) => json_encode($x, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";

function dump_block($b) {
	$out = ($b['blockName'] ?? '') . '{';
	$i = 0;
	foreach ($b['innerContent'] as $c) $out .= is_string($c) ? 'S' . strlen($c) . ':' . $c : 'B' . dump_block($b['innerBlocks'][$i++]);
	return $out . '}';
}

$editor_post = <<<'HTML'
<!-- wp:heading -->
<h2 class="wp-block-heading">A <em>heading</em></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"backgroundColor":"accent-1"} -->
<p class="has-accent-1-background-color has-background">Quotes "double" 'single' &amp; é中😀 <strong>bold</strong></p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>one</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>two</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p>left</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:quote -->
<blockquote class="wp-block-quote"><!-- wp:paragraph -->
<p>right</p>
<!-- /wp:paragraph --></blockquote>
<!-- /wp:quote --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:code -->
<pre class="wp-block-code"><code>if ( a &lt; b ) {
	return '\\n';
}</code></pre>
<!-- /wp:code -->

<!-- wp:table -->
<figure class="wp-block-table"><table class="has-fixed-layout"><tbody><tr><td>1</td><td>2</td></tr></tbody></table></figure>
<!-- /wp:table -->

<!-- wp:latest-posts /-->

<!-- wp:shortcode -->
[gallery]
<!-- /wp:shortcode -->
HTML;

$parse = [
	'empty' => '',
	'html only' => "<p>hi</p>\n",
	'editor post' => $editor_post,
	'void' => '<!-- wp:latest-posts /-->',
	'void with attributes' => '<!-- wp:spacer {"height":"40px"} /-->',
	'namespaced' => '<!-- wp:acme-notes/article-summary {"postId":7,"nested":{"a":[1,2.5,true,null]}} /-->',
	'attribute strings with --> and }' => '<!-- wp:x/y {"a":"\u002d\u002d\u003e } /\u002d\u002d\u003e","b":"}"} -->in<!-- /wp:x/y -->',
	'raw --> in a string ends the comment' => '<!-- wp:x/y {"a":"--> } "} -->in<!-- /wp:x/y -->',
	'raw } in a string' => '<!-- wp:x/y {"a":"} -- }"} -->in<!-- /wp:x/y -->',
	'core prefix' => '<!-- wp:core/paragraph --><p>a</p><!-- /wp:core/paragraph -->',
	'html around' => 'before<!-- wp:a -->x<!-- /wp:a -->between<!-- wp:b /-->after',
	'html inside' => '<!-- wp:a -->1<!-- wp:b -->2<!-- wp:c /-->3<!-- /wp:b -->4<!-- wp:d /--><!-- /wp:a -->5',
	'unclosed' => 'x<!-- wp:a -->1<!-- wp:b -->2<!-- wp:c -->3',
	'unclosed after a sibling' => '<!-- wp:a -->1<!-- wp:b -->2<!-- /wp:b -->3<!-- wp:c -->4',
	'stray closer' => 'x<!-- /wp:a -->y<!-- wp:b /-->',
	'wrong closer' => '<!-- wp:a -->1<!-- /wp:b -->2',
	'invalid json' => '<!-- wp:a {"b":} -->1<!-- /wp:a -->',
	'lone surrogate' => '<!-- wp:a {"b":"\ud800"} /-->',
	'json without space after' => '<!-- wp:a {"b":1}-->1<!-- /wp:a -->',
	'json void without space after' => '<!-- wp:a {"b":1}/-->1',
	'no space before slash' => '<!-- wp:a/-->1',
	'no space at all' => '<!--wp:a --><!-- wp:a-->1',
	'capital name' => '<!-- wp:Abc /-->',
	'other comments' => '<!-- a --><!-- wp:more --><!--more--><!-- /wp:more --><!----><!-- wp:b /-->',
	'comment ending in --!>' => '<!-- wp:a --!>1<!-- wp:b /-->',
	'dashes before the end' => '<!-- wp:a ---->1<!-- wp:b /-->',
	'cut off' => '1<!-- wp:a {"b":1',
	'cut off prefix' => '<!-- wp:a /-->x<!-',
	'cut off name' => '<!-- wp:a /-->x<!-- wp:par',
	'junk after name' => '<!-- wp:a junk -->1<!-- wp:b /-->',
	'closer with json' => '<!-- wp:a -->1<!-- /wp:a {"x":1} -->2',
	'void closer' => '<!-- wp:a -->1<!-- /wp:a /-->2',
	'newlines' => "<!--\nwp:a\t{\n\"b\": 1\n}\n-->1<!-- /wp:a\n-->",
	'empty object' => '<!-- wp:a {} -->1<!-- /wp:a -->',
	'empty body' => '<!-- wp:a --><!-- /wp:a -->',
	'greek' => '<!-- wp:paragraph {"placeholder":"Κείμενο"} --><p>Καλημέρα</p><!-- /wp:paragraph -->τέλος',
	'escapes' => '<!-- wp:a {"b":"\u003cp\u003e \u0026 \u0022q\u0022 \u005c \n \u002d\u002d"} /-->',
];

function fake_post($id, $over) {
	$p = (object) array_merge([
		'ID' => $id, 'post_author' => '1', 'post_date' => '2026-12-24 18:55:26', 'post_date_gmt' => '2026-12-24 18:55:26',
		'post_content' => '', 'post_title' => '', 'post_excerpt' => '', 'post_status' => 'publish', 'comment_status' => 'open',
		'ping_status' => 'open', 'post_password' => '', 'post_name' => "p$id", 'to_ping' => '', 'pinged' => '',
		'post_modified' => '2026-12-25 08:00:00', 'post_modified_gmt' => '2026-12-25 08:00:00', 'post_content_filtered' => '',
		'post_parent' => 0, 'guid' => "http://127.0.0.1:8472/?p=$id", 'menu_order' => 0, 'post_type' => 'post',
		'post_mime_type' => '', 'comment_count' => '0', 'filter' => 'raw',
	], $over);
	wp_cache_set($id, $p, 'posts');
	wp_cache_set($id, [], 'post_meta');
	return new WP_Post($p);
}
function fake_term($id, $tax, $name, $slug, $count, $parent = 0) {
	$t = (object) ['term_id' => $id, 'name' => $name, 'slug' => $slug, 'term_group' => '0', 'term_taxonomy_id' => $id, 'taxonomy' => $tax, 'description' => '', 'parent' => $parent, 'count' => $count, 'filter' => 'raw'];
	wp_cache_set($id, $t, 'terms');
	return new WP_Term($t);
}
$long = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. ';
$terms = [fake_term(9101, 'category', 'News & more', 'news', 2), fake_term(9102, 'category', 'Sport', 'sport', 1), fake_term(9103, 'category', 'Football', 'football', 1, 9102), fake_term(9104, 'post_tag', 'One', 'one', 1), fake_term(9105, 'post_tag', 'Two', 'two', 1)];
$posts = [
	fake_post(900001, ['post_title' => 'Written in the editor, twice', 'post_name' => 'written-in-the-editor', 'post_excerpt' => 'short', 'post_content' => $editor_post]),
	fake_post(900002, ['post_title' => 'Second <em>post</em> &amp; more', 'post_name' => 'second', 'post_date' => '2026-01-05 07:08:09', 'post_date_gmt' => '2026-01-05 07:08:09', 'post_content' => "<!-- wp:paragraph -->\n<p>" . str_repeat($long, 9) . "</p>\n<!-- /wp:paragraph -->"]),
	fake_post(900003, ['post_title' => '', 'post_name' => 'untitled', 'post_date' => '2025-11-30 23:59:59', 'post_date_gmt' => '2025-11-30 23:59:59', 'post_content' => '<p>Classic</p>']),
];
wp_cache_set(900001, [9101, 9103], 'category_relationships');
wp_cache_set(900001, [9104, 9105], 'post_tag_relationships');
wp_cache_set(900001, [], 'post_format_relationships');
foreach ([900002, 900003] as $id) foreach (['category' => [9102], 'post_tag' => [], 'post_format' => []] as $tax => $ids) wp_cache_set($id, $ids, "{$tax}_relationships");
add_filter('posts_pre_query', function ($x, $q) use ($posts) {
	if (!in_array($q->get('post_type') ?: 'post', ['post', ['post']], true)) return [];
	$list = $posts;
	$n = (int) $q->get('posts_per_page');
	if ('title' === $q->get('orderby')) usort($list, fn($a, $b) => strcmp($a->post_title, $b->post_title));
	if ('asc' === strtolower($q->get('order'))) $list = array_reverse($list);
	$off = (int) $q->get('offset');
	$out = array_slice($list, $off, $n > 0 ? $n : null);
	$q->found_posts = count($posts); $q->max_num_pages = 1;
	return 'ids' === $q->get('fields') ? wp_list_pluck($out, 'ID') : $out;
}, 10, 2);
add_filter('terms_pre_query', function ($x, $q) use ($terms) {
	$tax = (array) $q->query_vars['taxonomy'];
	if (!array_intersect($tax, ['category', 'post_tag'])) return $x;
	$out = array_values(array_filter($terms, fn($t) => in_array($t->taxonomy, $tax, true)));
	if ('' !== $q->query_vars['parent']) $out = array_values(array_filter($out, fn($t) => $t->parent === (int) $q->query_vars['parent']));
	usort($out, fn($a, $b) => strcmp($a->name, $b->name));
	return $out;
}, 10, 2);

$p = fn($c, $a = '') => "<!-- wp:paragraph$a --><p>$c</p><!-- /wp:paragraph -->";
$render = [
	'editor post' => $editor_post,
	'freeform' => "<p>plain</p>\n",
	'unknown block' => '<!-- wp:acme/unknown {"a":1} --><div>kept</div><!-- /wp:acme/unknown -->',
	'heading without class' => '<!-- wp:heading {"level":3} --><h3>x</h3><!-- /wp:heading -->',
	'ordered list' => '<!-- wp:list {"ordered":true} --><ol class="a  b"><!-- wp:list-item --><li>x</li><!-- /wp:list-item --></ol><!-- /wp:list -->',
	'link color' => $p('a', ' {"style":{"elements":{"link":{"color":{"text":"var:preset|color|accent-1"},":hover":{"color":{"text":"#ff0000"}}}}},"textColor":"contrast"}') . $p('b', ' {"className":"x","style":{"elements":{"link":{"color":{"text":"#123456"}}}}}'),
	'group flow' => '<!-- wp:group {"layout":{"type":"default"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group constrained' => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group constrained sizes' => '<!-- wp:group {"layout":{"type":"constrained","contentSize":"500px","wideSize":"900px","justifyContent":"left"},"style":{"spacing":{"padding":{"right":"var:preset|spacing|40","left":"0"},"blockGap":"var:preset|spacing|50"}}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group flow gap' => '<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"default"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group flex' => '<!-- wp:group {"layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"space-between","verticalAlignment":"top"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group stack' => '<!-- wp:group {"style":{"spacing":{"blockGap":"12px"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"center"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group grid' => '<!-- wp:group {"layout":{"type":"grid","minimumColumnWidth":"14rem"}} --><div class="wp-block-group">' . $p('x') . '</div><!-- /wp:group -->',
	'group grid columns' => '<!-- wp:group {"style":{"spacing":{"blockGap":{"top":"1rem","left":"2rem"}}},"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":"10rem"}} --><div class="wp-block-group">' . $p('x', ' {"style":{"layout":{"columnSpan":2,"rowSpan":1}}}') . '</div><!-- /wp:group -->',
	'flex child' => '<!-- wp:group {"layout":{"type":"flex"}} --><div class="wp-block-group">' . $p('x', ' {"style":{"layout":{"selfStretch":"fixed","flexSize":"100px"}}}') . $p('y', ' {"style":{"layout":{"selfStretch":"fill","flexSize":null}}}') . '</div><!-- /wp:group -->',
	'columns gap' => '<!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|30","left":"var:preset|spacing|60"}}}} --><div class="wp-block-columns"><!-- wp:column {"width":"30%"} --><div class="wp-block-column" style="flex-basis:30%"></div><!-- /wp:column --></div><!-- /wp:columns -->',
	'buttons' => '<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/x">Go</a></div><!-- /wp:button --><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button"></a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
	'button width' => '<!-- wp:button {"style":{"dimensions":{"width":"50%"}}} --><div class="wp-block-button"><a class="wp-block-button__link">Go</a></div><!-- /wp:button -->',
	'image' => '<!-- wp:image {"id":5,"sizeSlug":"large"} --><figure class="wp-block-image size-large"><img src="/a.jpg" alt="" class="wp-image-5"/><figcaption class="wp-element-caption"></figcaption></figure><!-- /wp:image -->',
	'image empty' => '<!-- wp:image --><figure class="wp-block-image"><img alt=""/></figure><!-- /wp:image -->',
	'hidden block' => $p('x', ' {"metadata":{"blockVisibility":false}}') . $p('y'),
	'latest posts' => '<!-- wp:latest-posts /-->',
	'latest posts all' => '<!-- wp:latest-posts {"postsToShow":2,"displayPostContent":true,"excerptLength":20,"displayAuthor":true,"displayPostDate":true,"postLayout":"grid","columns":2,"align":"wide","className":"extra","backgroundColor":"accent-1","textColor":"base","fontSize":"large"} /-->',
	'latest posts full' => '<!-- wp:latest-posts {"postsToShow":2,"displayPostContent":true,"displayPostContentRadio":"full_post","order":"asc","orderBy":"date"} /-->',
	'latest posts styled' => '<!-- wp:latest-posts {"postsToShow":1,"style":{"color":{"text":"#111111","background":"#eeeeee"},"spacing":{"padding":{"top":"10px","bottom":"var:preset|spacing|30"},"margin":{"top":"1em"}},"typography":{"fontSize":"3rem","lineHeight":"1.2","letterSpacing":"1px","textTransform":"uppercase","fontWeight":"700"},"border":{"radius":"4px","width":"1px","style":"dashed","color":"#222222"},"dimensions":{"minHeight":"100px"},"elements":{"link":{"color":{"text":"#0000ff"}}}}} /-->',
	'latest posts borders' => '<!-- wp:latest-posts {"postsToShow":1,"borderColor":"contrast","gradient":"vivid-cyan-blue-to-vivid-purple","style":{"border":{"radius":{"topLeft":"1px","bottomRight":"2px"},"top":{"width":"3px","color":"var:preset|color|accent-1"}}}} /-->',
	'post title' => '<!-- wp:post-title /-->',
	'post title link' => '<!-- wp:post-title {"textAlign":"center","level":1,"isLink":true,"rel":"nofollow","linkTarget":"_blank","fontSize":"x-large"} /-->',
	'post title p' => '<!-- wp:post-title {"level":0} /-->',
	'post content' => '<!-- wp:post-content {"layout":{"type":"constrained"},"align":"full"} /-->',
	'post excerpt' => '<!-- wp:post-excerpt {"textAlign":"left"} /-->',
	'post excerpt more' => '<!-- wp:post-excerpt {"moreText":"Read \u003cb\u003eon\u003c/b\u003e","showMoreOnNewLine":false} /--><!-- wp:post-excerpt {"moreText":"More"} /-->',
	'post date' => '<!-- wp:post-date /-->',
	'post date link' => '<!-- wp:post-date {"format":"D, d M y H:i:s","isLink":true,"textAlign":"right"} /-->',
	'post date modified' => '<!-- wp:post-date {"displayType":"modified","format":"jS \\\\o\\\\f F Y, g:i a"} /-->',
	'post date datetime' => '<!-- wp:post-date {"datetime":"2020-02-29T10:20:30"} /-->',
	'post author' => '<!-- wp:post-author {"showAvatar":false,"byline":"By","textAlign":"center"} /-->',
	'post author link' => '<!-- wp:post-author {"showAvatar":false,"showBio":true,"isLink":true} /-->',
	'post author name' => '<!-- wp:post-author-name /--><!-- wp:post-author-name {"isLink":true,"linkTarget":"_blank","textAlign":"left"} /-->',
	'post terms' => '<!-- wp:post-terms {"term":"category"} /-->',
	'post terms tags' => '<!-- wp:post-terms {"term":"post_tag","separator":" | ","prefix":"Tags: ","suffix":".","textAlign":"center"} /-->',
	'site title' => '<!-- wp:site-title /-->',
	'site title plain' => '<!-- wp:site-title {"level":0,"isLink":false,"textAlign":"center"} /--><!-- wp:site-title {"level":3,"linkTarget":"_blank"} /-->',
	'site tagline' => '<!-- wp:site-tagline {"level":2,"textAlign":"right"} /--><!-- wp:site-tagline /-->',
	'site logo' => '<!-- wp:site-logo /-->',
	'read more' => '<!-- wp:read-more /--><!-- wp:read-more {"content":"Go \u003cem\u003eon\u003c/em\u003e","linkTarget":"_blank","justifyContent":"center"} /-->',
	'categories' => '<!-- wp:categories /-->',
	'categories hierarchy' => '<!-- wp:categories {"showHierarchy":true,"showPostCounts":true} /-->',
	'categories top' => '<!-- wp:categories {"showOnlyTopLevel":true,"showEmpty":true} /-->',
	'categories dropdown' => '<!-- wp:categories {"displayAsDropdown":true,"showLabel":false} /-->',
	'search' => '<!-- wp:search {"label":"Search","buttonText":"Search"} /-->',
	'search inside' => '<!-- wp:search {"label":"Find","showLabel":false,"placeholder":"Type \u0026 go","width":50,"widthUnit":"%","buttonText":"Go","buttonPosition":"button-inside","buttonUseIcon":true,"backgroundColor":"accent-1","style":{"border":{"radius":"5px","width":"2px"}}} /-->',
	'search no button' => '<!-- wp:search {"label":"Search","buttonPosition":"no-button","query":{"post_type":"page"},"style":{"color":{"text":"#111111"}}} /-->',
	'search expandable' => '<!-- wp:search {"label":"Search","buttonText":"Search","buttonPosition":"button-only"} /-->',
	'query' => '<!-- wp:query {"queryId":3,"query":{"perPage":2,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-date /--><!-- /wp:post-template --><!-- wp:query-no-results --><p>None</p><!-- /wp:query-no-results --></div><!-- /wp:query -->',
	'query grid' => '<!-- wp:query {"queryId":4,"query":{"perPage":3,"postType":"post"},"enhancedPagination":true} --><div class="wp-block-query"><!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->',
	'template part missing' => 'a<!-- wp:template-part {"slug":"nope"} /-->b',
	'template part' => '<!-- wp:template-part {"slug":"search-bar"} /-->',
	'template part tag' => '<!-- wp:template-part {"slug":"search-bar","tagName":"section","className":"x"} /-->',
	'navigation' => '<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:navigation-link {"label":"Home","url":"http://127.0.0.1:8472/","kind":"custom"} /--><!-- wp:navigation-link {"label":"A \u0026 B","url":"/x?a=1\u0026b=2","description":"desc","rel":"nofollow","opensInNewTab":true,"title":"t","className":"c"} /--><!-- /wp:navigation -->',
	'navigation overlay' => '<!-- wp:navigation {"textColor":"contrast","layout":{"type":"flex","justifyContent":"right"},"ariaLabel":"Main"} --><!-- wp:navigation-link {"label":"Home","url":"/","kind":"custom"} /--><!-- /wp:navigation -->',
	'breadcrumbs' => '<!-- wp:breadcrumbs /-->',
	'breadcrumbs options' => '<!-- wp:breadcrumbs {"separator":"\u003e","showCurrentItem":false,"showHomeItem":false} /-->',
	'comments' => '<!-- wp:comments --><div class="wp-block-comments"><p>c</p></div><!-- /wp:comments -->',
	'embed' => '<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} --><figure class="wp-block-embed is-type-video"><div class="wp-block-embed__wrapper">' . "\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ\n" . '</div></figure><!-- /wp:embed -->',
	'separator' => '<!-- wp:separator {"className":"is-style-wide"} --><hr class="wp-block-separator has-alpha-channel-opacity is-style-wide"/><!-- /wp:separator -->',
	'style variation' => '<!-- wp:code {"className":"is-style-evening"} --><pre class="wp-block-code is-style-evening"><code>x</code></pre><!-- /wp:code --><!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link">Go</a></div><!-- /wp:button -->',
	'navigation submenu' => '<!-- wp:navigation {"overlayMenu":"never","overlayTextColor":"base","overlayBackgroundColor":"contrast"} --><!-- wp:navigation-submenu {"label":"More","url":"/m"} --><!-- wp:navigation-link {"label":"In","url":"/i"} /--><!-- /wp:navigation-submenu --><!-- wp:site-title /--><!-- /wp:navigation -->',
	'background' => '<!-- wp:group {"style":{"background":{"backgroundImage":{"url":"https://a.b/c.png"},"backgroundSize":"contain"},"dimensions":{"aspectRatio":"16/9"}},"layout":{"type":"default"}} --><div class="wp-block-group">x</div><!-- /wp:group -->',
	'visibility by viewport' => $p('x', ' {"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}}'),
	'shortcode' => "<!-- wp:shortcode -->\nfirst\n\nsecond\nline\n<!-- /wp:shortcode -->",
	'social links' => '<!-- wp:group {"tagName":"main","style":{"position":{"type":"sticky","top":"0px"}},"layout":{"inherit":true}} --><main class="wp-block-group">' . $p('x') . '</main><!-- /wp:group -->',
];

switch ($what) {
	case 'parse':
		$out = [];
		foreach ($parse as $name => $doc) {
			$tree = parse_blocks($doc);
			$out[] = ['name' => $name, 'doc' => $doc, 'blocks' => $tree, 'serialized' => serialize_blocks($tree)];
		}
		echo $json($out);
		break;
	case 'corpus':
		$root = ABSPATH . 'wp-content/themes/';
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
			$path = $f->getPathname();
			if (preg_match('#/(templates|parts|patterns)/.*\.(html|php)$#', $path)) $files[] = substr($path, strlen($root));
		}
		sort($files, SORT_STRING);
		foreach ($files as $f) {
			$text = file_get_contents($root . $f);
			$tree = parse_blocks($text);
			echo md5(implode('', array_map('dump_block', $tree))), ' ', serialize_blocks($tree) === $text ? 'same' : 'changed', ' ', $f, "\n";
		}
		break;
	case 'context':
		$patterns = [];
		foreach (['ipsum/hidden-search-bar'] as $slug) $patterns[$slug] = WP_Block_Patterns_Registry::get_instance()->get_registered($slug)['content'];
		echo $json(['posts' => $posts, 'terms' => $terms, 'post_terms' => ['900001' => [9101, 9103, 9104, 9105], '900002' => [9102], '900003' => [9102]], 'patterns' => $patterns, 'name' => get_bloginfo('name'), 'description' => get_bloginfo('description'), 'home' => home_url()]);
		break;
	case 'render-list':
		echo implode("\n", array_keys($render)), "\n";
		break;
	case 'render':
		$post = $posts[0];
		setup_postdata($post);
		$html = do_blocks($render[$arg]);
		echo json_encode(['name' => $arg, 'doc' => $render[$arg], 'html' => $html, 'css' => wp_style_engine_get_stylesheet_from_context('block-supports', ['prettify' => false]), 'variations' => implode('', wp_styles()->get_data('block-style-variation-styles', 'after') ?: [])], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
		break;
	case 'css':
		echo wp_get_global_stylesheet();
		break;
	case 'settings':
		echo $json(wp_get_global_settings());
		break;
	case 'defs':
		echo json_encode(get_block_editor_server_block_settings(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
		break;
	case 'shortcodes':
		$cases = ['plain [nope a=1] text', '[[caption width="10"]x[/caption]]', '[caption id="attachment_6" align="alignleft" width="300"]<img src="/a.jpg" /> The <b>caption</b>[/caption]',
			'[caption width="100" caption="Given"]<a href="#"><img src="/a.jpg" /></a>[/caption]', '[caption]<img src="/a.jpg" /> no width[/caption]', '[gallery]', 'a [gallery ids="1,2"] b',
			'[audio src="https://example.org/a.mp3"]', '[audio mp3="https://example.org/a.mp3" ogg="https://example.org/a.ogg" loop="on" preload="auto"][/audio]', '[audio src="https://example.org/a.txt"]',
			'[video src="https://example.org/v.mp4" width="320" height="200" poster="https://example.org/p.jpg" autoplay="1"]', '[video mp4="https://example.org/v.mp4"]<track src="x.vtt">[/video]',
			'[video src="https://www.youtube.com/watch?v=dQw4w9WgXcQ"]', '<a title="[gallery]">x</a> [gallery', "[caption width=200]\n<img src='/a.jpg'> it&#8217;s[/caption]", '[wp_caption width="50" caption="x"]y[/wp_caption]', '<!-- [gallery] --> [audio]'];
		$out = [];
		foreach ($cases as $c) $out[] = ['in' => $c, 'out' => do_shortcode($c)];
		$atts = ['a="1" B=\'two\' c=three four "five six" \'seven\'', 'x = "sp aced"  y=1/2', 'bad="<b" ok="<b>"', "a=\u{a0}b nb", 'e="a\\"b"', ''];
		$list = [];
		foreach ($atts as $a) $list[] = ['in' => $a, 'out' => shortcode_parse_atts($a)];
		echo $json(['shortcodes' => $out, 'atts' => $list]);
		break;
	case 'php':
		$kebab = []; foreach (['accent-1', 'fooBar', 'FOOBar', 'XXLarge', '2xl', 'x-large', 'foo2Bar', 'a_b c', "it's", '1st2nd', 'Ελληνικά', 'vivid-cyan-blue-to-vivid-purple', 'sizeH1', '', 'a--b', 'contrast2'] as $s) $kebab[$s] = _wp_to_kebab_case($s);
		$css = []; foreach (['color:red;', 'color: red; behavior: url(x)', 'background:url(https://a.b/c.png)', 'background:url(javascript:alert(1))', 'width:calc(100% - (2px + 1px))', 'width:expression(alert(1))', 'color:var(--x, rgb(1,2,3))', 'color:rgb(1,2,3)', '--x:1px', 'background:linear-gradient(90deg,rgb(1,2,3) 0%,#fff 100%)', 'color:red}body{', 'margin:0 auto;;padding: 1px', 'nope'] as $s) $css[$s] = safecss_filter_attr($s);
		$autop = []; foreach (["a\n\nb\nc", "<p>x</p>\n\ny", "[gallery]", "\n[gallery]\n", "<div>a</div>\nb", "", "a<br>\nb"] as $s) $autop[$s] = wpautop($s);
		$words = []; foreach ([['a b c d', 2], ['a b', 5], ["<p>a  b</p>\n<p>c d</p>", 3]] as [$s, $n]) $words[] = [$s, $n, wp_trim_words($s, $n)];
		$text = []; foreach (['"double" \'single\'', "it's '90s", 'a -- b --- c ... d', '<a title="x\'y">"q"</a>', '<code>"raw"</code> "x"', '5\' 6"', '2x4', "rock 'n' roll", 'a & b &amp; c', 'end".', '("in")', "Written in the editor – \"test\""] as $s) $text[$s] = wptexturize($s);
		$ser = [[1, 2.5, 'a/b', true, null], ['type' => 'flex', 'n' => 3, 'x' => []], ['é' => 0.1, 'ß😀' => "q\"\\\n", 'f' => 1.0]];
		$out = []; foreach ($ser as $s) $out[] = ['value' => $s, 'json' => wp_json_encode($s)];
		echo $json(['kebab' => $kebab, 'css' => $css, 'autop' => $autop, 'words' => $words, 'texturize' => $text, 'json' => $out]);
		break;
}
