<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Logins. HR invites a person: they get an e-mail with a link to choose their own password. Nobody, HR included, ever sees or sets someone else's password. */
class Accounts
{
    public static function canInvite(Employee $me, Employee $target): bool
    {
        return $me->isHr() && ! $me->is($target) && $target->status->value !== 'Exited';
    }

    /** Create the login if needed (work e-mail is the username) and send the set-password link. */
    public static function invite(Employee $hr, Employee $e): void
    {
        if (! self::canInvite($hr, $e)) {
            throw ValidationException::withMessages(['invite' => 'You cannot invite this person.']);
        }
        if (! $e->work_email) {
            throw ValidationException::withMessages(['invite' => 'Add a work e-mail for '.$e->name.' first: it is their username.']);
        }
        $user = $e->user;
        if ($user && $user->email !== $e->work_email) {
            $user->update(['email' => $e->work_email]);
        }
        $user ??= User::create(['employee_id' => $e->id, 'email' => $e->work_email, 'password' => Str::random(40)]);   // unusable until they choose their own
        $status = Password::sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['invite' => 'The e-mail could not be sent just now. Try again in a minute.']);
        }
        Audit::record('Login Invite Sent', $e->code, "{$e->name}: link sent to {$user->email}", $e, actor: $hr);
    }
}
