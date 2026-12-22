<?php

namespace App\Support;

use App\Models\Claim;
use App\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Claims (docs/FLOW.md section 7): employee → manager → HR check → HR pays. Paid by bank transfer, not on the payslip. */
class Claims
{
    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    // ---- who may do what ----

    /** Who approves in the first stage: the manager; a Head's goes to the GM or CEO, a GM's to the CEO. Nobody approves their own. */
    public static function canApprove(Employee $me, Claim $c): bool
    {
        $o = $c->employee;
        if ($c->status !== 'Pending Manager' || $me->is($o)) {
            return false;
        }
        if ($o->isGm()) {
            return $me->isCeo();
        }
        if ($o->isHead()) {
            return $me->isGm() || $me->isCeo();
        }

        return $me->canApproveClaim($o);
    }

    /** HR checks amount and receipt; the CEO's claim goes straight here. An HR person's own claim skips this step (the approval is enough). */
    public static function canCheck(Employee $me, Claim $c): bool
    {
        if ($c->status !== 'Pending HR Check' || $me->is($c->employee)) {
            return false;
        }

        return $c->employee->isHr() ? ($me->isGm() || $me->isCeo()) : $me->isHr();
    }

    public static function canPay(Employee $me, Claim $c): bool
    {
        if ($c->status !== 'Awaiting Payment') {
            return false;
        }
        // HR pays claims, including an HR person's own claim (the manager has already approved it); the GM and CEO may pay an HR person's claim too
        if ($c->employee->isHr()) {
            return $me->isHr() || $me->isGm() || $me->isCeo();
        }

        return ! $me->is($c->employee) && $me->isHr();
    }

    public static function canWithdraw(Employee $me, Claim $c): bool
    {
        return $c->employee_id === $me->id && in_array($c->status, ['Pending Manager', 'Pending HR Check'], true);
    }

    public static function canReject(Employee $me, Claim $c): bool
    {
        return self::canApprove($me, $c) || self::canCheck($me, $c);
    }

    public static function canSee(Employee $me, Claim $c): bool
    {
        return $c->employee_id === $me->id || $me->seesAll() || $me->canView($c->employee) || $c->employee->manager_id === $me->id || $c->manager_by === $me->id || self::canApprove($me, $c);
    }

    /** Which stage waits for this person (for the "To Review" tab). */
    public static function waitingFor(Employee $me, Claim $c): ?string
    {
        return match (true) {
            self::canApprove($me, $c) => 'Approve',
            self::canCheck($me, $c) => 'Check',
            self::canPay($me, $c) => 'Pay',
            default => null,
        };
    }

    // ---- the steps ----

    public static function submit(Employee $e, array $in, ?UploadedFile $receipt): Claim
    {
        $type = $in['type'] ?? '';
        if (! in_array($type, Claim::TYPES, true)) {
            self::fail('type', 'Choose the type of claim.');
        }
        $amount = Benefits::sen($in['amount'] ?? '', 'amount');
        $on = Benefits::date($in['date'] ?? '', 'date');
        if ($on->gt(today())) {
            self::fail('date', 'The receipt date cannot be in the future.');
        }
        $desc = trim((string) ($in['description'] ?? ''));
        if ($desc === '' || mb_strlen($desc) > 200) {
            self::fail('description', 'Say what the claim is for, in up to 200 characters.');
        }
        if (! $receipt) {
            self::fail('receipt', 'A receipt is required.');
        }
        if ($type === Claim::DENTAL) {
            if (! Benefits::eligible($e)) {
                self::fail('type', 'Dental and optical is for confirmed employees only.');
            }
            $end = Benefits::claimWindowEnd($on);
            if (today()->gt($end)) {
                self::fail('date', 'Too late: a dental and optical claim must be sent within '.\App\Models\Setting::int('claim_window_days').' days of the receipt date (that was '.$end->format('j M y').').');
            }
            if (Benefits::dentalLeft($e, $on->year) <= 0) {
                self::fail('amount', 'You have no dental and optical balance left for '.$on->year.'.');
            }
        }

        $c = Claim::create([
            'code' => 'CL-'.str_pad((string) ((int) Claim::max('id') + 1), 3, '0', STR_PAD_LEFT), 'employee_id' => $e->id, 'type' => $type, 'amount_sen' => $amount,
            'receipt_on' => $on->format('Y-m-d'), 'description' => $desc,
            'receipt_path' => $receipt->storeAs('receipts', bin2hex(random_bytes(12)).'.'.strtolower($receipt->getClientOriginalExtension() ?: 'pdf'), 'local'),
            'receipt_name' => $receipt->getClientOriginalName(),
            'status' => $e->isCeo() ? 'Pending HR Check' : 'Pending Manager',
        ]);
        Audit::record('Claim Submitted', $c->code, "{$e->name}: {$type}, RM{$c->rm()}", $e, actor: $e);

        return $c;
    }

