<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * App\Models\SadminSetting
 *
 * @property int $id
 * @property string $key
 * @property string $value
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string $logo
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection|Media[] $media
 * @property-read int|null $media_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting query()
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting whereKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SadminSetting whereValue($value)
 *
 * @mixin \Eloquent
 */
class SadminSetting extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    const PATH = 'sadmin_settings';

    const LOGO = 'app_logo';

    const FAVICON = 'app_favicon';

    const HERO_IMAGE = 'hero_image';

    protected $table = 'sadmin_settings';

    /**
     * @var string[]
     */
    protected $fillable = [
        'key',
        'value',
    ];

    public const SECRET_KEYS = [
        'stripe_secret',
        'stripe_webhook_secret',
        'paypal_secret',
        'paypal_webhook_id',
        'razorpay_secret',
        'razorpay_webhook_secret',
        'paystack_secret',
    ];

    public const PUBLIC_CACHE_KEY = 'sadmin_public_settings_v1';

    public static int $cacheVersion = 0;

    protected static function booted(): void
    {
        $clearCache = static function (): void {
            self::$cacheVersion++;
            try {
                \Illuminate\Support\Facades\Cache::forget(self::PUBLIC_CACHE_KEY);
            } catch (\Throwable $e) {
                // Ignore cache errors during boot/early setup
            }
        };

        static::saved($clearCache);
        static::deleted($clearCache);
    }

    public static function isSecretKey(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    public static function looksLikeEncryptedPayload(?string $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }
        $decoded = json_decode((string) base64_decode($value, true), true);

        return is_array($decoded)
            && isset($decoded['iv'], $decoded['value'], $decoded['mac'])
            && is_string($decoded['iv'])
            && is_string($decoded['value'])
            && is_string($decoded['mac']);
    }

    public static function encryptSecret(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (self::looksLikeEncryptedPayload($value)) {
            try {
                \Illuminate\Support\Facades\Crypt::decryptString($value);
                return $value;
            } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
                // Re-encrypt if not a valid Laravel payload for current APP_KEY
            }
        }

        return \Illuminate\Support\Facades\Crypt::encryptString($value);
    }

    public static function decryptSecretIfNeeded(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            if (self::looksLikeEncryptedPayload($value)) {
                \Illuminate\Support\Facades\Log::warning('Unable to decrypt gateway secret setting; ignoring invalid ciphertext.');
                return null;
            }

            // Legacy plaintext compatibility
            return $value;
        }
    }

    public function getLogoAttribute(): string
    {
        /** @var Media $media */
        $media = $this->media->last();
        if (! empty($media)) {
            return $media->getFullUrl();
        }

        return asset('images/logo/logo-black.webp');
    }
}
