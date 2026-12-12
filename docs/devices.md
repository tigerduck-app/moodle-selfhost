# Devices and apps

Moodle redirects every request whose host name or port differs from its site address
(wwwroot) to that address, and the app checks `md5(wwwroot + passport)` after login. So a
device must open exactly the address `./moodle status` shows, and the HTTPS certificate
must cover that host name. Pick the address by where the device is:

| Device | Site address | Steps |
|---|---|---|
| Browser on this machine | `https://localhost:8443` (default) | trust the CA (`./moodle trust macos` or `linux`) |
| iOS simulator | `https://localhost:8443` | `./moodle trust ios --apply` |
| Android emulator | `https://localhost:8443` | `./moodle trust android --apply --serial emulator-5554`, then install the CA in Settings |
| Android phone on USB | `https://localhost:8443` | the same, with the phone's serial |
| iPhone, or Android on Wi-Fi | `https://<LAN IP>:8443` or a certbot domain | see [LAN devices](#lan-devices) |

## Android emulator or USB device

`adb reverse` makes `localhost:8443` on the device reach `localhost:8443` on this
machine, so the default address works unchanged:

```bash
adb -s emulator-5554 reverse tcp:8443 tcp:8443
```

The forward lasts until the device or the adb server restarts. `10.0.2.2` (the
emulator's alias for the host) also reaches the server, but Moodle would redirect it to
`localhost`, so use `adb reverse`.

Trust the CA (local mode only):

1. `./moodle trust android --apply --serial emulator-5554` runs the `adb reverse` above
   and pushes the CA to `/sdcard/Download/tdmoodle-local-ca.crt`. With more than one
   device attached it needs `--serial` (or `ANDROID_SERIAL`).
2. On the device: Settings > Security & privacy > More security & privacy >
   Encryption & credentials > Install a certificate > CA certificate > Install anyway,
   and pick `tdmoodle-local-ca.crt` (in Downloads, or under "This week"). Check it under
   Trusted credentials > User. Menu names vary by Android version.

Chrome then opens `https://localhost:8443` without a warning. Apps also need the debug
network security config from [https.md](https.md#apps-and-user-cas).

## iOS simulator

The simulator shares the Mac's network, so `https://localhost:8443` works as is.
Trust the CA once per simulator:

```bash
./moodle trust ios --apply     # xcrun simctl keychain booted add-root-cert <CA>
```

## LAN devices

An iPhone, or an Android phone without USB, reaches the server over Wi-Fi:

1. Find this machine's LAN IP, e.g. `ipconfig getifaddr en0` on macOS.
2. In `moodle.env`:
   ```bash
   TDMOODLE_HOST=192.168.1.20     # the LAN IP, or a name that resolves to it
   TDMOODLE_BIND=0.0.0.0          # listen on the LAN, not just this machine
   ```
3. `./moodle up`. The local certificate is reissued to include the new host; the site
   moves to `https://192.168.1.20:8443` and Moodle's caches are purged.
4. Trust the CA on the phone (`./moodle trust` shows how), or use a certbot domain that
   points at the LAN IP instead ([https.md](https.md#mode-2-lets-encrypt-with-certbot-and-dns-01-cert-certbot)).
5. When you're done, set `TDMOODLE_BIND=127.0.0.1` (and `TDMOODLE_HOST=localhost`) and run
   `./moodle up` again.

While `TDMOODLE_HOST` is the LAN IP, `localhost` redirects there too, so the emulator and
simulator need the LAN address as well (they can reach it). A firewall on this machine
may have to allow incoming connections for Docker.

## Pointing the apps at this server

The NTUST address is hard-coded in the apps, so each app needs a **debug-only** base-URL
override (not built yet; see [roadmap.md](roadmap.md)). Once it exists, test from the
`launch.php` step on: this server has Moodle's own login form instead of NTUST's SSO.

1. The app opens
   `<wwwroot>/admin/tool/mobile/launch.php?service=moodle_mobile_app&passport=<n>&urlscheme=moodlemobile`
   in its embedded browser (`typeoflogin=3`, as on NTUST).
2. Log in with a **non-admin** user. Admins get no private token and no auto-login keys.
3. Moodle redirects to `moodlemobile://token=<base64>`. Decoded it is
   `md5(wwwroot + passport):::<token>:::<private token>`.
4. Web service calls go to `<wwwroot>/webservice/rest/server.php`.
   `tool_mobile_get_autologin_key` also needs a Moodle app user agent (containing
   `MoodleMobile`) and allows one key per user per 60 seconds here (360 on NTUST).

`./moodle token <username>` prints a token for a user without the login, for backend or
`curl` testing:

```bash
TOKEN=$(./moodle token student1)
curl -s --cacert certs/local/ca/rootCA.pem https://localhost:8443/webservice/rest/server.php \
  -d wstoken="$TOKEN" -d wsfunction=core_webservice_get_site_info -d moodlewsrestformat=json
```

The backend reads the Moodle address from its `moodle_base_url` setting
(`tigerduck-backend/server/config.py`). From inside a Docker container, `localhost` is
the container itself, so a containerized backend needs another way to reach the site
address; see [roadmap.md](roadmap.md).
