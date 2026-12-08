<?php

use Asciisd\KycShuftiPro\DTOs\ShuftiProResult;
use Asciisd\KycShuftiPro\Exceptions\ShuftiProException;
use Asciisd\KycShuftiPro\Facades\ShuftiProApi;
use Asciisd\KycShuftiPro\Services\ShuftiProApiService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const FRONT = 'data:image/jpeg;base64,FRONT';
const BACK = 'data:image/jpeg;base64,BACK';
const SELFIE = 'data:image/jpeg;base64,SELFIE';

beforeEach(function () {
    Http::preventStrayRequests();
});

function fakeShufti(array $body = ['reference' => 'ref-1', 'event' => 'verification.accepted'], int $status = 200): void
{
    Http::fake(['*' => Http::response($body, $status)]);
}

/**
 * The JSON body of the only request sent.
 */
function sentBody(): array
{
    return Http::recorded()->sole()[0]->data();
}

// --- verify() -------------------------------------------------------------

it('passes any Shufti Pro service and top-level option through', function () {
    fakeShufti();

    $result = ShuftiProApi::verify(['kyb' => ['company_name' => 'Acme']], ['ttl' => 90, 'email' => 'jane@example.com']);

    $body = sentBody();

    expect($result)->toBeInstanceOf(ShuftiProResult::class)
        ->and($result->accepted())->toBeTrue()
        ->and($body['kyb'])->toBe(['company_name' => 'Acme'])
        ->and($body['ttl'])->toBe(90)
        ->and($body['email'])->toBe('jane@example.com')
        ->and($body['reference'])->toStartWith('SP_')
        ->and($body['callback_url'])->toBe('https://test.example.com/callback')
        ->and($body)->not->toHaveKey('redirect_url');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://api.shuftipro.com'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('test_client_id:test_secret_key')));
});

it('sends no email unless one is given', function () {
    fakeShufti();

    ShuftiProApi::verify(['face' => ['proof' => SELFIE]]);

    expect(sentBody())->not->toHaveKey('email');
});

it('lets the caller set the reference and the callback link', function () {
    fakeShufti();

    ShuftiProApi::verify(['face' => ['proof' => SELFIE]], ['reference' => 'my-ref-1', 'callback_url' => 'https://hook.example/cb']);

    expect(sentBody()['reference'])->toBe('my-ref-1')
        ->and(sentBody()['callback_url'])->toBe('https://hook.example/cb');
});

it('keeps the service it built when an option has the same name', function () {
    fakeShufti();

    ShuftiProApi::verify(['face' => ['proof' => SELFIE]], ['face' => ['proof' => 'OTHER']]);

    expect(sentBody()['face'])->toBe(['proof' => SELFIE]);
});

it('refuses a request with no service or with an invalid one', function (array $services, string $named) {
    Http::fake();

    expect(fn () => ShuftiProApi::verify($services))->toThrow(ShuftiProException::class, 'Invalid: ['.$named.']');

    Http::assertNothingSent();
})->with([
    'no service' => [[], ''],
    'reference passed as a service' => [['reference' => ['x']], 'reference'],
    'callback_url passed as a service' => [['callback_url' => ['https://evil.example']], 'callback_url'],
    'redirect_url passed as a service' => [['redirect_url' => ['x']], 'redirect_url'],
    'email passed as a service' => [['email' => ['x']], 'email'],
    'country passed as a service' => [['country' => ['x']], 'country'],
    'language passed as a service' => [['language' => ['x']], 'language'],
    'service that is not an array' => [['face' => 'x'], 'face'],
    'service without a name' => [[['proof' => 'x']], '0'],
]);

it('sends no callback link when the caller turns it off or none is configured', function (mixed $option, mixed $configured) {
    Config::set('shuftipro.webhook.callback_url', $configured);
    fakeShufti();

    (new ShuftiProApiService)->verify(['face' => ['proof' => SELFIE]], $option === 'absent' ? [] : ['callback_url' => $option]);

    expect(sentBody())->not->toHaveKey('callback_url');
})->with([
    'turned off' => [false, 'https://test.example.com/callback'],
    'empty string' => ['', null],
    'nothing configured' => ['absent', null],
]);

it('generates a reference when the caller passes an empty one', function () {
    fakeShufti();

    ShuftiProApi::verify(['face' => ['proof' => SELFIE]], ['reference' => '']);

    expect(sentBody()['reference'])->toStartWith('SP_');
});

