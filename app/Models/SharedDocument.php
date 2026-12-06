<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * مستند يُشارك مع الزبون/المورد/الفني برابط مؤقت (فاتورة زبون أو إيصال). الرابط عشوائي طويل، ينتهي بعد مدة،
 * ويفتح صفحة فيها المستند مع زري "طباعة" و"تحميل PDF".
 */
class SharedDocument extends Model
{
    protected $fillable = ['token', 'type', 'subject_id', 'created_by', 'channel', 'recipient', 'expires_at', 'views'];

    protected $casts = ['expires_at' => 'datetime'];

    public static function issue(string $type, int $subjectId, ?string $channel = null, ?string $recipient = null, int $days = 30): self
    {
        return static::create([
            'token' => Str::random(48),
            'type' => $type,
            'subject_id' => $subjectId,
            'created_by' => auth()->id(),
            'channel' => $channel,
            'recipient' => $recipient,
            'expires_at' => now()->addDays($days),
        ]);
    }

    public function url(): string
    {
        return url('/d/' . $this->token);
    }

    public function isValid(): bool
    {
        return ! $this->expires_at || $this->expires_at->isFuture();
    }
}
