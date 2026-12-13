# moodle-selfhost

**繁體中文** | [English](README.en.md)

本機架設的 Moodle，用來拿 TigerDuck（Android、iOS 與後端）對著和台科一模一樣的 Moodle
版本做測試。一行指令就會在 Docker 裡建好並啟動，而且走 HTTPS，所以 Moodle App 的登入流程和
自動登入都會跟在台科的網站上一樣。

我們在台科 Moodle（<https://moodle2.ntust.edu.tw>）只是學生、不是管理員，沒辦法在上面開課程、
建使用者或塞測試資料；在這裡都可以。

> 只限開發使用，不要放到網路上。請看[安全性](#安全性)。

## 台科 Moodle 的版本

| | 台科（2026-12-13 確認） | 這台伺服器 |
|---|---|---|
| `release` | 4.5.15+ (Build: 20261030) | 相同 |
| `version` | `2024100715.02` | 相同 |
| 分支 | `MOODLE_405_STABLE` | commit `c0690bbc`（"weekly release 4.5.15+"） |
| 登入 | SSO（`auth_oidc`），`typeoflogin=3` | Moodle 自己的登入表單，`typeoflogin=3` |

固定使用的 commit 都寫在 [`versions.env`](versions.env)。
[docs/ntust-version.md](docs/ntust-version.md) 說明版本是怎麼查到的、要怎麼再查一次（台科通常在
寒暑假升級），以及台科升級後這裡要怎麼跟上。

## 環境需求

- Docker 與 Compose v2：macOS、Windows 用 Docker Desktop，Linux 用 Docker Engine。
  Windows 請用 WSL2，並把 repo clone 在 WSL 的檔案系統裡（不要放在 `/mnt/c`）。
- git、bash 和 curl。macOS 內建的 bash 3.2 就可以。
- 約 4 GB 的磁碟空間：Moodle 的 PHP 映像檔約 2.5 GB、PostgreSQL 0.7 GB、Moodle 原始碼
  0.45 GB，另外還有 Caddy、Mailpit 和 OpenSSL 的小映像檔。
- 127.0.0.1 上的 TCP 8443 埠沒被佔用（可在 `moodle.env` 修改）。要用官方 Moodle App 登入的話，
  請改用 443 埠：見[疑難排解](#疑難排解)。

不會在你的電腦上安裝任何東西：OpenSSL 和 certbot 都在用完即丟的容器裡執行。（只有 `./moodle cert`
會用這台電腦上的 `openssl`（如果有的話）讀取網站送出的憑證。）

## 開始使用

```bash
git clone --recurse-submodules git@github.com:tigerduck-app/moodle-selfhost.git
cd moodle-selfhost
./moodle up
```

第一次執行要幾分鐘，它會：

1. 從 [`moodle.env.example`](moodle.env.example) 建立 `moodle.env`；
2. 抓 `moodle-docker` submodule，以及台科那個 commit 的 Moodle（只抓一層）；
3. 寫好 `moodle-src/config.php`（moodle-docker 的範本加上 HTTPS 設定）；
4. 建立本機 CA，並簽一張 `localhost` 的 HTTPS 憑證；
5. 啟動 PostgreSQL、Apache + PHP 8.3、Mailpit 和 Caddy HTTPS proxy；
6. 用隨機的管理員密碼安裝 Moodle，密碼存在 `secrets/admin-password`；
7. 開啟 App 需要的設定，跟台科一樣（見下方）。

接著打開 <https://localhost:8443>，用 `admin` 和 `secrets/admin-password` 裡的密碼登入。
在你信任本機 CA 之前，瀏覽器會跳出憑證警告：執行 `./moodle trust`，照著你系統的步驟做。

之後再跑 `./moodle up` 只會啟動容器。隨時可以用 `./moodle status` 查看網址、登入資訊、
憑證與裝置設定。

### 安裝後套用的設定

| 設定 | 值 | 原因 |
|---|---|---|
| `enablewebservices` | 1 | 跟台科一樣 |
| `enablemobilewebservice` | 1 | 跟台科一樣；同時會開啟 `moodle_mobile_app` 服務、REST 協定，以及使用者的 `webservice/rest:use` |
| `tool_mobile` `typeoflogin` | 3 | 跟台科一樣：App 透過內嵌瀏覽器和 `launch.php` 登入 |
| `tool_mobile` `autologinmintimebetweenreq` | 60 | 台科用預設的 360 秒；改短一點測試比較快 |
| `timezone` | Asia/Taipei | 跟台科一樣 |
| `lang`、`autolang`、`langmenu` | zh_tw、1、1 | 跟台科一樣（從它的公開設定得知）；`zh_tw` 語言包從 download.moodle.org 下載。可用 `moodle.env` 的 `TDMOODLE_LANGS` / `TDMOODLE_LANG` 調整 |
| `theme` | moove | 跟台科一樣；moove 4.5.2 會依 `versions.env` 的 commit 抓到 `moodle-src/theme/moove`。設 `TDMOODLE_THEME=boost` 可改回 Moodle 預設主題 |

語言和主題這兩列每次 `./moodle up` 都會套用，所以改了 `moodle.env` 之後，下次啟動就會生效。

**登入方式和台科不同。** 台科透過 SSO（`auth_oidc` 加上學校的 SSO 伺服器）登入；這台伺服器用
Moodle 自己的登入表單，所以 App 的 SSO 自動登入流程用不到。測試 App 時從 `launch.php` 這一步
開始：打開
`https://localhost:8443/admin/tool/mobile/launch.php?service=moodle_mobile_app&passport=<n>&urlscheme=moodlemobile`，
用表單登入，Moodle 就會像在台科一樣轉址到 `moodlemobile://token=…`。

請用**非管理員**的使用者測試：對網站管理員，Moodle 不會在 `launch.php` 的轉址裡附上 private
token，也不給自動登入金鑰。`./moodle seed` 會建好這些使用者（見[測試資料](#測試資料)）；也可以用
`admin` 到「網站管理 > 用戶 > 新增使用者」自己加。`./moodle token <username>` 會印出某個使用者的
web service token，方便測後端或用 `curl` 測試；加上 `--private` 會一併印出 private token。

## 測試資料

```bash
./moodle seed          # 使用者、學期、課程和活動；重跑會整批換掉
./moodle seed --check  # 接著用 App 會呼叫的 web service 檢查一遍
```

seed 會建立非管理員的學生、一位助教和一位老師，姓名和學號都仿照台科的格式；還有本學期的課程
加上空殼課程、其他學期、各種選課邊界情況，以及處在 App 會分流處理之各種狀態的作業、討論區、教材
和成績。用 `b11307001`（`B11307001 @ 王小明`）和 `secrets/seed-password` 裡的密碼登入。日期都是
以你執行 seed 的當下為準。[docs/seed.md](docs/seed.md) 列出每一種情況、各個選項（`--me`、
`--term`、`--volume`、`--remove`），以及 Moodle 4.5 對每種情況實際回傳什麼。

## HTTPS

App 需要 Moodle 跑在 HTTPS 上：否則 `tool_mobile_get_autologin_key` 會丟出 `httpsrequired`，
而 `launch.php` 也只會透過 HTTPS 送出 private token。Caddy proxy 在 8443 埠提供 HTTPS，再轉給
moodle-docker 的 Apache；Moodle 以 `$CFG->sslproxy = true` 執行。

憑證有兩種模式，用 `moodle.env` 的 `TDMOODLE_CERT_MODE` 設定：

- **`local`**（預設）：在你電腦上建立的 CA，替 `localhost`、`127.0.0.1`、`::1`、`TDMOODLE_HOST`
  和 `TDMOODLE_CERT_EXTRA_NAMES` 裡的名稱簽發憑證。每台裝置信任這個 CA 一次就好
  （`./moodle trust`）。憑證更新或 `./moodle reset` 之後 CA 都還在。也可以沿用你已經信任的
  mkcert CA。
- **`certbot`**：用 DNS-01 驗證，替你自己的網域（例如 `moodle.dev.example.com`）申請正式的
  Let's Encrypt 憑證。DNS 紀錄可以指向 `127.0.0.1` 或你的區網 IP，手機不用任何設定就會信任。
  執行 `./moodle cert certbot`。

細節、DNS 外掛、續期和注意事項：[docs/https.md](docs/https.md)。

## 裝置

網站網址（wwwroot）必須和裝置打開的網址一模一樣：其他主機名稱或連接埠，Moodle 都會轉址回
wwwroot。預設的 `https://localhost:8443` 可以用在：

| 在哪裡 | 怎麼做 |
|---|---|
| 這台電腦的瀏覽器 | 打開 <https://localhost:8443> |
| iOS 模擬器 | 打開 <https://localhost:8443>：模擬器和 Mac 共用網路。信任 CA：`./moodle trust ios --apply` |
| Android 模擬器 | `adb -s emulator-5554 reverse tcp:8443 tcp:8443`，再打開 <https://localhost:8443>。信任 CA：`./moodle trust android` |
| 用 USB 連接的 Android 手機 | 一樣用 `adb reverse`，換成手機的序號 |
| iPhone，或透過 Wi-Fi 的 Android | 需要走區網：見 [docs/devices.md](docs/devices.md) |

Android App 的 debug build 用一行指令就能以 seed 使用者的身分連到這台伺服器：
`./moodle app android`（改回台科：`--clear`）。它需要已登入學校帳號（換到別的網站或 token 會登出學校帳號，
所以先切換再登入），而且課表上要有 seed 的課號；詳見
[docs/devices.md](docs/devices.md#android-debug-builds)。iOS App 目前還沒有這個開關（tigerduck-app#1148）。

## 指令

| 指令 | 用途 |
|---|---|
| `./moodle up` | 建置（第一次執行時）並啟動。重複執行也沒問題。 |
| `./moodle down` | 停止並移除容器。資料會保留。 |
| `./moodle reset [--yes]` | 刪除容器、資料庫和 Moodle 檔案。沒加 `--yes` 會先確認。程式碼、設定、憑證和管理員密碼都會保留。 |
| `./moodle status`（或 `info`） | 網址、管理員登入、HTTPS 模式與憑證、郵件收件匣、裝置設定。 |
| `./moodle logs [service]` | 持續顯示 `proxy`、`webserver`、`db` 或 `mailpit` 的 log。 |
| `./moodle shell` | 在 webserver 容器的 Moodle 資料夾開一個 bash。 |
| `./moodle cron` | 執行一次 Moodle 的排程工作（通知需要它）。 |
| `./moodle seed [--check] [--volume] [--me=ID] [--term=CODE] [--by-markers]` | 填入測試資料（會換掉先前的 seed）；`--check` 接著用 App 會呼叫的 web service 檢查；`--by-markers` 改用 seed 的標記而不是紀錄來移除（用於沒有紀錄的舊 seed）。見 [docs/seed.md](docs/seed.md)。 |
| `./moodle seed --check-only \| --list \| --remove` | 檢查、列出或移除現有的 seed。 |
| `./moodle app android [--user U] [--serial S] [--fdroid] [--without=F,...] [--no-launch] [--clear]` | 讓 Android App 的 debug build 以 seed 使用者的身分（預設是 seed 的主要學生 `b11307001`，或你用 `--me` 指定的學號）連到這台伺服器，該 debug build 不會驗證這個網站的 TLS 憑證；等到 App 的 log 表示已收到網址，再重新啟動 App（`--no-launch`：不重啟）。`--clear` 改回台科的 Moodle。見 [docs/devices.md](docs/devices.md)。 |
| `./moodle api-check [user]` | 檢查網站有提供 App 和後端用到的每個 Moodle 函式和頁面，並確認 seed 學生的 site info 有列出它們。見 [docs/app-api.md](docs/app-api.md)。 |
| `./moodle token <username> [--private]` | 印出某個使用者的 `moodle_mobile_app` web service token；`--private` 會加上 private token（自動登入用）。 |
| `./moodle cert` | 顯示 HTTPS 模式與憑證，以及伺服器目前提供之憑證的 SHA-256 指紋。 |
| `./moodle cert local [--force]` | 切換到本機 CA；`--force` 會重新簽發憑證。 |
| `./moodle cert certbot [--staging] [--dry-run] [--force] [--print]` | 申請 Let's Encrypt 憑證並切換過去。 |
| `./moodle cert renew [--force] [--dry-run]` | 續期目前模式的憑證。 |
| `./moodle trust [macos\|linux\|android\|ios] [--apply] [--serial S]` | 說明如何信任本機 CA；`--apply` 會直接替 Android 裝置或已開機的 iOS 模擬器設定好。 |
| `./moodle compose <args>` | 用這個專案的設定檔執行 `docker compose`，例如 `./moodle compose ps`。 |

攔下來的信件（重設密碼、通知）會出現在 Mailpit：<https://localhost:8443/_/mail/>。

## 目錄結構

```
moodle                  CLI 本體
versions.env            固定的 Moodle commit 與映像檔版本
moodle.env.example      設定範本；你的設定檔是 moodle.env（gitignored）
compose/tdmoodle.yml    compose 覆寫檔：Caddy proxy、具名 volume
compose/Caddyfile       HTTPS proxy
lib/config-block.php    ./moodle 加進 moodle-docker 設定範本的內容
lib/local-cert.sh       建立本機 CA 與憑證（在 OpenSSL 容器裡執行）
php/                    在 webserver 容器裡執行的 PHP CLI 工具
php/seed.php, php/seed/ 測試資料 seed 與它的檢查，依功能分檔
php/app-functions.php   App 會呼叫的 Moodle 函式（api-check 和 seed 的檢查共用）
moodle-docker/          moodlehq/moodle-docker，git submodule（從不修改）
docs/                   HTTPS、裝置、台科版本、測試資料、roadmap（英文）
moodle-src/             Moodle 原始碼（gitignored，由 ./moodle up 抓取）
certs/ secrets/ .state/ 憑證、管理員與 seed 密碼、狀態（gitignored）
```

`./moodle` 會呼叫 moodle-docker 自己的 `bin/moodle-docker-compose`，再加上
`-f compose/tdmoodle.yml`，所以 submodule 完全不用動。Docker 物件都以 `tigerduck-moodle-*`
命名：容器是 `tigerduck-moodle-{proxy,webserver,db,mailpit}-1`，volume 是
`tigerduck-moodle_dbdata` 和 `tigerduck-moodle_moodledata`。

原始碼資料夾叫 `moodle-src/` 而不是 `moodle/`，因為 CLI 本身就是名為 `moodle` 的檔案。

## 疑難排解

- **`port is already allocated`**：8443 被別的程式佔用了。在 `moodle.env` 設定
  `TDMOODLE_HTTPS_PORT`，再執行 `./moodle up`。
- **瀏覽器被轉到別的網址，或一直轉址**：你用的主機名稱或連接埠和網站網址不一樣。請用
  `./moodle status` 顯示的網址，或修改 `TDMOODLE_HOST` / `TDMOODLE_HTTPS_PORT` 後執行
  `./moodle up`（它會重新簽發憑證並清除 Moodle 的快取）。
- **憑證警告**：信任 CA（`./moodle trust`）。修改 `TDMOODLE_HOST` 或
  `TDMOODLE_CERT_EXTRA_NAMES` 之後，`./moodle up` 會用同一個 CA 重新簽發憑證。Android App
  另外需要 debug 的 network security config。
- **`httpsrequired` 或拿不到 private token**：你不是透過 `https://` 的網站網址連線，或該使用者
  是網站管理員。
- **`tool_mobile_get_autologin_key` 回傳 `apprequired`**：請求缺少 Moodle App 的 user agent
  （必須包含 `MoodleMobile`）。
- **`autologinkeygenerationlockout`**：每個使用者每 60 秒只能拿一把金鑰。
- **官方 Moodle App 的登入頁一打開就關掉，而且一直重複**：網站網址帶了連接埠。Moodle App（5.x）
  會把每個頁面網址的 `https://` 拿掉，再把 `host:port/...` 當成 App 連結（scheme 是 `host`），
  於是把頁面丟給系統瀏覽器，再重開 `launch.php`。請讓網站跑在 443：在 `moodle.env` 設定
  `TDMOODLE_HTTPS_PORT=443`，執行 `./moodle up`，然後在 App 裡加入不含連接埠的網址。TigerDuck
  自己的 App 用任何連接埠都沒問題。用 `localhost` 時，443 需要 `adb reverse tcp:443`，沒有 root
  的 Android 裝置可能會拒絕；改用區網網域名稱（docs/devices.md）就不需要 `adb reverse`。官方 App
  在 Android 上只信任系統 CA，所以要用 certbot 的憑證；在 iOS 上，本機 CA 安裝並完全信任後就能用。
- **安裝失敗**：看 `.state/install.log`。如果說資料表已經存在，執行 `./moodle reset` 再
  `./moodle up`。
- **`moodle-docker/` 是空的**：clone 時沒加 `--recurse-submodules`；`./moodle up` 會自動抓，
  或執行 `git submodule update --init`。
- **Log**：`./moodle logs webserver`（Apache 和 PHP）、`./moodle logs proxy`（Caddy）。
- **從頭來過**：`./moodle reset --yes && ./moodle up`。

## 安全性

- **只限開發使用。** moodle-docker 用的是公開周知的資料庫密碼（`moodle` / `m@0dl3ing`）；
  資料庫沒有對外開放到主機上，但還是不要把這套環境暴露在你不信任的網路上。
- **預設只綁定 127.0.0.1。** 只有這台電腦連得到。如果為了讓手機透過 Wi-Fi 連線而設定
  `TDMOODLE_BIND=0.0.0.0`，用完請改回 `127.0.0.1` 並執行 `./moodle up`。
- **管理員密碼**是隨機產生的，存在 `secrets/admin-password`（gitignored，權限 600）。seed
  使用者共用的密碼也一樣，存在 `secrets/seed-password`。
- **本機 CA 的私鑰**（`certs/local/ca/rootCA-key.pem`）簽出的憑證，所有信任這個 CA 的裝置都會
  接受。只留在你自己的電腦上，絕對不要 commit 或分享，不再用來測試的裝置請把 CA 移除。
- **不要把台科的資料放進來**：不要放來自台科 Moodle 的真實 token、使用者或回應內容。
- Moodle 4.5 的安全性更新到 2027 年 10 月 4 日為止。這台伺服器刻意停在台科的版本，所以台科
  缺少的修補，這裡也一樣缺。