it('throws when Shufti Pro rejects a verification', function () {
    fakeShufti(['event' => 'request.invalid'], 400);

    ShuftiProApi::verifyFace(SELFIE);
})->throws(ShuftiProException::class, 'Failed to create verification request: HTTP 400');

it('throws when Shufti Pro answers with an empty body', function () {
    Http::fake(['*' => Http::response('', 200)]);

    ShuftiProApi::verify(['face' => ['proof' => SELFIE]]);
})->throws(ShuftiProException::class, 'empty or non-JSON response');

it('logs the reference and service names and nothing personal', function () {
    Config::set('shuftipro.logging.enabled', true);
    fakeShufti(['reference' => 'ref-1', 'event' => 'verification.accepted', 'verification_data' => ['document' => ['name' => 'Responsename']]]);

    $logged = [];
    Log::shouldReceive('channel')->andReturnSelf();
    Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) use (&$logged) {
        $logged[] = json_encode([$message, $context]);
    });

    (new ShuftiProApiService)->verify(
        ['kyb' => ['company_name' => 'Secretcompany'], 'face' => ['proof' => 'SELFIEIMAGE']],
        ['reference' => 'log-ref-1', 'email' => 'jane@example.com'],
    );

    expect(implode('', $logged))
        ->toContain('log-ref-1')
        ->toContain('kyb')
        ->toContain('verification.accepted')
        ->not->toContain('Secretcompany')
        ->not->toContain('SELFIEIMAGE')
        ->not->toContain('jane@example.com')
        ->not->toContain('Responsename');
});

// --- encodeProof() --------------------------------------------------------

it('turns a file into a base64 data URI', function () {
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    $path = tempnam(sys_get_temp_dir(), 'proof');
    file_put_contents($path, $png);

    $expected = 'data:image/png;base64,'.base64_encode($png);

    try {
        expect(ShuftiProApi::encodeProof($path))->toBe($expected)
            ->and(ShuftiProApi::encodeProof(new SplFileInfo($path)))->toBe($expected);
    } finally {
        unlink($path);
    }
});

it('leaves a ready data URI as it is', function () {
    expect(ShuftiProApi::encodeProof(FRONT))->toBe(FRONT);
});

it('never repeats image data in the error when a proof is not a path', function (string $proof) {
    Http::fake();

    expect(fn () => ShuftiProApi::verifyFace($proof))
        ->toThrow(function (ShuftiProException $e) use ($proof) {
            expect($e->getMessage())->toBe('A proof must be an uploaded file, a file path or a data: URI')
                ->not->toContain(substr($proof, 0, 40));
        });

    Http::assertNothingSent();
})->with([
    'bare base64 image' => [str_repeat('iVBORw0KGgoAAAANSUhEUgAAAAEAAAAB', 20)],
    'stream wrapper' => ['file:///etc/hostname'],
    'remote address' => ['https://example.com/selfie.jpg'],
]);

it('refuses a proof file it cannot read and sends nothing', function () {
    Http::fake();

    expect(fn () => ShuftiProApi::verifyFace('/nonexistent/selfie.jpg'))
        ->toThrow(ShuftiProException::class, 'Proof file is not readable: /nonexistent/selfie.jpg');

    Http::assertNothingSent();
});

// --- named checks ---------------------------------------------------------

it('verifies an ID from its front and back images', function () {
    fakeShufti();

    ShuftiProApi::verifyId(FRONT, BACK);

    $body = sentBody();

    expect($body['document'])->toBe([
        'proof' => FRONT,
        'supported_types' => ['id_card', 'passport', 'driving_license'],
        'name' => '',
        'dob' => '',
        'document_number' => '',
        'expiry_date' => '',
        'additional_proof' => BACK,
    ])
        ->and($body)->not->toHaveKey('background_checks')
        ->and($body)->not->toHaveKey('face');
});

it('verifies an ID from the front image alone', function () {
    fakeShufti();

    ShuftiProApi::verifyId(FRONT);

    expect(sentBody()['document'])->not->toHaveKey('additional_proof');
});

it('adds an AML check on the identity read from the ID', function () {
    fakeShufti();

    ShuftiProApi::verifyId(FRONT, BACK, aml: true, options: ['country' => 'EG']);

    expect(sentBody()['background_checks'])->toBe(['name' => '', 'dob' => ''])
        ->and(sentBody()['country'])->toBe('EG');
});

