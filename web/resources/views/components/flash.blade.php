@if (session('status'))
    <div class="mb-6 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">
        {{ match (session('status')) {
            'verification-link-sent' => __('Un nouveau lien de confirmation vient de vous être envoyé.'),
            'two-factor-authentication-enabled' => __('Scannez le QR code puis saisissez le code affiché pour terminer.'),
            'two-factor-authentication-confirmed' => __('Double authentification activée.'),
            'two-factor-authentication-disabled' => __('Double authentification désactivée.'),
            'recovery-codes-generated' => __('Nouveaux codes de secours générés. Les anciens ne fonctionnent plus.'),
            'password-updated' => __('Mot de passe modifié.'),
            'profile-information-updated' => __('Profil mis à jour.'),
            'passkey-deleted' => __('Passkey supprimée.'),
            default => session('status'),
        } }}
    </div>
@endif
