# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased] — 1.9.0

### Added

- **`ShuftiProApi` facade** (`Asciisd\KycShuftiPro\Facades\ShuftiProApi`, alias registered automatically) over `ShuftiProApiService`.
- **Checks**: `verifyId()`, `verifyFace()`, `verifyIdWithFace()`, `verifyAddress()`, `screenAml()` and `screenWallet()`. Images are an uploaded file, a file path or a data URI; the facade builds the base64 (`encodeProof()`).
- **`'callback_url' => false`** in the options sends no callback, for a partial check that must not reach the KYC webhook.
- **`verify()`**: sends any ShuftiPro services and top-level parameters as given, so products without a named method are reachable.
- **Endpoints**: `status()`, `delete()`, `accountInfo()`, `accessToken()`, `resendCallback()`, `fraudSignals()` and `downloadProof()`.
- **`ShuftiProResult`**: `accepted()`, `declined()`, `pending()`, `result()`, `data()`, `additionalData()`, `declinedReason()`, `declinedCodes()`, `verificationUrl()`, `error()`, `raw`, and `toKycResponse()` for `Kyc::updateStatusFromResponse()`.
- **Offsite verification through the driver**: `ShuftiProDriver::createOffsiteVerification()` and `ShuftiProApiService::createOffsiteVerification()`.

### Changed

- The HTTP call that was repeated in every method of `ShuftiProApiService` is now one private method. Existing methods keep their signatures, messages and log lines.
- New calls log only the reference, the service names and the resulting event.

### Fixed

- Three tests in `ShuftiProApiServiceTest` faked `api.shuftipro.com/*`, which does not match the bare base URL, so they called the real API and failed. They now fake every request and block stray ones.

### Not yet confirmed against the live API

No new method has been called against the live API yet; all are built from ShuftiPro's documentation. Two parts also go beyond what the documentation states:

- `aml: true` on `verifyId()` and `verifyIdWithFace()` (AML from the document's own data in an offsite request).
- The endpoint and response shape of `screenWallet()`.

## [1.4.0] - 2024-01-15

### Added

- **Journey Prioritization**: Automatic prioritization of journey verification over simple verification when journeys are enabled
- **Verification Type Differentiation**: Ability to differentiate between journey and simple verification from redirect URLs
- **Enhanced Redirect URLs**: Automatic addition of verification type parameters to redirect URLs
- **New API Methods**:
  - `createJourneyVerification()` method in ShuftiProApiService
  - `getRedirectUrlWithType()` method for type-specific redirect URLs
- **Improved Callback Handling**: Enhanced callback processing with verification type detection and storage
- **Type-Specific Messaging**: Different messages based on verification type (journey-based vs standard)
- **Data Tracking**: Automatic storage of verification type in KYC model data for analytics and reporting

### Enhanced

- **ShuftiProDriver**: Modified `createSimpleVerification()` to check journey configuration and prioritize accordingly
- **ShuftiProApiService**: Enhanced with journey-specific verification creation
- **Callback Processing**: Improved to handle and store verification type information
- **Frontend Integration**: Enhanced callback page with verification type badges and messaging

### Features

- **Configuration-Driven**: Controlled via `SHUFTIPRO_JOURNEYS_ENABLED` and `SHUFTIPRO_DEFAULT_JOURNEY_ID` environment variables
- **Backward Compatible**: Existing code continues to work without changes
- **Analytics Ready**: Verification type data stored for reporting and analysis
- **User Experience**: Type-specific messaging and visual indicators

### Technical Details

- Journey verification URLs include `type=journey` parameter
- Simple verification URLs include `type=simple` parameter
- Verification type stored in KYC model's data field
- Automatic fallback to simple verification when journeys are disabled or not configured

### Examples

- Added comprehensive examples in `examples/` directory:
  - `JourneyPrioritizationExample.php`: Demonstrates journey prioritization functionality
  - `VerificationTypeDifferentiation.php`: Shows how to differentiate verification types from redirects

## [1.3.0] - Previous Release

- Previous features and functionality
