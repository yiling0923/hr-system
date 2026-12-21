<?php

namespace App\Livewire\Notifications;

use App\Models\AuditLog;
use App\Support\Approvals;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** The bell in the top bar: what is waiting for me, and what others did about me (decisions on my leave, claims, pay). Built from the approvals list and the audit history. */
class Bell extends Component
{
    public bool $open = false;

    /** What was already seen when the list was opened (to highlight what is new). */
    public ?string $since = null;

    public function toggle(): void
    {
        $user = Auth::user();
        if (! $this->open) {
            $this->since = $user->notifications_seen_at?->toIso8601String();
            $user->forceFill(['notifications_seen_at' => now()])->save();
        }
        $this->open = ! $this->open;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function render()
    {
        $user = Auth::user();
        $me = $user->employee;
        $seen = $user->notifications_seen_at;
        $about = AuditLog::where('employee_id', $me->id)->where(fn ($q) => $q->whereNull('actor_id')->orWhere('actor_id', '!=', $me->id))
            ->whereIn('action', ['Leave First Approval', 'Leave Approved', 'Leave Rejected', 'MC Verified', 'MC Not Acceptable', 'Claim Approved By Manager', 'Claim Checked', 'Claim Rejected', 'Claim Paid', 'Panel Visit Recorded', 'Promoted (On Probation)', 'Promotion Not Passed', 'Probation Extended', 'Intern Converted', 'Short Day Decided', 'Attendance Corrected', 'Birthday Gift Given'])
            ->where('created_at', '>=', now()->subDays(30))->orderByDesc('id')->limit(8)->get();
        $waiting = Approvals::for($me);
        $unseen = $about->filter(fn ($a) => ! $seen || $a->created_at->gt($seen))->count();
        $since = $this->since ? \Carbon\Carbon::parse($this->since) : null;

        return view('livewire.notifications.bell', ['waiting' => $waiting, 'about' => $about, 'badge' => $waiting->count() + $unseen, 'since' => $since]);
    }
}
