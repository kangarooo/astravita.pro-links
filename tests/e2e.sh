#!/usr/bin/env bash
# Link pages, end to end, against a local WordPress with BuddyPress (activity and groups on).
# Usage: tests/e2e.sh "<wp-cli command>" [site]
# Needs users anna, juris, zane (subscribers) and admin, password = name.
set -u
WP=$1; SITE=${2:-http://127.0.0.1:8897}; API=$SITE/wp-json/astravita/v1; D=$(mktemp -d); fails=0; n=0
check() { n=$((n+1)); if [ "$1" = "$2" ]; then echo "PASS $3"; else echo "FAIL $3 (got '$1', want '$2')"; fails=$((fails+1)); fi; }
has() { case "$1" in *"$2"*) echo yes;; *) echo no;; esac; }
j() { python3 -c "import sys,json
try: d=json.load(sys.stdin)
except Exception: d={}
print(eval(sys.argv[1]))" "$1"; }
ev() { $WP eval "$1" 2>/dev/null; }
login() { curl -s -c $D/$1 -b $D/$1 -o /dev/null "$SITE/wp-login.php"; curl -s -c $D/$1 -b $D/$1 -o /dev/null --data-urlencode log=$1 --data-urlencode pwd=$1 "$SITE/wp-login.php"
  curl -s -b $D/$1 "$SITE/links/" | grep -o '"nonce":"[a-f0-9]*"' | head -1 | cut -d'"' -f4 > $D/$1.n; }
as() { local u=$1 path=$2 data=$3; curl -s -b $D/$u -H "X-WP-Nonce: $(cat $D/$u.n)" -H 'Content-Type: application/json' -X "${4:-POST}" -d "$data" "$API/$path"; }
get() { curl -s "$SITE$1"; }
code() { curl -s -o /dev/null -w '%{http_code}' "$SITE$1"; }
seen() { curl -s -b $D/$1 "$SITE$2"; }
A='Mozilla/5.0 (X11; Linux) Firefox/140'
hit() { curl -s -A "${3:-$A}" -H 'Content-Type: application/json' -d "{\"link\":\"$2\"}" "$API/link-pages/$1/hit"; }

ev 'global $wpdb; foreach($wpdb->get_col("SELECT id FROM {$wpdb->prefix}avl_pages") as $i) AVL_Store::delete($i); $wpdb->query("DELETE FROM {$wpdb->prefix}avl_names"); delete_option("avl_settings"); $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE \"%transient%avl_%\""); wp_cache_flush();'
for u in admin anna juris zane; do login $u; done

# --- Making a page
check "$(curl -s -H 'Content-Type: application/json' -d '{"name":"guest"}' $API/link-pages | j "d.get('code')")" avl_login "guest cannot make a page"
r=$(as anna link-pages '{"name":"Jānis Bērziņš","title":"Jānis <b>x</b>","about":"Hello","kind":"person","look":"josta","on_profile":1,"status":"live","color":"#F0C06A","blocks":[
 {"type":"link","label":"My shop","url":"example.com/shop","star":1,"note":"Open now"},
 {"type":"icon","url":"https://www.instagram.com/janis"},
 {"type":"link","label":"Write","url":"janis@example.com"},
 {"type":"link","label":"Call","url":"+371 2000 0000"},
 {"type":"head","label":"Listen"},
 {"type":"embed","label":"Song","url":"https://youtu.be/dQw4w9WgXcQ"},
 {"type":"text","label":"line<script>alert(1)</script>"},
 {"type":"link","label":"Later","url":"https://later.example.org","from":"2099-01-01T10:00"},
 {"type":"link","label":"Over","url":"https://over.example.org","to":"2020-01-01T10:00"},
 {"type":"link","label":"","url":""}]}')
