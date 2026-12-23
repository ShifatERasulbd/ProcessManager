<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One setting the Super Admin changes from the admin panel: a key and its value, kept as JSON. */
class Setting extends Model
{
    use LogsActivity;

    protected $fillable = [
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    /** Who saved it last. */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The value saved under $key, or $default when there is none. */
    public static function read(string $key, mixed $default = null): mixed
    {
        return static::query()->where('key', $key)->first()?->value ?? $default;
    }

    /**
     * Saves $value under $key. A person's change ($by) is in the activity
     * log, with who made it; what the app records itself ($by null, such as
     * when the reminders last went out) is not, and keeps `updated_by`.
     */
    public static function write(string $key, mixed $value, ?User $by = null): self
    {
        $setting = static::query()->firstOrNew(['key' => $key]);
        $setting->value = $value;

        if ($by !== null) {
            $setting->updated_by = $by->id;
            $setting->save();
        } else {
            $setting->disableLogging()->save();
            $setting->enableLogging();
        }

        return $setting;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('Setting')
            ->logOnly(['key', 'value'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
