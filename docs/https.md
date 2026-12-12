# HTTPS

The apps need the test server on HTTPS:

- `tool_mobile_get_autologin_key` throws `httpsrequired` on an `http://` site
  (`admin/tool/mobile/classes/api.php`, `check_autologin_prerequisites`).
- `launch.php` adds the private token to `moodlemobile://token=…` only over HTTPS, and
  only for non-admins.
- The app checks `md5(wwwroot + passport)` in the redirect, so wwwroot must be exactly
  the address the app opened.

## How it's wired

```
device ──HTTPS──▶ 127.0.0.1:8443 ── Caddy (proxy) ──HTTP──▶ Apache + PHP (webserver) ──▶ PostgreSQL (db)
                                                                 └──▶ Mailpit (/_/mail/)
```

- `compose/tdmoodle.yml` adds the `proxy` service (image `caddy:2`) to moodle-docker's
  services and publishes only `TDMOODLE_BIND:TDMOODLE_HTTPS_PORT` → 443 in the container.
  moodle-docker's own HTTP port isn't published (`MOODLE_DOCKER_WEB_PORT=0`).
- `compose/Caddyfile` serves the certificate files that `./moodle` picks and forwards to
  `webserver:80`. Caddy passes the `Host` header through unchanged and sets
  `X-Forwarded-Proto: https`, `X-Forwarded-For` and `X-Forwarded-Host`.
- `moodle-src/config.php` sets `$CFG->sslproxy = true` and takes `$CFG->wwwroot` from
  `TDMOODLE_WWWROOT`, which `./moodle` builds from `moodle.env`:
  `https://TDMOODLE_HOST:TDMOODLE_HTTPS_PORT` (no port when it's 443).
- Moodle compares the request's host name and port with wwwroot and redirects anything
  else to wwwroot. Apache takes the port from the `Host` header, so `localhost:8443`
  reaches Moodle as port 8443 even though Apache listens on 80.

After you change `TDMOODLE_HOST`, the port or the mode, run `./moodle up`: it recreates
the containers that changed, reissues the local certificate if the names changed, and
purges Moodle's caches when wwwroot moved.

## Mode 1: local CA (`cert local`, the default)

`./moodle up` (or `./moodle cert local`) runs `lib/local-cert.sh` in the
`alpine/openssl` image. Nothing is installed on your machine.

- **The CA** (`certs/local/ca/rootCA.pem` and `rootCA-key.pem`) is made once: EC P-256,
  10 years, named "TigerDuck Moodle local CA <date> <random>". It's kept when the server
  certificate is reissued and by `./moodle reset`, so each device trusts it once.
- **The server certificate** (`certs/local/cert.pem`, `key.pem`) covers `localhost`,
  `127.0.0.1`, `::1`, `TDMOODLE_HOST` and `TDMOODLE_CERT_EXTRA_NAMES`. It lasts 397 days
  and follows Apple's rules (names in subjectAltName, `serverAuth`, SHA-256), which also
  satisfy Android and browsers. `./moodle up` reissues it when the names or the CA
  change, or in its last 30 days. `./moodle cert renew --force` reissues it now.
- **Already use mkcert?** Set `TDMOODLE_LOCAL_CA_DIR` to the output of `mkcert -CAROOT`.
  mkcert uses the same file names, so `./moodle` signs with that CA (read-only), which
  your machine may already trust. mkcert itself isn't needed.

Trust the CA on each device: `./moodle trust` prints the steps for macOS, Linux (and
WSL2), the Android emulator or a USB device, the iOS simulator and iPhones.
`./moodle trust android --apply --serial <serial>` runs `adb reverse` and pushes the CA;
`./moodle trust ios --apply` adds it to the booted simulator. macOS and Linux need
`sudo`, so `./moodle` only prints those commands for you to run.

### Apps and user CAs

- **Android**: since Android 7, apps don't trust user-installed CAs unless their network
  security config says so. Chrome does. Add a debug-only override to the app:

  ```xml
  <!-- res/xml/network_security_config.xml -->
  <network-security-config>
      <debug-overrides>
          <trust-anchors>
              <certificates src="user" />
          </trust-anchors>
      </debug-overrides>
  </network-security-config>
  ```

  `debug-overrides` applies only when `android:debuggable` is true, so release builds
  are unaffected. If the app pins certificates for the Moodle host, the debug build must
  skip pinning for the local host too.
- **iOS**: a CA added with `xcrun simctl keychain booted add-root-cert` is a trusted root
  on that simulator, for Safari and apps. On an iPhone, the CA must also be switched on
  under Settings > General > About > Certificate Trust Settings. Certificate pinning in
  the app has the same caveat as on Android.

## Mode 2: Let's Encrypt with certbot and DNS-01 (`cert certbot`)

For developers who own a domain. You get a real certificate for a name such as
`moodle.dev.example.com`, so phones need no CA. The name only has to exist in public DNS;
it can point at `127.0.0.1` or at your LAN IP, because a DNS-01 challenge never connects
to your machine.

### Setup

1. **DNS record.** At your DNS provider, create an `A` record:
   - `moodle.dev.example.com A 127.0.0.1` for this machine, the iOS simulator, and the
     Android emulator or USB devices with `adb reverse tcp:8443 tcp:8443`; or
   - `moodle.dev.example.com A 192.168.1.20` (your LAN IP) for phones on Wi-Fi. Then set
     `TDMOODLE_BIND=0.0.0.0`.

   On Cloudflare, set the record to *DNS only* (grey cloud). A proxied record answers
   with Cloudflare's addresses, not yours.
2. **API credentials** for certbot's DNS plugin, saved in `secrets/dns-credentials.ini`
   (gitignored; `chmod 600` it). For Cloudflare, make an API token with
   *Zone > DNS > Edit* for that zone only:
   ```ini
   dns_cloudflare_api_token = <token>
   ```
   Other providers: see the plugin's page on <https://eff-certbot.readthedocs.io>
   ("DNS Plugins"). For `route53` the file is an AWS shared credentials file
   (`[default]` with `aws_access_key_id` and `aws_secret_access_key`), because that
   plugin reads AWS's standard locations.
3. **`moodle.env`:**
   ```bash
   TDMOODLE_HOST=moodle.dev.example.com
   TDMOODLE_CERTBOT_DNS_PLUGIN=cloudflare
   TDMOODLE_CERTBOT_CREDENTIALS=secrets/dns-credentials.ini
   TDMOODLE_CERTBOT_EMAIL=you@example.com     # optional, for account notices
   ```
4. **Test against staging first** (no certificate saved, high rate limits):
   ```bash
   ./moodle cert certbot --dry-run
   ```
5. **Get the certificate and switch to it:**
   ```bash
   ./moodle cert certbot
   ```
   This sets `TDMOODLE_CERT_MODE=certbot` in `moodle.env` and, if the server is running,
   restarts it at `https://moodle.dev.example.com:8443`.

`TDMOODLE_CERTBOT_STAGING=1` (or `--staging`) keeps the certificate from Let's Encrypt's
staging service, which devices don't trust; use it while trying things out. To replace a
staging certificate with a real one, set it back to 0 and run
`./moodle cert certbot --force`.

### What runs

`./moodle cert certbot --print` shows the exact command without running it. For
Cloudflare it is:

```bash
docker run --rm --user <uid>:<gid> -e HOME=/tmp \
  -v <repo>/certs/letsencrypt:/etc/letsencrypt \
  -v <repo>/certs/certbot/lib:/var/lib/letsencrypt \
  -v <repo>/certs/certbot/log:/var/log/letsencrypt \
  -v <repo>/secrets/dns-credentials.ini:/secrets/dns-credentials:ro \
  certbot/dns-cloudflare:v5.11.0 certonly --non-interactive --agree-tos \
  --cert-name moodle.dev.example.com -d moodle.dev.example.com \
  --dns-cloudflare --keep-until-expiring \
  --dns-cloudflare-credentials /secrets/dns-credentials \
  --register-unsafely-without-email
```

Plugins (image `certbot/dns-<plugin>`): `cloudflare` (default), `digitalocean`,
`dnsimple`, `dnsmadeeasy`, `gehirn`, `google`, `linode`, `luadns`, `nsone`, `ovh`,
`rfc2136`, `route53`, `sakuracloud`. The image tag is `CERTBOT_TAG` in `versions.env`.
Certbot runs as your user, so the files in `certs/` stay yours on Linux too. Caddy reads
`certs/letsencrypt/live/<domain>/fullchain.pem` and `privkey.pem`.

### Renewal

Let's Encrypt certificates last 90 days. Run `./moodle cert renew` now and then (it
renews only in the last 30 days; `--force` renews now, `--dry-run` tests against
staging). It restarts the proxy when the server is running. `./moodle status` shows the
expiry date.

