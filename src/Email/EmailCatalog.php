<?php

namespace App\Email;

/** The only placeholders an administrator may use are declared here. */
final class EmailCatalog
{
    public static function all(): array
    {
        $person = ['nom' => 'Nom du destinataire'];
        $dashboard = ['lien' => 'Lien vers l’espace client'];
        return [
            'registration.verify' => ['Inscription', 'Comptes', 'Demande d’inscription', 'Adresse saisie à l’inscription', ['lien' => 'Lien de vérification', 'expiration' => 'Date d’expiration'], ['lien'], 'Continuez votre inscription', '<p>Bonjour,</p><p>Vérifiez votre adresse pour continuer votre inscription avant {{ expiration }}.</p><p><a href="{{ lien }}">Continuer mon inscription</a></p>'],
            'account.approved' => ['Activation de compte', 'Comptes', 'Validation du compte revendeur', 'Revendeur', $person + ['email' => 'Adresse du compte', 'mot_de_passe' => 'Mot de passe temporaire', 'lien' => 'Lien de connexion'], ['mot_de_passe', 'lien'], 'Votre compte SYM Boost est activé', '<h1>Votre compte est activé</h1><p>Bonjour {{ nom }},</p><p>Adresse : {{ email }}<br>Mot de passe temporaire : {{ mot_de_passe }}</p><p><a href="{{ lien }}">Se connecter</a></p>'],
            'account.welcome' => ['Création de compte', 'Comptes', 'Création d’un utilisateur par un administrateur', 'Utilisateur créé', $person + ['email' => 'Adresse du compte', 'mot_de_passe' => 'Mot de passe temporaire', 'lien' => 'Lien de connexion'], ['mot_de_passe', 'lien'], 'Bienvenue chez Sym Boost', '<h1>Bienvenue {{ nom }} !</h1><p>{{ email }}<br>Mot de passe temporaire : {{ mot_de_passe }}</p><p><a href="{{ lien }}">Se connecter</a></p>'],
            'account.reset' => ['Réinitialisation du mot de passe', 'Comptes', 'Demande de réinitialisation', 'Utilisateur', ['lien' => 'Lien sécurisé de réinitialisation'], ['lien'], 'Votre demande de réinitialisation', '<h1>Réinitialiser votre mot de passe</h1><p><a href="{{ lien }}">Réinitialiser mon mot de passe</a></p>'],
            'quota.assigned' => ['Attribution de quota', 'Quotas', 'Premier quota attribué', 'Revendeur', $person + $dashboard + ['quota' => 'Nom du quota', 'date' => 'Date de modification'], ['quota'], 'Sym boost - Quota info !', '<h1>Félicitations {{ nom }} !</h1><p>Votre quota est {{ quota }} depuis le {{ date }}.</p><p><a href="{{ lien }}">Consulter mon espace</a></p>'],
            'quota.changed' => ['Modification de quota', 'Quotas', 'Changement de quota', 'Revendeur', $person + $dashboard + ['ancien_quota' => 'Ancien quota', 'nouveau_quota' => 'Nouveau quota', 'date' => 'Date de modification'], ['nouveau_quota'], 'Sym boost - Quota info !', '<h1>Votre quota a été modifié</h1><p>Bonjour {{ nom }},</p><p>Ancien quota : {{ ancien_quota }}<br>Nouveau quota : {{ nouveau_quota }}<br>Date : {{ date }}</p><p><a href="{{ lien }}">Consulter mon espace</a></p>'],
            'bonus.granted' => ['Attribution de bonus', 'Bonus', 'Attribution d’un bonus', 'Revendeur', $person + $dashboard + ['montant' => 'Points attribués', 'date' => 'Date du bonus', 'total' => 'Solde total de bonus'], ['montant'], 'Bonus info', '<h1>Bonne nouvelle !</h1><p>Bonjour {{ nom }},</p><p>Un bonus de {{ montant }} points vous a été attribué le {{ date }}. Solde : {{ total }} points.</p><p><a href="{{ lien }}">Consulter mon bonus</a></p>'],
            'usage.reset' => ['Réinitialisation mensuelle', 'Quotas', 'Réinitialisation des usages mensuels', 'Utilisateur', $person + $dashboard, [], 'Réinitialisation de vos usages de cartes SIM', '<h1>Réinitialisation des usages</h1><p>Bonjour {{ nom }}, vos usages ont été réinitialisés.</p><p><a href="{{ lien }}">Consulter mon espace</a></p>'],
            'tour.closed' => ['Clôture de tournée', 'Commandes et livraisons', 'Clôture d’une tournée', 'Gestion', ['zone' => 'Nom de la zone', 'commercial' => 'Nom du commercial'], [], 'Tournée effectuée et clôturée', '<p>Bonjour,</p><p>La tournée de la zone {{ zone }} a été clôturée.</p><p>Commercial : {{ commercial }}</p>'],
            'delivery.gifts' => ['Livraison des chapelets offerts', 'Commandes et livraisons', 'Dernier chapelet offert livré', 'Gestion', ['commercial' => 'Commercial', 'quantite' => 'Nombre de chapelets', 'type' => 'Type de carte', 'client' => 'Client', 'date' => 'Date de livraison'], [], 'Quota de Chapelets Atteint', '<p>Le commercial {{ commercial }} a livré {{ quantite }} chapelets offerts de {{ type }} pour {{ client }} le {{ date }}.</p>'],
            'monitoring.alert' => ['Alerte de supervision', 'Administration', 'Seuil de supervision dépassé', 'Administrateur configuré', ['details' => 'Résumé des alertes'], ['details'], 'Alerte de supervision · SYM Boost', '<p>{{ details }}</p>'],
            'mail.test' => ['Test de messagerie', 'Administration', 'Test manuel de la messagerie', 'Administrateur', [], [], 'Test Email', '<p>Test de la messagerie SYM Boost.</p>'],
        ];
    }

    public static function get(string $key): array
    {
        return self::all()[$key] ?? throw new \InvalidArgumentException('Modèle inconnu.');
    }
}
