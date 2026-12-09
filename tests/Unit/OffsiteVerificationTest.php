<?php

use Asciisd\KycCore\DTOs\KycVerificationResponse;
use Asciisd\KycCore\Enums\KycStatusEnum;
use Asciisd\KycShuftiPro\Drivers\ShuftiProDriver;
use Asciisd\KycShuftiPro\Exceptions\ShuftiProException;
use Asciisd\KycShuftiPro\Services\ShuftiProApiService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    Http::preventStrayRequests();
});

function fakeOffsiteResponse(array $overrides = []): void
{
    Http::fake(['*' => Http::response(array_merge([
        'reference' => 'offsite-ref-1',
        'event' => 'verification.accepted',
        'verification_result' => ['document' => ['document' => 1]],
        'verification_data' => ['document' => ['name' => ['first_name' => 'Jane']]],
    ], $overrides), 200)]);
}

it('sends the proofs to Shufti Pro without opening a hosted page', function () {
    fakeOffsiteResponse();

    $response = (new ShuftiProApiService)->createOffsiteVerification(
        email: 'jane@example.com',
        services: [
            'document' => [
                'proof' => 'data:image/jpeg;base64,FRONT',
                'additional_proof' => 'data:image/jpeg;base64,BACK',
                'supported_types' => ['id_card'],
            ],
            'face' => ['proof' => 'data:image/jpeg;base64,SELFIE'],
        ],
        country: 'EG',
        reference: 'offsite-ref-1',
    );

    Http::assertSent(function ($request) {
        $body = $request->data();

        return $request->url() === 'https://api.shuftipro.com'
            && $request->hasHeader('Authorization')
            && $body['reference'] === 'offsite-ref-1'
            && $body['email'] === 'jane@example.com'
            && $body['country'] === 'EG'
            && $body['callback_url'] === 'https://test.example.com/callback'
            && $body['document']['proof'] === 'data:image/jpeg;base64,FRONT'
            && $body['document']['additional_proof'] === 'data:image/jpeg;base64,BACK'
            && $body['face'] === ['proof' => 'data:image/jpeg;base64,SELFIE']
            && ! array_key_exists('redirect_url', $body)
            && ! array_key_exists('journey_id', $body);
    });

    expect($response->reference)->toBe('offsite-ref-1')
        ->and($response->event)->toBe('verification.accepted')
        ->and($response->rawResponse['verification_result'])->toBe(['document' => ['document' => 1]]);
});

it('sends an AML check alone, without a document or face service', function () {
    fakeOffsiteResponse(['event' => 'verification.declined', 'declined_reason' => 'AML screening failed']);

    $response = (new ShuftiProApiService)->createOffsiteVerification('jane@example.com', [
        'background_checks' => ['name' => ['first_name' => 'Jane', 'last_name' => 'Doe'], 'dob' => '1990-01-01'],
    ]);

    Http::assertSent(function ($request) {
        $body = $request->data();

        return $body['background_checks']['dob'] === '1990-01-01'
            && str_starts_with($body['reference'], 'SP_')
            && ! array_key_exists('document', $body)
            && ! array_key_exists('face', $body);
    });

    expect($response->event)->toBe('verification.declined');
});

it('refuses a request with no service or with an invalid one', function (array $services, string $named) {
    Http::fake();

    expect(fn () => (new ShuftiProApiService)->createOffsiteVerification('jane@example.com', $services))
        ->toThrow(ShuftiProException::class, 'Invalid: ['.$named.']');

    Http::assertNothingSent();
})->with([
    'no service' => [[], ''],
    'top-level key passed as a service' => [['callback_url' => ['https://evil.example']], 'callback_url'],
    'service that is not an array' => [['document' => ['proof' => 'x'], 'face' => null], 'face'],
]);

it('throws when Shufti Pro rejects the request', function () {
    Http::fake(['*' => Http::response(['event' => 'request.invalid'], 400)]);

    (new ShuftiProApiService)->createOffsiteVerification('jane@example.com', ['face' => ['proof' => 'x']]);
})->throws(ShuftiProException::class, 'Failed to create verification request: HTTP 400');

it('never writes a proof image or personal data to the log', function () {
    Config::set('shuftipro.logging.enabled', true);
    fakeOffsiteResponse();

    $logged = [];
    Log::shouldReceive('channel')->andReturnSelf();
    Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) use (&$logged) {
        $logged[] = json_encode([$message, $context]);
    });

    (new ShuftiProApiService)->createOffsiteVerification('jane@example.com', [
        'document' => ['proof' => 'FRONTIMAGE', 'additional_proof' => 'BACKIMAGE', 'supported_types' => ['id_card']],
        'face' => ['proof' => 'SELFIEIMAGE'],
        'background_checks' => [
            'biometric_search_image' => 'AMLIMAGE',
            'name' => ['first_name' => 'Requestname'],
            'dob' => '1990-01-01',
        ],
    ]);

    expect($logged)->not->toBeEmpty()
        ->and(implode('', $logged))
        ->not->toContain('FRONTIMAGE')
        ->not->toContain('BACKIMAGE')
        ->not->toContain('SELFIEIMAGE')
        ->not->toContain('AMLIMAGE')
        ->not->toContain('Requestname')
        ->not->toContain('1990-01-01')
        ->not->toContain('Jane')
        ->toContain('background_checks')
        ->toContain('offsite-ref-1');
});

it('returns the offsite result through the driver as a KYC response', function () {
    fakeOffsiteResponse();

    $user = new class extends Model
    {
        protected $guarded = [];
    };
    $user->email = 'jane@example.com';

    $driver = app(ShuftiProDriver::class);

    $response = $driver->createOffsiteVerification(
        $user,
        ['document' => ['proof' => 'data:image/jpeg;base64,FRONT']],
        ['country' => 'EG', 'language' => 'ar', 'reference' => 'offsite-ref-1'],
    );

    Http::assertSent(fn ($request) => $request->data()['email'] === 'jane@example.com'
        && $request->data()['country'] === 'EG'
        && $request->data()['language'] === 'ar'
        && $request->data()['reference'] === 'offsite-ref-1');

    expect($response)->toBeInstanceOf(KycVerificationResponse::class)
        ->and($response->event)->toBe('verification.accepted')
        // Documented: the shared response mapping does not count verification.accepted as success.
        ->and($response->success)->toBeFalse()
        ->and($response->rawResponse['verification_result'])->toBe(['document' => ['document' => 1]])
        ->and($driver->mapEventToStatus($response->event))->toBe(KycStatusEnum::VerificationCompleted);
});
