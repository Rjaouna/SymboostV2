import { initializeDatabase } from '../database/index.js';

const requests = [
  ['Commerciaux', 'Amélioration', 'Liste des commerciaux et suivi des tournées', 'Refonte de la liste avec indicateurs de tournées réalisées et statut de tournée en cours.', 3.5, 'IMPORTANTE'],
  ['Tournées', 'Nouvelle fonctionnalité', 'Création de tournée avec disponibilités', 'Sélection des commerciaux disponibles, désactivation de la création si aucune zone ou aucun commercial ne peut être affecté, liste des tournées en cours et création AJAX.', 5, 'URGENTE'],
  ['Tournées', 'Bug', 'Sélection complète des commerciaux en tournée', 'Correction de la liste qui n’affichait qu’un seul commercial dans la configuration d’une tournée.', 1.5, 'IMPORTANTE'],
  ['Commandes', 'Ergonomie / Design', 'Sélection client en vente comptoir', 'Correction du champ de recherche client dont le libellé se superposait avec le texte de saisie.', 1, 'NORMAL'],
  ['Commandes', 'Bug', 'Scanner opérationnel dès l’arrivée en vente comptoir', 'Correction de l’initialisation du scan pour supprimer le besoin de recharger la page.', 2.5, 'IMPORTANTE'],
  ['Zones et géolocalisation', 'Bug', 'Carte clients disponible sans rechargement', 'Fiabilisation du chargement de la carte et des points d’activité clients.', 2, 'IMPORTANTE'],
  ['Utilisateurs et clients', 'Nouvelle fonctionnalité', 'Changement de mot de passe obligatoire à la première connexion', 'Ajout du parcours de sécurité imposant au client de définir son mot de passe avant d’accéder au reste de son espace.', 3.5, 'URGENTE'],
  ['Utilisateurs et clients', 'Nouvelle fonctionnalité', 'Suivi des inscriptions client en attente', 'Ajout de l’alerte admin pour les inscriptions commencées, avec annulation afin que le client puisse recommencer et recevoir un nouveau lien.', 3, 'IMPORTANTE'],
  ['Utilisateurs et clients', 'Nouvelle fonctionnalité', 'Inscription par e-mail sécurisée', 'Parcours en étapes avec vérification e-mail, protection des liens, contrôle des doublons et message d’erreur compréhensible.', 4.5, 'URGENTE'],
  ['Configuration', 'Nouvelle fonctionnalité', 'Recherche entreprise par SIRET', 'Recherche et remplissage des informations légales : raison sociale, adresse, SIREN, SIRET, TVA, forme juridique, APE et capital.', 5, 'IMPORTANTE'],
  ['Utilisateurs et clients', 'Ergonomie / Design', 'Parcours connexion et inscription mobile', 'Correction du défilement, de la hauteur mobile, de la barre horizontale et adaptation des pages de connexion et inscription.', 3.5, 'IMPORTANTE'],
  ['Quotas et limitations', 'Ergonomie / Design', 'Lecture claire des quotas SIM et chapelets', 'Clarification des colonnes par type de carte, affichage du volume en chapelets et équivalent en cartes SIM.', 2, 'NORMAL'],
  ['Quotas et limitations', 'Amélioration', 'Limite de quatre quotas commerciaux', 'Désactivation de l’ajout au quatrième quota avec message explicatif au survol.', 1, 'NORMAL'],
  ['Facturation', 'Nouvelle fonctionnalité', 'Gestion des avoirs liés aux factures', 'Ajout des documents avoir, lien vers la facture concernée, statut visuel et prise en compte du solde réellement dû.', 5, 'URGENTE'],
  ['Facturation', 'Amélioration', 'Liste de factures AJAX avec filtres', 'Mise en place du tableau DataTable, filtres à cases à cocher, génération et téléchargement PDF sans rechargement.', 4, 'IMPORTANTE'],
  ['Facturation', 'Ergonomie / Design', 'Présentation détaillée des factures et avoirs', 'Refonte de la modale document pour reprendre les informations essentielles du modèle de facture validé.', 3, 'IMPORTANTE'],
  ['Facturation', 'Nouvelle fonctionnalité', 'PDF facture français avec données légales', 'Mise en forme du PDF avec informations émetteur/client, SIREN, SIRET, TVA, lignes, totaux, règlement et référence en français.', 5.5, 'URGENTE'],
  ['Facturation', 'Bug', 'Montant à payer après application d’un avoir', 'Calcul et affichage du reste à payer, référence de l’avoir appliqué et statut facture soldée par avoir.', 2.5, 'URGENTE'],
  ['Tableau de bord', 'Ergonomie / Design', 'Libellés lisibles sur le graphique de stock SIM', 'Amélioration de la lisibilité des libellés de cartes et catégories sur le graphique de suivi du stock.', 1.5, 'NORMAL'],
];

const db = initializeDatabase();
const admin = db.prepare("SELECT id FROM users WHERE role = 'ADMIN' ORDER BY id LIMIT 1").get();
const defaultClient = db.prepare('SELECT id, hourly_rate FROM clients WHERE name = ?').get('Pro-Mobile');
const moduleByName = new Map(db.prepare('SELECT id, name FROM modules').all().map((module) => [module.name, module.id]));
const typeByName = new Map(db.prepare('SELECT id, name FROM task_types').all().map((type) => [type.name, type.id]));

if (!admin || !defaultClient) throw new Error('Administrateur ou client par défaut SupportApp introuvable.');

const addRequest = db.transaction((request, index) => {
  const [moduleName, typeName, title, description, hours, priority] = request;
  if (db.prepare('SELECT id FROM tasks WHERE title = ? AND created_by = ?').get(title, admin.id)) return false;
  const moduleId = moduleByName.get(moduleName);
  const typeId = typeByName.get(typeName);
  if (!moduleId || !typeId) throw new Error(`Référentiel introuvable pour « ${title} ».\nModule : ${moduleName}; type : ${typeName}`);
  const completedAt = new Date(Date.UTC(2026, 9, 3 + (index % 3), 9 + (index % 5), 0, 0));
  const durationSeconds = Math.round(hours * 3600);
  const startedAt = new Date(completedAt.getTime() - durationSeconds * 1000).toISOString();
  const timestamp = completedAt.toISOString();
  const taskId = db.prepare(`INSERT INTO tasks (module_id, created_by, type_id, client_id, title, description, priority, status, created_at, updated_at, started_at, completed_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, 'DONE', ?, ?, ?, ?)`)
    .run(moduleId, admin.id, typeId, defaultClient.id, title, `${description}\n\nTemps initial estimé : ${hours} h.`, priority, startedAt, timestamp, startedAt, timestamp).lastInsertRowid;
  db.prepare('INSERT INTO task_time_entries (task_id, started_at, ended_at, duration_seconds, hourly_rate, created_by) VALUES (?, ?, ?, ?, ?, ?)')
    .run(taskId, startedAt, timestamp, durationSeconds, defaultClient.hourly_rate, admin.id);
  const history = db.prepare('INSERT INTO task_history (task_id, actor_id, action, detail, created_at) VALUES (?, ?, ?, ?, ?)');
  history.run(taskId, admin.id, 'CREATION', 'Demande client importée dans le suivi projet.', startedAt);
  history.run(taskId, admin.id, 'ESTIMATION_INITIALE', `Temps initial estimé : ${hours} h, ajustable par l’administrateur.`, timestamp);
  return true;
});

const inserted = requests.reduce((count, request, index) => count + Number(addRequest(request, index)), 0);
db.close();
console.log(`${inserted} demandes client historiques ajoutées (${requests.length - inserted} déjà présentes).`);
