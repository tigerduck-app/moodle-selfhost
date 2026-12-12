# moodle-selfhost

A local Moodle test server for TigerDuck, set to the same version as NTUST's Moodle
(<https://moodle2.ntust.edu.tw>). We're students, not admins or testers on the school's
Moodle, so we can't create courses, users or test data there. A local server lets us test
the apps against a Moodle we control.

Nothing is installed yet. See [handoff.md](handoff.md) for the plan.

## NTUST Moodle version

Checked on **2026-12-13**:

| Field | Value |
|---|---|
| `release` | **4.5.15+ (Build: 20261030)** |
| `version` | `2024100715.02` |
| Git branch | `MOODLE_405_STABLE` |
| Newest 4.5 release | 4.5.17 (Build: 20261207). NTUST is about one month behind. |
| 4.5 support | LTS. General support ended 6 Oct 2025; security fixes until **4 Oct 2027**. |

How to read `2024100715.02`: `20241007` is the 4.5 branch date, `15` is the 15th 4.5 update
(4.5.15), and `.02` is the second weekly build after it. The `+` in the release name means
a weekly build.

Updates within 4.5 only fix bugs and security problems. Web service APIs don't change
between them. A move to 5.x would change things, so check the version again after each
school break, when NTUST usually upgrades.

### Other public facts about NTUST Moodle

These come from `tool_mobile_get_public_config`, which needs no login (see below), and
from the login page redirect:

- Login is **SSO only**, using the OpenID Connect plugin (`auth_oidc`) with the school's
  SSO server `ssoam2.ntust.edu.tw`.
- `typeoflogin = 3`: the Moodle app logs in through an embedded browser, using
  `/admin/tool/mobile/launch.php`, which hands back `moodlemobile://token=…`.
- `enablewebservices = 1` and `enablemobilewebservice = 1`.
- The theme is `moove`. The web server is nginx.
- The apps handle `mod_turnitintooltwo` notifications, so the site probably has the
  Turnitin plugin.

## How to check the version

### A. Browser only (major version)

Log in through the school's SSO. Then open the **"Moodle Docs for this page"** link in the
footer, or **"More help"** in any **?** help popup. The URL looks like
`https://docs.moodle.org/405/en/...`, where `405` = 4.5, `500` = 5.0 and `503` = 5.3.
Admins can hide these links.

### B. Exact version (needs a web service token)

Moodle includes `release` and `version` in `core_webservice_get_site_info` **only for
calls made with a web service token**. The no-login public config doesn't include them.
NTUST uses SSO, so `login/token.php` with a password doesn't work. Get a token the way the
Moodle app does:

1. In Chrome, open DevTools (⌘⌥I) and go to the **Console** tab.
2. In that same tab, go to:
   ```
   https://moodle2.ntust.edu.tw/admin/tool/mobile/launch.php?service=moodle_mobile_app&passport=12345&urlscheme=moodlemobile
   ```
3. Log in through SSO. Moodle then redirects to `moodlemobile://token=<base64>`, which the
   browser can't open, so the console shows
   `Failed to launch 'moodlemobile://token=…'`.
   If the Moodle app is installed and Chrome asks to open it, click Cancel. Then read the
   URL from Network → `launch.php` → `location` response header.
4. Decode the token. It's `md5(wwwroot+passport):::TOKEN[:::PRIVATETOKEN]`, and you need the
   middle part. Then call site info:
   ```bash
   TOKEN=$(printf '%s' 'PASTE_BASE64_HERE' | base64 -d | awk -F':::' '{print $2}')
   curl -s -X POST https://moodle2.ntust.edu.tw/webservice/rest/server.php \
     -d wstoken="$TOKEN" -d wsfunction=core_webservice_get_site_info -d moodlewsrestformat=json \
     | python3 -c 'import json,sys; d=json.load(sys.stdin); print(d.get("release")); print(d.get("version")); print(d.get("exception") or "")'
   ```
   Read only the top-level fields. The response also has a `functions` list, and each
   entry has its own `version`, so a plain `grep '"version"'` prints hundreds of lines.

**The token gives full access to your school account.** Don't commit it, paste it into
chats or issues, or put it in shell history. The third part, the private token, is even
more sensitive: it can create auto-login sessions.

### Public settings (no login)

```bash
curl -s -X POST -H 'Content-Type: application/json' \
  'https://moodle2.ntust.edu.tw/lib/ajax/service-nologin.php?info=tool_mobile_get_public_config' \
  --data '[{"index":0,"methodname":"tool_mobile_get_public_config","args":{}}]'
```

This returns site name, login type, identity providers and whether web services are on.
It doesn't return the version.

## Sources

- [Installing Moodle (5.3 docs)](https://docs.moodle.org/503/en/Installing_Moodle)
- [Moodle releases and support dates](https://moodledev.io/general/releases)
- [Moodle 5.3 release notes](https://moodledev.io/general/releases/5.3)
- [moodlehq/moodle-docker](https://github.com/moodlehq/moodle-docker)
- [moodlehq/moodle-php-apache](https://github.com/moodlehq/moodle-php-apache)
- Moodle 4.5 source: `admin/tool/mobile/launch.php`, `admin/tool/mobile/classes/api.php`,
  `admin/tool/mobile/classes/external.php`, `webservice/externallib.php`
  on [`MOODLE_405_STABLE`](https://github.com/moodle/moodle/tree/MOODLE_405_STABLE)
