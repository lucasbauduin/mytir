<?php

namespace App\Console\Commands;

use App\Actions\Auth\CreateFirstManager;
use App\Exceptions\FirstManagerAlreadyExistsException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateFirstManagerCommand extends Command
{
    protected $signature = 'mytir:create-first-manager
        {--email= : Adresse e-mail du gestionnaire}
        {--first-name= : Prénom}
        {--last-name= : Nom}';

    protected $description = 'Crée le premier compte de la gestion sportive (à exécuter une seule fois).';

    public function handle(CreateFirstManager $createFirstManager): int
    {
        $firstName = $this->option('first-name') ?: text('Prénom', required: true);
        $lastName = $this->option('last-name') ?: text('Nom', required: true);
        $email = $this->option('email') ?: text('Adresse e-mail', required: true);

        // Le mot de passe n'est jamais accepté en option : saisie masquée uniquement.
        $plain = password('Mot de passe (12 caractères minimum)', required: true);
        $confirmation = password('Confirmer le mot de passe', required: true);

        $validator = Validator::make(
            ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email, 'password' => $plain, 'password_confirmation' => $confirmation],
            [
                'first_name' => ['required', 'string', 'max:120'],
                'last_name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:254', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::default()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::INVALID;
        }

        try {
            $createFirstManager($firstName, $lastName, $email, $plain);
        } catch (FirstManagerAlreadyExistsException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Premier gestionnaire créé.');

        return self::SUCCESS;
    }
}
