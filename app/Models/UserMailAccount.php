<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's own mailbox (SMTP account), connected on their profile. The
 * emails they send to suppliers go out through it, from their own address.
 * Only its owner can see or change it, and the password never leaves the
 * server: it is stored encrypted and hidden from JSON.
 */
class UserMailAccount extends Model
{
    public const SECURITY_SSL = 'ssl';

    public const SECURITY_STARTTLS = 'starttls';

    /** The SMTP ports a mailbox may use. */
    public const PORTS = [25, 465, 587, 2525];

    protected $fillable = ['host', 'port', 'security', 'username', 'password', 'verified_at'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'password' => 'encrypted',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the profile page shows: everything but the password. */
    public function present(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'security' => $this->security,
            'username' => $this->username,
            'verified_at' => $this->verified_at,
        ];
    }
}