P=$(echo "$r" | j "d.get('id')")
check "$(echo "$r" | j "d.get('name')")" janis-berzins "Latvian letters become a simple address"
check "$(echo "$r" | j "len(d['blocks'])")" 9 "an empty row is dropped"
check "$(code /@janis-berzins/)" 200 "page opens at /@name"
check "$(code /@janis-berzins)" 200 "also without the last slash"
check "$(curl -s -o /dev/null -w '%{redirect_url}' "$SITE/@Janis-Berzins/")" "$SITE/@janis-berzins/" "capital letters lead to the same page"
check "$(code /@nobody-here/)" 404 "unknown name is 404"
h=$(get /@janis-berzins/)
check "$(has "$h" 'href="https://example.com/shop"')" yes "address without https works"
check "$(has "$h" 'href="mailto:janis@example.com"')" yes "email works"
check "$(has "$h" 'href="tel:+37120000000"')" yes "phone works"
check "$(has "$h" 'nofollow ugc noopener')" yes "links are marked as made by members"
check "$(has "$h" '<iframe')" no "no player is loaded before a click"
check "$(has "$h" 'alert(1)</script>')" no "script is not shown"
check "$(has "$h" 'later.example.org')" no "planned link is not shown yet"
check "$(has "$h" 'over.example.org')" no "ended link is gone"
check "$(curl -sI "$SITE/@janis-berzins/" | grep -ci '^set-cookie')" 0 "page sets no cookies"

# --- Names
name() { as "$1" link-pages "{\"name\":\"$2\",\"blocks\":[]}" | j "d.get('code') or d.get('name')"; }
check "$(name juris janis-berzins)" avl_name "taken name refused"
check "$(name juris anna)" avl_name "username of another member refused"
check "$(name juris swedbank)" avl_name "bank name refused"
check "$(name juris riga)" avl_name "city name refused"
check "$(name juris ab)" avl_name "too short name refused"
check "$(name juris juris)" juris "own username is allowed"
check "$(as admin link-pages '{"name":"riga","blocks":[]}' | j "d.get('name')")" riga "an editor can give a reserved name"

# --- Bad links
bad() { as juris link-pages "{\"name\":\"bad-link\",\"blocks\":[{\"type\":\"${2:-link}\",\"label\":\"x\",\"url\":\"$1\"}]}" | j "d.get('code')"; }
for u in 'javascript:alert(1)' 'JaVaScRiPt:alert(1)' 'data:text/html,x' 'https://bank.com@evil.example' 'http://127.0.0.1/' 'http://2130706433/' 'http://[::1]/' 'http://localhost/' 'https://a b.com' 'ftp://example.com' '//intranet' 'file:///etc/passwd'; do
  check "$(bad "$u")" avl_url "refused: $u"; done
check "$(bad 'https://example.com/video' embed)" avl_embed "embed of an unknown website refused"
ev 'update_option("avl_settings",["blocked"=>"bit.ly","max_pages"=>2]);'
check "$(bad 'https://bit.ly/abc')" avl_blocked "blocked website refused"
check "$(bad 'https://x.bit.ly/abc')" avl_blocked "and its subdomain"
check "$(as juris link-pages '{"name":"many","blocks":['"$(printf '{"type":"head","label":"x"},%.0s' $(seq 100))"'{"type":"head","label":"x"}]}' | j "d.get('code')")" avl_many "more than 100 rows refused"

ev 'delete_option("avl_settings");'
check "$(bad 'https://bit.ly/abc')" avl_short "short links refused by default"
ev 'update_option("avl_settings",["check_sites"=>1]);'
R=$(as juris link-pages '{"name":"bad-link","blocks":[{"type":"link"},{"type":"link","url":"example.com"},{"type":"link","url":"https://malware.testcategory.com/x"}]}')
check "$(echo "$R" | j "d.get('code')")" avl_danger "dangerous website refused (needs internet)"
check "$(echo "$R" | j "d['data']['row']")" 2 "and the right row is named"
ev 'update_option("avl_settings",["max_pages"=>2]);'

