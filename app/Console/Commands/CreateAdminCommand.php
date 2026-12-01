<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('portfolio:create-admin {--name= : Admin display name} {--email= : Admin email address} {--password= : Admin password (prefer prompting interactively)}')]
#[Description('Create or update the portfolio admin user from the terminal')]
class CreateAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $name = $this->option('name') ?: text(
            label: 'Name',
            placeholder: 'Gerald Pajulas',
            required: true,
        );

        $email = $this->option('email') ?: text(
            label: 'Email',
            placeholder: 'you@example.com',
            required: true,
            validate: fn (string $value): ?string => filter_var($value, FILTER_VALIDATE_EMAIL)
                ? null
                : 'Please enter a valid email address.',
        );

        $plainPassword = $this->option('password') ?: password(
            label: 'Password',
            required: true,
        );

        if ($this->option('password') === null) {
            password(
                label: 'Confirm password',
                required: true,
                validate: fn (string $value): ?string => $value === $plainPassword
                    ? null
                    : 'Password confirmation does not match.',
            );
        }

        try {
            Validator::make(
                [
                    'name' => $name,
                    'email' => $email,
                    'password' => $plainPassword,
                ],
                [
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'string', 'email', 'max:255'],
                    'password' => ['required', 'string', Password::default()],
                ],
            )->validate();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->exists();

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $plainPassword,
            ],
        );

        // Not fillable on User — set explicitly so Fortify "verified" routes work.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->components->info(
            $existing
                ? "Updated admin [{$user->email}]."
                : "Created admin [{$user->email}].",
        );

        return self::SUCCESS;
    }
}
