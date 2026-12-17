<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'ip', 'device', 'meta', 'created_at'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function label(): string
    {
        return match ($this->type) {
            'login' => __('Connexion'),
            'login_new_device' => __('Connexion depuis un nouvel appareil'),
            'login_failed' => __('Échec de connexion'),
            'logout' => __('Déconnexion'),
            'sessions_revoked' => __('Déconnexion des autres sessions'),
            'password_changed' => __('Mot de passe modifié'),
            'password_reset' => __('Mot de passe réinitialisé'),
            'mfa_enabled' => __('Double authentification activée'),
            'mfa_disabled' => __('Double authentification désactivée'),
            'recovery_codes_generated' => __('Codes de secours régénérés'),
            'recovery_code_used' => __('Code de secours utilisé'),
            'passkey_added' => __('Passkey ajoutée'),
            'passkey_removed' => __('Passkey supprimée'),
            'asset_added' => __('Élément ajouté'),
            'asset_verified' => __('Élément confirmé'),
            'asset_attested' => __('Nom d’utilisateur ajouté sur déclaration'),
            'asset_removed' => __('Élément retiré'),
            'asset_verification_lost' => __('Preuve de propriété perdue'),
            'data_exported' => __('Données exportées'),
            'deletion_requested' => __('Suppression du compte demandée'),
            'preferences_updated' => __('Préférences modifiées'),
            'password_revealed' => __('Mots de passe fuités affichés'),
            'support_access_approve' => __('Accès du support accepté'),
            'support_access_deny' => __('Accès du support refusé'),
            'support_access_revoke' => __('Accès du support révoqué'),
            default => $this->type,
        };
    }
}
