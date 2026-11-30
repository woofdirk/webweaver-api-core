# webweaver-api-core

The shared server core of the Webweaver apps: one Composer package for CodeIgniter 4, used by **one instance per
app** on the shared host, each with its own database. First app: Cask & Label
(`https://cask-and-label-api.webweaver.be/v1`). Much of it comes from the WoofPilot server.

Plan and decisions: `Dropbox/Woofpilot/decisions/2026-11-28-webweaver-api-plan.md` (section 7). API rules for Cask &
Label: `cask-and-label-android/docs/spec/02-api.md`.

**Legend:** ✅ built · 🔜 planned.

## What's in it

| Part | State | Where |
|---|---|---|
| Accounts: email + password (register, sign in/out, confirm the address, forgot, reset, change) | ✅ | `Controllers/AuthController`, `Libraries/Auth/Users` |
| Sessions: opaque tokens (SHA-256 hash only), valid `sessionIdleDays` without use | ✅ | `Libraries/Auth/Sessions`, filter `bearerAuth` |
| Passwords: Argon2id with a server-side pepper; minimum length; 142 528 common ones refused | ✅ | `Libraries/Auth/PasswordHasher`, `CommonPasswords`, `src/Data/` |
| Password guessing: lock per email (5 in 15 min → 15, 30, 60 … min), limit per address, alert in the log, one mail to the owner | ✅ | `Libraries/Auth/LoginGuard` |
| One-time codes by mail (8 symbols, 30 min, 5 tries, 3 per hour) | ✅ | `Libraries/Auth/AuthCodes` |
| Mail: SMTP from `.env`, a neutral HTML layout with the app's name, colour and logo, texts in EN and NL | ✅ | `Libraries/Mail/`, `Views/mail/account.php`, `Language/*/WebweaverMail.php` |
| Errors in one shape: `{"error": "<code>", "message": "<asked language>", "fields"?}`; language from `Accept-Language` | ✅ | `Libraries/Http/ApiError`, `Locale`, `Language/*/Webweaver.php` |
| Rate limits per account (after `bearerAuth`) or per address, shared buckets, `Retry-After` | ✅ | filter `throttle:<n>,<seconds>[,<bucket>]` |
| Confirmed address required on data routes | ✅ | filter `verified` |
| `GET /version`, `POST /system/migrate` (all namespaces, with `X-Migrate-Secret`) | ✅ | `Controllers/SystemController`, filter `migrateAuth` |
| Sign in with Apple: identity token checked against Apple's keys (RS256, issuer, audience, expiry, nonce), account found by Apple's `sub`, never linked to an email account by address | ✅ | `Controllers/AppleController`, `Libraries/Auth/AppleSignIn`, `IdTokenVerifier`, `Jwks`, `Jwt` |
| Revoking Sign in with Apple (code → token → revoke, client secret signed ES256 with the team's .p8 key), called by account deletion | ✅ | `Libraries/Auth/AppleRevoker` |
| Sign in with Google: ID token checked against Google's keys (both issuer forms, audience = the web client id used as `serverClientId`, expiry, nonce), account found by Google's `sub` | ✅ | `Controllers/GoogleController`, `Libraries/Auth/GoogleSignIn` |
| `DELETE /account`: proof by password or a fresh Apple/Google sign-in; at once: sessions end, email and Apple/Google links go, a job is queued; then in batches (2 s in the request, the rest from the cron): the app's data through its erasers, the core's tables, the account row; "deleted" mail to a confirmed address; alert for a job late after 24 h | ✅ | `Controllers/AccountController`, `Libraries/Account/`, `php spark webweaver:deletions` |
| Deleting an account from a web page (for people without the app) | 🔜 if an app needs it (WoofPilot has one) | |
| Private files: stored outside the web folder under the file's UUID, one row each (owner, type, size, SHA-256); upload checks (JPEG by its header, 5 MB, announced SHA-256); signed links `GET /files/{id}?exp&sig` without a token, valid 1 h, ETag/304; removed with the account, unless the app released it (`release()`: kept for others, the app deletes it later) | ✅ | `Libraries/Files/FileStore`, `FileUpload`, `Controllers/FileController` |
| Sync: writes that are safe to resend (create or replace by the phone's id, the newest `editedAt` wins, older edits answered `stale`, deleted ids `gone`, other accounts' ids `id_taken`); deletes that remove the row and leave a marker; the changes feed with an exact cursor, pages and a 2 s settle time; ETags; edit times with a clamp for phone clocks far ahead | ✅ | `Libraries/Sync/` (`SyncTable`, `ChangeFeed`, `SyncColumns`, `EditTime`, `Etag`) |
| Nightly cleanup: delete markers after 180 days, old sign-in attempts, ended sessions | ✅ | `php spark webweaver:cleanup` |
| Premium: StoreKit 2 transactions checked on the server (chain up to the pinned Apple Root CA - G3, Apple's certificate markers, ES256), Google Play purchases checked and acknowledged with a service account, one subscription per account, the trial month once per account, `GET /premium` | ✅ | `Libraries/Premium/` (`AppleTransaction`, `GooglePlay`, `Premium`), `Controllers/PremiumController` |
| Daily limits per account (Cask & Label: 30 AI scans), in Brussels days, race-safe, with give-back | ✅ | `Libraries/Premium/DailyQuota` |
| Asking Apple and Google again by themselves (App Store Server Notifications, Real-time Developer Notifications) | 🔜 | until then the apps send renewals when they start |
| Nightly backup command, test helpers for apps (two-group fixtures, contract check, route-guard test) | 🔜 | |

## Using it in an app

1. **Require it** (private Git repository, version tags):
   ```json
   "repositories": [{ "type": "vcs", "url": "git@github.com:…/webweaver-api-core.git" }],
   "require": { "webweaver/api-core": "^0.1" }
   ```
2. **Routes:** the app adds the core's routes itself, inside its own `/v1` group (`app/Config/Routes.php`):
   ```php
   $routes->group('v1', static function ($routes) {
       \Webweaver\Core\Routes::auth($routes);
       \Webweaver\Core\Routes::apple($routes);
       \Webweaver\Core\Routes::google($routes);
       \Webweaver\Core\Routes::account($routes);
       \Webweaver\Core\Routes::files($routes);
       \Webweaver\Core\Routes::premium($routes);   // or with the app's own PremiumController subclass
       \Webweaver\Core\Routes::system($routes);
       // the app's own routes, e.g. with ['filter' => ['bearerAuth', 'verified', 'throttle:120,60,writes']]
   });
   ```
   The filter aliases (`bearerAuth`, `verified`, `throttle`, `migrateAuth`) and the services (`currentUser`,
   `mailSender`) come in by CodeIgniter's module discovery; nothing to register.
3. **Config:** `app/Config/WebweaverCore.php` with `class WebweaverCore extends \Webweaver\Core\Config\WebweaverCore`
   and the app's values (`appName`, `supportEmail`, `mailAccent`, `mailLogo`, `sessionIdleDays`, …), or per value in
   `.env` (`webweavercore.sessionIdleDays = 180`). In `Config\App`: `supportedLocales = ['en', 'nl']`.
   Sign in with Apple: `appleAudiences` (the bundle ids), `appleTeamId` and `appleKeyId` (for revoking). Sign in with
   Google: `googleAudiences` (the **web** client id the Android app passes to Credential Manager as `serverClientId`).
   Premium: `premiumProducts` (`['apple' => [...], 'google' => [...]]`), `googlePackageName`, `trialDays`,
   `premiumTimezone`.
4. **`.env`** (copied with `scp`, never over FTP, never in git): `AUTH_PASSWORD_PEPPER` (long and random, never to
   change: it's in every password hash and code), `SYSTEM_MIGRATE_TOKEN`, the database and `email.*` (SMTP), and
   `APPLE_SIGNIN_KEY_FILE`: the path of the Sign in with Apple key (.p8, made by the team's Account Holder), outside
   the web folder, `FILES_SIGNING_KEY` (long and random) for the file links, and `GOOGLE_PLAY_SERVICE_ACCOUNT_FILE`:
   the JSON key of the Google Cloud service account that has access to the app in Play Console. Config `filesPath`: the folder for
   files, outside the web folder and included in the nightly backup.
5. **Migrations:** the core's tables are in its own namespace. `POST /system/migrate` (or `php spark migrate --all`)
   runs the core's and the app's.
6. **Files:** the app's upload route checks its own rights, then `FileUpload::check()` and `FileStore::put()`;
   answers carry `FileStore::signedUrl()`. Who may see a file is decided when the link is handed out.
7. **Deleting accounts:** the app lists its own data in `accountDataErasers`: classes implementing
   `Libraries\Account\AccountDataEraser`, which delete one batch per call (deepest data first) and apply the app's
   rules as they go. The host's crontab runs `php spark webweaver:deletions` every 5 minutes.
8. **Sync:** each synced table gets `SyncColumns::fields()` and `SyncColumns::changesIndex()` in its migration. The
   app's controllers check the app's rights, then call `SyncTable::put()` / `delete()`; `GET /me/changes` is a
   `ChangeFeed` with one `source()` per table. The crontab also runs `php spark webweaver:cleanup` nightly.
9. **Messages:** the app adds its own error codes in its own `app/Language/<locale>/Webweaver.php`; CodeIgniter
   merges the files.
10. **Controllers** of the app extend `Webweaver\Core\Controllers\ApiController` (`input()`, `json()`, `fail()`,
   `invalid()`), and read the caller from `service('currentUser')`.

## Tables

`users` (internal number + `public_id` UUID; email and password optional for Apple and Google accounts),
`user_identities` (Apple or Google `sub` per account), `auth_tokens`, `login_attempts`, `login_locks`, `auth_codes`,
`account_deletions` (one job per deleted account; once finished, only counts stay), `files`, `sync_tombstones`,
`subscriptions`, `premium_trials`, `usage_counters`.
Shapes as WoofPilot's, so WoofPilot can move onto the core later.

## Tests

Against MySQL 8.0 in Docker, as on the host (PHP 8.3):

```bash
docker compose run --rm app composer install
docker compose run --rm app vendor/bin/phpunit
```

The tests run on CodeIgniter's own app folder in `vendor/`, with the core's routes under `/v1`. Sign-in tests use
keys they make themselves (`tests/Support/TestKeys`), a certificate chain shaped like Apple's for StoreKit
(`tests/Support/AppleChain`) and fake HTTP: they never call Apple or Google. Each test starts from
empty tables; the migrations run once per run. Rate limits are off in tests, except in a test that turns them on
(`throttleInTests`).

Differences from WoofPilot, on purpose:
- the error shape (code plus message), and times as ISO 8601 with milliseconds;
- a password reset checks the new password before it uses up the code;
- the language is negotiated per request by the core (CodeIgniter's shared negotiator stays bound to the first
  request of a process);
- rate limits per account as well as per address.
