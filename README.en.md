# moodle-selfhost

[繁體中文](README.md) | **English**

A local Moodle for testing TigerDuck (Android, iOS and the backend) against the same
Moodle version NTUST runs. One command sets it up and starts it in Docker, served over
HTTPS so the Moodle app login flow and auto-login work as they do on NTUST's site.

We're students on NTUST Moodle (<https://moodle2.ntust.edu.tw>), not admins, so we can't
create courses, users or test data there. Here we can.

> Development only. Don't put this on the internet. See [Security](#security).

## NTUST Moodle version

| | NTUST, checked 2026-12-13 | This server |
|---|---|---|
| `release` | 4.5.15+ (Build: 20261030) | the same |
| `version` | `2024100715.02` | the same |
| Branch | `MOODLE_405_STABLE` | commit `c0690bbc` ("weekly release 4.5.15+") |
| Login | SSO (`auth_oidc`), `typeoflogin=3` | Moodle's own login form, `typeoflogin=3` |

The pinned commits are in [`versions.env`](versions.env).
[docs/ntust-version.md](docs/ntust-version.md) has how the version was read, how to check it
again (NTUST usually upgrades during school breaks), and how to follow an upgrade here.

## Prerequisites

- Docker with Compose v2: Docker Desktop on macOS or Windows, Docker Engine on Linux.
  On Windows, use WSL2 and clone the repo inside the WSL file system (not `/mnt/c`).
- git, bash and curl. macOS's bash 3.2 is fine.
- About 4 GB of disk: the Moodle PHP image is about 2.5 GB, PostgreSQL 0.7 GB, the Moodle
  source 0.45 GB, plus small images for Caddy, Mailpit and OpenSSL.
