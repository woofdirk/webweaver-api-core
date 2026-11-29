<?php

namespace Tests\feature;

use CodeIgniter\Test\TestResponse;
use Config\Services;
use Tests\Support\AppleChain;
use Tests\Support\CoreTestCase;
use Tests\Support\TestKeys;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;
use Webweaver\Core\Libraries\Premium\AppleTransaction;
use Webweaver\Core\Libraries\Premium\DailyQuota;
use Webweaver\Core\Libraries\Premium\GooglePlay;
use Webweaver\Core\Routes;

final class PremiumTest extends CoreTestCase
{
    private const BUNDLE  = 'be.webweaver.apps.caskandlabel.ios';
    private const YEARLY  = 'be.webweaver.apps.caskandlabel.ios.premium.yearly';
    private const ANDROID = 'premium_yearly';

    /** @var list<array{string, string}> */
    private array $googleCalls = [];

    private array $googlePurchase = [];
    private int $googleStatus     = 200;

    protected function setUp(): void
    {
        parent::setUp();
        service('routes')->group('v1', static function ($routes): void {
            Routes::premium($routes);
        });
        cache()->clean();
        $config                        = config('WebweaverCore');
        $config->appleAudiences        = [self::BUNDLE];
        $config->premiumProducts       = ['apple' => [self::YEARLY], 'google' => [self::ANDROID]];
        $config->appleRootFingerprints = [AppleChain::get()->rootFingerprint];
        $config->googlePackageName     = 'be.webweaver.apps.caskandlabel';

        [$pem] = TestKeys::rsa('google-service-account');
        $file  = sys_get_temp_dir() . '/ww-play-' . getmypid() . '.json';
        file_put_contents($file, json_encode(['client_email' => 'play@test.iam.gserviceaccount.com', 'private_key' => $pem]));
        putenv('GOOGLE_PLAY_SERVICE_ACCOUNT_FILE=' . $file);
        $this->googleCalls = [];
        Services::injectMock('googlePlay', new GooglePlay(function (string $method, string $url, array $headers, ?string $body): array {
            $this->googleCalls[] = [$method, $url];
            if ($url === GooglePlay::TOKEN_URL) {
                return ['status' => 200, 'body' => json_encode(['access_token' => 'ya29.test', 'expires_in' => 3600])];
            }
            $this->assertSame('Bearer ya29.test', $headers['Authorization']);

            return str_ends_with($url, ':acknowledge')
                ? ['status' => 200, 'body' => '{}']
                : ['status' => $this->googleStatus, 'body' => json_encode($this->googlePurchase)];
        }));
    }

    protected function tearDown(): void
    {
        $config                        = config('WebweaverCore');
        $config->appleAudiences        = [];
        $config->premiumProducts       = [];
        $config->appleRootFingerprints = null;
        $config->googlePackageName     = '';
        @unlink((string) getenv('GOOGLE_PLAY_SERVICE_ACCOUNT_FILE'));
        putenv('GOOGLE_PLAY_SERVICE_ACCOUNT_FILE');
        cache()->clean();
        parent::tearDown();
    }

    /** @return array{token: string, id: string, number: int} */
    private function account(string $email = 'erik@example.com'): array
    {
        $body = $this->expect($this->api('POST', 'auth/register', ['email' => $email, 'password' => 'cask and label 2026 lasanta']), 201);
        $this->api('POST', 'auth/verify', ['code' => MemoryMailSender::lastCodeFor($email)], $body['token']);
        $number = (int) db_connect()->table('users')->where('public_id', $body['user']['id'])->get()->getRowArray()['id'];

        return ['token' => $body['token'], 'id' => $body['user']['id'], 'number' => $number];
    }

    private function premium(string $token): array
    {
        return $this->expect($this->api('GET', 'premium', [], $token), 200)['premium'];
    }

    private function appleTransaction(array $claims = []): string
    {
        return AppleChain::get()->transaction($claims + [
            'bundleId'              => self::BUNDLE,
            'productId'             => self::YEARLY,
            'originalTransactionId' => '2000000123456789',
            'transactionId'         => '2000000123456790',
            'type'                  => 'Auto-Renewable Subscription',
            'expiresDate'           => (time() + 365 * 86400) * 1000,
            'signedDate'            => time() * 1000,
            'environment'           => 'Sandbox',
        ]);
    }

