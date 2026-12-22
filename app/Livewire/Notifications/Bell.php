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

    /** Keys of everything already shown or announced since this page was opened. */
    public array $known = [];

    private const ABOUT = ['Leave First Approval', 'Leave Approved', 'Leave Rejected', 'MC Verified', 'MC Not Acceptable', 'Claim Approved By Manager', 'Claim Checked', 'Claim Rejected', 'Claim Paid', 'Panel Visit Recorded', 'Promoted (On Probation)', 'Promotion Not Passed', 'Probation Extended', 'Intern Converted', 'Short Day Decided', 'Attendance Corrected', 'Birthday Gift Given'];

    /** What needs attention right now, as key => short message: items waiting for me, and decisions others made about me. */
    private function items(): array
    {
        $me = Auth::user()->employee;
        $out = [];
        foreach (Approvals::for($me) as $i) {
            $out['w:'.$i['key']] = 'New to action: '.\Illuminate\Support\Str::limit(trim($i['title'].($i['who'] ? ' · '.$i['who']->name : '')), 80);
        }
        foreach (\App\Support\Announcements::unread($me) as $n) {
            $out['n:'.$n->id] = 'New announcement: '.\Illuminate\Support\Str::limit($n->title, 70);
        }
        $about = AuditLog::where('employee_id', $me->id)->where(fn ($q) => $q->whereNull('actor_id')->orWhere('actor_id', '!=', $me->id))
            ->whereIn('action', self::ABOUT)->where('created_at', '>=', now()->subDay())->orderByDesc('id')->limit(15)->get();
        foreach ($about as $a) {
            $out['a:'.$a->id] = $a->action.': '.\Illuminate\Support\Str::limit(self::tidy($a->detail ?: (string) $a->target, $me->name), 70);
        }

        return $out;
    }

    /** Drop the person's own name from the start of a note ("Rex: approved RM200" becomes "approved RM200"). */
    public static function tidy(string $text, string $name): string
    {
        return preg_replace('/^'.preg_quote($name, '/').':\s*/u', '', $text);
    }

    public function mount(): void
    {
        $this->known = array_keys($this->items());
    }

    /** Called by the poll: announce only what is new since the last check, as small pop-ups. */
    public function check(): void
    {
        $cur = $this->items();
        $new = array_diff_key($cur, array_flip($this->known));
        $this->known = array_keys($cur);
        if ($new) {
            $this->dispatch('notify-sound');
        }
        $n = 0;
        foreach ($new as $msg) {
            if (++$n > 3) {
                $this->dispatch('toast', message: '+'.(count($new) - 3).' more. Open the bell to see them.');
                break;
            }
            $this->dispatch('toast', message: $msg);
        }
    }

    public function toggle(): void
    {
        $user = Auth::user();
        if (! $this->open) {
            $this->since = $user->notifications_seen_at?->toIso8601String();
            $user->forceFill(['notifications_seen_at' => now()])->save();
        }
        $this->open = ! $this->open;
    }

    /** Everything shown counts as seen: the blue dots go and the list moves to "Earlier". */
    public function markSeen(): void
    {
        $user = Auth::user();
        $user->forceFill(['notifications_seen_at' => now()])->save();
        $this->since = now()->toIso8601String();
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
            ->whereIn('action', self::ABOUT)
            ->where('created_at', '>=', now()->subDays(30))->orderByDesc('id')->limit(8)->get();
        $waiting = Approvals::for($me);
        $unseen = $about->filter(fn ($a) => ! $seen || $a->created_at->gt($seen))->count();
        $since = $this->since ? \Carbon\Carbon::parse($this->since) : null;

        return view('livewire.notifications.bell', ['me' => $me, 'waiting' => $waiting, 'about' => $about, 'badge' => $waiting->count() + $unseen, 'since' => $since]);
    }
}
