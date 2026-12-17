<?php

namespace App\Livewire\Attendance;

use App\Models\AttendanceRecord;
use App\Support\Attendance;
use App\Support\EarlyCheckout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/** The Check In / Check Out button in the top bar, and the prompt shown when you sign in without having checked in. */
class CheckIn extends Component
{
    public bool $prompt = false;

    public ?string $earlyFrom = null;

    public function mount(): void
    {
        $this->prompt = (bool) session()->pull('ci_prompt', false) && Attendance::mayCheckIn(Auth::user()->employee);
    }

    public function closePrompt(): void
    {
        $this->prompt = false;
    }

    #[On('attendance-changed')]
    public function refresh(): void
    {
    }

    public function checkIn(): void
    {
        $this->prompt = false;
        try {
            $r = Attendance::checkIn(Auth::user()->employee);
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['attendance'][0], error: true);

            return;
        }
        $this->dispatch('toast', message: 'Checked in at '.$r->check_in.($r->late ? ' (late)' : ''));
        $this->dispatch('attendance-changed');
    }

    public function checkOut(bool $confirmed = false): void
    {
        try {
            $r = Attendance::checkOut(Auth::user()->employee, $confirmed);
        } catch (EarlyCheckout $e) {
            $this->earlyFrom = $e->from;

            return;
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['attendance'][0], error: true);

            return;
        }
        $this->earlyFrom = null;
        $this->dispatch('toast', message: 'Checked out at '.$r->check_out);
        $this->dispatch('attendance-changed');
    }

    public function cancelEarly(): void
    {
        $this->earlyFrom = null;
    }

    public function render()
    {
        $me = Auth::user()->employee;
        $today = today();
        $rec = AttendanceRecord::where('employee_id', $me->id)->whereDate('work_date', $today)->first();
        $state = ! \App\Support\WorkCalendar::isWorkday($today) || Attendance::leaveOn($me, $today) === 'full' ? 'off' : (! $rec ? 'in' : ($rec->check_out ? 'done' : 'out'));

        return view('livewire.attendance.check-in', ['state' => $state, 'rec' => $rec, 'now' => now()->format('H:i'), 'late' => now()->format('H:i') > config('hr.attendance.latest')]);
    }
}
