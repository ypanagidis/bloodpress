#!/bin/bash
# Uses a WordPress site the way people do, so that it runs a wide range of queries.
# usage: tools/exercise-site.sh SITE_URL USER PASSWORD
set -u
site=$1
work=$(mktemp -d "${TMPDIR:-/tmp}/bloodpress-exercise.XXXXXX")
trap 'rm -r "$work"' EXIT
jar=$work/cookies

curl -sS -o /dev/null -c "$jar" "$site/wp-login.php"
curl -sS -o /dev/null -b "$jar" -c "$jar" "$site/wp-login.php" \
  --data-urlencode "log=$2" --data-urlencode "pwd=$3" --data-urlencode "testcookie=1"
nonce=$(curl -sS -b "$jar" "$site/wp-admin/admin-ajax.php?action=rest-nonce")
[ "${#nonce}" -eq 10 ] || { echo "login failed" >&2; exit 1; }

# rest METHOD ROUTE [JSON]. The plain ?rest_route form works without pretty permalinks.
rest() {
  local method=$1 route=$2
  shift 2
  curl -sS -g -b "$jar" -X "$method" -H "X-WP-Nonce: $nonce" -H 'Content-Type: application/json' \
    ${1:+--data "$1"} -w '\n%{http_code} '"$method $route"'\n' "$site/index.php?rest_route=$route"
}
id_of() { sed -n '1s/^{"id":\([0-9]*\).*/\1/p'; }

{
  category=$(rest POST /wp/v2/categories '{"name":"Travel","description":"Trips & \"notes\""}' | tee -a "$work/log" | id_of)
  tag=$(rest POST /wp/v2/tags '{"name":"été"}' | tee -a "$work/log" | id_of)
  page=$(rest POST /wp/v2/pages '{"title":"About us","content":"<!-- wp:paragraph --><p>Hi</p><!-- /wp:paragraph -->","status":"publish"}' | tee -a "$work/log" | id_of)
  rest POST /wp/v2/pages "{\"title\":\"Team\",\"status\":\"publish\",\"parent\":$page,\"menu_order\":2}"
  for n in 1 2 3 4 5 6; do
    rest POST /wp/v2/posts "{\"title\":\"It's post $n \\\\ 100%_\",\"content\":\"Body $n with 'quotes' and émoji 🎉\",\"status\":\"publish\",\"date\":\"2026-0$n-15T10:00:00\",\"categories\":[$category],\"tags\":[$tag]}"
  done
  post=$(rest POST /wp/v2/posts '{"title":"Draft","status":"draft"}' | tee -a "$work/log" | id_of)
  rest POST "/wp/v2/posts/$post" '{"title":"Draft, edited","content":"Second version","sticky":true,"status":"publish"}'
  rest POST "/wp/v2/posts/$post" '{"content":"Third version"}'
  comment=$(rest POST /wp/v2/comments "{\"post\":$post,\"content\":\"First!\"}" | tee -a "$work/log" | id_of)
  rest POST /wp/v2/comments "{\"post\":$post,\"parent\":$comment,\"content\":\"A reply\"}"
  user=$(rest POST /wp/v2/users '{"username":"writer","email":"writer@example.com","password":"reference-writer","roles":["author"]}' | tee -a "$work/log" | id_of)
  rest POST /wp/v2/settings '{"title":"Reference site","posts_per_page":3}'
  rest DELETE "/wp/v2/comments/$comment"
} >> "$work/log" 2>&1

# Reads can run side by side.
urls=$work/urls
{
  for screen in index edit 'edit.php?post_type=page' 'edit.php?s=post&orderby=title&order=asc' "edit.php?m=202603&cat=$category" \
    'edit.php?post_status=draft' post-new "post.php?post=$post&action=edit" 'post-new.php?post_type=page' upload media-new edit-comments \
    'edit-comments.php?comment_status=spam' 'edit-tags.php?taxonomy=category' 'edit-tags.php?taxonomy=post_tag&s=t' \
    themes site-editor nav-menus widgets plugins plugin-install users 'users.php?role=author&orderby=email' user-new profile "user-edit.php?user_id=$user" \
    tools import export site-health 'site-health.php?tab=debug' export-personal-data erase-personal-data update-core \
    options-general options-writing options-reading options-discussion options-media options-permalink options-privacy options; do
    case $screen in *.php*) echo "$site/wp-admin/$screen" ;; *) echo "$site/wp-admin/$screen.php" ;; esac
  done
  for path in '' '?paged=2' "?p=$post" "?page_id=$page" "?cat=$category" '?tag=ete' '?author=1' '?m=202604' '?year=2026&monthnum=5&day=15' '?s=post' \
    '?s=%22post%203%22+quotes' '?s=nothing-matches' '?feed=rss2' '?feed=comments-rss2' '?sitemap=index' '?p=999999' '?orderby=rand' '?orderby=comment_count&order=ASC'; do
    echo "$site/$path"
  done
  for route in / /wp/v2/posts '/wp/v2/posts&per_page=2&page=2&orderby=title&order=asc' '/wp/v2/posts&search=post&_embed=1' "/wp/v2/posts&categories=$category&tags_exclude[]=$tag" \
    '/wp/v2/posts&after=2026-02-01T00:00:00&before=2026-05-01T00:00:00' '/wp/v2/posts&orderby=include&include[]=5&include[]=4' "/wp/v2/posts/$post/revisions" "/wp/v2/posts/$post&context=edit" \
    '/wp/v2/pages&orderby=menu_order' /wp/v2/media '/wp/v2/comments&orderby=date' '/wp/v2/categories&orderby=count&order=desc&hide_empty=true' '/wp/v2/tags&search=ETE' \
    '/wp/v2/users&context=edit&search=writ' /wp/v2/users/me /wp/v2/types /wp/v2/statuses /wp/v2/taxonomies /wp/v2/settings /wp/v2/themes /wp/v2/plugins '/wp/v2/search&search=post' \
    /wp/v2/block-types /wp/v2/templates /wp/v2/template-parts /wp/v2/blocks /wp/v2/navigation /wp/v2/menus /wp/v2/global-styles/themes/twentytwentyfive /wp/v2/block-patterns/patterns /wp-site-health/v1/directory-sizes; do
    echo "$site/index.php?rest_route=$route"
  done
} > "$urls"
export jar nonce
xargs -d '\n' -P 12 -I{} sh -c 'curl -sS -g --max-time 40 -o /dev/null -b "$jar" -H "X-WP-Nonce: $nonce" -w "%{http_code} GET %{url}\n" "$1"' _ {} < "$urls" >> "$work/log" 2>&1

rest DELETE "/wp/v2/posts/$post&force=true" >> "$work/log" 2>&1
rest DELETE "/wp/v2/users/$user&force=true&reassign=1" >> "$work/log" 2>&1
rest DELETE "/wp/v2/categories/$category&force=true" >> "$work/log" 2>&1

echo "requests by status:"
grep -oE '^[0-9]{3} (GET|POST|DELETE) ' "$work/log" | sort | uniq -c
echo "not 2xx:"
grep -E '^[01345][0-9]{2} (GET|POST|DELETE) ' "$work/log" | sed "s|$site||"
