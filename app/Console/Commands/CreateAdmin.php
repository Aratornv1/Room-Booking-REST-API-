<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\User\EmailTakenException;
use App\Domain\User\Role;
use App\Http\Requests\RegisterRequest;
use App\Services\Auth\RegistrationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreateAdmin extends Command
{
    private const int WRONG_USAGE = 2;

    protected $signature = 'admin:create {email? : The email of the admin} {name? : The name of the admin}';

    protected $description = 'Create an admin. The password is read from standard input';

    public function handle(RegistrationService $registration): int
    {
        $email = $this->argument('email');
        $name = $this->argument('name');

        if (!is_string($email) || !is_string($name)) {
            $this->error('Usage: php artisan admin:create <email> <name>');
            $this->line('The password is read from standard input.');

            return self::WRONG_USAGE;
        }

        $password = $this->readPassword();
        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            RegisterRequest::fieldRules(),
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                $this->error('Error: ' . $field . ': ' . ($messages[0] ?? 'Is invalid.'));
            }

            return self::FAILURE;
        }

        try {
            $admin = $registration->register(
                RegisterRequest::dataFrom($name, $email, $password),
                Role::Admin,
            );
        } catch (EmailTakenException $exception) {
            // An existing account keeps its role.
            $this->error('Error: ' . $exception->getMessage());

            return self::FAILURE;
        }

        $this->line('Created the admin ' . $admin->email . '.');

        return self::SUCCESS;
    }

    /**
     * The password is not an argument, because other users and the shell history can see
     * arguments.
     */
    private function readPassword(): string
    {
        $isTerminal = stream_isatty(STDIN);
        $canHideInput = $isTerminal && PHP_OS_FAMILY !== 'Windows';

        if ($isTerminal) {
            fwrite(STDERR, $canHideInput ? 'Password: ' : 'Password (it will be visible): ');
        }

        if ($canHideInput) {
            shell_exec('stty -echo');
        }

        $line = fgets(STDIN);

        if ($canHideInput) {
            shell_exec('stty echo');
            fwrite(STDERR, PHP_EOL);
        }

        // Only the line break is removed, because spaces can be a part of the password.
        return $line === false ? '' : rtrim($line, "\r\n");
    }
}
