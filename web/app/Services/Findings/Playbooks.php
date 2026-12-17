<?php

namespace App\Services\Findings;

use App\Models\Finding;

/**
 * Remediation steps per finding type. Each step: what to do, why, how long.
 * Steps of a finding can be ticked one by one; ticking them all resolves the finding.
 */
final class Playbooks
{
    private const PLAYBOOKS = [
        'breach_password' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'change_site', 'title' => 'Changez le mot de passe sur le site concerné', 'why' => 'Le mot de passe de ce compte est entre les mains d’attaquants. Même s’il était chiffré, il peut avoir été cassé.', 'minutes' => 5],
                ['key' => 'change_reused', 'title' => 'Changez-le partout où vous l’avez réutilisé', 'why' => 'Les attaquants testent automatiquement les mots de passe volés sur des centaines d’autres sites (credential stuffing).', 'minutes' => 15],
                ['key' => 'mfa', 'title' => 'Activez la double authentification sur vos comptes importants', 'why' => 'Avec un second facteur, un mot de passe volé ne suffit plus pour entrer : commencez par l’email, la banque et les réseaux sociaux.', 'minutes' => 10],
                ['key' => 'manager', 'title' => 'Utilisez un gestionnaire de mots de passe', 'why' => 'Il crée un mot de passe unique par site, ce qui limite toute future fuite à un seul compte. Bitwarden ou KeePassXC sont de bons choix gratuits.', 'minutes' => 20],
            ],
        ],
        'breach_no_password' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'phishing', 'title' => 'Méfiez-vous des emails qui citent ce service', 'why' => 'Les attaquants utilisent vos données (nom, téléphone, adresse) pour rendre leurs messages crédibles. Ne cliquez pas sur les liens : allez directement sur le site.', 'minutes' => 2],
                ['key' => 'mfa', 'title' => 'Activez la double authentification sur votre boîte mail', 'why' => 'Votre email est la clé de tous vos comptes : c’est par lui que passent les réinitialisations de mot de passe.', 'minutes' => 10],
                ['key' => 'alias', 'title' => 'Utilisez des alias email pour vos inscriptions', 'why' => 'Un alias par service permet de savoir qui a fuité votre adresse et de la couper sans changer d’email.', 'minutes' => 10],
            ],
        ],
        'paste' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'change_password', 'title' => 'Changez le mot de passe de votre boîte mail', 'why' => 'Ces publications contiennent souvent des listes email + mot de passe. Partez du principe que le vôtre peut y figurer.', 'minutes' => 5],
                ['key' => 'mfa', 'title' => 'Activez la double authentification sur votre boîte mail', 'why' => 'Elle bloque l’accès même si le mot de passe est connu.', 'minutes' => 10],
                ['key' => 'sessions', 'title' => 'Vérifiez les connexions et règles de transfert de votre messagerie', 'why' => 'Un attaquant qui est entré ajoute souvent une règle qui lui transfère vos emails en silence.', 'minutes' => 5],
            ],
        ],
        'spf_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'publish', 'title' => 'Publiez l’enregistrement SPF proposé', 'why' => 'Il liste les serveurs autorisés à envoyer vos emails. Ajoutez-le (ou remplacez l’ancien) dans la zone DNS de votre domaine, comme enregistrement TXT.', 'minutes' => 10],
                ['key' => 'senders', 'title' => 'Vérifiez que tous vos services d’envoi y figurent', 'why' => 'Newsletter, CRM, facturation… chaque service qui envoie des emails en votre nom doit être inclus, sinon ses emails seront rejetés.', 'minutes' => 15],
            ],
        ],
        'spf_multiple' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'merge', 'title' => 'Fusionnez vos enregistrements SPF en un seul', 'why' => 'Gardez un seul TXT commençant par v=spf1 qui regroupe toutes les autorisations.', 'minutes' => 10],
                ['key' => 'senders', 'title' => 'Vérifiez que tous vos services d’envoi y figurent', 'why' => 'Newsletter, CRM, facturation… chaque service qui envoie des emails en votre nom doit être inclus, sinon ses emails seront rejetés.', 'minutes' => 15],
            ],
        ],
        'spf_permissive' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'replace', 'title' => 'Remplacez la fin de votre SPF par ~all', 'why' => '~all demande de traiter les autres expéditeurs comme suspects ; passez à -all quand tout est en place.', 'minutes' => 5],
                ['key' => 'senders', 'title' => 'Vérifiez que tous vos services d’envoi y figurent', 'why' => 'Newsletter, CRM, facturation… chaque service qui envoie des emails en votre nom doit être inclus, sinon ses emails seront rejetés.', 'minutes' => 15],
            ],
        ],
        'spf_no_all' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'add_all', 'title' => 'Ajoutez ~all à la fin de votre SPF', 'why' => 'La règle finale indique quoi faire des expéditeurs non listés.', 'minutes' => 5],
            ],
        ],
        'spf_too_many_lookups' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'flatten', 'title' => 'Réduisez le nombre d’« include » de votre SPF', 'why' => 'Retirez les services que vous n’utilisez plus, ou remplacez certains include par les adresses IP qu’ils contiennent.', 'minutes' => 30],
            ],
        ],
        'dmarc_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'publish', 'title' => 'Publiez l’enregistrement DMARC proposé (mode observation)', 'why' => 'En p=none, rien n’est bloqué : vous recevez des rapports qui montrent qui envoie des emails en votre nom.', 'minutes' => 10],
                ['key' => 'reports', 'title' => 'Lisez les rapports pendant 2 à 4 semaines', 'why' => 'Ils révèlent vos services d’envoi légitimes à authentifier avant de durcir la politique.', 'minutes' => 30],
                ['key' => 'enforce', 'title' => 'Passez à p=quarantine, puis p=reject', 'why' => 'C’est ce qui bloque réellement l’usurpation de votre domaine.', 'minutes' => 10],
            ],
        ],
        'dmarc_none' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'reports', 'title' => 'Vérifiez dans les rapports DMARC que vos envois légitimes passent', 'why' => 'Sinon, durcir la politique bloquerait aussi vos propres emails.', 'minutes' => 30],
                ['key' => 'quarantine', 'title' => 'Publiez l’enregistrement proposé (p=quarantine)', 'why' => 'Les emails usurpés iront en spam chez vos destinataires.', 'minutes' => 10],
                ['key' => 'reject', 'title' => 'Après quelques semaines sans problème, passez à p=reject', 'why' => 'Les emails usurpés seront refusés.', 'minutes' => 10],
            ],
        ],
        'dmarc_quarantine' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'reject', 'title' => 'Publiez l’enregistrement proposé (p=reject)', 'why' => 'Les emails usurpés seront refusés au lieu d’aller en spam.', 'minutes' => 10],
            ],
        ],
        'dkim_not_found' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'enable', 'title' => 'Activez DKIM dans la console de votre messagerie', 'why' => 'Google Workspace, Microsoft 365, OVH… génèrent la clé ; vous publiez ensuite l’enregistrement TXT indiqué.', 'minutes' => 20],
            ],
        ],
        'mta_sts_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'publish', 'title' => 'Publiez une politique MTA-STS (optionnel)', 'why' => 'Un enregistrement _mta-sts et un fichier de politique sur mta-sts.votre-domaine.', 'minutes' => 30],
            ],
        ],
        'dnssec_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'enable', 'title' => 'Activez DNSSEC chez votre hébergeur DNS ou votre registrar', 'why' => 'C’est souvent une simple case à cocher, puis la publication automatique de l’enregistrement DS.', 'minutes' => 15],
            ],
        ],
        'domain_expiring' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'renew', 'title' => 'Renouvelez le domaine maintenant', 'why' => 'Chez votre registrar. Un domaine expiré peut être racheté par un tiers.', 'minutes' => 10],
                ['key' => 'autorenew', 'title' => 'Activez le renouvellement automatique', 'why' => 'Et vérifiez que le moyen de paiement et l’email de contact sont à jour.', 'minutes' => 5],
            ],
        ],
        'subdomains_inventory' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'review', 'title' => 'Passez en revue la liste des sous-domaines', 'why' => 'Supprimez ceux qui ne servent plus : chaque service oublié est rarement mis à jour.', 'minutes' => 20],
            ],
        ],
        'subdomain_takeover' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'delete', 'title' => 'Supprimez immédiatement l’enregistrement DNS concerné', 'why' => 'Ou recréez la ressource visée à votre nom. Tant que l’enregistrement existe, quelqu’un peut s’en emparer.', 'minutes' => 10],
            ],
        ],
        'dangling_cname' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'delete', 'title' => 'Supprimez l’enregistrement DNS orphelin', 'why' => 'Il pointe vers une adresse qui n’existe plus.', 'minutes' => 5],
            ],
        ],
        'risky_port' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'close', 'title' => 'Fermez ce port sur votre pare-feu', 'why' => 'Ce service ne devrait jamais être joignable depuis tout Internet.', 'minutes' => 15],
                ['key' => 'vpn', 'title' => 'Si un accès distant est nécessaire, passez par un VPN', 'why' => 'Ou limitez l’accès à quelques adresses IP connues.', 'minutes' => 30],
            ],
        ],
        'cve' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'update', 'title' => 'Mettez à jour le logiciel concerné', 'why' => 'La version corrigée est indiquée dans la fiche de la CVE chez l’éditeur.', 'minutes' => 30],
                ['key' => 'restrict', 'title' => 'En attendant, limitez l’accès au service', 'why' => 'Pare-feu, VPN ou liste d’adresses autorisées.', 'minutes' => 15],
            ],
        ],
        'cve_more' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'review', 'title' => 'Planifiez les mises à jour restantes', 'why' => 'Traitez-les après les vulnérabilités prioritaires.', 'minutes' => 30],
            ],
        ],
        'lookalike_mx' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'block', 'title' => 'Bloquez ce domaine dans votre filtre de messagerie', 'why' => 'Les emails qui en viennent ne doivent pas atteindre vos équipes.', 'minutes' => 10],
                ['key' => 'warn', 'title' => 'Prévenez vos équipes et vos clients', 'why' => 'Un email venant de ce domaine est une tentative d’usurpation.', 'minutes' => 10],
                ['key' => 'report', 'title' => 'Signalez-le au registrar (service abus)', 'why' => 'Un domaine utilisé pour du phishing peut être suspendu.', 'minutes' => 15],
            ],
        ],
        'lookalikes_inventory' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'review', 'title' => 'Parcourez la liste des domaines sosies', 'why' => 'Nous vous alertons si l’un d’eux ajoute un serveur mail.', 'minutes' => 10],
            ],
        ],
        'blocklisted_domain' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'investigate', 'title' => 'Cherchez la cause : site piraté, spam, lien malveillant', 'why' => 'Une inscription sur liste noire signale souvent une compromission.', 'minutes' => 60],
                ['key' => 'delist', 'title' => 'Une fois le problème réglé, demandez le retrait sur le site de Spamhaus', 'why' => 'Le retrait est gratuit.', 'minutes' => 15],
            ],
        ],
        'blocklisted_ip' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'investigate', 'title' => 'Vérifiez si ce serveur envoie du spam (compte piraté, relais ouvert)', 'why' => 'Changez les mots de passe des comptes email concernés.', 'minutes' => 60],
                ['key' => 'delist', 'title' => 'Demandez le retrait de l’adresse sur le site de Spamhaus', 'why' => 'Après avoir corrigé la cause.', 'minutes' => 15],
            ],
        ],
        'cert_invalid' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'fix', 'title' => 'Corrigez le certificat (renouvellement, chaîne complète, bon nom de domaine)', 'why' => 'Votre hébergeur peut le faire automatiquement avec Let’s Encrypt.', 'minutes' => 20],
            ],
        ],
        'cert_expiring' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'renew', 'title' => 'Renouvelez le certificat', 'why' => 'Avant la date d’expiration.', 'minutes' => 10],
                ['key' => 'auto', 'title' => 'Automatisez le renouvellement (Let’s Encrypt)', 'why' => 'Pour ne plus jamais y penser.', 'minutes' => 20],
            ],
        ],
        'tls_legacy' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'disable', 'title' => 'Désactivez TLS 1.0 et 1.1 dans la configuration du serveur', 'why' => 'Gardez TLS 1.2 et 1.3. Chez un hébergeur ou un CDN, c’est un réglage « version TLS minimale ».', 'minutes' => 15],
            ],
        ],
        'no_https_redirect' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'redirect', 'title' => 'Ajoutez une redirection permanente (301) de HTTP vers HTTPS', 'why' => 'Dans la configuration du serveur web ou de l’hébergeur.', 'minutes' => 10],
            ],
        ],
        'hsts_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'add', 'title' => 'Ajoutez l’en-tête HSTS proposé', 'why' => 'Une fois que tout votre site fonctionne en HTTPS.', 'minutes' => 10],
            ],
        ],
        'headers_missing' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'add', 'title' => 'Ajoutez les en-têtes de sécurité manquants', 'why' => 'Dans la configuration du serveur web, du CDN ou de l’application.', 'minutes' => 30],
            ],
        ],
        'cookie_insecure' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'flags', 'title' => 'Ajoutez Secure, HttpOnly et SameSite aux cookies', 'why' => 'Surtout pour les cookies de session.', 'minutes' => 15],
            ],
        ],
        'version_disclosed' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'hide', 'title' => 'Masquez la version dans les en-têtes du serveur', 'why' => 'Par exemple server_tokens off (nginx) ou expose_php = Off (PHP).', 'minutes' => 5],
            ],
        ],
        'outdated_cms' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'update', 'title' => 'Mettez à jour WordPress, les extensions et le thème', 'why' => 'Faites une sauvegarde avant.', 'minutes' => 30],
                ['key' => 'auto', 'title' => 'Activez les mises à jour automatiques', 'why' => 'Au moins pour les mises à jour de sécurité.', 'minutes' => 5],
            ],
        ],
        'new_subdomain' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'confirm', 'title' => 'Vérifiez que ce nouveau sous-domaine est connu de vos équipes', 'why' => 'Un sous-domaine inconnu peut révéler un service créé sans contrôle.', 'minutes' => 5],
            ],
        ],
        'employee_breaches' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'notify', 'title' => 'Prévenez les personnes concernées', 'why' => 'Elles doivent changer leur mot de passe sur les services touchés et partout où il était réutilisé.', 'minutes' => 20],
                ['key' => 'mfa', 'title' => 'Imposez la double authentification sur les comptes professionnels', 'why' => 'Un mot de passe volé ne suffit alors plus.', 'minutes' => 30],
            ],
        ],
        'stealer_log' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'clean', 'title' => 'Nettoyez ou réinstallez l’appareil infecté', 'why' => 'Tant que le logiciel espion est présent, il recopiera chaque nouveau mot de passe. En cas de doute, réinstallez le système.', 'minutes' => 60],
                ['key' => 'passwords', 'title' => 'Depuis un appareil sain, changez vos mots de passe', 'why' => 'En commençant par la messagerie, la banque et les comptes professionnels. Jamais depuis l’appareil infecté.', 'minutes' => 30],
                ['key' => 'sessions', 'title' => 'Déconnectez toutes les sessions ouvertes', 'why' => 'Le logiciel espion vole aussi les cookies de connexion : ils permettent d’entrer sans mot de passe tant que la session est active.', 'minutes' => 15],
                ['key' => 'forwarding', 'title' => 'Vérifiez les règles de transfert de votre messagerie', 'why' => 'Un attaquant ajoute souvent une règle qui lui renvoie vos emails en silence.', 'minutes' => 5],
                ['key' => 'mfa', 'title' => 'Activez la double authentification', 'why' => 'Elle bloque l’accès même avec un mot de passe volé.', 'minutes' => 10],
            ],
        ],
        'stealer_domain' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'identify', 'title' => 'Identifiez les postes concernés avec votre prestataire informatique', 'why' => 'Les identifiants professionnels volés viennent d’appareils infectés, parfois personnels.', 'minutes' => 60],
                ['key' => 'reset', 'title' => 'Réinitialisez les mots de passe et révoquez les sessions des comptes concernés', 'why' => 'Les cookies volés permettent d’entrer sans mot de passe tant que les sessions ne sont pas révoquées.', 'minutes' => 30],
                ['key' => 'mfa', 'title' => 'Imposez la double authentification sur les accès professionnels', 'why' => 'Messagerie, VPN, outils SaaS.', 'minutes' => 30],
            ],
        ],
        'forgotten_account' => [
            'verifiable_by_scan' => true,
            'steps' => [
                ['key' => 'delete', 'title' => 'Supprimez ce compte si vous ne l’utilisez plus', 'why' => 'Le lien de suppression est indiqué ci-dessous quand le service en propose un. Sinon, envoyez la demande d’effacement RGPD proposée.', 'minutes' => 10],
            ],
        ],
        'exposed_data' => [
            'verifiable_by_scan' => false,
            'steps' => [
                ['key' => 'passwords', 'title' => 'Changez les mots de passe réutilisés', 'why' => 'Si un mot de passe figure dans vos fuites et qu’il sert sur plusieurs sites, changez-le partout. Un gestionnaire de mots de passe évite la réutilisation.', 'minutes' => 20],
                ['key' => 'mfa', 'title' => 'Activez la double authentification', 'why' => 'Sur l’email, la banque et les réseaux sociaux en priorité : un mot de passe volé ne suffit alors plus.', 'minutes' => 10],
                ['key' => 'phishing', 'title' => 'Méfiez-vous des emails et SMS ciblés', 'why' => 'Vos données exposées (nom, téléphone, adresse) rendent les tentatives d’arnaque crédibles. Ne cliquez pas sur les liens, allez directement sur le site.', 'minutes' => 5],
            ],
        ],
    ];

    /** @return list<array{key: string, title: string, why: string, minutes: int}> */
    public function steps(string $type): array
    {
        return array_map(fn (array $step) => [...$step, 'title' => __($step['title']), 'why' => __($step['why'])], self::PLAYBOOKS[$type]['steps'] ?? []);
    }

    public function isVerifiableByScan(string $type): bool
    {
        return self::PLAYBOOKS[$type]['verifiable_by_scan'] ?? false;
    }

    /** Remaining minutes of work on a finding (used to put quick wins first). */
    public function minutesFor(Finding $finding): int
    {
        $done = $finding->completed_steps ?? [];

        return (int) collect($this->steps($finding->type))
            ->reject(fn (array $s) => in_array($s['key'], $done, true))
            ->sum('minutes');
    }

    /** @return array{key: string, title: string, why: string, minutes: int}|null */
    public function nextStep(Finding $finding): ?array
    {
        $done = $finding->completed_steps ?? [];

        return collect($this->steps($finding->type))->first(fn (array $s) => ! in_array($s['key'], $done, true));
    }
}
