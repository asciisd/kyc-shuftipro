## KYC ShuftiPro (asciisd/kyc-shuftipro)

ShuftiPro identity verification driver for `asciisd/kyc-core`. Provides hosted journey-based verification flows, webhook handling with signature verification, document download/storage, and data transformation via the ShuftiPro API.

### Key Classes

- `ShuftiProDriver` — Implements `KycDriverInterface`. Supports document verification, face verification, address verification, journey verification, webhook callbacks, and document download.
- `ShuftiProApi` — Facade over `ShuftiProApiService` for direct API calls: `verifyId()`, `verifyFace()`, `verifyIdWithFace()`, `verifyAddress()`, `screenAml()`, `screenWallet()`, `verify()`, `status()`, `delete()`, `accountInfo()`, `accessToken()`, `resendCallback()`, `fraudSignals()`, `downloadProof()`.
- `ShuftiProResult` — What those calls return: `accepted()`, `declined()`, `pending()`, `data()`, `declinedReason()`, `raw`, `toKycResponse()`.
- `ShuftiProApiService` — HTTP client for ShuftiPro API: create verifications, journey verifications, retrieve status.
- `ShuftiProWebhookService` — Handles incoming webhooks and validates signatures.
- `ShuftiProDocumentService` — Downloads and stores verification documents to configured storage disk.
- `ShuftiProTransformer` — Implements `KycDataTransformerInterface`. Maps ShuftiPro extracted data to `StandardizedKycData`.

### Verification (Journey-Based Flow)

ShuftiPro uses hosted journey pages. `createSimpleVerification()` creates a journey verification when journeys are enabled, returning a `KycVerificationResponse` with a `verificationUrl`. The result arrives via webhook.

@verbatim
<code-snippet name="Simple Verification" lang="php">
use Asciisd\KycCore\Facades\Kyc;

$response = Kyc::createSimpleVerification($user, [
    'country' => 'US',
    'language' => 'en',
]);

if ($response->hasVerificationUrl()) {
    return redirect($response->verificationUrl);
}
</code-snippet>
@endverbatim

### Direct API Calls (ShuftiProApi Facade)

Use the facade when the application collects the proofs itself or needs an API operation outside the hosted journey. Images are an uploaded file, a file path or a `data:` URI. Every verification call is billed.

@verbatim
<code-snippet name="Verify an ID through the facade" lang="php">
$result = ShuftiProApi::verifyId($request->file('front'), $request->file('back'), aml: true, options: [
    'country' => 'EG',
]);

if ($result->accepted()) {
    $document = $result->data('document');
} elseif ($result->declined()) {
    $reason = $result->declinedReason();
}

// Save a full identity check on the user's KYC record, when wanted.
Kyc::updateStatusFromResponse($user, $result->toKycResponse());
</code-snippet>
@endverbatim

- Read results from `ShuftiProResult`, not from `ShuftiProResponse::$success` (false for `verification.accepted`).
- Never log a service array or the options: they hold identity images and personal data.
- A selfie the application captured is not a live capture; use the hosted journey when liveness matters.
- A string image argument that does not start with `data:` is read from disk: never pass a user-supplied string without checking that prefix.
- The callback reaches the KYC webhook, which can set a user's KYC status (matched by reference, then email). For AML-only, address or wallet checks pass `'callback_url' => false` and no email, and do not save them with `toKycResponse()`.
- No facade method has been called against the live API yet; `aml: true` on an ID check and `screenWallet()` also go beyond what the documentation states.

### Events (from kyc-core)

- `KycStatusChanged` — Dispatched on every status transition (e.g. `InProgress` → `ReviewPending`).
- `VerificationCompleted` — Dispatched when ShuftiPro reports `verification.accepted`.
- `VerificationFailed` — Dispatched when ShuftiPro reports `verification.declined`.

### Status Mapping

| ShuftiPro Event | KycStatusEnum |
|-----------------|---------------|
| `request.pending` | `RequestPending` |
| `request.received` | `InProgress` |
| `request.invalid` | `VerificationFailed` |
| `request.cancelled` | `VerificationCancelled` |
| `request.timeout` | `RequestTimeout` |
| `review.pending` | `ReviewPending` |
| `verification.accepted` | `VerificationCompleted` |
| `verification.declined` | `Rejected` |
| `verification.cancelled` | `VerificationCancelled` |

### Config

Config file: `config/shuftipro.php`. Key values: `api.client_id`, `api.secret_key`, `api.base_url`, `webhook.secret_key`, `webhook.callback_url`, `webhook.redirect_url`, `idv_journeys.default_journey_id`, `idv_journeys.enabled`, `documents.auto_download`, `documents.storage_disk`.

Publish config: `php artisan vendor:publish --tag=shuftipro-config`