it('verifies a selfie', function () {
    fakeShufti();

    ShuftiProApi::verifyFace(SELFIE);

    expect(sentBody()['face'])->toBe(['proof' => SELFIE])
        ->and(sentBody())->not->toHaveKey('document');
});

it('verifies an ID together with a selfie', function () {
    fakeShufti();

    ShuftiProApi::verifyIdWithFace(FRONT, null, SELFIE, aml: true);

    $body = sentBody();

    expect($body['document']['proof'])->toBe(FRONT)
        ->and($body['document'])->not->toHaveKey('additional_proof')
        ->and($body['face'])->toBe(['proof' => SELFIE])
        ->and($body['background_checks'])->toBe(['name' => '', 'dob' => '']);
});

it('verifies an address document', function () {
    fakeShufti();

    ShuftiProApi::verifyAddress(FRONT, '10 Nile St, Cairo');

    expect(sentBody()['address'])->toBe([
        'proof' => FRONT,
        'full_address' => '10 Nile St, Cairo',
        'address_fuzzy_match' => '1',
    ]);
});

it('screens a person against AML lists', function () {
    fakeShufti();

    ShuftiProApi::screenAml('Jane', 'Doe', '1990-01-01', ['match_score' => '85', 'filters' => ['sanction']]);

    expect(sentBody()['background_checks'])->toBe([
        'match_score' => '85',
        'filters' => ['sanction'],
        'name' => ['first_name' => 'Jane', 'last_name' => 'Doe'],
        'dob' => '1990-01-01',
    ])->and(sentBody())->not->toHaveKey('is_crypto_request');
});

it('always marks a wallet screening as a crypto request', function () {
    fakeShufti();

    ShuftiProApi::screenWallet('0xabc', options: ['is_crypto_request' => '0']);

    expect(sentBody()['is_crypto_request'])->toBe('1');
});

it('screens a person by first name alone', function () {
    fakeShufti();

    ShuftiProApi::screenAml('Jane');

    expect(sentBody()['background_checks'])->toBe(['name' => ['first_name' => 'Jane']]);
});

it('screens a crypto wallet and hands back whatever Shufti Pro returns', function () {
    $cryptoShaped = ['status' => 'success', 'code' => 200, 'content' => ['data' => ['risk_level' => 'unknown', 'match_status' => 'potential_match']]];
    fakeShufti($cryptoShaped);

    $result = ShuftiProApi::screenWallet('0x1a2b3c4d5e6f7890abcdef1234567890abcdef12', ['filters' => ['sanction', 'warning']]);

    $body = sentBody();

    expect($body['is_crypto_request'])->toBe('1')
        ->and($body['background_checks'])->toBe([
            'filters' => ['sanction', 'warning'],
            'name' => ['full_name' => '0x1a2b3c4d5e6f7890abcdef1234567890abcdef12'],
        ])
        ->and($result->raw)->toBe($cryptoShaped)
        ->and($result->toKycResponse()->event)->toBe('unknown')
        ->and($result->accepted())->toBeFalse()
        ->and($result->declined())->toBeFalse();
});

// --- endpoints ------------------------------------------------------------

it('gets the status of a verification', function () {
    fakeShufti(['reference' => 'ref-9', 'event' => 'verification.declined', 'declined_reason' => 'Expired']);

    $result = ShuftiProApi::status('ref-9', withImages: true);

    expect($result->declined())->toBeTrue()
        ->and($result->declinedReason())->toBe('Expired')
        ->and(sentBody())->toBe(['reference' => 'ref-9', 'get_images' => 1]);

    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://api.shuftipro.com/status');
});

it('deletes the data of a verification', function () {
    fakeShufti(['reference' => 'ref-9', 'event' => 'request.deleted']);

    $result = ShuftiProApi::delete('ref-9', 'Customer asked for erasure');

    expect($result->event)->toBe('request.deleted')
        ->and(sentBody())->toBe(['reference' => 'ref-9', 'comment' => 'Customer asked for erasure']);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.shuftipro.com/delete');
});

