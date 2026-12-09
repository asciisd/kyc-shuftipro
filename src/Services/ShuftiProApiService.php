<?php

namespace Asciisd\KycShuftiPro\Services;

use Asciisd\KycShuftiPro\DTOs\ShuftiProRequest;
use Asciisd\KycShuftiPro\DTOs\ShuftiProResponse;
use Asciisd\KycShuftiPro\DTOs\ShuftiProResult;
use Asciisd\KycShuftiPro\Exceptions\ShuftiProException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SplFileInfo;

class ShuftiProApiService
{
    /**
     * Top-level request parameters, which a service array may never replace.
     */
    private const RESERVED_KEYS = ['reference', 'callback_url', 'redirect_url', 'email', 'country', 'language'];

    /**
     * Document types an ID check accepts.
     */
    private const ID_TYPES = ['id_card', 'passport', 'driving_license'];

    /**
     * An AML check with no name or date of birth, so Shufti Pro takes them from the document.
     * Unconfirmed for offsite requests: the docs describe it for the hosted flow.
     */
    private const AML_FROM_DOCUMENT = ['name' => '', 'dob' => ''];

    private string $baseUrl;

    private string $clientId;

    private string $secretKey;

    private int $timeout;

    private bool $loggingEnabled;

    private string $logChannel;

    public function __construct()
    {
        $clientId = config('shuftipro.api.client_id');
        $secretKey = config('shuftipro.api.secret_key');

        if (empty($clientId) || empty($secretKey)) {
            throw new ShuftiProException('ShuftiPro API credentials are not configured');
        }

        $this->baseUrl = config('shuftipro.api.base_url', 'https://api.shuftipro.com');
        $this->clientId = $clientId;
        $this->secretKey = $secretKey;
        $this->timeout = config('shuftipro.api.timeout', 30);
        $this->loggingEnabled = config('shuftipro.logging.enabled', true);
        $this->logChannel = config('shuftipro.logging.channel', 'daily');
    }

    /**
     * Create a verification request
     */
    public function createVerification(ShuftiProRequest $request): ShuftiProResponse
    {
        $payload = $this->buildVerificationPayload($request);

        $this->logActivity('Creating verification request', $payload);

        $response = $this->request('POST', $this->baseUrl, $payload);

        $this->logActivity('API Response', [
            'status' => $response->status(),
            'headers' => $response->headers(),
            'body' => $response->body(),
        ]);

        if (! $response->successful()) {
            throw new ShuftiProException('Failed to create verification request: HTTP '.$response->status().' - '.$response->body());
        }

        $responseData = $response->json();
        $this->logActivity('Verification request response', $responseData);

        return ShuftiProResponse::fromApiResponse($responseData);
    }

    /**
     * Create a simple verification with minimal configuration
     */
    public function createSimpleVerification(string $email, string $country = ''): ShuftiProResponse
    {
        $reference = $this->generateReference();

        $request = new ShuftiProRequest(
            email: $email,
            country: $country,
            reference: $reference,
            callbackUrl: $this->getCallbackUrl(),
            redirectUrl: $this->getRedirectUrlWithType($reference, 'simple'),
        );

        return $this->createVerification($request);
    }

    /**
     * Create a journey-based verification
     */
    public function createJourneyVerification(string $email, string $country = '', string $language = 'en', string $journeyId = ''): ShuftiProResponse
    {
        $reference = $this->generateReference();

        $request = new ShuftiProRequest(
            email: $email,
            country: $country,
            language: $language,
            reference: $reference,
            callbackUrl: $this->getCallbackUrl(),
            redirectUrl: $this->getRedirectUrlWithType($reference, 'journey'),
            journeyId: $journeyId,
        );

        return $this->createVerification($request);
    }

