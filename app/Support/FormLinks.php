<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\FormSubmission;
use App\Notifications\InformationFormLink;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff fill in their own employee information form from a private link and sign it by typing their name.
 * Link → draft (as often as they like) → submitted → HR checks it, returns it for corrections or accepts it (docs/FLOW.md section 3).
 */
class FormLinks
{
    public const DAYS = 14;

    private static function fail(string $field, string $msg): never
    {
        throw ValidationException::withMessages([$field => $msg]);
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function find(string $token): ?FormSubmission
    {
        return FormSubmission::with('employee')->where('token_hash', self::hash($token))->first();
    }

    public static function current(Employee $e): ?FormSubmission
    {
        return FormSubmission::where('employee_id', $e->id)->whereNotIn('status', ['Cancelled'])->orderByDesc('id')->first();
    }

    /** Make a fresh private link (older unfinished ones stop working) and e-mail it to the person's personal e-mail. */
    public static function send(Employee $hr, Employee $e, ?string $note = null, bool $onHire = false, bool $mail = true): FormSubmission
    {
        if (! $onHire && ! $hr->canFillInformationForm()) {
            self::fail('form', 'Only HR can send the form.');
        }
        if ($mail && ! $e->personal_email) {
            self::fail('form', "Add {$e->name}'s personal e-mail first: the private link is sent there.");
        }
        $cur = self::current($e);
        if ($cur && $cur->status === 'Accepted') {
            self::fail('form', 'This form has already been accepted.');
        }
        if ($cur && $cur->status === 'Submitted' && ! $note) {
            self::fail('form', 'The form is already submitted. Review it, or return it with a note.');
        }
        $token = Str::random(48);
        $prev = $cur && in_array($cur->status, ['Draft', 'Returned', 'Submitted'], true) ? $cur : null;
        $payload = $prev?->payload;
        FormSubmission::where('employee_id', $e->id)->whereIn('status', ['Sent', 'Draft', 'Returned', 'Submitted'])->update(['status' => 'Cancelled']);
        $s = FormSubmission::create([
            'employee_id' => $e->id, 'token_hash' => self::hash($token), 'expires_at' => now()->addDays(self::DAYS), 'status' => $note ? 'Returned' : ($payload ? 'Draft' : 'Sent'),
            'payload' => $payload, 'return_note' => $note, 'sent_by' => $hr->id, 'sent_at' => now(),
        ]);
        $s->url = url('/form/'.$token);
        if ($mail) {
            Notification::route('mail', $e->personal_email)->notify(new InformationFormLink($e->name, url('/form/'.$token), $s->expires_at->format('j M y'), $note));
        }
        Audit::record($note ? 'Information Form Returned' : ($mail ? 'Information Form Link Sent' : 'Information Form Link Copied'), $e->code, $note ? "{$e->name}: {$note}" : "{$e->name}: private link sent to the personal e-mail, valid {$s->expires_at->format('j M y')}", $e, actor: $hr);
        if (! $note && ($onb = $e->onboarding) && ($t = $onb->tasks()->where('key', 'form_sent')->first()) && ! $t->done_at) {
            $t->update(['done_at' => now(), 'done_by' => $hr->id]);
            Audit::record('Onboarding Task Done', $e->name, $t->title, $e, actor: $hr);
        }

        return $s;
    }

    public static function saveDraft(FormSubmission $s, array $data): void
    {
        if (! $s->isOpen()) {
            self::fail('form', 'This form can no longer be changed.');
        }
        $s->update(['payload' => $data, 'status' => 'Draft']);
    }

    private static function norm(string $n): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($n)));
    }

    /** Hand in the form: the person types their full name and ticks that it is true. That is their signature. */
    public static function submit(FormSubmission $s, array $data, string $typedName, bool $agree, ?string $ip): void
    {
        if (! $s->isOpen()) {
            self::fail('form', 'This form can no longer be changed.');
        }
        if (self::norm($typedName) === '' || self::norm($typedName) !== self::norm($s->employee->name)) {
            self::fail('signed_name', 'Type your full name exactly as it appears here: '.$s->employee->name.'.');
        }
        if (! $agree) {
            self::fail('agree', 'Tick the box to confirm the information is true and complete.');
        }
        $s->update(['payload' => $data, 'status' => 'Submitted', 'signed_name' => trim($typedName), 'signed_at' => now(), 'signed_ip' => $ip]);
        Audit::record('Information Form Submitted', $s->employee->code, "{$s->employee->name} filled in and signed the form online", $s->employee, asSystem: true);
    }

    /** HR took the answers into the record. The copy of the answers is dropped; the signature record stays. */
    public static function accept(FormSubmission $s, Employee $hr): void
    {
        $s->update(['status' => 'Accepted', 'payload' => null, 'reviewed_by' => $hr->id, 'reviewed_at' => now()]);
        Audit::record('Information Form Accepted', $s->employee->code, "{$s->employee->name}: signed online {$s->signed_at->format('j M y H:i')}", $s->employee, actor: $hr);
    }
}
