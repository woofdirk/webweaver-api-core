<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Premium\AppleTransaction;
use Webweaver\Core\Libraries\Premium\Premium;
use Webweaver\Core\Libraries\Sync\EditTime;

/**
 * Premium (Cask & Label spec 02 §8): `GET /premium`, `POST /premium/trial`, `POST /premium/apple`,
 * `POST /premium/google`. Every answer is `{premium}`. An app adds its own fields (Cask & Label: free group, AI scans
 * left) by extending this controller, overriding [premiumJson] and passing its class to `Routes::premium()`.
 */
class PremiumController extends ApiController
{
    public function show(): ResponseInterface
    {
        return $this->answer();
    }

    /**
     * `{startedAt?}`: the trial month, once per account. A start in the past keeps a trial begun on the phone; one more
     * than 5 minutes in the future (a phone clock far ahead) counts as now, as all phone times do (EditTime).
     */
    public function startTrial(): ResponseInterface
    {
        $input     = $this->input();
        $startedAt = null;
        if (isset($input['startedAt'])) {
            $parsed = EditTime::parse((string) $input['startedAt']);
            if ($parsed === null) {
                return $this->invalid(['startedAt' => 'invalid_field']);
            }
            $startedAt = (int) strtotime($parsed . ' UTC');
        }
        $error = (new Premium())->startTrial((int) service('currentUser')->id(), $startedAt);
        if ($error === 'invalid_field') {
            return $this->invalid(['startedAt' => 'invalid_field']);
        }

        return $error !== null ? $this->fail(409, $error) : $this->answer();
    }

    /** `{signedTransaction}`: a StoreKit 2 transaction (JWS), checked here without asking Apple. */
    public function apple(): ResponseInterface
    {
        $result = AppleTransaction::verify((string) ($this->input()['signedTransaction'] ?? ''), config('WebweaverCore')->appleRootFingerprints);
        $claims = $result['claims'];
        $config = config('WebweaverCore');
        if ($claims === null
            || ! in_array($claims['bundleId'] ?? null, $config->appleAudiences, true)
            || ! in_array($claims['productId'] ?? null, $config->premiumProducts[Premium::APPLE] ?? [], true)
            || ! is_numeric($claims['expiresDate'] ?? null)
            || ! is_string($claims['originalTransactionId'] ?? null)) {
            log_message('notice', 'apple-purchase-refused: {reason}', ['reason' => $result['reason'] ?? 'wrong_app_or_product']);

            return $this->fail(422, 'purchase_invalid');
        }
        $error = (new Premium())->record(service('currentUser')->get(), Premium::APPLE, [
            'externalId'   => $claims['originalTransactionId'],
            'productId'    => $claims['productId'],
            'expiresAt'    => intdiv((int) $claims['expiresDate'], 1000),
            'revokedAt'    => is_numeric($claims['revocationDate'] ?? null) ? intdiv((int) $claims['revocationDate'], 1000) : null,
            'accountToken' => isset($claims['appAccountToken']) ? (string) $claims['appAccountToken'] : null,
            'environment'  => isset($claims['environment']) ? (string) $claims['environment'] : null,
        ]);

        return $error !== null ? $this->fail(409, $error) : $this->answer();
    }

    /** `{purchaseToken, productId}`: checked with Google, and acknowledged when it isn't yet. */
    public function google(): ResponseInterface
    {
        $input     = $this->input();
        $token     = (string) ($input['purchaseToken'] ?? '');
        $productId = (string) ($input['productId'] ?? '');
        if ($token === '' || ! in_array($productId, config('WebweaverCore')->premiumProducts[Premium::GOOGLE] ?? [], true)) {
            return $this->fail(422, 'purchase_invalid');
        }
        $play   = service('googlePlay');
        $result = $play->subscription($token);
        if ($result['reason'] === 'unavailable') {
            return $this->fail(503, 'store_unavailable');
        }
        $purchase = $result['purchase'];
        $items    = array_values(array_filter($purchase['lineItems'] ?? [], static fn ($item): bool => ($item['productId'] ?? null) === $productId));
        $state    = (string) ($purchase['subscriptionState'] ?? '');
        if ($purchase === null || $items === [] || $state === 'SUBSCRIPTION_STATE_PENDING') {
            return $this->fail(422, 'purchase_invalid');
        }
        $expires = max(array_map(static fn ($item): int => (int) strtotime((string) ($item['expiryTime'] ?? '')), $items));
        // On hold or paused: no access now, whatever the end date says.
        $revoked = in_array($state, ['SUBSCRIPTION_STATE_ON_HOLD', 'SUBSCRIPTION_STATE_PAUSED'], true) ? time() : null;

        $error = (new Premium())->record(service('currentUser')->get(), Premium::GOOGLE, [
            'externalId'    => hash('sha256', $token),
            'productId'     => $productId,
            'expiresAt'     => $expires,
            'revokedAt'     => $revoked,
            'accountToken'  => $purchase['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? null,
            'environment'   => isset($purchase['testPurchase']) ? 'Test' : 'Production',
            'purchaseToken' => $token,
        ]);
        if ($error !== null) {
            return $this->fail(409, $error);
        }
        if (($purchase['acknowledgementState'] ?? '') === 'ACKNOWLEDGEMENT_STATE_PENDING') {
            $play->acknowledge($productId, $token);
        }

        return $this->answer();
    }

    /** The `premium` object of the answers; an app adds its own fields here. */
    protected function premiumJson(array $user): array
    {
        return (new Premium())->status((int) $user['id']);
    }

    private function answer(): ResponseInterface
    {
        return $this->json(['premium' => $this->premiumJson(service('currentUser')->get())]);
    }
}
