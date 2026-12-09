<?php

namespace Asciisd\KycShuftiPro\DTOs;

use Asciisd\KycCore\DTOs\KycVerificationResponse;

/**
 * The result of a ShuftiProApi call, read straight from Shufti Pro's own response keys.
 */
final class ShuftiProResult
{
    /**
     * @param  array<string, mixed>  $raw  The whole response, as Shufti Pro sent it
     */
    public function __construct(
        public readonly string $reference,
        public readonly string $event,
        public readonly array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        return new self(
            reference: (string) ($raw['reference'] ?? ''),
            event: (string) ($raw['event'] ?? 'unknown'),
            raw: $raw,
        );
    }

    public function accepted(): bool
    {
        return $this->event === 'verification.accepted';
    }

    public function declined(): bool
    {
        return $this->event === 'verification.declined';
    }

    /**
     * Shufti Pro has the request and no final result yet.
     */
    public function pending(): bool
    {
        return in_array($this->event, ['request.pending', 'request.received', 'review.pending'], true);
    }

    /**
     * The hosted verification page, when the request carried no proofs.
     */
    public function verificationUrl(): ?string
    {
        return $this->raw['verification_url'] ?? null;
    }

    /**
     * The pass or fail flags of every service, or of one.
     */
    public function result(?string $service = null): mixed
    {
        return $this->section('verification_result', $service);
    }

    /**
     * The data Shufti Pro verified (name, date of birth, document number, AML hits), for every service or one.
     */
    public function data(?string $service = null): mixed
    {
        return $this->section('verification_data', $service);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function additionalData(): ?array
    {
        return $this->raw['additional_data'] ?? null;
    }

    public function declinedReason(): ?string
    {
        return $this->raw['declined_reason'] ?? null;
    }

    /**
     * @return list<string>
     */
    public function declinedCodes(): array
    {
        return $this->raw['declined_codes'] ?? [];
    }

    public function error(): mixed
    {
        return $this->raw['error'] ?? null;
    }

    /**
     * The response kyc-core saves with Kyc::updateStatusFromResponse().
     */
    public function toKycResponse(): KycVerificationResponse
    {
        return ShuftiProResponse::fromApiResponse($this->raw)->toKycVerificationResponse();
    }

    private function section(string $key, ?string $service): mixed
    {
        $section = $this->raw[$key] ?? null;

        return $service === null ? $section : ($section[$service] ?? null);
    }
}
