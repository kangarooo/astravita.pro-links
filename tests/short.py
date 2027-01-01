"""
astravita.pro/username. python3 tests/short.py "<wp-cli>" http://127.0.0.1:8899 — only on a throw-away site with BuddyPress, members anna and peter (password = name) and a page /needs/.
"""
import subprocess, sys
from playwright.sync_api import sync_playwright
WP, U = sys.argv[1], sys.argv[2].rstrip('/'); bad = []
def ok(what, cond, got=''):
    print('ok  ' if cond else 'FAIL', what, '' if cond else repr(got)[:500]); bad.append(what) if not cond else None
def wp(c): return subprocess.run([WP, 'eval', c], capture_output=True, text=True).stdout.strip()
wp('if(!username_exists("needs")) wp_create_user("needs","needs","needs@example.com");')
ok('the test server is like a real one (no PATH_INFO)', subprocess.run(['curl', '-s', '--noproxy', '127.0.0.1', '-o', '/dev/null', '-w', '%{num_redirects}', '-L', '--max-redirs', '5', U + '/anna/'], capture_output=True, text=True).stdout == '0')
with sync_playwright() as p:
    g = p.chromium.launch().new_page(); g.goto(U + '/wp-login.php'); g.fill('#user_login', 'anna'); g.fill('#user_pass', 'anna'); g.click('#wp-submit'); g.wait_for_load_state('load')
    go = lambda a: (g.goto(U + a), g.url.replace(U, ''))[1]
    ok('short address', go('/anna/') == '/anna/' and g.locator('body.bp-user').count() == 1, g.url)
    for a in ('profile/', 'profile/edit/', 'friends/', 'friends/requests/', 'messages/', 'messages/compose/', 'notifications/', 'settings/', 'activity/mentions/', 'groups/'): r = g.goto(U + '/anna/' + a); ok('/anna/' + a, r.status == 200 and '/members/' not in g.url, (r.status, g.url))
    ok('old address leads there, with its question', go('/members/peter/profile/?x=1') == '/peter/profile/?x=1', g.url)
    links = g.evaluate("[...document.querySelectorAll('a')].map(a=>a.href).filter(h=>/\\/members\\/(anna|peter)\\//.test(h))"); ok('no old addresses on the page', not links, links[:5])
    g.goto(U + '/anna/profile/edit/'); f = g.locator('#profile-edit-form input[type=text]').first; f.fill('Anna'); g.locator('#profile-group-edit-submit').click(); g.wait_for_load_state('load'); ok('saving the profile works', 'saved' in g.inner_text('body').lower() and '/anna/' in g.url, g.url)
    ok('a page comes before a member', go('/needs/') == '/needs/' and g.locator('body.bp-user').count() == 0); ok('that member keeps the long one', go('/members/needs/') == '/members/needs/' and g.locator('body.bp-user').count() == 1, g.url)
    def lists(a):
        g.goto(U + a); g.wait_for_timeout(2500); return g.evaluate("[...document.querySelectorAll('[data-bp-list] [data-bp-item-id],[data-bp-list] [data-bp-activity-id]')].map(e=>e.dataset.bpItemId||e.dataset.bpActivityId)")
    g.goto(U + '/anna/notifications/'); g.wait_for_timeout(2500); ok('notifications load', 'Please wait' not in g.inner_text('#buddypress'), g.inner_text('#buddypress')[-200:])
    import json
    fr = json.loads(wp('echo json_encode(array_map("strval",friends_get_friend_user_ids(get_user_by("slug","peter")->ID)));') or '[]'); got = lists('/peter/friends/'); ok('friends of a profile: only friends', sorted(got) == sorted(fr), (got, fr))
    mine = wp('$a=bp_activity_get(["filter"=>["user_id"=>get_user_by("slug","peter")->ID],"per_page"=>100,"display_comments"=>false,"show_hidden"=>true]); echo json_encode(array_map(fn($x)=>(string)$x->id,$a["activities"]));'); got = lists('/peter/'); ok('activity of a profile: only theirs', got and set(got) <= set(json.loads(mine)), (got, mine))
    ok('nobody there', g.goto(U + '/nobody-here/').status == 404)
ok('nobody can register the name of an address', wp('echo in_array("voice",apply_filters("illegal_user_logins",[]),true)&&!in_array("anna",apply_filters("illegal_user_logins",[]),true)?1:0;') == '1')
wp('add_filter("avl_short_names","__return_false");'); ok('switched off: as before', wp('add_filter("avl_short_names","__return_false"); echo bp_members_get_user_url(get_user_by("slug","anna")->ID);').endswith('/members/anna/'))
print('\nFAILED: ' + ', '.join(bad) if bad else '\nall ok')
