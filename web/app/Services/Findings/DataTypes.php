<?php

namespace App\Services\Findings;

/** French labels and sensitivity of the data classes reported by breach providers. */
final class DataTypes
{
    private const LABELS = [
        'Email addresses' => 'Adresse email',
        'Passwords' => 'Mot de passe',
        'Password hints' => 'Indice de mot de passe',
        'Names' => 'Nom',
        'Usernames' => "Nom d'utilisateur",
        'Phone numbers' => 'Téléphone',
        'Physical addresses' => 'Adresse postale',
        'Dates of birth' => 'Date de naissance',
        'IP addresses' => 'Adresse IP',
        'Genders' => 'Genre',
        'Employers' => 'Employeur',
        'Job titles' => 'Poste',
        'Geographic locations' => 'Localisation',
        'Credit cards' => 'Carte bancaire',
        'Partial credit card data' => 'Carte bancaire (partielle)',
        'Bank account numbers' => 'Compte bancaire',
        'Government issued IDs' => "Pièce d'identité",
        'Passport numbers' => 'Passeport',
        'Social security numbers' => 'Numéro de sécurité sociale',
        'Health insurance information' => 'Assurance santé',
        'Security questions and answers' => 'Questions de sécurité',
        'Auth tokens' => 'Jetons de connexion',
        'Social media profiles' => 'Profils de réseaux sociaux',
    ];

    /** Data that raises severity by one level. */
    public const SENSITIVE = [
        'Credit cards', 'Partial credit card data', 'Bank account numbers', 'Government issued IDs', 'Passport numbers',
        'Social security numbers', 'Health insurance information', 'Security questions and answers', 'Auth tokens',
    ];

    /** Contact or identity data that makes a breach at least medium. */
    public const PERSONAL = ['Phone numbers', 'Physical addresses', 'Dates of birth'];

    public const PASSWORDS = ['Passwords', 'Password hints'];

    public static function label(string $class): string
    {
        // Provider names are English: only translate when the interface is French.
        return app()->getLocale() === 'fr' ? (self::LABELS[$class] ?? $class) : $class;
    }

    /** @param list<string> $classes */
    public static function labels(array $classes): array
    {
        return array_map(self::label(...), $classes);
    }
}
