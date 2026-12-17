<?php

namespace App\Actions\Fortify;

use App\Models\FreeScan;
use App\Models\User;
use App\Support\LookupHash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc,strict', 'max:254', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => __('Vous devez accepter les conditions d’utilisation.'),
        ])->validate();

        $email = LookupHash::normalizeEmail($input['email']);

        $user = User::create([
            'name' => $input['name'],
            'email' => $email,
            'password' => $input['password'],
            'terms_version' => config('security.terms_version'),
            'terms_accepted_at' => now(),
            'marketing_opt_in' => ! empty($input['marketing']),
        ]);

        // Coming from the free scan email: the visitor clicked a link sent to this address,
        // so the address is already proven.
        $claim = session()->pull('free_scan_claim');
        if (is_array($claim) && hash_equals(LookupHash::email($claim['email']), LookupHash::email($email))) {
            $user->forceFill(['email_verified_at' => now()])->save();
            FreeScan::whereKey($claim['scan'])->update(['claimed_at' => now()]);
        }

        return $user;
    }
}