    private function buyApple(string $token, array $claims = []): TestResponse
    {
        return $this->api('POST', 'premium/apple', ['signedTransaction' => $this->appleTransaction($claims)], $token);
    }

    private function googlePurchase(array $fields = []): void
    {
        $this->googlePurchase = $fields + [
            'subscriptionState'    => 'SUBSCRIPTION_STATE_ACTIVE',
            'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING',
            'lineItems'            => [['productId' => self::ANDROID, 'expiryTime' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 30 * 86400)]],
        ];
    }

    public function testTheRealAppleRootIsPinned(): void
    {
        $this->assertSame('63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179', AppleTransaction::ROOT_FINGERPRINT);
        // Without the test's own root, a test-signed transaction is refused.
        $this->assertSame('unknown_root', AppleTransaction::verify($this->appleTransaction())['reason']);
    }

    public function testFreeThenTrialMonthOnce(): void
    {
        $account = $this->account();
        $free    = $this->premium($account['token']);
        $this->assertSame(['status' => 'free', 'until' => null, 'source' => null, 'trialStartedAt' => null, 'canStartTrial' => true], $free);

        $trial = $this->expect($this->api('POST', 'premium/trial', [], $account['token']), 200)['premium'];
        $this->assertSame('trial', $trial['status']);
        $this->assertSame('trial', $trial['source']);
        $this->assertFalse($trial['canStartTrial']);
        $this->assertEqualsWithDelta(time() + 30 * 86400, strtotime($trial['until']), 5);

        $this->assertSame('trial_used', $this->expect($this->api('POST', 'premium/trial', [], $account['token']), 409)['error']);
    }

    public function testATrialBegunOnThePhoneKeepsItsEnd(): void
    {
        $account = $this->account();
        $started = gmdate('Y-m-d\TH:i:s.000\Z', time() - 10 * 86400);
        $trial   = $this->expect($this->api('POST', 'premium/trial', ['startedAt' => $started], $account['token']), 200)['premium'];
        $this->assertEqualsWithDelta(time() + 20 * 86400, strtotime($trial['until']), 5);

        $other = $this->account('dirk@example.com');
        $this->api('POST', 'premium/trial', ['startedAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 40 * 86400)], $other['token'])->assertStatus(422);
        $this->api('POST', 'premium/trial', ['startedAt' => 'last week'], $other['token'])->assertStatus(422);

        // A start in the future (a phone clock far ahead) counts as now.
        $future = $this->expect($this->api('POST', 'premium/trial', ['startedAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400)], $other['token']), 200)['premium'];
        $this->assertEqualsWithDelta(time() + 30 * 86400, strtotime($future['until']), 5);
    }

    public function testAnEndedTrialIsFreeAgainAndCantStartTwice(): void
    {
        $account = $this->account();
        db_connect()->table('premium_trials')->insert(['user_id' => $account['number'], 'started_at' => gmdate('Y-m-d H:i:s', time() - 31 * 86400)]);
        $premium = $this->premium($account['token']);
        $this->assertSame('free', $premium['status']);
        $this->assertFalse($premium['canStartTrial']);
        $this->assertNotNull($premium['trialStartedAt']);
    }

    public function testAnAppleSubscription(): void
    {
        $account = $this->account();
        $premium = $this->expect($this->buyApple($account['token'], ['appAccountToken' => $account['id']]), 200)['premium'];
        $this->assertSame('active', $premium['status']);
        $this->assertSame('apple', $premium['source']);
        $this->assertEqualsWithDelta(time() + 365 * 86400, strtotime($premium['until']), 5);
        $this->assertFalse($premium['canStartTrial']);
        $this->assertSame('already_premium', $this->expect($this->api('POST', 'premium/trial', [], $account['token']), 409)['error']);
        $this->assertSame('Sandbox', db_connect()->table('subscriptions')->get()->getRowArray()['environment']);
    }

    public function testRefusedAppleTransactions(): void
    {
        $token = $this->account()['token'];
        $this->buyApple($token, ['bundleId' => 'com.someone.else'])->assertStatus(422);
        $this->buyApple($token, ['productId' => 'premium.forever'])->assertStatus(422);
        $this->api('POST', 'premium/apple', ['signedTransaction' => 'garbage'], $token)->assertStatus(422);

        // A changed payload no longer matches the signature.
        $jws   = explode('.', $this->appleTransaction());
        $jws[1] = \Webweaver\Core\Libraries\Auth\Jwt::base64UrlEncode(json_encode(['bundleId' => self::BUNDLE, 'productId' => self::YEARLY, 'originalTransactionId' => '1', 'expiresDate' => PHP_INT_MAX]));
        $this->assertSame('purchase_invalid', $this->expect($this->api('POST', 'premium/apple', ['signedTransaction' => implode('.', $jws)], $token), 422)['error']);

        // A chain whose certificates lack Apple's markers.
        $unmarked = AppleChain::withoutMarkers();
        config('WebweaverCore')->appleRootFingerprints = [$unmarked->rootFingerprint];
        $this->assertSame('not_apple_receipt_certificate', AppleTransaction::verify($unmarked->transaction(['bundleId' => self::BUNDLE]), [$unmarked->rootFingerprint])['reason']);
        $this->assertSame('free', $this->premium($token)['status']);
    }

    public function testASubscriptionServesOneAccountAtATime(): void
    {
        $erik = $this->account();
        $dirk = $this->account('dirk@example.com');

        // Bought by Erik's account: Dirk can't use it.
        $this->assertSame('claimed_by_other_account', $this->expect($this->buyApple($dirk['token'], ['appAccountToken' => $erik['id']]), 409)['error']);

        // Bought without an account: the first account that brings it gets it.
        $this->buyApple($erik['token'])->assertStatus(200);
        $this->buyApple($dirk['token'])->assertStatus(409);
        $this->assertSame('free', $this->premium($dirk['token'])['status']);

        // Bought again with Dirk's account (the same subscription): it moves to Dirk.
        $this->buyApple($dirk['token'], ['appAccountToken' => $dirk['id']])->assertStatus(200);
        $this->assertSame('active', $this->premium($dirk['token'])['status']);
        $this->assertSame('free', $this->premium($erik['token'])['status']);
    }

    public function testExpiredRevokedAndLateTransactions(): void
    {
        $token = $this->account()['token'];
        $this->buyApple($token, ['expiresDate' => (time() - 3600) * 1000])->assertStatus(200);
        $this->assertSame('free', $this->premium($token)['status']);

        // The renewal arrives; then an old transaction sent late doesn't shorten it.
        $this->buyApple($token)->assertStatus(200);
        $this->buyApple($token, ['expiresDate' => (time() + 86400) * 1000])->assertStatus(200);
        $this->assertEqualsWithDelta(time() + 365 * 86400, strtotime($this->premium($token)['until']), 5);

        // Refunded: revoked.
        $this->buyApple($token, ['revocationDate' => time() * 1000])->assertStatus(200);
        $this->assertSame('free', $this->premium($token)['status']);
    }

    public function testAGooglePlaySubscriptionIsCheckedAndAcknowledged(): void
    {
        $account = $this->account();
        $this->googlePurchase(['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => $account['id']]]);
        $premium = $this->expect($this->api('POST', 'premium/google', ['purchaseToken' => 'play-token-1', 'productId' => self::ANDROID], $account['token']), 200)['premium'];
        $this->assertSame('active', $premium['status']);
        $this->assertSame('google', $premium['source']);

        $this->assertSame(['POST', GooglePlay::TOKEN_URL], $this->googleCalls[0]);
        $this->assertSame('GET', $this->googleCalls[1][0]);
        $this->assertStringContainsString('/applications/be.webweaver.apps.caskandlabel/purchases/subscriptionsv2/tokens/play-token-1', $this->googleCalls[1][1]);
        $this->assertStringEndsWith('/purchases/subscriptions/premium_yearly/tokens/play-token-1:acknowledge', $this->googleCalls[2][1]);

        // Already acknowledged: not again; and the access token comes from the cache.
        $this->googleCalls = [];
        $this->googlePurchase(['acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED']);
        $this->api('POST', 'premium/google', ['purchaseToken' => 'play-token-1', 'productId' => self::ANDROID], $account['token'])->assertStatus(200);
        $this->assertCount(1, $this->googleCalls);
        $this->assertSame(hash('sha256', 'play-token-1'), db_connect()->table('subscriptions')->get()->getRowArray()['external_id']);
    }

    public function testRefusedGooglePlayPurchases(): void
    {
        $account = $this->account();
        $this->googlePurchase();
        $this->api('POST', 'premium/google', ['purchaseToken' => 't', 'productId' => 'not_ours'], $account['token'])->assertStatus(422);
        $this->api('POST', 'premium/google', ['purchaseToken' => '', 'productId' => self::ANDROID], $account['token'])->assertStatus(422);

        $this->googlePurchase(['lineItems' => [['productId' => 'premium_monthly', 'expiryTime' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400)]]]);
        $this->api('POST', 'premium/google', ['purchaseToken' => 't', 'productId' => self::ANDROID], $account['token'])->assertStatus(422);

        $this->googlePurchase(['externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => 'aaaaaaaa-0000-0000-0000-000000000000']]);
        $this->api('POST', 'premium/google', ['purchaseToken' => 't', 'productId' => self::ANDROID], $account['token'])->assertStatus(409);

        $this->googleStatus = 410;
        $this->api('POST', 'premium/google', ['purchaseToken' => 't', 'productId' => self::ANDROID], $account['token'])->assertStatus(422);
        $this->googleStatus = 500;
        $this->assertSame('store_unavailable', $this->expect($this->api('POST', 'premium/google', ['purchaseToken' => 't', 'productId' => self::ANDROID], $account['token']), 503)['error']);

        // On hold (payment failed): no Premium now.
        $this->googleStatus = 200;
        $this->googlePurchase(['subscriptionState' => 'SUBSCRIPTION_STATE_ON_HOLD']);
        $this->api('POST', 'premium/google', ['purchaseToken' => 'held', 'productId' => self::ANDROID], $account['token'])->assertStatus(200);
        $this->assertSame('free', $this->premium($account['token'])['status']);
    }

    public function testDailyQuota(): void
    {
        $erik  = $this->account();
        $dirk  = $this->account('dirk@example.com');
        $quota = new DailyQuota('ai_scan', 3);
        $this->assertSame([true, true, true, false], [$quota->take($erik['number']), $quota->take($erik['number']), $quota->take($erik['number']), $quota->take($erik['number'])]);
        $this->assertSame(0, $quota->left($erik['number']));
        $this->assertSame(3, $quota->left($dirk['number']));

        // A scan that timed out gives its use back.
        $quota->giveBack($erik['number']);
        $this->assertTrue($quota->take($erik['number']));

        // Tomorrow (in Brussels) starts again; 23:00 in Brussels is one hour before.
        $this->assertTrue($quota->take($erik['number'], time() + 86400));
        $this->assertSame(3600, $quota->secondsUntilReset((int) strtotime('2026-11-30 22:00:00 UTC')));
        $this->assertFalse((new DailyQuota('ai_scan', 0))->take($dirk['number']));
    }

    public function testDeletingTheAccountRemovesItsPremium(): void
    {
        $account = $this->account();
        $this->buyApple($account['token'])->assertStatus(200);
        (new DailyQuota('ai_scan', 30))->take($account['number']);
        db_connect()->table('premium_trials')->insert(['user_id' => $account['number'], 'started_at' => gmdate('Y-m-d H:i:s')]);
        $this->api('DELETE', 'account', ['password' => 'cask and label 2026 lasanta'], $account['token'])->assertStatus(202);
        foreach (['subscriptions', 'premium_trials', 'usage_counters', 'users'] as $table) {
            $this->assertSame(0, db_connect()->table($table)->countAllResults(), $table);
        }
    }
}
