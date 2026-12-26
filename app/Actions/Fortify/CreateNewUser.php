<?php

namespace App\Actions\Fortify;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {

        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'territory_id' => ['nullable', 'exists:territories,id'],
            'locale' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(config('app.available_locales', ['es'])))] ,
            // el slug es el username en ActivityPub, no se puede repetir ni en la tabla users ni en la tabla teams, y solo pueden ser letras minusculas, numeros y guion bajo
            'slug' => ['nullable', 'string', 'max:25', 'unique:users', 'unique:teams', 'unique:campaigns', 'regex:/^[a-z0-9_]+$/'],
            'password' => $this->passwordRules(),
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
        ])->validate();

        try {
            return DB::transaction(function () use ($input) {
                return tap(User::create([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'slug' => $input['slug'] ?? null,
                    'locale' => $input['locale'] ?? config('app.locale'),
                    'password' => Hash::make($input['password']),
                ]), function (User $user) use ($input) {
                    if (!empty($input['territory_id'])) {
                        $user->syncTerritories([$input['territory_id']]);
                    }
                });
            });
        } catch (UniqueConstraintViolationException $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'users_email_unique')) {
                throw ValidationException::withMessages(['email' => 'Este correo electrónico ya está registrado.']);
            }
            if (str_contains($message, 'users_slug_unique')) {
                throw ValidationException::withMessages(['slug' => 'Ese nombre de usuario ya está en uso.']);
            }
            throw ValidationException::withMessages(['email' => 'No se pudo crear la cuenta: ya existe un registro con esos datos.']);
        }
    }

    /**
     * Create a personal team for the user.
     */
    protected function createTeam(User $user): void
    {
        $user->ownedTeams()->save(Team::forceCreate([
            'user_id' => $user->id,
            'name' => explode(' ', $user->name, 2)[0]."'s Team",
            'personal_team' => true,
        ]));
    }
}
