<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $name = text('Nom de l’administrateur', default: 'Amadou Ndiaye', required: true);
        $email = text(
            'Adresse e-mail administrateur',
            default: 'admin@gestionpro.local',
            required: true,
            validate: fn (string $value): ?string => filter_var($value, FILTER_VALIDATE_EMAIL)
                ? null
                : 'Saisissez une adresse e-mail valide.',
        );

        $existingUser = User::query()->where('email', $email)->first();

        if ($existingUser) {
            $status = $existingUser->is_active ? 'actif' : 'inactif';
            $this->command?->warn(
                "Compte existant vérifié : rôle « {$existingUser->role} », état « {$status} ». Aucun doublon créé.",
            );

            return;
        }

        $password = password(
            'Nouveau mot de passe (16 caractères minimum)',
            required: true,
            validate: fn (string $value): ?string => strlen($value) >= 16
                ? null
                : 'Le mot de passe doit contenir au moins 16 caractères.',
        );
        $confirmation = password(
            'Confirmez le mot de passe',
            required: true,
            validate: fn (string $value): ?string => hash_equals($password, $value)
                ? null
                : 'Les mots de passe ne correspondent pas.',
        );

        User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($confirmation),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->command?->info('Le compte administrateur a été créé.');
    }
}
