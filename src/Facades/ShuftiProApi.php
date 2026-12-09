<?php

namespace Asciisd\KycShuftiPro\Facades;

use Asciisd\KycShuftiPro\DTOs\ShuftiProResult;
use Asciisd\KycShuftiPro\Services\ShuftiProApiService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static ShuftiProResult verifyId(\SplFileInfo|string $front, \SplFileInfo|string|null $back = null, bool $aml = false, array $options = [])
 * @method static ShuftiProResult verifyFace(\SplFileInfo|string $selfie, array $options = [])
 * @method static ShuftiProResult verifyIdWithFace(\SplFileInfo|string $front, \SplFileInfo|string|null $back, \SplFileInfo|string $selfie, bool $aml = false, array $options = [])
 * @method static ShuftiProResult verifyAddress(\SplFileInfo|string $proof, string $fullAddress, array $options = [])
 * @method static ShuftiProResult screenAml(string $firstName, ?string $lastName = null, ?string $dob = null, array $settings = [], array $options = [])
 * @method static ShuftiProResult screenWallet(string $addressOrEntity, array $settings = [], array $options = [])
 * @method static ShuftiProResult verify(array $services, array $options = [])
 * @method static ShuftiProResult status(string $reference, bool $withImages = false)
 * @method static ShuftiProResult delete(string $reference, string $comment)
 * @method static array accountInfo()
 * @method static string accessToken()
 * @method static array resendCallback(string $reference, string $event)
 * @method static array fraudSignals(string $reference, bool $detailed = false)
 * @method static string downloadProof(string $proofUrl, ?string $accessToken = null)
 * @method static string encodeProof(\SplFileInfo|string $file)
 *
 * @see ShuftiProApiService
 */
class ShuftiProApi extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ShuftiProApiService::class;
    }
}
