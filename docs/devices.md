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

### Android (debug builds)

A debug build of the Android app can send every Moodle feature to this server
(tigerduck-app-android#915; until it is merged into `dev`, build its branch
`feat/debug-local-moodle`). NTUST signs in through its SSO, which this server doesn't
have, so the app doesn't sign in here at all: it takes the token pair `launch.php` would
hand it, from `./moodle token <user> --private`. Release builds can't switch.

```bash
./moodle app android                     # the only device, as the seed's main student
./moodle app android --serial emulator-5554 --user b11307002
./moodle app android --fdroid            # the F-Droid debug build
./moodle app android --no-launch         # don't start the app afterwards
./moodle app android --clear             # back to NTUST's Moodle
```

It runs `adb reverse` when the site address is `localhost` or `127.0.0.1`, then sends the debug-only
`SET_MOODLE` broadcast straight to the receiver
(`-n <package>/org.ntust.app.tigerduck.debug.DebugMoodleReceiver --include-stopped-packages`)
with the site and both tokens. The tokens go to the device on
adb's standard input, so they never appear in this machine's process list (on the device they
are `am`'s arguments for a moment, which is fine for test tokens on a test device). The
receiver only takes broadcasts from a sender holding `android.permission.DUMP`, which
`adb shell` has.

The app's log line is the acknowledgment. The command notes the device's clock, sends the
broadcast, and waits up to 5 seconds for a newer
`I DebugMoodle: Moodle -> <site> (token 32 chars, private token 64 chars)` line (`(NTUST's)`
for `--clear`); it reads with `logcat -d -T <time>` and never clears the device log. When the
line doesn't come it fails, and prints the receiver's lines that did arrive (for example
"ignoring SET_MOODLE" or "could not keep"; they name the site and token lengths, never a
token), or says the package isn't a debug build or predates the receiver. The receiver stops
the app after saving, so the broadcast's result code means nothing; the setting applies at the
app's next start. So the command then force-stops the app and starts it again
(`monkey -p <package> -c android.intent.category.LAUNCHER 1`); `--no-launch` still stops it
but leaves the start to you. The start is best effort (`monkey` can report success when Android
refuses it): if the app doesn't open, open it yourself; the setting is saved either way. At each
start the app logs `(kept from before)`. `--serial` must name a connected device in the
`device` state; with several devices connected, name one.

#### The certificate

A debug build with a local Moodle set doesn't verify that site's TLS certificate: it accepts
any certificate for exactly that `https` address and port, so `https` on a bare IP address
works with no CA and no domain. Only that origin is affected: NTUST, the TigerDuck backend and
every other host are verified as always, and release builds can't set a local Moodle at all.
`https` is still required (Moodle only hands out the private token and auto-login keys over
HTTPS). Behind an HTTP proxy on the device the check sees the proxy's port and fails closed.

**The official Moodle app needs port 443.** It reads a page address with a port
(`host:8443/...`, after stripping `https://`) as a link to another app, so its sign-in page
closes and reopens in a loop. Set `TDMOODLE_HTTPS_PORT=443` and add the site without a port.
TigerDuck's apps work on any port.

The local CA (`./moodle trust android --apply`) and certbot are still worth it for the browser
and iOS; the debug build trusts user CAs as well. The official Moodle app on Android trusts only
system CAs (its network security config adds no user CAs), so there it needs a certbot
certificate; on iOS the local CA works once it is installed and fully trusted.

What the app still needs from you:

1. **A school account signed in.** Moodle's pages in the app belong to the signed-in
   student; the app has no Moodle-only sign-in, and the demo account sends nothing.
   Point the app here first, then sign in with your own account: a switch to another site or
   token (another `--user`, adding or dropping `--without`, or back with `--clear`) signs the
   school account out, so the two sites' records never mix.
2. **Your student ID as the seed's main student**, so the app's "me" and the backend's
   check (`username` must equal the student ID) agree:
   `./moodle seed --me=<your student ID>`, then
   `./moodle app android --user <your student ID, lowercase>`.
3. **The seeded course numbers on your class table.** The app joins Moodle courses to the
   class table by course number (`idnumber` = term + course number), and the class table
   comes from the school, not Moodle. Add the courses you want to look at by hand
   (class table, Add course): `CS3005301`, `CS5164701`, `AS5140701`, `CS5150701`,
   `3CS3003302`, `EE5428701`, `CS2001301`, `PE139B022`. With an empty class table the
   app takes every current-term Moodle course instead.
4. **The backend, if you test TigerSync too.** In local mode the app signs in to the
   TigerDuck backend with the local token as `moodle_token`, as it sends NTUST's today. A
   debug build talks to your local backend; set its `moodle_base_url` to this server's
   site address. A backend container reaches a certbot domain on the LAN as is; for
   `https://localhost:8443` it needs the host's address instead (for example
   `host.docker.internal`, with a certificate name that matches).

### iOS

The iOS app has no override yet; tigerduck-app#1148 tracks it. Until then, test the
web service with `./moodle token` and `curl`.

### The login flow itself

`launch.php` works here as on NTUST, from the login step on (this server has Moodle's own
login form instead of NTUST's SSO):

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
`curl` testing (`--private` adds the private token):

```bash
./moodle token b11307001 | tr -d '\n' | curl -q -s https://<site address>/webservice/rest/server.php \
  --data-urlencode wstoken@- -d wsfunction=core_webservice_get_site_info -d moodlewsrestformat=json
```
(Add `--cacert certs/local/ca/rootCA.pem` in local CA mode unless you trusted the CA.) The
token goes to curl on stdin, so it stays out of the process list. The answer holds the user's
`userprivateaccesskey`; `./moodle api-check <username>` makes the same call and prints only
what it checked.

The backend reads the Moodle address from its `moodle_base_url` setting
(`tigerduck-backend/server/config.py`). From inside a Docker container, `localhost` is
the container itself; a certbot domain that resolves to the host's LAN address works from
containers as is (checked from this stack's own webserver container).
