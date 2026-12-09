<?php

use Asciisd\KycCore\DTOs\KycVerificationResponse;
use Asciisd\KycShuftiPro\DTOs\ShuftiProResult;

it('reads an accepted verification', function () {
    $result = ShuftiProResult::fromArray([
        'reference' => 'ref-1',
        'event' => 'verification.accepted',
        'verification_result' => ['document' => ['document' => 1], 'face' => 1],
        'verification_data' => ['document' => ['dob' => '1990-01-01']],
        'additional_data' => ['document' => ['proof' => ['gender' => 'F']]],
    ]);

    expect($result->reference)->toBe('ref-1')
        ->and($result->event)->toBe('verification.accepted')
        ->and($result->accepted())->toBeTrue()
        ->and($result->declined())->toBeFalse()
        ->and($result->pending())->toBeFalse()
        ->and($result->result('face'))->toBe(1)
        ->and($result->result())->toBe(['document' => ['document' => 1], 'face' => 1])
        ->and($result->data('document'))->toBe(['dob' => '1990-01-01'])
        ->and($result->data())->toBe(['document' => ['dob' => '1990-01-01']])
        ->and($result->additionalData())->toBe(['document' => ['proof' => ['gender' => 'F']]])
        ->and($result->declinedReason())->toBeNull()
        ->and($result->declinedCodes())->toBe([]);
});

it('reads a declined verification', function () {
    $result = ShuftiProResult::fromArray([
        'reference' => 'ref-2',
        'event' => 'verification.declined',
        'declined_reason' => 'Document is expired',
        'declined_codes' => ['SPDR07'],
    ]);

    expect($result->declined())->toBeTrue()
        ->and($result->accepted())->toBeFalse()
        ->and($result->declinedReason())->toBe('Document is expired')
        ->and($result->declinedCodes())->toBe(['SPDR07']);
});

it('reads a pending request with its hosted page', function (string $event) {
    $result = ShuftiProResult::fromArray(['reference' => 'ref-3', 'event' => $event, 'verification_url' => 'https://app.shuftipro.com/x']);

    expect($result->pending())->toBeTrue()
        ->and($result->accepted())->toBeFalse()
        ->and($result->verificationUrl())->toBe('https://app.shuftipro.com/x');
})->with(['request.pending', 'request.received', 'review.pending']);

it('survives a response with none of the usual keys', function () {
    $result = ShuftiProResult::fromArray(['error' => ['message' => 'bad']]);

    expect($result->reference)->toBe('')
        ->and($result->event)->toBe('unknown')
        ->and($result->accepted())->toBeFalse()
        ->and($result->declined())->toBeFalse()
        ->and($result->pending())->toBeFalse()
        ->and($result->result('face'))->toBeNull()
        ->and($result->data())->toBeNull()
        ->and($result->verificationUrl())->toBeNull()
        ->and($result->declinedCodes())->toBe([])
        ->and($result->error())->toBe(['message' => 'bad']);
});

it('converts to the response kyc-core saves', function () {
    $raw = ['reference' => 'ref-4', 'event' => 'verification.accepted', 'verification_result' => ['face' => 1]];

    $response = ShuftiProResult::fromArray($raw)->toKycResponse();

    expect($response)->toBeInstanceOf(KycVerificationResponse::class)
        ->and($response->reference)->toBe('ref-4')
        ->and($response->event)->toBe('verification.accepted')
        ->and($response->rawResponse)->toBe($raw);
});