### Caveats

- **DNS rebinding protection.** Some routers, Pi-hole/dnsmasq setups and public resolvers
  drop DNS answers that point a public name at a private address (127.0.0.1, 10.x,
  172.16–31.x, 192.168.x). The name then doesn't resolve on that network. Check with
  `dig +short moodle.dev.example.com` (or `nslookup`) on the device's network. Fixes:
  allow the domain in the router or resolver (dnsmasq: `rebind-domain-ok=/example.com/`),
  use another DNS server, or use the local CA mode.
- **Your own DNS for the domain (split-horizon).** If your LAN or VPN (Tailscale split
  DNS, a home DNS server) answers for the parent domain itself, it returns `NXDOMAIN` for
  a name it doesn't know, even though public DNS has it. `dig +short <name>` prints
  nothing while `dig +short @1.1.1.1 <name>` prints the address; `scutil --dns` on macOS
  shows which server answers for the domain. Add the same record to that DNS server.
  For this Mac alone, a line in `/etc/hosts` also works. The certificate isn't affected:
  DNS-01 only uses public DNS.
- **Android emulator and `127.0.0.1`.** A name pointing at 127.0.0.1 reaches the
  emulator itself, so `adb reverse tcp:8443 tcp:8443` is still needed.
- **The domain is public.** The name appears in Certificate Transparency logs. Don't
  use a name that reveals anything private.
- **Credentials.** The DNS API token can change your DNS. Scope it to one zone and keep
  it out of git (`secrets/` is gitignored).

### Tested so far

On 2026-12-13, with a real Cloudflare zone (macOS, OrbStack): `--dry-run`, a real
certificate (chain YE1 → Root YE → ISRG Root X2), Caddy serving it on
`TDMOODLE_BIND=0.0.0.0` (HTTP 200 and a verified chain through the LAN IP, also with
macOS's own trust store), the switch from local mode (wwwroot moved and caches purged),
and `renew --dry-run`.

Local CA on the iOS simulator (2026-12-13, iOS 27.2): `xcrun simctl keychain booted
add-root-cert certs/local/ca/rootCA.pem`, the command `./moodle trust ios --apply` runs;
Safari then opened a page served with `certs/local/cert.pem` with no warning.

### Troubleshooting

- **`Incorrect TXT record "…" found at _acme-challenge.<name>`** right after another
  run: Let's Encrypt still has the previous run's challenge cached (the plugin's TXT
  records live for 120 seconds). Wait two minutes and run it again.
- **`No TXT record found`**: the zone isn't at this DNS provider, or the record needs
  longer to spread. Set `TDMOODLE_CERTBOT_PROPAGATION_SECONDS` (for example `60`).
