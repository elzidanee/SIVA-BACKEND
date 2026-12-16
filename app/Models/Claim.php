<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\InvalidTransitionException;
use Carbon\CarbonImmutable;
use Database\Factories\ClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An inpatient claim under pre-claim review (PRD 8.2).
 *
 * A claim with `locked_at` set can never be changed or deleted (PRD 8.3).
 *
 * @property int $id
 * @property string $claim_no
 * @property int $member_id
 * @property int $provider_id
 * @property CarbonImmutable $admission_date
 * @property CarbonImmutable $discharge_date
 * @property string $dx_code
 * @property string $room_class
 * @property string $total_amount
 * @property ClaimStatus $status
 * @property Lane|null $lane
 * @property int $score
 * @property string $priority_score
 * @property int $version
 * @property bool $sampled
 * @property string|null $evidence_hash
 * @property CarbonImmutable|null $locked_at
 */
#[Fillable([
    'claim_no', 'member_id', 'provider_id', 'admission_date', 'discharge_date', 'dx_code',
    'room_class', 'total_amount', 'status', 'lane', 'score', 'priority_score', 'version',
    'sampled', 'evidence_hash', 'locked_at',
])]
final class Claim extends Model
{
    /** @use HasFactory<ClaimFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        $guard = static function (self $claim): void {
            if ($claim->getOriginal('locked_at') !== null) {
                throw ClaimLockedException::forClaim($claim->id);
            }
        };

        self::updating($guard);
        self::deleting($guard);
    }

    /**
     * Moves the claim to a new status following the state machine (PRD Bagian 13). Does not save.
     *
     * @throws InvalidTransitionException
     */
    public function transitionTo(ClaimStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidTransitionException::forClaim($this->id, $this->status, $next);
        }

        $this->status = $next;
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return HasMany<ClaimLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ClaimLine::class);
    }

    /**
     * @return HasMany<ClaimDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class);
    }

    /**
     * @return HasMany<Finding, $this>
     */
    public function findings(): HasMany
    {
        return $this->hasMany(Finding::class);
    }

    /**
     * Findings of the claim's current version only (PRD 8.3). Bound to this instance's
     * version, so use it on a loaded claim rather than for eager loading many claims.
     *
     * @return HasMany<Finding, $this>
     */
    public function currentFindings(): HasMany
    {
        return $this->hasMany(Finding::class)->where('claim_version', $this->version);
    }

    /**
     * @return HasMany<AgentRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    /**
     * @return HasMany<Memo, $this>
     */
    public function memos(): HasMany
    {
        return $this->hasMany(Memo::class);
    }

    /**
     * @return HasMany<Proposal, $this>
     */
    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class);
    }

    /**
     * @return HasOne<Decision, $this>
     */
    public function decision(): HasOne
    {
        return $this->hasOne(Decision::class);
    }

    protected function casts(): array
    {
        return [
            'admission_date' => 'immutable_date',
            'discharge_date' => 'immutable_date',
            'total_amount' => 'decimal:2',
            'status' => ClaimStatus::class,
            'lane' => Lane::class,
            'score' => 'integer',
            'priority_score' => 'decimal:2',
            'version' => 'integer',
            'sampled' => 'boolean',
            'locked_at' => 'immutable_datetime',
        ];
    }
}
