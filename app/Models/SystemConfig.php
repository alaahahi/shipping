<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SystemConfig extends Model
{
    use HasFactory;

    public const DEFAULT_DIRECT_DISCOUNT_BASE = 130000;

    protected $table = 'system_config';
    public $timestamps = false;
    protected $fillable = [
        'id',
        'first_title_ar',
        'first_title_kr',
        'second_title_ar',
        'second_title_kr',
        'third_title_ar',
        'third_title_kr',
        'default_price_s',
        'default_price_p',
        'usd_to_aed_rate',
        'usd_to_dinar_rate',
        'direct_discount_base',
        'contract_terms',
        'contract_terms_2',
        'external_contract_terms',
        'external_contract_terms_2',
        'contract_template',
        'contract_currency',
        'primary_color',
        'logo',
        'login_background',
        'wa_enabled',
        'wa_tenant',
        'wa_base_url',
        'wa_created_by',
        'wa_notify_client_debt',
        'wa_notify_payment_receipt',
        'wa_notify_car_added',
        'wa_msg_client_debt',
        'wa_msg_payment_receipt',
        'wa_msg_car_added',
        'car_expenses_wallet_user_id',
        'driving_authorization_text',
        'najoom_client_id',
        'najoom_api_url',
        'najoom_api_token',
    ];

    protected $attributes = [
        'usd_to_aed_rate' => 3.67,
        'usd_to_dinar_rate' => 150,
        'direct_discount_base' => self::DEFAULT_DIRECT_DISCOUNT_BASE,
        'contract_template' => 1,
        'contract_currency' => 'usd',
        'primary_color' => '#c00',
        'first_title_ar' => '',
        'first_title_kr' => '',
        'second_title_ar' => '',
        'second_title_kr' => '',
        'third_title_ar' => '',
        'third_title_kr' => '',
    ];

    protected $casts = [
        'default_price_s' => 'array',
        'default_price_p' => 'array',
        'contract_terms' => 'array',
        'contract_terms_2' => 'array',
        'external_contract_terms' => 'array',
        'external_contract_terms_2' => 'array',
        'wa_enabled' => 'boolean',
        'wa_notify_client_debt' => 'boolean',
        'wa_notify_payment_receipt' => 'boolean',
        'wa_notify_car_added' => 'boolean',
        'car_expenses_wallet_user_id' => 'integer',
        'direct_discount_base' => 'integer',
        'najoom_client_id' => 'integer',
    ];

    public static function ensureNajoomApiColumns(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }
            if (! Schema::hasColumn('system_config', 'najoom_api_url')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->string('najoom_api_url', 500)->nullable();
                });
            }
            if (! Schema::hasColumn('system_config', 'najoom_api_token')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->string('najoom_api_token', 500)->nullable();
                });
            }
        } catch (\Throwable $e) {
        }
    }

    protected $appends = [
        'logo_url',
        'login_background_url',
    ];

    /**
     * Ensure media columns exist (covers SQLite prod when migrate was skipped).
     */
    public static function ensureMediaColumns(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }

            if (! Schema::hasColumn('system_config', 'logo')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->string('logo', 255)->nullable();
                });
            }

            if (! Schema::hasColumn('system_config', 'login_background')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->string('login_background', 255)->nullable();
                });
            }
        } catch (\Throwable $e) {
            // Ignore — uploads will still surface a clear error if schema cannot change.
        }
    }

    /**
     * Ensure the driving authorization text column exists (covers SQLite prod when migrate was skipped).
     */
    public static function ensureNajoomClientColumn(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }
            if (! Schema::hasColumn('system_config', 'najoom_client_id')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->unsignedInteger('najoom_client_id')->nullable();
                });
            }
        } catch (\Throwable $e) {
        }
    }

    public static function ensureDrivingAuthorizationColumn(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }

            if (! Schema::hasColumn('system_config', 'driving_authorization_text')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->longText('driving_authorization_text')->nullable();
                });
            }
        } catch (\Throwable $e) {
            // Ignore — the service falls back to the default text.
        }
    }

    /**
     * Ensure the client-page manifest / direct-discount base column exists.
     */
    public static function ensureDirectDiscountBaseColumn(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }

            if (! Schema::hasColumn('system_config', 'direct_discount_base')) {
                Schema::table('system_config', function (Blueprint $table) {
                    $table->unsignedInteger('direct_discount_base')->default(self::DEFAULT_DIRECT_DISCOUNT_BASE);
                });
            }
        } catch (\Throwable $e) {
            // Ignore — callers fall back to DEFAULT_DIRECT_DISCOUNT_BASE.
        }
    }

    /**
     * Current IQD base copied onto each new car at creation.
     * Historical cars keep the snapshot stored on `car.direct_discount_base`.
     */
    public static function directDiscountBase(): int
    {
        try {
            self::ensureDirectDiscountBaseColumn();
            $value = (int) static::query()->value('direct_discount_base');

            return $value > 0 ? $value : self::DEFAULT_DIRECT_DISCOUNT_BASE;
        } catch (\Throwable $e) {
            return self::DEFAULT_DIRECT_DISCOUNT_BASE;
        }
    }

    /**
     * Ensure WhatsApp queue columns exist when migrate was skipped.
     */
    public static function ensureWhatsAppColumns(): void
    {
        try {
            if (! Schema::hasTable('system_config')) {
                return;
            }

            $columns = [
                'wa_enabled' => fn (Blueprint $table) => $table->boolean('wa_enabled')->default(false),
                'wa_tenant' => fn (Blueprint $table) => $table->string('wa_tenant', 100)->nullable(),
                'wa_base_url' => fn (Blueprint $table) => $table->string('wa_base_url', 255)->nullable(),
                'wa_created_by' => fn (Blueprint $table) => $table->string('wa_created_by', 100)->nullable(),
                'wa_notify_client_debt' => fn (Blueprint $table) => $table->boolean('wa_notify_client_debt')->default(true),
                'wa_notify_payment_receipt' => fn (Blueprint $table) => $table->boolean('wa_notify_payment_receipt')->default(true),
                'wa_notify_car_added' => fn (Blueprint $table) => $table->boolean('wa_notify_car_added')->default(true),
                'wa_msg_client_debt' => fn (Blueprint $table) => $table->text('wa_msg_client_debt')->nullable(),
                'wa_msg_payment_receipt' => fn (Blueprint $table) => $table->text('wa_msg_payment_receipt')->nullable(),
                'wa_msg_car_added' => fn (Blueprint $table) => $table->text('wa_msg_car_added')->nullable(),
            ];

            foreach ($columns as $name => $definition) {
                if (! Schema::hasColumn('system_config', $name)) {
                    Schema::table('system_config', function (Blueprint $table) use ($definition) {
                        $definition($table);
                    });
                }
            }
        } catch (\Throwable $e) {
            // Ignore — service will report disabled until schema is ready.
        }
    }

    public function getLogoUrlAttribute(): string
    {
        $stored = $this->attributes['logo'] ?? null;

        return self::resolveLogoUrl(
            (is_string($stored) && $stored !== '') ? $stored : null
        );
    }

    public function getLoginBackgroundUrlAttribute(): ?string
    {
        $stored = $this->attributes['login_background'] ?? null;

        return self::resolveLoginBackgroundUrl(
            (is_string($stored) && $stored !== '') ? $stored : null
        );
    }

    /**
     * Locate a system media file on disk (supports legacy upload folders).
     */
    public static function resolveMediaAbsolutePath(?string $storedPath): ?string
    {
        if (! is_string($storedPath) || trim($storedPath) === '') {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', trim($storedPath)), '/');
        $basename = basename($relative);

        $candidates = array_values(array_unique([
            public_path($relative),
            public_path('img/system/'.$basename),
            public_path('uploads/system/'.$basename),
            public_path('storage/system/'.$basename),
        ]));

        foreach ($candidates as $absolute) {
            if (is_file($absolute)) {
                return $absolute;
            }
        }

        return null;
    }

    /**
     * Public URL served via Laravel route (works even when static /uploads is blocked).
     */
    public static function mediaServeUrl(?string $storedPath): ?string
    {
        if (! is_string($storedPath) || trim($storedPath) === '') {
            return null;
        }

        $basename = basename(str_replace('\\', '/', trim($storedPath)));
        if ($basename === '' || $basename === '.' || $basename === '..') {
            return null;
        }

        $absolute = self::resolveMediaAbsolutePath($storedPath);
        $url = '/media/system/'.$basename;
        if ($absolute) {
            $url .= '?v='.filemtime($absolute);
        }

        return $url;
    }

    /**
     * URL الشعار من system_config.logo (المسار المخزّن بعد الرفع).
     */
    public static function resolveLogoUrl(?string $logo = null): string
    {
        $path = $logo;
        if ($path === null || $path === '') {
            try {
                self::ensureMediaColumns();
                $path = static::query()->value('logo');
            } catch (\Throwable $e) {
                $path = null;
            }
        }

        $served = self::mediaServeUrl($path);
        if ($served) {
            return $served;
        }

        if (is_file(public_path('img/logo.png'))) {
            return '/img/logo.png';
        }

        return '/img/logo.jpg';
    }

    /**
     * Custom login background URL from system_config.login_background.
     */
    public static function resolveLoginBackgroundUrl(?string $path = null): ?string
    {
        $value = $path;
        if ($value === null || $value === '') {
            try {
                self::ensureMediaColumns();
                $value = static::query()->value('login_background');
            } catch (\Throwable $e) {
                $value = null;
            }
        }

        return self::mediaServeUrl($value);
    }
}