# --- Only my own
check "$(as juris link-pages/$P '{"name":"stolen","blocks":[]}' | j "d.get('code')")" avl_own "another member cannot change the page"
check "$(as juris link-pages/$P '{}' DELETE | j "d.get('code')")" avl_own "or delete it"
check "$(name juris second-page)" second-page "second page works"
check "$(name juris third-page)" avl_max "page limit works"
check "$(curl -s -b $D/anna -H 'Content-Type: application/json' -d '{"name":"hacked","blocks":[]}' $API/link-pages/$P | j "d.get('code')")" avl_login "a request without the secret key is refused"
ev 'update_option("avl_settings",["who_creates"=>"verified"]);'
check "$(name zane zane)" avl_may "unverified member refused when only verified may"
ev 'delete_option("avl_settings");'
got=$(for i in 1 2 3 4 5 6; do as zane link-pages '{"name":"race-name","blocks":[]}' & done; wait)
check "$(ev 'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}avl_pages WHERE name=\"race-name\"");')" 1 "six requests at once make one page"

# --- Numbers
L=$(echo "$r" | j "d['blocks'][0]['id']")
hit $P ''; hit $P ''; hit $P $L; hit $P deadbeef; hit $P '' 'Googlebot/2.1'
OLD=$(echo "$r" | j "json.dumps(d)")
r=$(as anna link-pages/$P "$(echo "$r" | j "json.dumps({**d,'share':1,'about':'Hello again'})")")
check "$(as anna link-pages/$P "$OLD" | j "d.get('code')")" avl_newer "an old window cannot overwrite newer changes"
r=$(echo "$r" | j "json.dumps({k:v for k,v in d.items() if k!='version'})")
check "$(echo "$r" | j "d['views']")" 2 "views counted, robots not"
check "$(echo "$r" | j "d['opened']")" 1 "opened link counted, unknown link not"
check "$(echo "$r" | j "d['blocks'][0]['id']")" "$L" "links keep their numbers after saving"

# --- Names that were used before
as juris link-pages/$(ev 'echo AVL_Store::by_name("juris")->id;') '{"name":"juris-new","status":"live","blocks":[]}' >/dev/null
check "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$SITE/@juris/")" "302 $SITE/@juris-new/" "old address leads to the new one"
check "$(name zane second-page)" avl_name "taken name refused"
for x in a1a b2b c3c d4d; do as juris link-pages/$(ev 'echo AVL_Store::of_user(get_user_by("login","juris")->ID)[1]->id;') "{\"name\":\"$x\",\"status\":\"live\",\"blocks\":[]}" >/dev/null; done
check "$(code /@second-page/) $(code /@a1a/)" "404 302" "the last three old names are kept, not more"
as juris link-pages/$(ev 'echo AVL_Store::by_name("d4d")->id;') '{}' DELETE >/dev/null
check "$(name zane d4d)" avl_name "name of a deleted page is not given to others"
check "$(name juris d4d)" d4d "but its owner can take it again"
ev 'global $wpdb; AVL_Store::delete(AVL_Store::by_name("d4d")->id); $wpdb->query("UPDATE {$wpdb->prefix}avl_names SET since=\"2020-01-01\" WHERE name=\"d4d\"");'
check "$(name zane d4d)" d4d "after 90 days it is free"

# --- Contact card
V=$(curl -s "$SITE/@janis-berzins/contact.vcf")
check "$(has "$V" 'TEL:+37120000000')$(has "$V" 'EMAIL:janis@example.com')" yesyes "contact card has the phone and email"
check "$(has "$h" 'contact.vcf')" yes "page offers it"
check "$(has "$(get /@juris-new/)" 'contact.vcf')" no "a page without contacts does not"

# --- A website that turned bad later
ev 'set_transient("avl_s_".md5("example.com"),"bad",60); update_option("avl_checked",0); do_action("avl_daily");'
check "$(has "$(get /@janis-berzins/)" 'example.com/shop')$(has "$(get /@janis-berzins/)" 'mailto:janis')" noyes "daily check hides only the dangerous link"
check "$(ev "echo AVL_Store::get($P)->reports;")" 1 "and tells the moderators"
ev "delete_transient('avl_s_'.md5('example.com')); global \$wpdb; \$wpdb->update(AVL_Store::table('pages'),['reports'=>0,'report_text'=>''],['id'=>$P]);"
as anna link-pages/$P "$(echo "$r" | j "json.dumps(d)")" >/dev/null

