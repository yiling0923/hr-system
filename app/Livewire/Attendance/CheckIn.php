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

    /** The pop-up that shows the time and asks for the location. */
    public bool $popup = false;

    public ?string $earlyFrom = null;

    public function mount(): void
    {
        $this->prompt = (bool) session()->pull('ci_prompt', false) && Attendance::mayCheckIn(Auth::user()->employee);
    }

    public function closePrompt(): void
    {
        $this->prompt = false;
        $this->popup = false;
    }

    #[On('open-checkin')]
    public function openPopup(): void
    {
        if (Attendance::mayCheckIn(Auth::user()->employee)) {
            $this->prompt = false;
            $this->popup = true;
        }
    }

    #[On('attendance-changed')]
    public function refresh(): void
    {
    }

    public function checkIn($lat = null, $lng = null, $acc = null): void
    {
        try {
            $r = Attendance::checkIn(Auth::user()->employee, null, ['lat' => $lat, 'lng' => $lng, 'acc' => $acc]);
        } catch (ValidationException $e) {
            $this->dispatch('toast', message: $e->errors()['attendance'][0], error: true);

            return;
        }
        $this->prompt = false;
        $this->popup = false;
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

        return view('livewire.attendance.check-in', ['state' => $state, 'rec' => $rec, 'now' => now()->format('H:i'), 'nowMs' => (int) (now()->getTimestamp() * 1000), 'tzMin' => (int) (now()->getOffset() / 60), 'needLoc' => (bool) config('hr.attendance.require_location'), 'late' => now()->format('H:i') > config('hr.attendance.latest')]);
    }
}
