# Asciisd KYC ShuftiPro Driver

[![Latest Version on Packagist](https://img.shields.io/packagist/v/asciisd/kyc-shuftipro.svg?style=flat-square)](https://packagist.org/packages/asciisd/kyc-shuftipro)
[![Total Downloads](https://img.shields.io/packagist/dt/asciisd/kyc-shuftipro.svg?style=flat-square)](https://packagist.org/packages/asciisd/kyc-shuftipro)
[![License](https://img.shields.io/packagist/l/asciisd/kyc-shuftipro.svg?style=flat-square)](https://packagist.org/packages/asciisd/kyc-shuftipro)
[![PHP Version](https://img.shields.io/packagist/php-v/asciisd/kyc-shuftipro.svg?style=flat-square)](https://packagist.org/packages/asciisd/kyc-shuftipro)

A Laravel package that provides **ShuftiPro integration** for the Asciisd KYC Core package. Features **automatic webhook handling**, **provider-specific status mapping**, and **zero-config infrastructure routes**.

## Package Information

-   **Package**: [asciisd/kyc-shuftipro](https://packagist.org/packages/asciisd/kyc-shuftipro)
-   **Latest Version**: v1.9.0
-   **PHP Requirements**: ^8.3
-   **Laravel Requirements**: ^12.0 | ^13.0
-   **License**: MIT

## ✨ Features

-   **🚀 Zero-Config Setup**: Automatic webhook routes - no manual configuration needed!
-   **🎯 Smart Status Mapping**: ShuftiPro-specific event mapping to standardized KYC statuses
-   **🔄 Complete Integration**: Full API integration with ShuftiPro services
-   **🛣️ Journey Support**: Support for both IDV journeys and direct API verification
-   **🧩 ShuftiProApi Facade**: `ShuftiProApi::verifyId($front, $back)` and one call per ShuftiPro API operation
-   **📁 Document Management**: Automatic document download and storage
-   **🔒 Secure Webhooks**: Signature validation and comprehensive logging
-   **🖼️ Image Processing**: Support for document images, selfies, and verification videos
-   **🔍 Duplicate Detection**: Built-in duplicate account detection
-   **📊 Comprehensive Logging**: Detailed logging for debugging and monitoring
-   **⚡ Auto-Infrastructure**: Webhook endpoints automatically registered by KYC Core

## Installation

```bash
composer require asciisd/kyc-shuftipro
```

## Configuration

Publish the configuration file:

```bash
php artisan vendor:publish --tag=shuftipro-config
```

### Environment Variables

Add these variables to your `.env` file:

```env
# ShuftiPro API Configuration
SHUFTIPRO_CLIENT_ID=your_client_id
SHUFTIPRO_SECRET_KEY=your_secret_key
SHUFTIPRO_BASE_URL=https://api.shuftipro.com

# ShuftiPro Webhook Configuration
SHUFTIPRO_WEBHOOK_SECRET=your_webhook_secret
SHUFTIPRO_CALLBACK_URL=https://yourdomain.com/webhooks/kyc/callback
SHUFTIPRO_REDIRECT_URL=https://yourdomain.com/kyc/complete

# ShuftiPro Journey Configuration
SHUFTIPRO_DEFAULT_JOURNEY_ID=your_journey_id

# ShuftiPro Logging
SHUFTIPRO_LOGGING_ENABLED=true
SHUFTIPRO_LOG_CHANNEL=daily
```

## Usage

### Basic Verification

```php
use Asciisd\KycCore\Facades\Kyc;
use Asciisd\KycCore\DTOs\KycVerificationRequest;

// Create a simple verification
$response = Kyc::createSimpleVerification($user, [
    'country' => 'US',
    'language' => 'en'
]);

// Create a full verification request
$request = new KycVerificationRequest(
    email: 'user@example.com',
    country: 'US',
    language: 'en',
    journeyId: 'your_journey_id'
);

$response = Kyc::createVerification($user, $request);
```

### Journey-based Verification

```php
// Use a specific journey ID
$request = new KycVerificationRequest(
    email: 'user@example.com',
    journeyId: 'your_custom_journey_id',
    allowedCountries: ['US', 'CA', 'GB'],
    deniedCountries: ['IR', 'KP']
);

$response = Kyc::createVerification($user, $request);
```

### ShuftiProApi Facade

`ShuftiProApi` calls ShuftiPro's API directly: you hand it files and plain values, it builds the request and returns a result object. The alias is registered automatically, so no import is needed.

```php
// Verify an ID from its images. ShuftiPro reads the name, date of birth,
// document number and expiry date from the image.
$result = ShuftiProApi::verifyId($front, $back);

// The same, plus an AML check on the identity read from the ID.
$result = ShuftiProApi::verifyId($front, $back, aml: true);

// A selfie, or an ID matched against a selfie.
$result = ShuftiProApi::verifyFace($selfie);
$result = ShuftiProApi::verifyIdWithFace($front, $back, $selfie);

// An address document.
$result = ShuftiProApi::verifyAddress($utilityBill, '10 Nile St, Cairo');

// AML screening of a person: no document, no user interaction.
$result = ShuftiProApi::screenAml('Jane', 'Doe', '1990-01-01');

// Sanctions screening of a crypto wallet address.
$result = ShuftiProApi::screenWallet('0x1a2b3c4d5e6f7890abcdef1234567890abcdef12');

if ($result->accepted()) {
    $result->data('document');      // what ShuftiPro read from the ID
} elseif ($result->declined()) {
    $result->declinedReason();
}
```

#### Methods

| Method | What it does |
|---|---|
| `verifyId($front, $back = null, bool $aml = false, array $options = [])` | Verifies an identity document with OCR; `$aml` adds an AML check |
| `verifyFace($selfie, array $options = [])` | Verifies a selfie you captured |
| `verifyIdWithFace($front, $back, $selfie, bool $aml = false, array $options = [])` | Verifies the ID and matches the selfie to its photo |
| `verifyAddress($proof, string $fullAddress, array $options = [])` | Verifies that an address document shows the address |
| `screenAml(string $firstName, ?string $lastName = null, ?string $dob = null, array $settings = [], array $options = [])` | Screens a person against sanctions, PEP and adverse media lists |
| `screenWallet(string $addressOrEntity, array $settings = [], array $options = [])` | Screens a crypto wallet address or entity name |
| `verify(array $services, array $options = [])` | Sends any ShuftiPro services as you give them |
| `status(string $reference, bool $withImages = false)` | Current state and result of a verification |
| `delete(string $reference, string $comment)` | Deletes the data ShuftiPro holds for a verification |
| `accountInfo()` | Account name, status, balance and plan usage (array) |
| `accessToken()` | An access token valid for one hour (string) |
| `resendCallback(string $reference, string $event)` | Asks ShuftiPro to send a callback again (array) |
| `fraudSignals(string $reference, bool $detailed = false)` | Fraud signals score of a verification (array) |
| `downloadProof(string $proofUrl, ?string $accessToken = null)` | Contents of a proof image, video or PDF (string) |
| `encodeProof($file)` | The base64 data URI of a file (string) |

The first nine return a `ShuftiProResult`. Every method throws a `ShuftiProException` when ShuftiPro answers with an error status.

#### Images

`$front`, `$back`, `$selfie` and `$proof` each take one of:

-   an uploaded file (`$request->file('front')`, or any `SplFileInfo`)
-   a file path
-   a ready data URI (`data:image/jpeg;base64,...`)

The facade builds the base64 itself. Raw file contents and bare base64 are not accepted. Images are JPG, PNG or PDF up to 16 MB; videos are MP4 or MOV up to 20 MB.

A string that does not start with `data:` is read from the server's disk as a file path. So never pass a string a user sent unless you have checked it starts with `data:`; otherwise a user could name a server file and have it uploaded to ShuftiPro. Uploaded files (`$request->file(...)`) are always safe.

#### Options and settings

`$options` holds ShuftiPro's top-level request parameters. The common ones:

```php
ShuftiProApi::verifyId($front, $back, options: [
    'reference'    => 'kyc-1042',                     // generated when left out
    'email'        => $user->email,                   // sent only when given
    'country'      => 'EG',
    'language'     => 'ar',
    'callback_url' => 'https://example.com/webhook',  // SHUFTIPRO_CALLBACK_URL when left out; false sends none
    'ttl'          => 90,
]);
```

`$settings`, on the two screening methods, is merged into the AML check itself:

```php
ShuftiProApi::screenAml('Jane', 'Doe', '1990-01-01', settings: [
    'match_score' => '85',                    // 0 loose to 100 exact
    'filters'     => ['sanction', 'pep'],
    'ongoing'     => '1',                     // keep monitoring, production accounts only
]);
```

#### Any other ShuftiPro product

`verify()` passes service arrays through untouched, so it reaches products without a named method:

```php
$result = ShuftiProApi::verify(
    ['kyb' => ['company_name' => 'Acme Ltd']],
    ['country' => 'GB'],
);

$result->verificationUrl();   // set when the services carried no proofs (hosted page)
```

Each service must be an array, and a service may not be named `reference`, `callback_url`, `redirect_url`, `email`, `country` or `language`.

#### The result

| Call | Returns |
|---|---|
| `$result->accepted()` | true on `verification.accepted` |
| `$result->declined()` | true on `verification.declined` |
| `$result->pending()` | true on `request.pending`, `request.received` or `review.pending` |
| `$result->reference`, `$result->event` | the reference and the event |
| `$result->result('document')` | pass or fail flags of one service; all of them with no argument |
| `$result->data('document')` | the data ShuftiPro verified; all services with no argument |
| `$result->additionalData()` | extra fields read from the document |
| `$result->declinedReason()`, `$result->declinedCodes()` | why it was declined |
| `$result->verificationUrl()` | the hosted page, when there is one |
| `$result->error()` | ShuftiPro's error object, when there is one |
| `$result->raw` | the whole response |

The facade itself writes nothing to your database. To save the outcome of a full identity check on the user's KYC record:

```php
use Asciisd\KycCore\Facades\Kyc;

Kyc::updateStatusFromResponse($user, $result->toKycResponse());
```

Do that only for a check that should decide the user's KYC status. Saving an AML-only, address-only or wallet result would set the whole KYC record from it: a declined AML check would mark a verified user as rejected, and a wallet result (which has no event) would put the record back in progress.

#### The callback can change a user's KYC status

Unless you turn it off, every verification call also sends ShuftiPro your callback URL, and ShuftiPro posts the result to the package's KYC webhook. The webhook looks for a KYC record with that reference, and when it finds none it falls back to the user with the same email. So:

-   **A partial check with `email` in the options can overwrite that user's KYC status**, exactly as saving it by hand would.
-   **Without an email and with an unknown reference**, the webhook answers 404 and logs the payload.

For AML, address and wallet checks that should not touch the KYC record, send no callback and no email:

```php
ShuftiProApi::screenAml('Jane', 'Doe', '1990-01-01', options: ['callback_url' => false]);
```

Keep the callback when you use ongoing AML monitoring, since its updates arrive only by callback.

#### Other endpoints

```php
ShuftiProApi::status('kyc-1042')->accepted();
ShuftiProApi::delete('kyc-1042', 'Customer asked for erasure');
ShuftiProApi::accountInfo();                                   // name, status, balance, plan usage
ShuftiProApi::accessToken();                                   // valid for one hour
ShuftiProApi::resendCallback('kyc-1042', 'verification.accepted');
ShuftiProApi::fraudSignals('kyc-1042', detailed: true);

// Proof URLs come from a status response and last 15 minutes.
$image = ShuftiProApi::downloadProof($proofUrl);
```

`downloadProof()` sends the access token only to an `https` address on `shuftipro.com`, sends no account credentials and follows no redirects.

#### What to know before relying on it

-   **Every verification call is billed** (the `verify...` and `screen...` methods), and AML is billed as its own service. That is why `$aml` is off unless you ask for it. With `aml: true`, a `background_checks` entry in `$options` is replaced.
-   **A selfie you capture yourself is not a live capture.** Use the hosted journey when liveness matters.
-   **ShuftiPro rejects screenshots, photocopies and black-and-white images** unless the document's `verification_instructions` allow them (send those through `verify()`).
-   **The result is delivered twice.** ShuftiPro also posts it to the callback URL (see above). If the webhook saves it and you save it yourself too, status listeners can run twice, so keep them idempotent.
-   **Timeouts.** Upload and verification share `SHUFTIPRO_TIMEOUT` (30 seconds by default). A timeout throws Laravel's `ConnectionException`, not a `ShuftiProException`; pass your own `reference` so you can match the callback that still arrives.
-   **Logging.** These calls log only the reference, the service names and the resulting event. The webhook logs the whole callback payload, which holds the data read from the document.

#### Not yet confirmed against the live API

No method of the facade has been called against the live API yet: it is built from ShuftiPro's documentation, including the endpoint addresses and parameter names. Run each call you rely on once with real keys before shipping it. Two parts also go beyond what the documentation states:

-   **`aml: true` on an ID check** sends the AML check with an empty name and date of birth, for ShuftiPro to take from the document. The documentation describes this for the hosted flow only. If ShuftiPro rejects it, call `screenAml()` with the name from `$result->data('document')`.
-   **`screenWallet()`**: the documentation gives the request body and names no endpoint, so the main one is used. Its sample response has no event and its own shape (`risk_level`, `match_status` and `hits` under `content.data`), so read the outcome from `$result->raw`; `accepted()` and `declined()` answer only if ShuftiPro returns an event. It screens an address against lists and does not prove who owns the wallet.

### Offsite Verification Through the Driver

The driver offers the same offsite call for code that works with `KycVerificationResponse`:

```php
use Asciisd\KycShuftiPro\Drivers\ShuftiProDriver;

$response = app(ShuftiProDriver::class)->createOffsiteVerification($user, [
    'document' => ['proof' => ShuftiProApi::encodeProof($front), 'supported_types' => ['id_card']],
], ['country' => 'EG', 'language' => 'en']);

Kyc::updateStatusFromResponse($user, $response);
```

Read the outcome from `$response->event`, not from `$response->success`: on this older response class `success` is false for `verification.accepted`. The facade's result object does not have that problem.

### 🚀 Automatic Webhook Handling

**NEW!** Webhooks are now handled automatically - no manual route setup required!

#### Auto-Registered Webhook Routes

The KYC Core package automatically registers these routes:

```php
POST   /api/kyc/webhook                 // ✅ Use this URL in ShuftiPro dashboard
POST   /api/kyc/webhook/callback        // ✅ Alternative webhook endpoint
GET    /api/kyc/verification/complete   // ✅ Verification completion callback
```

#### ShuftiPro Configuration

Simply configure your ShuftiPro webhook URL to:

```env
SHUFTIPRO_CALLBACK_URL=https://yourdomain.com/api/kyc/webhook
```

#### Benefits

-   ✅ **Zero Setup** - Works immediately after installation
-   ✅ **Automatic Processing** - Webhooks processed with proper status mapping
-   ✅ **Secure** - Built-in signature validation
-   ✅ **Logged** - Comprehensive logging for debugging
-   ✅ **Consistent** - Same behavior across all applications

#### Manual Webhook Processing (Optional)

If you need custom webhook handling:

```php
// Optional: Custom webhook processing
$response = Kyc::processWebhook($request->all(), $request->headers->all());

if ($response->isSuccessful()) {
    // Custom logic after successful verification
}
```

### Document Management

```php
// Download documents for a user
$documents = Kyc::downloadDocuments($user, $reference);

// The documents are automatically stored in your configured storage disk
```

## Configuration

### API Configuration

```php
// config/shuftipro.php
'api' => [
    'client_id' => env('SHUFTIPRO_CLIENT_ID'),
    'secret_key' => env('SHUFTIPRO_SECRET_KEY'),
    'base_url' => env('SHUFTIPRO_BASE_URL', 'https://api.shuftipro.com'),
    'timeout' => env('SHUFTIPRO_TIMEOUT', 30),
],
```

### Webhook Configuration

```php
'webhook' => [
    'secret_key' => env('SHUFTIPRO_WEBHOOK_SECRET'),
    'callback_url' => env('SHUFTIPRO_CALLBACK_URL'),
    'redirect_url' => env('SHUFTIPRO_REDIRECT_URL'),
    'signature_validation' => env('SHUFTIPRO_WEBHOOK_SIGNATURE_VALIDATION', true),
],
```

### Document Configuration

```php
'documents' => [
    'auto_download' => env('SHUFTIPRO_AUTO_DOWNLOAD_DOCUMENTS', true),
    'storage_disk' => env('SHUFTIPRO_DOCUMENT_STORAGE_DISK', 's3'),
    'storage_path' => env('SHUFTIPRO_DOCUMENT_STORAGE_PATH', 'shuftipro/documents'),
    'allowed_types' => ['jpg', 'jpeg', 'png', 'pdf', 'mp4'],
    'max_file_size' => env('SHUFTIPRO_MAX_FILE_SIZE', 10485760), // 10MB
],
```

## Supported Features

### Document Types

-   Identity documents (passport, driver's license, national ID)
-   Address verification documents
-   Selfie verification
-   Video verification
-   Verification reports

### Verification Methods

-   IDV Journey verification
-   Direct API verification
-   Offsite verification of an ID, a selfie or an address document you collected yourself
-   AML screening of a person and sanctions screening of a crypto wallet
-   Custom journey configurations
-   Country-specific verification rules

### Security Features

-   Webhook signature validation
-   Secure document storage
-   Duplicate account detection
-   Comprehensive audit logging

## Events

The package fires standard KYC events that you can listen to:

```php
use Asciisd\KycCore\Events\VerificationStarted;
use Asciisd\KycCore\Events\VerificationCompleted;
use Asciisd\KycCore\Events\VerificationFailed;

Event::listen(VerificationCompleted::class, function ($event) {
    // Handle successful verification
    Log::info('ShuftiPro verification completed for user: ' . $event->user->id);
});
```

## Error Handling

The package includes comprehensive error handling:

```php
use Asciisd\KycShuftiPro\Exceptions\ShuftiProException;

try {
    $response = Kyc::createVerification($user, $request);
} catch (ShuftiProException $e) {
    // Handle ShuftiPro-specific errors
    Log::error('ShuftiPro error: ' . $e->getMessage());
}
```

## Testing

```bash
composer test
```

## 🎯 ShuftiPro Status Mapping

The driver automatically maps ShuftiPro events to standardized KYC statuses:

```php
// ShuftiPro Event → KYC Status
'request.pending'           → RequestPending
'verification.pending'      → InProgress
'verification.in_progress'  → InProgress
'verification.review_pending' → ReviewPending
'verification.completed'    → Completed
'verification.approved'     → Completed
'verification.accepted'     → VerificationCompleted
'verification.failed'       → VerificationFailed
'verification.declined'     → Rejected
'verification.cancelled'    → VerificationCancelled
'request.timeout'          → RequestTimeout
```

### Benefits

-   ✅ **Automatic Mapping** - No manual status handling required
-   ✅ **Standardized** - Consistent status across all KYC providers
-   ✅ **Provider-Specific** - Handles ShuftiPro's unique event names
-   ✅ **Extensible** - Easy to add new event mappings

## API Reference

### ShuftiProApi Methods

See [ShuftiProApi Facade](#shuftiproapi-facade) for every method and the result object.

### ShuftiProDriver Methods

-   `createVerification(Model $user, KycVerificationRequest $request): KycVerificationResponse`
-   `createSimpleVerification(Model $user, array $options = []): KycVerificationResponse`
-   `createOffsiteVerification(Model $user, array $services, array $options = []): KycVerificationResponse`
-   `retrieveVerification(string $reference): KycVerificationResponse`
-   `processWebhook(array $payload, array $headers = []): KycVerificationResponse`
-   `downloadDocuments(Model $user, string $reference): array`
-   `validateWebhookSignature(array $payload, array $headers): bool`

### Response Data

The package returns comprehensive verification data including:

-   Verification status and results
-   Extracted document data
-   Document image URLs
-   Verification video URLs
-   Duplicate detection results
-   Decline reasons (if applicable)

## Contributing

Please see [CONTRIBUTING.md](CONTRIBUTING.md) for details.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
