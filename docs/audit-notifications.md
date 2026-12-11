# Audit des messages et notifications

Périmètre : application Symfony principale, espaces administration, commercial et revendeur, connexion et formulaires publics. Les applications de support séparées, les e-mails et les PDF conservent leurs formats propres.

## Constats et corrections

| Source | Constat | Présentation commune |
|---|---|---|
| Flashes Symfony | Carte en haut à droite, temporisation automatique y compris des erreurs | Carte avec icône, titre, texte, fermeture et niveau explicite |
| Notifications AJAX | Deuxième bloc en bas à droite, un seul texte, remplacement du précédent | Même carte et même centre que les flashes ; plusieurs messages distincts restent consultables |
| Réponses HTML AJAX | Un avertissement pouvait devenir un succès générique ; le titre d'une carte pouvait être repris dans le texte | Conservation du texte et du niveau de chaque flash de la réponse |
| Activation des comptes | Certains retours n'étaient lisibles que par les lecteurs d'écran | Notification visible commune, retour accessible conservé |
| Scanners stock, comptoir et terrain | Styles locaux et messages sans pictogramme commun | Encadré contextuel, icône et couleurs du même niveau |
| Import, formats, bonus, commandes et facturation | Mélange de texte coloré et d'alertes | Même traitement contextuel ; niveaux de progression, succès et erreur distincts |
| Paiement, connexion et saisie | Retours métier importants et actions de reprise | Alertes locales harmonisées, contrôles et boutons de reprise conservés |
| Cadeaux, recherche d'entreprise et graphiques | Couleurs variables ou absentes | Codes communs ; avertissement pour un graphique indisponible |
| Fallback stock | Alerte native du navigateur si Bootstrap absent | Notification d'information commune |

Le recensement initial des retours ARIA/flashes couvre 45 fichiers. Les styles communs couvrent les alertes Bootstrap et les familles de messages contextuels existantes, sans remplacer leurs contenus HTML ni leurs contrôles.

## Comportement

- Succès vert, erreur rouge, avertissement ambre, information bleue ; une icône et un texte évitent de dépendre de la couleur seule.
- Les notifications globales se trouvent dans une zone commune en bas à droite, adaptée au mobile et aux zones de sécurité. Les textes longs reviennent à la ligne et la pile peut défiler.
- Erreurs et avertissements persistent jusqu'à fermeture. Les succès et informations restent entre 6,5 et 14 secondes selon leur longueur. Le délai s'arrête au survol, au focus clavier et en arrière-plan.
- Les messages identiques se regroupent ; les messages distincts ne s'écrasent pas. Une nouvelle occurrence d'un message temporaire renouvelle son délai.
- Les notifications suivent la modale active, y compris les dialogues natifs ; elles restent visibles au-dessus de leur contenu. La sortie Turbo nettoie les cartes et temporisations.
- Le texte serveur et AJAX est échappé ou inséré avec `textContent`. Les lecteurs d'écran reçoivent un statut poli ou une alerte selon le niveau.
- Les retours qui demandent une correction restent près du formulaire. Les indices de saisie, erreurs de champ, badges métier, compteurs, bandeaux de quota et consentements gardent leur rôle propre.
- Les confettis des cadeaux et le signal tarifaire de tournée gardent leur présentation métier. Ils ne sont jamais transformés en notifications ordinaires.

Aucune règle de vente, de paiement, de quota ou d'autorisation n'est modifiée. Aucune nouvelle dépendance, requête métier, migration ou surveillance permanente du DOM n'est ajoutée.

## Vérification

Tests des niveaux, échappement, déduplication, fermeture, temporisations et pauses, dialogues natifs et nettoyage Turbo. Tests existants des actions AJAX, formulaires, comptes et factures sur SQLite en mémoire isolée. Vérification visuelle sur ordinateur, mobile et dans une fiche AJAX avec données fictives ; aucune remise à zéro réelle n'est nécessaire.
