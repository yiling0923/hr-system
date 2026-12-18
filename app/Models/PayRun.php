<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class PayRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayLine::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'paid_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PayRunEvent::class)->orderByDesc('id');
    }

    /** PR-2611 for November 2026. */
    public function code(): string
    {
        return 'PR-'.substr($this->month, 2, 2).substr($this->month, 5, 2);
    }

    public function log(string $text, ?Employee $who = null): void
    {
        $who ??= Auth::user()?->employee;
        $this->events()->create(['actor_id' => $who?->id, 'actor_name' => $who?->name ?? 'System', 'text' => mb_substr($text, 0, 300)]);
    }

    public function start(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
    }

    public function label(): string
    {
        return $this->start()->format('F Y');
    }

    public function isPaid(): bool
    {
        return $this->status === 'Paid';
    }

    public function badge(): string
    {
        return match ($this->status) {
            'Paid' => 'b-green', 'Approved' => 'b-blue', 'Pending Approval' => 'b-amber', default => 'b-grey',
        };
    }
}