    public static function approve(Employee $me, Claim $c): void
    {
        if (! self::canApprove($me, $c)) {
            self::fail('claim', 'You cannot approve this claim.');
        }
        if ($c->employee->isHr()) {
            // an HR person's own claim has no separate HR check: the approval is enough and it goes straight to payment
            $c->update(['status' => 'Awaiting Payment', 'manager_by' => $me->id, 'manager_at' => now(), 'checked_by' => $me->id, 'checked_at' => now(),
                'approved_sen' => self::suggestedSen($c), 'check_note' => 'HR claim: approved by '.$me->name.', no separate check']);
            Audit::record('Claim Approved By Manager', $c->code, "{$c->employee->name}: RM{$c->rm()} (HR claim, goes straight to payment)", $c->employee, actor: $me);

            return;
        }
        $c->update(['status' => 'Pending HR Check', 'manager_by' => $me->id, 'manager_at' => now()]);
        Audit::record('Claim Approved By Manager', $c->code, "{$c->employee->name}: RM{$c->rm()}", $c->employee, actor: $me);
    }

    /** What the company would pay for this claim right now (dental and optical stops at the balance). */
    public static function suggestedSen(Claim $c): int
    {
        return $c->isDental() ? min($c->amount_sen, Benefits::dentalLeft($c->employee, $c->receipt_on->year, $c->id)) : $c->amount_sen;
    }

    public static function check(Employee $me, Claim $c, mixed $approvedRm, bool $originalReceived, string $note = ''): void
    {
        if (! self::canCheck($me, $c)) {
            self::fail('claim', 'You cannot check this claim.');
        }
        $approved = Benefits::sen($approvedRm, 'approved');
        if ($approved > $c->amount_sen) {
            self::fail('approved', 'The approved amount cannot be more than the claimed RM'.$c->rm().'.');
        }
        if ($c->isDental()) {
            $cap = Benefits::dentalLeft($c->employee, $c->receipt_on->year, $c->id);
            if ($approved > $cap) {
                self::fail('approved', 'Only RM'.number_format($cap / 100, 2).' is left of the dental and optical limit.');
            }
            if (! $originalReceived) {
                self::fail('original', 'Tick that the original receipt reached HR.');
            }
        }
        if ($approved < $c->amount_sen && trim($note) === '') {
            self::fail('note', 'Say why less than the claimed amount is approved.');
        }
        $c->update(['status' => 'Awaiting Payment', 'checked_by' => $me->id, 'checked_at' => now(), 'approved_sen' => $approved, 'original_received' => $originalReceived, 'check_note' => trim($note) ?: null]);
        Audit::record('Claim Checked', $c->code, "{$c->employee->name}: approved RM{$c->rm($approved)} of RM{$c->rm()}".(trim($note) ? ' — '.trim($note) : ''), $c->employee, actor: $me);
    }

    public static function reject(Employee $me, Claim $c, string $reason): void
    {
        if (! self::canReject($me, $c)) {
            self::fail('claim', 'You cannot reject this claim.');
        }
        if (trim($reason) === '') {
            self::fail('reason', 'Give a reason; the employee will see it.');
        }
        $c->update(['status' => 'Rejected', 'rejected_by' => $me->id, 'rejected_at' => now(), 'reject_reason' => trim($reason)]);
        Audit::record('Claim Rejected', $c->code, "{$c->employee->name}: RM{$c->rm()} — ".trim($reason), $c->employee, actor: $me);
    }

    public static function pay(Employee $me, Claim $c, string $reference, ?string $paidOn = null): void
    {
        if (! self::canPay($me, $c)) {
            self::fail('claim', 'You cannot mark this claim as paid.');
        }
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 60) {
            self::fail('reference', 'Enter the bank transfer reference (up to 60 characters).');
        }
        $when = now();
        if ($paidOn !== null && $paidOn !== '') {
            try {
                $when = \Carbon\Carbon::createFromFormat('Y-m-d', $paidOn)->setTimeFrom(now());
            } catch (\Throwable) {
                self::fail('paid_on', 'Enter the date it was paid.');
            }
            if ($when->isFuture()) {
                self::fail('paid_on', 'The paid-on date cannot be in the future.');
            }
        }
        $c->update(['status' => 'Paid', 'paid_by' => $me->id, 'paid_at' => $when, 'payment_ref' => $reference]);
        Audit::record('Claim Paid', $c->code, "{$c->employee->name}: RM{$c->rm($c->approved_sen)}, ref {$reference}", $c->employee, actor: $me);
    }

    public static function withdraw(Employee $me, Claim $c): void
    {
        if (! self::canWithdraw($me, $c)) {
            self::fail('claim', 'You can only withdraw your own claim while it is pending.');
        }
        $c->update(['status' => 'Withdrawn']);
        Audit::record('Claim Withdrawn', $c->code, "{$c->employee->name}: RM{$c->rm()}", $c->employee, actor: $me);
    }
}
