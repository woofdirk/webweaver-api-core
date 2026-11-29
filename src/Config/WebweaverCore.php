<?php

namespace Webweaver\Core\Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Settings of the shared core. An app overrides them with its own `Config\WebweaverCore` that extends this class,
 * or per value in `.env` (`webweavercore.sessionIdleDays = 180`). Defaults are WoofPilot's values.
 */
class WebweaverCore extends BaseConfig
{
    /** The app's name, in mails ("{app}") and logs. */
    public string $appName = 'Webweaver';

    /** Shown in mails ("Questions? …"). Empty: no support line. */
    public string $supportEmail = '';

    /** Accent colour of the mail layout (code box, links). */
    public string $mailAccent = '#8A4B12';

    /** Absolute path to a square PNG shown at the top of each mail, or null for none. */
    public ?string $mailLogo = null;

    /** The app server's own version, answered by GET /version. The deployed commit comes from app/BUILD. */
    public string $serverVersion = '0.1';

    /**
     * A session ends after this many days without use: each use moves its end to this many days from now, at most
     * once a day. WoofPilot: 30. Cask & Label: 180 (decided 29 Nov 2026).
     */
    public int $sessionIdleDays = 30;

    // Protection against password guessing (WoofPilot spec 12 §2). Per account: this many failed sign-ins within the
    // window lock that email; each further lock within 24 h doubles, up to the maximum.
    public int $lockAfterFailures    = 5;
    public int $failureWindowMinutes = 15;
    public int $firstLockMinutes     = 15;
    public int $maxLockMinutes       = 1440;

    /** Per client address: failed sign-ins per hour before it's refused (one machine, many accounts). */
    public int $ipFailuresPerHour = 50;

    /** Failed sign-ins per hour across all accounts that raise an alert in the log. */
    public int $globalAlertPerHour = 100;

    /** How long sign-in attempts are kept for monitoring. */
    public int $loginAttemptsKeepDays = 30;

    // One-time codes by mail: verifying the address, resetting the password.
    public int $codeValidMinutes = 30;
    public int $codeMaxAttempts  = 5;
    public int $codeSendsPerHour = 3;

    /**
     * Sign in with Apple: the accepted audiences of Apple's identity tokens, i.e. the app's bundle ids (the first one
     * is also the client id for revoking). Cask & Label: ['be.webweaver.apps.caskandlabel.ios'].
     *
     * @var list<string>
     */
    public array $appleAudiences = [];

    /** The Apple Developer team id and the id of its Sign in with Apple key, for revoking at account deletion. */
    public string $appleTeamId = '';
    public string $appleKeyId  = '';

    /**
     * Sign in with Google: the accepted audiences of Google's ID tokens. With Android's Credential Manager that's the
     * web client id the app passes as `serverClientId` (not the Android client id); add the iOS client id when iOS
     * gets Google sign-in.
     *
     * @var list<string>
     */
    public array $googleAudiences = [];

    /**
     * The app's own data of a deleted account, removed before the core's tables: class names implementing
     * `Libraries\Account\AccountDataEraser`, deepest data first.
     *
     * @var list<class-string>
     */
    public array $accountDataErasers = [];

    // Deleting an account in the background: seconds per cron pass and in the request that starts it, rows per
    // batch, and after how many hours an unfinished job is logged as an alert. WoofPilot's values.
    public int $deletionPassSeconds    = 15;
    public int $deletionRequestSeconds = 2;
    public int $deletionBatchRows      = 1000;
    public int $deletionSlowHours      = 24;

    // Private files (FileStore). The folder must be outside the web folder; empty = WRITEPATH/files. The signing key
    // for links is FILES_SIGNING_KEY in .env.
    public string $filesPath       = '';
    public int $fileMaxBytes       = 5_242_880;
    public int $fileLinkSeconds    = 3600;
    /** Where the app serves `GET …/files/{id}`, after its baseURL (as in its Routes.php). */
    public string $filesRoute      = 'v1/files';

    /** @var list<string> content types accepted, by the file's content */
    public array $fileTypes = ['image/jpeg'];

    // Sync (Cask & Label spec 03): delete markers are kept this many days (a device away longer restores instead), and
    // the changes feed hands out only changes at least this many seconds old.
    public int $tombstoneDays = 180;
    public int $settleSeconds = 2;

    // Premium (Cask & Label spec 02 §8). Product ids per store, the trial's length, and the time zone of "a day" for
    // daily limits. Android: the package name for the Play Developer API; its service account key file is
    // GOOGLE_PLAY_SERVICE_ACCOUNT_FILE in .env.
    /** @var array{apple?: list<string>, google?: list<string>} */
    public array $premiumProducts   = [];
    public int $trialDays           = 30;
    public string $premiumTimezone  = 'Europe/Brussels';
    public string $googlePackageName = '';

    /**
     * Only for tests: other roots for StoreKit transactions than Apple's own. Null in every app.
     *
     * @var list<string>|null
     */
    public ?array $appleRootFingerprints = null;

    /** Shortest password accepted. */
    public int $passwordMinLength = 10;

    /**
     * Rate limits are skipped in the testing environment unless this is true (a test that checks a limit turns it
     * on for itself).
     */
    public bool $throttleInTests = false;

    /** "<short hash>[+dirty] <UTC ISO time>" from app/BUILD (written by the deploy script), or null. */
    public function buildStamp(): ?array
    {
        $file = APPPATH . 'BUILD';
        if (! is_file($file)) {
            return null;
        }
        $parts = preg_split('/\s+/', trim((string) file_get_contents($file)), 2);

        return ['build' => $parts[0] ?? 'dev', 'deployedAt' => $parts[1] ?? null];
    }
}