# --- BuddyPress
M=$(ev 'echo wp_make_link_relative(bp_members_get_user_url(get_user_by("login","anna")->ID));')
h=$(get "$M")
check "$(has "$h" "@janis-berzins")" yes "address is under the member's name"
h=$(get "${M}links/")
check "$(has "$h" 'https://example.com/shop')" yes "profile shows the links"
check "$(has "$h" 'mailto:janis@example.com')" yes "every kind of link"
check "$(has "$h" 'later.example.org')" no "but not planned ones"
feed() { ev 'global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->base_prefix}bp_activity WHERE type=\"avl_page\"");'; }
check "$(feed)" 1 "page is told about in the feed"
as anna link-pages/$P "$(echo "$r" | j "json.dumps({**d,'on_profile':0})")" >/dev/null
check "$(has "$(get "$M")" "@janis-berzins")" no "can be kept off the profile"
check "$(feed)" 0 "then it leaves the feed too"
check "$(code /@janis-berzins/)" 200 "but still opens by its address"
as anna link-pages/$P "$(echo "$r" | j "json.dumps({**d,'status':'draft'})")" >/dev/null
check "$(code /@janis-berzins/)" 404 "hidden page is 404"
as anna link-pages/$P "$(echo "$r" | j "json.dumps(d)")" >/dev/null

G=$(ev 'echo groups_create_group(["creator_id"=>get_user_by("login","anna")->ID,"name"=>"Choir","slug"=>"choir-".wp_rand(),"status"=>"public","enable_forum"=>0]);')
GU=$(ev "echo wp_make_link_relative(bp_get_group_url(groups_get_group($G)));")
check "$(has "$(get "$GU")" "${GU}links/")" no "group without pages has no Links tab"
check "$(as juris link-pages "{\"name\":\"choir-fake\",\"group_id\":$G,\"blocks\":[]}" | j "d.get('code')")" avl_group "only a group administrator can connect a page"
check "$(as anna link-pages "{\"name\":\"choir\",\"title\":\"Choir\",\"kind\":\"group\",\"group_id\":$G,\"status\":\"live\",\"blocks\":[{\"type\":\"link\",\"label\":\"Concerts\",\"url\":\"https://choir.example.com\"}]}" | j "d.get('name')")" choir "group administrator can"
check "$(has "$(get "${GU}links/")" 'https://choir.example.com')" yes "group shows its links"
check "$(has "$(get "$GU")" "${GU}links/")" yes "and has the Links tab"
ev "groups_edit_group_settings($G, 0, 'private');"
check "$(has "$(get "$GU")" "${GU}links/")$(has "$(get "${GU}links/")" 'choir.example.com')" nono "a private group does not show them to outsiders"
check "$(has "$(seen anna "$GU")" "${GU}links/")" yes "but to its members"

A2=$(ev 'echo get_user_by("login","anna")->ID;')
ev "groups_edit_group_settings($G, 0, 'public'); groups_join_group($G,1); \$m=new BP_Groups_Member(1,$G); \$m->promote('admin'); \$m=new BP_Groups_Member($A2,$G); \$m->demote();"
check "$(ev "echo count(AVL_Store::of_group($G));")" 0 "someone who no longer runs the group no longer shows pages in it"
ev "\$m=new BP_Groups_Member($A2,$G); \$m->promote('admin');"

