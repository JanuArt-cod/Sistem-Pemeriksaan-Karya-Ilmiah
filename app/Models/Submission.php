<?php

namespace App\Models;

use App\Enums\SubmissionStatus;
use App\Models\AdminNotification;
use App\Models\ReportVersion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

#[Fillable([
    'reference_number',
    'access_token_hash',
    'juknis_version_id',
    'student_name',
    'class_name',
    'nis',
    'internship_place',
    'whatsapp',
    'status',
    'approved_at',
    'approved_by',
    'reopened_at',
])]
class Submission extends Model
{
    /**
     * @var list<string>
     */
    protected $hidden = [
        'access_token_hash',
    ];

    protected static function booted(): void
    {
        static::updating(function (Submission $submission): void {
            if ($submission->isDirty('juknis_version_id')) {
                throw new LogicException(
                    'Versi juknis yang terkunci pada pengajuan tidak dapat diubah.'
                );
            }

            if ($submission->isDirty('reference_number')) {
                throw new LogicException(
                    'Nomor referensi pengajuan tidak dapat diubah.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubmissionStatus::class,
            'approved_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }

    public function juknisVersion(): BelongsTo
    {
        return $this->belongsTo(JuknisVersion::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reportVersions(): HasMany
    {
        return $this->hasMany(ReportVersion::class)->orderByDesc('version_number');
    }

    public function latestReportVersion(): HasOne
    {
        return $this->hasOne(ReportVersion::class)->latestOfMany('version_number');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(AdminNotification::class);
    }

    public function isActive(): bool
    {
        return $this->status === SubmissionStatus::Active;
    }

    public function isApproved(): bool
    {
        return $this->status === SubmissionStatus::Approved;
    }

    public function isReopened(): bool
    {
        return $this->status === SubmissionStatus::Reopened;
    }

    public function isDeleting(): bool
    {
        return $this->status === SubmissionStatus::Deleting;
    }

    public function allowsRevisionUpload(): bool
    {
        return $this->status?->allowsRevisionUpload() ?? false;
    }

    public function maskedWhatsapp(): string
    {
        $clean = trim((string) $this->whatsapp);
        $length = mb_strlen($clean);

        if ($length <= 6) {
            return str_repeat('*', max(1, $length - 2)).mb_substr($clean, -2);
        }

        return mb_substr($clean, 0, 4).'****'.mb_substr($clean, -4);
    }

    public function matchesAccessToken(string $plainToken): bool
    {
        if ($plainToken === '' || strlen((string) $this->access_token_hash) !== 64) {
            return false;
        }

        return hash_equals((string) $this->access_token_hash, self::hashAccessToken($plainToken));
    }

    public static function hashAccessToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public static function findByAccessToken(string $plainToken): ?self
    {
        if ($plainToken === '' || strlen($plainToken) > 256) {
            return null;
        }

        $expectedHash = self::hashAccessToken($plainToken);

        $submission = self::query()
            ->where('access_token_hash', $expectedHash)
            ->first();

        if (! $submission || ! hash_equals((string) $submission->access_token_hash, $expectedHash)) {
            return null;
        }

        return $submission;
    }
}