    /**
     * Send any Shufti Pro services in one verification request.
     *
     * Services that carry their proofs are verified at once (offsite) and the result is in the
     * response; services without proofs return a hosted verification URL.
     *
     * @param  array<string, array<string, mixed>>  $services  Shufti Pro service objects keyed by service name,
     *                                                         e.g. ['document' => ['proof' => 'data:image/jpeg;base64,...']]
     * @param  array<string, mixed>  $options  Top-level request parameters: reference, email, country, language,
     *                                         callback_url (false to send none), ttl, verification_mode, ...
     */
    public function verify(array $services, array $options = []): ShuftiProResult
    {
        $invalidServices = array_keys(array_filter(
            $services,
            fn (mixed $service, int|string $name): bool => ! is_string($name) || in_array($name, self::RESERVED_KEYS, true) || ! is_array($service),
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($services === [] || $invalidServices !== []) {
            throw new ShuftiProException(
                'A verification needs at least one service, each an array under a Shufti Pro service name. Invalid: ['.implode(', ', $invalidServices).']'
            );
        }

        $payload = [...$options, ...$services];
        $payload['reference'] = ($options['reference'] ?? '') ?: $this->generateReference();

        // 'callback_url' => false sends none: the callback reaches the KYC webhook, which can
        // rewrite a user's KYC status from a partial check such as AML alone.
        $callbackUrl = $options['callback_url'] ?? config('shuftipro.webhook.callback_url');

        if ($callbackUrl) {
            $payload['callback_url'] = $callbackUrl;
        } else {
            unset($payload['callback_url']);
        }

        // Services and options hold identity images and personal data, so only names are logged.
        $this->logActivity('Creating verification request', [
            'reference' => $payload['reference'],
            'services' => array_keys($services),
        ]);

        $data = $this->decode(
            $this->request('POST', $this->baseUrl, $payload),
            'Failed to create verification request',
        );

        $this->logActivity('Verification response', [
            'reference' => $data['reference'] ?? null,
            'event' => $data['event'] ?? 'unknown',
        ]);

        return ShuftiProResult::fromArray($data);
    }

    /**
     * Verify an identity document from its images. Shufti Pro reads the name, date of birth,
     * document number and expiry date from the image.
     *
     * @param  bool  $aml  Also screen the identity read from the document against AML lists (billed as its own service)
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function verifyId(SplFileInfo|string $front, SplFileInfo|string|null $back = null, bool $aml = false, array $options = []): ShuftiProResult
    {
        return $this->verify([
            'document' => $this->documentService($front, $back),
            ...($aml ? ['background_checks' => self::AML_FROM_DOCUMENT] : []),
        ], $options);
    }

    /**
     * Verify a selfie the application captured. This is not a live capture: use the hosted
     * journey when liveness matters.
     *
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function verifyFace(SplFileInfo|string $selfie, array $options = []): ShuftiProResult
    {
        return $this->verify(['face' => ['proof' => $this->encodeProof($selfie)]], $options);
    }

    /**
     * Verify an identity document and match the selfie against the photo on it.
     *
     * @param  bool  $aml  Also screen the identity read from the document against AML lists (billed as its own service)
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function verifyIdWithFace(
        SplFileInfo|string $front,
        SplFileInfo|string|null $back,
        SplFileInfo|string $selfie,
        bool $aml = false,
        array $options = [],
    ): ShuftiProResult {
        return $this->verify([
            'document' => $this->documentService($front, $back),
            'face' => ['proof' => $this->encodeProof($selfie)],
            ...($aml ? ['background_checks' => self::AML_FROM_DOCUMENT] : []),
        ], $options);
    }

    /**
     * Verify that an address document shows the given address.
     *
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function verifyAddress(SplFileInfo|string $proof, string $fullAddress, array $options = []): ShuftiProResult
    {
        return $this->verify([
            'address' => [
                'proof' => $this->encodeProof($proof),
                'full_address' => $fullAddress,
                'address_fuzzy_match' => '1',
            ],
        ], $options);
    }

    /**
     * Screen a person against sanctions, PEP and adverse media lists. No document or user interaction.
     *
     * @param  string|null  $dob  yyyy-mm-dd
     * @param  array<string, mixed>  $settings  Merged into background_checks: filters, match_score, ongoing,
     *                                          countries, alias_search, rca_search
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function screenAml(
        string $firstName,
        ?string $lastName = null,
        ?string $dob = null,
        array $settings = [],
        array $options = [],
    ): ShuftiProResult {
        $checks = [
            ...$settings,
            'name' => array_filter(['first_name' => $firstName, 'last_name' => $lastName], fn (?string $part): bool => $part !== null),
        ];

        if ($dob !== null) {
            $checks['dob'] = $dob;
        }

        return $this->verify(['background_checks' => $checks], $options);
    }

    /**
     * Screen a crypto wallet address (or an entity name) against sanctions, warning and adverse media lists.
     * It does not prove that anyone owns the wallet.
     *
     * Unconfirmed against the live API: Shufti Pro's pages name no endpoint for this call (the main one
     * is assumed) and show a response without an event (risk_level, match_status and hits under
     * content.data). Read the outcome from $result->raw until a live call settles it.
     *
     * @param  array<string, mixed>  $settings  Merged into background_checks: filters (sanction, warning,
     *                                          adverse-media), match_score, ongoing
     * @param  array<string, mixed>  $options  Top-level request parameters, see verify()
     */
    public function screenWallet(string $addressOrEntity, array $settings = [], array $options = []): ShuftiProResult
    {
        return $this->verify(
            ['background_checks' => [...$settings, 'name' => ['full_name' => $addressOrEntity]]],
            [...$options, 'is_crypto_request' => '1'],
        );
    }

    /**
     * Create an offsite verification: the caller supplies the proofs itself and Shufti Pro
     * verifies them without opening a hosted page. Kept for the driver; new code calls verify().
     *
     * @param  array<string, array<string, mixed>>  $services  Shufti Pro service objects keyed by service name
     */
    public function createOffsiteVerification(
        string $email,
        array $services,
        string $country = '',
        string $language = 'en',
        ?string $reference = null,
    ): ShuftiProResponse {
        $result = $this->verify($services, array_filter([
            'reference' => $reference,
            'email' => $email,
            'country' => $country,
            'language' => $language,
        ], fn (?string $value): bool => $value !== null));

        return ShuftiProResponse::fromApiResponse($result->raw);
    }

    /**
     * Get the current state and result of a verification.
     */
    public function status(string $reference, bool $withImages = false): ShuftiProResult
    {
        $payload = ['reference' => $reference];

        if ($withImages) {
            $payload['get_images'] = 1;
        }

        return ShuftiProResult::fromArray($this->decode(
            $this->request('POST', $this->baseUrl.'/status', $payload),
            'Failed to get verification status',
        ));
    }

    /**
     * Delete the data Shufti Pro holds for a verification.
     *
     * @param  string  $comment  The reason, 5 to 100 characters
     */
    public function delete(string $reference, string $comment): ShuftiProResult
    {
        return ShuftiProResult::fromArray($this->decode(
            $this->request('POST', $this->baseUrl.'/delete', ['reference' => $reference, 'comment' => $comment]),
            'Failed to delete verification',
        ));
    }

    /**
     * Get the account name, status (production or trial), balance and plan usage.
     *
     * @return array<string, mixed>
     */
    public function accountInfo(): array
    {
        return $this->decode(
            $this->request('GET', $this->baseUrl.'/account/info'),
            'Failed to get account info',
        );
    }

    /**
     * Get an access token, valid for one hour, for downloading proofs.
     */
    public function accessToken(): string
    {
        $data = $this->decode(
            $this->request('POST', $this->baseUrl.'/get/access/token'),
            'Failed to get access token',
        );

        if (empty($data['access_token'])) {
            throw new ShuftiProException('Failed to get access token: none in the response');
        }

        return $data['access_token'];
    }

    /**
     * Ask Shufti Pro to send the callback of a verification again. Each callback can be
     * resent once per hour; further requests are scheduled.
     *
     * @return array<string, mixed>
     */
    public function resendCallback(string $reference, string $event): array
    {
        return $this->decode(
            $this->request('POST', $this->baseUrl.'/callback/resend', ['reference' => $reference, 'event' => $event]),
            'Failed to resend callback',
        );
    }

    /**
     * Get the fraud signals score of a verification.
     *
     * @return array<string, mixed>
     */
    public function fraudSignals(string $reference, bool $detailed = false): array
    {
        return $this->decode(
            $this->request('POST', $this->baseUrl.'/fraud-signals', ['reference' => $reference, 'detailed' => $detailed]),
            'Failed to get fraud signals',
        );
    }

    /**
     * Download a proof (image, video or PDF) from a proof URL found in a status response.
     * The URL is valid for 15 minutes.
     *
     * @return string The file contents
     */
    public function downloadProof(string $proofUrl, ?string $accessToken = null): string
    {
        $host = (string) parse_url($proofUrl, PHP_URL_HOST);

        // The access token is sent to this URL, so it must be Shufti Pro's own.
        if (parse_url($proofUrl, PHP_URL_SCHEME) !== 'https' || ! ($host === 'shuftipro.com' || str_ends_with($host, '.shuftipro.com'))) {
            throw new ShuftiProException('Proof URL is not a Shufti Pro https address');
        }

        // No Basic auth here: the endpoint takes the access token and nothing else.
        // Redirects are not followed either, so the token cannot be carried to another host.
        $response = Http::timeout($this->timeout)
            ->withoutRedirecting()
            ->post($proofUrl, ['access_token' => $accessToken ?? $this->accessToken()]);

        if (! $response->successful()) {
            throw new ShuftiProException('Failed to download proof: HTTP '.$response->status());
        }

        return $response->body();
    }

    /**
     * Turn a proof file into the base64 data URI Shufti Pro expects.
     *
     * @param  SplFileInfo|string  $file  An uploaded file, a file path, or a ready data: URI.
     *                                    A string is read from disk unless it starts with data:, so
     *                                    check that a user-supplied string does before passing it.
     */
    public function encodeProof(SplFileInfo|string $file): string
    {
        if (is_string($file) && str_starts_with($file, 'data:')) {
            return $file;
        }

        $path = $file instanceof SplFileInfo ? $file->getPathname() : $file;

        // A long string is image data passed by mistake, so it is never echoed into the message.
        if (strlen($path) > 255 || str_contains($path, '://')) {
            throw new ShuftiProException('A proof must be an uploaded file, a file path or a data: URI');
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new ShuftiProException('Proof file is not readable: '.$path);
        }

        return 'data:'.mime_content_type($path).';base64,'.base64_encode(file_get_contents($path));
    }

    /**
     * Retrieve verification data by reference
     */
    public function retrieveVerification(string $reference, bool $withImages = false): ShuftiProResponse
    {
        $this->logActivity('Retrieving verification data', ['reference' => $reference, 'with_images' => $withImages]);

        $payload = [
            'reference' => $reference,
        ];

        if ($withImages) {
            $payload['get_images'] = 1;
        }

        $response = $this->request('POST', $this->baseUrl.'/status', $payload);

        if (! $response->successful()) {
            throw new ShuftiProException('Failed to retrieve verification data: '.$response->body());
        }

        $responseData = $response->json();
        $this->logActivity('Verification status response', $responseData);

        return ShuftiProResponse::fromApiResponse($responseData);
    }

    /**
     * Retrieve verification data using explicit credentials (for cross-environment retrieval).
     */
    public function retrieveWithCredentials(
        string $reference,
        string $clientId,
        string $secretKey,
        string $baseUrl,
        bool $withImages = true,
    ): ShuftiProResponse {
        $this->logActivity('Retrieving verification from external environment', [
            'reference' => $reference,
            'base_url' => $baseUrl,
        ]);

        $payload = ['reference' => $reference];

        if ($withImages) {
            $payload['get_images'] = 1;
        }

        $response = $this->request('POST', $baseUrl.'/status', $payload, $clientId, $secretKey);

        if (! $response->successful()) {
            throw new ShuftiProException(
                'Failed to retrieve verification from external environment: HTTP '.$response->status().' - '.$response->body()
            );
        }

        $responseData = $response->json();
        $this->logActivity('External environment verification response', [
            'reference' => $reference,
            'event' => $responseData['event'] ?? 'unknown',
        ]);

        return ShuftiProResponse::fromApiResponse($responseData);
    }

    /**
     * Build verification payload
     */
    private function buildVerificationPayload(ShuftiProRequest $request): array
    {
        $reference = $request->reference ?? $this->generateReference();

        $payload = [
            'reference' => $reference,
            'email' => $request->email,
            'country' => $request->country,
            'language' => $request->language,
            'callback_url' => $request->callbackUrl ?? $this->getCallbackUrl(),
            'redirect_url' => $request->redirectUrl ?? $this->getRedirectUrlWithReference($reference),
            // Add required verification services
            'face' => [],
            'document' => [
                'supported_types' => ['passport', 'id_card', 'driving_license'],
            ],
        ];

        if ($request->journeyId) {
            $payload['journey_id'] = $request->journeyId;
        }

        if ($request->allowedCountries) {
            $payload['allowed_countries'] = $request->allowedCountries;
        }

        if ($request->deniedCountries) {
            $payload['denied_countries'] = $request->deniedCountries;
        }

        if ($request->additionalData) {
            $payload = array_merge($payload, $request->additionalData);
        }

        return $payload;
    }

    /**
     * Send a request to Shufti Pro with Basic auth; the configured credentials unless a pair is given.
     */
    private function request(string $method, string $url, array $payload = [], ?string $clientId = null, ?string $secretKey = null): Response
    {
        $pending = Http::timeout($this->timeout)
            ->withBasicAuth($clientId ?? $this->clientId, $secretKey ?? $this->secretKey)
            ->withHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);

        return $method === 'GET' ? $pending->get($url) : $pending->post($url, $payload);
    }

    /**
     * Return the JSON body of a successful response.
     *
     * @return array<string, mixed>
     */
    private function decode(Response $response, string $failure): array
    {
        if (! $response->successful()) {
            throw new ShuftiProException($failure.': HTTP '.$response->status().' - '.$response->body());
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new ShuftiProException($failure.': empty or non-JSON response');
        }

        return $data;
    }

    /**
     * The document service of an ID check, with every field left for Shufti Pro to read (OCR).
     *
     * @return array<string, mixed>
     */
    private function documentService(SplFileInfo|string $front, SplFileInfo|string|null $back): array
    {
        $document = [
            'proof' => $this->encodeProof($front),
            'supported_types' => self::ID_TYPES,
            'name' => '',
            'dob' => '',
            'document_number' => '',
            'expiry_date' => '',
        ];

        if ($back !== null) {
            $document['additional_proof'] = $this->encodeProof($back);
        }

        return $document;
    }

    /**
     * Generate unique reference
     */
    private function generateReference(): string
    {
        return 'SP_'.time().'_'.uniqid();
    }

    /**
     * Get callback URL
     */
    private function getCallbackUrl(): string
    {
        return config('shuftipro.webhook.callback_url', route('kyc.webhook.callback'));
    }

    /**
     * Get redirect URL
     */
    private function getRedirectUrl(): string
    {
        return config('shuftipro.webhook.redirect_url', route('kyc.verification.complete'));
    }

    /**
     * Get redirect URL with reference parameter
     */
    private function getRedirectUrlWithReference(string $reference): string
    {
        $baseUrl = $this->getRedirectUrl();

        // Add reference parameter to the URL
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl.$separator.'reference='.urlencode($reference);
    }

    /**
     * Get redirect URL with reference and verification type parameters
     */
    private function getRedirectUrlWithType(string $reference, string $verificationType): string
    {
        $baseUrl = $this->getRedirectUrl();

        // Add reference and type parameters to the URL
        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        $params = [
            'reference' => $reference,
            'type' => $verificationType,
        ];

        return $baseUrl.$separator.http_build_query($params);
    }

    /**
     * Log activity if logging is enabled
     */
    private function logActivity(string $message, array $data = []): void
    {
        if ($this->loggingEnabled) {
            Log::channel($this->logChannel)->info($message, $data);
        }
    }
}