it('reads the account name, status and balance', function () {
    fakeShufti(['account' => ['name' => 'Caveo', 'status' => 'production', 'balance' => '100']]);

    expect(ShuftiProApi::accountInfo())->toBe(['account' => ['name' => 'Caveo', 'status' => 'production', 'balance' => '100']]);

    Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === 'https://api.shuftipro.com/account/info');
});

it('throws when an endpoint rejects the credentials', function () {
    fakeShufti(['event' => 'request.unauthorized'], 401);

    ShuftiProApi::accountInfo();
})->throws(ShuftiProException::class, 'HTTP 401');

it('gets a one-hour access token', function () {
    fakeShufti(['access_token' => 'TOKEN123']);

    expect(ShuftiProApi::accessToken())->toBe('TOKEN123');

    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://api.shuftipro.com/get/access/token');
});

it('throws when no access token comes back', function () {
    fakeShufti([]);

    ShuftiProApi::accessToken();
})->throws(ShuftiProException::class, 'none in the response');

it('asks Shufti Pro to send a callback again', function () {
    fakeShufti(['reference' => 'ref-9', 'event' => 'verification.accepted', 'status' => 'scheduled']);

    expect(ShuftiProApi::resendCallback('ref-9', 'verification.accepted')['status'])->toBe('scheduled')
        ->and(sentBody())->toBe(['reference' => 'ref-9', 'event' => 'verification.accepted']);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.shuftipro.com/callback/resend');
});

it('gets the fraud signals of a verification', function () {
    fakeShufti(['reference' => 'ref-9', 'event' => 'found', 'fraud_signals' => ['score' => 12]]);

    expect(ShuftiProApi::fraudSignals('ref-9', detailed: true)['fraud_signals'])->toBe(['score' => 12])
        ->and(sentBody())->toBe(['reference' => 'ref-9', 'detailed' => true]);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.shuftipro.com/fraud-signals');
});

it('downloads a proof with a token it was given', function () {
    Http::fake(['ns.shuftipro.com/*' => Http::response('IMAGEBYTES', 200)]);

    expect(ShuftiProApi::downloadProof('https://ns.shuftipro.com/api/pea/abc', 'TOKEN123'))->toBe('IMAGEBYTES');

    // The token goes in the JSON body of a POST, never in the address.
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://ns.shuftipro.com/api/pea/abc'
        && json_decode($request->body(), true) === ['access_token' => 'TOKEN123']);
});

it('fetches a token first when downloading a proof without one', function () {
    Http::fake([
        'api.shuftipro.com/get/access/token' => Http::response(['access_token' => 'FRESH'], 200),
        'ns.shuftipro.com/*' => Http::response('IMAGEBYTES', 200),
    ]);

    expect(ShuftiProApi::downloadProof('https://ns.shuftipro.com/api/pea/abc'))->toBe('IMAGEBYTES');

    Http::assertSentCount(2);
    Http::assertSent(fn ($request) => $request->url() === 'https://ns.shuftipro.com/api/pea/abc'
        && $request->data() === ['access_token' => 'FRESH']);
});

it('throws when a proof cannot be downloaded', function () {
    Http::fake(['*' => Http::response('gone', 404)]);

    ShuftiProApi::downloadProof('https://ns.shuftipro.com/api/pea/abc', 'TOKEN123');
})->throws(ShuftiProException::class, 'HTTP 404');

it('never sends the access token to an address that is not Shufti Pro over https', function (string $url) {
    Http::fake();

    expect(fn () => ShuftiProApi::downloadProof($url, 'TOKEN123'))
        ->toThrow(ShuftiProException::class, 'Proof URL is not a Shufti Pro https address');

    Http::assertNothingSent();
})->with([
    'another host' => ['https://evil.example/api/pea/abc'],
    'lookalike host' => ['https://notshuftipro.com/api/pea/abc'],
    'plain http' => ['http://ns.shuftipro.com/api/pea/abc'],
    'not a URL' => ['abc'],
]);

it('sends no account credentials when downloading a proof', function () {
    Http::fake(['*' => Http::response('IMAGEBYTES', 200)]);

    ShuftiProApi::downloadProof('https://ns.shuftipro.com/api/pea/abc', 'TOKEN123');

    Http::assertSent(fn ($request) => ! $request->hasHeader('Authorization'));
});

// --- facade ---------------------------------------------------------------

it('resolves the API service from the container', function () {
    expect(ShuftiProApi::getFacadeRoot())->toBe(app(ShuftiProApiService::class));
});