- Free TCP port 8443 on 127.0.0.1 (change it in `moodle.env`). To sign in with the official
  Moodle app, use port 443: see [Troubleshooting](#troubleshooting).

Nothing gets installed on your machine: OpenSSL and certbot run in throwaway containers. (Only
`./moodle cert` uses this machine's `openssl`, if there is one, to read the served certificate.)

## Start

```bash
git clone --recurse-submodules git@github.com:tigerduck-app/moodle-selfhost.git
cd moodle-selfhost
./moodle up
```

The first run takes a few minutes. It:

1. creates `moodle.env` from [`moodle.env.example`](moodle.env.example);
2. fetches the `moodle-docker` submodule and Moodle at NTUST's commit (one commit deep);
3. writes `moodle-src/config.php` (moodle-docker's template plus HTTPS settings);
4. makes a local CA and an HTTPS certificate for `localhost`;
5. starts PostgreSQL, Apache with PHP 8.3, Mailpit and a Caddy HTTPS proxy;
6. installs Moodle with a random admin password, stored in `secrets/admin-password`;
7. turns on the settings the apps need, as on NTUST (below).

Then open <https://localhost:8443> and log in as `admin` with the password from
`secrets/admin-password`. Your browser warns about the certificate until you trust the
local CA: run `./moodle trust` and follow the steps for your system.

Later runs of `./moodle up` just start the containers. `./moodle status` shows the
address, login, certificate and device setup at any time.

### Settings applied after install

| Setting | Value | Why |
|---|---|---|
| `enablewebservices` | 1 | as on NTUST |
| `enablemobilewebservice` | 1 | as on NTUST; also enables the `moodle_mobile_app` service, the REST protocol and `webservice/rest:use` for users |
| `tool_mobile` `typeoflogin` | 3 | as on NTUST: the app logs in through an embedded browser and `launch.php` |
| `tool_mobile` `autologinmintimebetweenreq` | 60 | NTUST uses the default 360 s; shorter makes testing faster |
| `timezone` | Asia/Taipei | as on NTUST |
| `lang`, `autolang`, `langmenu` | zh_tw, 1, 1 | as on NTUST (its public config); the `zh_tw` pack comes from download.moodle.org. `TDMOODLE_LANGS` / `TDMOODLE_LANG` in `moodle.env` |
| `theme` | moove | as on NTUST; moove 4.5.2 is fetched into `moodle-src/theme/moove` at the commit in `versions.env`. `TDMOODLE_THEME=boost` for Moodle's default |

The language and theme rows are applied on every `./moodle up`, so a change in `moodle.env`
takes effect at the next start.

**Login differs from NTUST.** NTUST logs in through SSO (`auth_oidc` and the school's SSO
server). This server uses Moodle's own login form, so the apps' SSO automation doesn't
apply. App testing starts at the `launch.php` step: open
`https://localhost:8443/admin/tool/mobile/launch.php?service=moodle_mobile_app&passport=<n>&urlscheme=moodlemobile`,
log in with the form, and Moodle redirects to `moodlemobile://token=…` as on NTUST.

Test with **non-admin users**: Moodle leaves the private token out of the `launch.php`
redirect for site admins and refuses them auto-login keys. `./moodle seed` makes them (see
[Test data](#test-data)); you can also add users as `admin` in Site administration > Users >
Add a new user. `./moodle token <username>` prints a web service token for a user, for
backend or `curl` testing; `--private` adds the private token.

## Test data

```bash
./moodle seed          # users, terms, courses and activities; re-running replaces them
./moodle seed --check  # then check them through the apps' web service calls
```

The seed makes non-admin students, a TA and a teacher with NTUST-style names and ID numbers,
this term's courses plus shells, other terms and enrolment edge cases, and assignments,
forums, materials and grades in the states the apps branch on. Sign in as `b11307001`
(`B11307001 @ 王小明`) with the password in `secrets/seed-password`. Dates are relative to
the moment you seed. [docs/seed.md](docs/seed.md) lists every case, the options (`--me`,
`--term`, `--volume`, `--remove`) and what Moodle 4.5 actually returns for each.

## HTTPS

Moodle must run over HTTPS for the apps: `tool_mobile_get_autologin_key` throws
`httpsrequired` otherwise, and `launch.php` sends the private token only over HTTPS. A
Caddy proxy serves HTTPS on port 8443 and forwards to moodle-docker's Apache; Moodle runs
with `$CFG->sslproxy = true`.

Two certificate modes, set with `TDMOODLE_CERT_MODE` in `moodle.env`:

- **`local`** (default): a CA made on your machine signs a certificate for `localhost`,
  `127.0.0.1`, `::1`, `TDMOODLE_HOST` and any `TDMOODLE_CERT_EXTRA_NAMES`. Each device
  trusts the CA once (`./moodle trust`). The CA survives certificate renewals and
  `./moodle reset`. You can reuse an mkcert CA you already trust.
- **`certbot`**: a real Let's Encrypt certificate for a domain you own, such as
  `moodle.dev.example.com`, through a DNS-01 challenge. The DNS record can point at
  `127.0.0.1` or your LAN IP, and phones trust it with no setup. Run
  `./moodle cert certbot`.

Details, DNS plugins, renewal and caveats: [docs/https.md](docs/https.md).

## Devices

The site address (wwwroot) must be exactly the address the device opens: Moodle redirects
any other host name or port to it. The default `https://localhost:8443` works on:

| Where | How |
|---|---|
| Browser on this machine | open <https://localhost:8443> |
| iOS simulator | open <https://localhost:8443>: the simulator shares the Mac's network. Trust the CA: `./moodle trust ios --apply` |
| Android emulator | `adb -s emulator-5554 reverse tcp:8443 tcp:8443`, then open <https://localhost:8443>. Trust the CA: `./moodle trust android` |
| Android phone over USB | the same `adb reverse` with the phone's serial |
| iPhone, or Android over Wi-Fi | needs the LAN: see [docs/devices.md](docs/devices.md) |

A debug build of the Android app points at this server with one command, as a seed user:
`./moodle app android` (back to NTUST: `--clear`). It needs a school account signed in (a
switch to another site or token signs it out, so switch first, then sign in) and the seeded course numbers on the class
table; see
[docs/devices.md](docs/devices.md#android-debug-builds). The iOS app has no such switch yet
(tigerduck-app#1148).

## Commands

| Command | What it does |
|---|---|
| `./moodle up` | Set up (first run) and start. Safe to run again. |
| `./moodle down` | Stop and remove the containers. Data stays. |
| `./moodle reset [--yes]` | Delete the containers, database and Moodle files. Asks first unless `--yes`. Code, settings, certificates and the admin password stay. |
| `./moodle status` (or `info`) | Address, admin login, HTTPS mode and certificate, mail inbox, device setup. |
| `./moodle logs [service]` | Follow the logs of `proxy`, `webserver`, `db` or `mailpit`. |
| `./moodle shell` | Bash in the webserver container, in the Moodle folder. |
| `./moodle cron` | Run Moodle's scheduled tasks once (notifications need this). |
| `./moodle seed [--check] [--volume] [--me=ID] [--term=CODE] [--by-markers]` | Fill the site with test data (replaces an earlier seed); `--check` then checks it through the apps' web service calls; `--by-markers` removes by the seed's markers instead of its record (for an unrecorded earlier seed). See [docs/seed.md](docs/seed.md). |
| `./moodle seed --check-only \| --list \| --remove` | Check, list or remove the existing seed. |
| `./moodle app android [--user U] [--serial S] [--fdroid] [--without=F,...] [--no-launch] [--clear]` | Point a debug build of the Android app at this server as a seed user (default: the seed's main student, `b11307001` or your `--me` ID), with TLS verification off for this site in that debug build; wait for the app's log line that it took the site, then restart it (`--no-launch`: don't). `--clear` goes back to NTUST's Moodle. See [docs/devices.md](docs/devices.md). |
| `./moodle api-check [user]` | Check the site offers every Moodle function and page the apps and backend use, and that site info lists them for a seed student. See [docs/app-api.md](docs/app-api.md). |
| `./moodle token <username> [--private]` | Print a `moodle_mobile_app` web service token for a user; `--private` adds the private token (for auto-login). |
| `./moodle cert` | Show the HTTPS mode and certificate, and the SHA-256 fingerprint of the certificate the server serves now. |
| `./moodle cert local [--force]` | Switch to the local CA; `--force` reissues the certificate. |
| `./moodle cert certbot [--staging] [--dry-run] [--force] [--print]` | Get a Let's Encrypt certificate and switch to it. |
| `./moodle cert renew [--force] [--dry-run]` | Renew the certificate of the current mode. |
| `./moodle trust [macos\|linux\|android\|ios] [--apply] [--serial S]` | How to trust the local CA; `--apply` does it for an Android device or the booted iOS simulator. |
| `./moodle compose <args>` | `docker compose` with this project's files, e.g. `./moodle compose ps`. |

Caught email (password resets, notifications) shows up in Mailpit at
<https://localhost:8443/_/mail/>.

## Layout

```
moodle                  the CLI
versions.env            pinned Moodle commit and image tags
moodle.env.example      settings template; your copy is moodle.env (gitignored)
compose/tdmoodle.yml    compose override: Caddy proxy, named volumes
compose/Caddyfile       the HTTPS proxy
lib/config-block.php    what ./moodle adds to moodle-docker's config template
lib/local-cert.sh       makes the local CA and certificate (runs in an OpenSSL container)
php/                    PHP CLI helpers run inside the webserver container
php/seed.php, php/seed/ the test data seed and its check, by area
php/app-functions.php   the Moodle functions the apps call (api-check and the seed's check)
moodle-docker/          moodlehq/moodle-docker, a git submodule (never edited)
docs/                   HTTPS, devices, NTUST version, test data, roadmap
moodle-src/             Moodle source (gitignored, fetched by ./moodle up)
certs/ secrets/ .state/ certificates, admin and seed passwords, state (gitignored)
```

`./moodle` calls moodle-docker's own `bin/moodle-docker-compose` and adds
`-f compose/tdmoodle.yml`, so the submodule stays untouched. Docker objects are named
`tigerduck-moodle-*`: containers `tigerduck-moodle-{proxy,webserver,db,mailpit}-1`, volumes
`tigerduck-moodle_dbdata` and `tigerduck-moodle_moodledata`.

The source folder is `moodle-src/`, not `moodle/`, because the CLI is the file `moodle`.

## Troubleshooting

- **`port is already allocated`**: something else uses 8443. Set `TDMOODLE_HTTPS_PORT` in
  `moodle.env`, then `./moodle up`.
- **The browser redirects to another address, or loops**: you opened the site under a
  different name or port than the site address. Use the address from `./moodle status`,
  or change `TDMOODLE_HOST` / `TDMOODLE_HTTPS_PORT` and run `./moodle up` (it reissues the
  certificate and purges Moodle's caches).
- **Certificate warning**: trust the CA (`./moodle trust`). After changing
  `TDMOODLE_HOST` or `TDMOODLE_CERT_EXTRA_NAMES`, `./moodle up` reissues the certificate
  with the same CA. Android apps also need the debug network security config.
- **`httpsrequired` or no private token**: you're not on the `https://` site address, or
  the user is a site admin.
- **`apprequired` from `tool_mobile_get_autologin_key`**: the request lacks a Moodle app
  user agent (it must contain `MoodleMobile`).
- **`autologinkeygenerationlockout`**: one key per user per 60 seconds.
- **The official Moodle app's login page closes as soon as it opens, again and again**: the
  site address has a port. The Moodle app (5.x) strips `https://` from each page it opens and
  then reads `host:port/...` as an app link (scheme `host`), so it hands the page to the system
  browser and reopens `launch.php`. Serve the site on 443: set `TDMOODLE_HTTPS_PORT=443` in
  `moodle.env`, run `./moodle up`, and add the site in the app without a port. TigerDuck's own
  apps work on any port. With `localhost`, 443 needs `adb reverse tcp:443`, which a non-root
  Android device may refuse; a LAN name (docs/devices.md) needs no `adb reverse`. On Android
  the official app trusts only system CAs, so it needs a certbot certificate there; the local
  CA works on iOS once it is installed and fully trusted.
- **The install failed**: read `.state/install.log`. If it says the tables already exist,
  run `./moodle reset` and `./moodle up`.
- **`moodle-docker/` is empty**: you cloned without `--recurse-submodules`;
  `./moodle up` fetches it, or run `git submodule update --init`.
- **Logs**: `./moodle logs webserver` (Apache and PHP), `./moodle logs proxy` (Caddy).
- **Start over**: `./moodle reset --yes && ./moodle up`.

## Security

- **Development only.** moodle-docker uses a well-known database password
  (`moodle` / `m@0dl3ing`); the database isn't published to the host, but don't expose
  this setup to networks you don't trust.
- **Bound to 127.0.0.1 by default.** Only this machine can connect. If you set
  `TDMOODLE_BIND=0.0.0.0` for a phone on Wi-Fi, set it back to `127.0.0.1` and run
  `./moodle up` when you're done.
- **The admin password** is random, in `secrets/admin-password` (gitignored, mode 600). So is
  the seed users' shared password, in `secrets/seed-password`.
- **The local CA key** (`certs/local/ca/rootCA-key.pem`) can sign certificates every
  device that trusts the CA will accept. Keep it on your machine, never commit or share
  it, and remove the CA from devices you stop testing with.
- **Don't put NTUST data here**: no real tokens, users or responses from NTUST's Moodle.
- Moodle 4.5 gets security fixes until 4 Oct 2027. This server stays on NTUST's build on
  purpose, so it lacks fixes NTUST also lacks.