# --- Moderation
check "$(curl -s -H 'Content-Type: application/json' -d '{"text":"This is a scam"}' $API/link-pages/$P/report | j "d.get('ok')")" True "visitor can report"
for i in 1 2 3 4; do curl -s -o /dev/null -H 'Content-Type: application/json' -d '{"text":"x"}' $API/link-pages/$P/report; done
check "$(curl -s -H 'Content-Type: application/json' -d '{"text":"x"}' $API/link-pages/$P/report | j "d.get('code')")" avl_slow "but not endlessly"
q=$(seen admin '/wp-admin/admin.php?page=avl-pages')
check "$(has "$q" 'This is a scam')" yes "editor sees the report"
check "$(echo "$q" | grep -c 'toplevel_page_astravita\b.*menu-top')" 1 "one AstraVita menu together with AstraVita Vote"
K=$(echo "$q" | grep -o 'name="_wpnonce" value="[a-f0-9]*"' | head -1 | grep -o '[a-f0-9]\{10\}')
curl -s -o /dev/null -b $D/admin -d "action=avl_act&_wpnonce=$K&id=$P&do=block" "$SITE/wp-admin/admin-post.php"
check "$(code /@janis-berzins/)" 404 "switched off page is 404"
as anna link-pages/$P "$(echo "$r" | j "json.dumps(d)")" >/dev/null
check "$(code /@janis-berzins/)" 404 "the member cannot switch it on again"
check "$(curl -s -o /dev/null -w '%{http_code}' -b $D/anna -d "action=avl_act&_wpnonce=$K&id=$P&do=live" "$SITE/wp-admin/admin-post.php")" 403 "and cannot use the editor's button"
curl -s -o /dev/null -b $D/admin -d "action=avl_act&_wpnonce=$K&id=$P&do=live" "$SITE/wp-admin/admin-post.php"
check "$(code /@janis-berzins/)" 200 "an editor can"

# --- Pictures
python3 - $D <<'PY'
import sys,zlib,struct
d=sys.argv[1]
def ch(t,b): return struct.pack('>I',len(b))+t+b+struct.pack('>I',zlib.crc32(t+b))
raw=b''.join(b'\0'+bytes([200,60,60])*60 for _ in range(40))
open(d+'/a.png','wb').write(b'\x89PNG\r\n\x1a\n'+ch(b'IHDR',struct.pack('>IIBBBBB',60,40,8,2,0,0,0))+ch(b'tEXt',b'Comment\0secret-place')+ch(b'IDAT',zlib.compress(raw))+ch(b'IEND',b''))
open(d+'/b.png','w').write('<?php echo 1;')
PY
up() { curl -s -b $D/$1 -H "X-WP-Nonce: $(cat $D/$1.n)" -F "picture=@$2" $API/link-pages/$P/picture; }
check "$(up anna $D/b.png | j "d.get('code')")" avl_picture "a file that is not a picture is refused"
check "$(up juris $D/a.png | j "d.get('code')")" avl_own "another member cannot change the picture"
check "$(up anna $D/a.png | j "d.get('has_pic')")" True "picture is saved"
F=$(ev "echo AVL_Store::picture_dir()[0].'/'.AVL_Store::get($P)->picture;")
check "$(python3 -c "import struct,sys;b=open('$F','rb').read();print(struct.unpack('>II',b[16:24]),b'secret' in b)")" "(40, 40) False" "square, hidden data dropped"

# --- Personal data
check "$(ev 'echo count(AVL_Privacy::export("anna@example.com")["data"]);')" 2 "personal data export has both pages"
ev 'require_once ABSPATH."wp-admin/includes/user.php"; $u=wp_insert_user(["user_login"=>"temp","user_pass"=>"temp","user_email"=>"temp@example.com"]); AVL_Store::save(["name"=>"temp-page","user_id"=>$u]); wp_delete_user($u);'
check "$(ev 'echo AVL_Store::by_name("temp-page") ? "left" : "gone";')" gone "deleting a member deletes the pages"
as anna link-pages/$P '{}' DELETE >/dev/null
check "$(code /@janis-berzins/) $(test -f "$F" && echo left || echo gone)" "404 gone" "deleted page and its picture are gone"

# --- Without BuddyPress
C=$(ev 'echo base64_encode(serialize(get_option("bp-active-components")));')
$WP plugin deactivate buddypress >/dev/null 2>&1
check "$(code /@choir/) $(code /links/)" "200 200" "works without BuddyPress"
$WP plugin activate buddypress >/dev/null 2>&1
ev "update_option('bp-active-components', unserialize(base64_decode('$C')));" # Switching on resets the components.
$WP rewrite flush >/dev/null 2>&1

echo; echo "$n checks, $fails failed"; exit $((fails>0))
