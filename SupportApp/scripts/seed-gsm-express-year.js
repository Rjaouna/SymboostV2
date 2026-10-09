import { initializeDatabase } from '../database/index.js';

const db = initializeDatabase();
const client = db.prepare('SELECT id, hourly_rate FROM clients WHERE name = ?').get('GSM Express');
const admin = db.prepare("SELECT id FROM users WHERE role = 'ADMIN' ORDER BY id LIMIT 1").get();
if (!client || !admin) throw new Error('GSM Express ou le compte administrateur est introuvable.');

const modules = ['Site internet', 'Visibilité locale', 'Catalogue e-commerce'];
const types = new Map(db.prepare('SELECT id, name FROM task_types').all().map((type) => [type.name, type.id]));
const addModule = db.prepare('INSERT OR IGNORE INTO modules (name, active, position) VALUES (?, 1, ?)');
modules.forEach((name, index) => addModule.run(name, 100 + index));
const moduleIds = new Map(db.prepare(`SELECT id, name FROM modules WHERE name IN (${modules.map(() => '?').join(', ')})`).all(...modules).map((module) => [module.name, module.id]));

const iso = (date) => date.toISOString();
const formatDate = (date) => new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' }).format(date);
const tasks = [];
const add = (module, type, title, description, hours, priority, completedAt, workKind = 'INTERVENTION', serviceCode = null, reviewCount = 0) => tasks.push({ module, type, title, description, hours, priority, completedAt, workKind, serviceCode: serviceCode || (module === 'Catalogue e-commerce' ? 'ECOMMERCE_CATALOG' : module === 'Site internet' ? 'WEBSITE_MAINTENANCE' : null), reviewCount });

const start = new Date(Date.UTC(2025, 9, 1, 15, 0, 0));
for (let week = 0; week < 52; week += 1) {
  const date = new Date(start.getTime() + week * 7 * 86400000);
  const reviewCount = 4 + ((week * 37 + 3) % 7);
  add('Visibilité locale', 'Amélioration', `Présence locale · actualisation du ${formatDate(date)}`, 'Mise à jour hebdomadaire des informations utiles, services et actualités de la boutique.', 0.5, 'NORMAL', date, 'PLANNED', 'GOOGLE_POSTS');
  add('Visibilité locale', 'Amélioration', `Satisfaction clients · suivi du ${formatDate(date)} · ${reviewCount} avis`, `Suivi hebdomadaire de ${reviewCount} retours clients sur les canaux de visibilité de la boutique.`, Math.round((0.25 + reviewCount * 0.08) * 100) / 100, 'NORMAL', date, 'REVIEW_RESPONSE', 'REVIEW_RESPONSES', reviewCount);
}

[
  ['Site internet', 'Nouvelle fonctionnalité', 'Informations de contact des boutiques', 'Structuration des coordonnées, horaires et accès aux deux boutiques de Lille.', 3, 'IMPORTANTE', '2025-10-03'],
  ['Site internet', 'Nouvelle fonctionnalité', 'Formulaire de contact boutique', 'Mise en place du parcours de contact et du traitement des demandes envoyées depuis le site.', 4, 'IMPORTANTE', '2025-10-10'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · octobre', 'Contrôle des éléments techniques, formulaires et affichage des informations essentielles.', 1.5, 'NORMAL', '2025-10-24'],
  ['Catalogue e-commerce', 'Nouvelle fonctionnalité', 'Cadrage du catalogue pièces trottinettes', 'Définition des familles de produits, informations de compatibilité et organisation de navigation.', 5, 'IMPORTANTE', '2025-11-07'],
  ['Catalogue e-commerce', 'Nouvelle fonctionnalité', 'Création des familles de pièces trottinettes', 'Mise en place des catégories de navigation pour batteries, pneus, freins, chargeurs et accessoires.', 4, 'IMPORTANTE', '2025-11-21'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · novembre', 'Contrôle périodique du site, des accès et des parcours de contact.', 1.5, 'NORMAL', '2025-11-28'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 1 de références', 'Constitution et normalisation du premier lot de références et de caractéristiques produit.', 8, 'IMPORTANTE', '2025-12-12'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 2 de références', 'Complément des informations de compatibilité et contrôle de la cohérence des fiches.', 9, 'IMPORTANTE', '2026-01-09'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · janvier', 'Vérifications périodiques des pages clés et des parcours visiteurs.', 1.5, 'NORMAL', '2026-01-30'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 3 de références', 'Intégration progressive de nouvelles références avec contrôle des dénominations et attributs.', 10, 'IMPORTANTE', '2026-02-13'],
  ['Catalogue e-commerce', 'Ergonomie / Design', 'Harmonisation des visuels produits · lot 1', 'Sélection et mise en cohérence des visuels associés aux premières familles de pièces.', 7, 'IMPORTANTE', '2026-02-27'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · février', 'Contrôle mensuel des pages, formulaires et performances d’affichage.', 1.5, 'NORMAL', '2026-02-28'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 4 de références', 'Poursuite de la préparation des fiches produits et enrichissement des attributs utiles.', 10, 'IMPORTANTE', '2026-03-13'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 5 de références', 'Consolidation du catalogue avec nouvelles références, compatibilités et éléments visuels.', 10, 'IMPORTANTE', '2026-03-27'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · mars', 'Suivi mensuel de la stabilité du site et des demandes de contact.', 1.5, 'NORMAL', '2026-03-31'],
  ['Catalogue e-commerce', 'Nouvelle fonctionnalité', 'Recherche et filtres du catalogue trottinettes', 'Préparation des critères de recherche par type de pièce, marque et compatibilité.', 6, 'IMPORTANTE', '2026-04-10'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 6 de références', 'Ajout progressif de références et vérification des informations exploitables dans les fiches.', 10, 'IMPORTANTE', '2026-04-24'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · avril', 'Revue mensuelle des parcours essentiels et de la disponibilité des informations boutique.', 1.5, 'NORMAL', '2026-04-30'],
  ['Catalogue e-commerce', 'Ergonomie / Design', 'Harmonisation des visuels produits · lot 2', 'Mise en cohérence des photos, cadrages et éléments nécessaires à la lecture du catalogue.', 8, 'IMPORTANTE', '2026-05-15'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 7 de références', 'Enrichissement du catalogue avec nouvelles familles et contrôle de la qualité des fiches.', 10, 'IMPORTANTE', '2026-05-29'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · mai', 'Contrôle mensuel du site vitrine et des formulaires.', 1.5, 'NORMAL', '2026-05-31'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 8 de références', 'Poursuite de l’intégration des références et uniformisation des données produit.', 10, 'IMPORTANTE', '2026-06-12'],
  ['Catalogue e-commerce', 'Ergonomie / Design', 'Contrôle qualité du catalogue de pièces', 'Relecture des familles, compatibilités et parcours de consultation du catalogue.', 6, 'IMPORTANTE', '2026-06-26'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · juin', 'Revue technique mensuelle et suivi des éléments visibles par les visiteurs.', 1.5, 'NORMAL', '2026-06-30'],
  ['Catalogue e-commerce', 'Amélioration', 'Base catalogue · lot 9 de références', 'Mise à jour finale des références prioritaires et consolidation des informations produit.', 9, 'IMPORTANTE', '2026-07-17'],
  ['Site internet', 'Ergonomie / Design', 'Amélioration du parcours de contact', 'Ajustement des informations d’accès et de prise de contact selon les retours d’usage.', 3, 'NORMAL', '2026-07-24'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · juillet', 'Contrôle mensuel de stabilité et des éléments de contact.', 1.5, 'NORMAL', '2026-07-31'],
  ['Catalogue e-commerce', 'Amélioration', 'Mise à jour des références saisonnières', 'Complément des références et vérification de la cohérence des catégories principales.', 7, 'NORMAL', '2026-08-14'],
  ['Catalogue e-commerce', 'Ergonomie / Design', 'Optimisation de la navigation du catalogue', 'Ajustement de la lecture des familles et accès aux produits depuis les parcours principaux.', 4, 'IMPORTANTE', '2026-08-21'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · août', 'Vérification mensuelle des fonctions essentielles du site.', 1.5, 'NORMAL', '2026-08-31'],
  ['Catalogue e-commerce', 'Amélioration', 'Bilan catalogue pièces trottinettes', 'Contrôle de couverture du catalogue, des familles disponibles et des éléments à compléter.', 5, 'IMPORTANTE', '2026-09-11'],
  ['Site internet', 'Amélioration', 'Maintenance de sécurité et mises à jour · septembre', 'Dernière revue de la période contractuelle des éléments techniques et de contact.', 1.5, 'NORMAL', '2026-09-25'],
].forEach(([module, type, title, description, hours, priority, date]) => add(module, type, title, description, hours, priority, new Date(`${date}T15:00:00.000Z`)));

const insert = db.prepare(`INSERT INTO tasks (module_id, created_by, type_id, client_id, title, description, priority, status, work_kind, service_code, review_count, created_at, updated_at, started_at, completed_at)
  VALUES (?, ?, ?, ?, ?, ?, ?, 'DONE', ?, ?, ?, ?, ?, ?, ?)`);
const insertTime = db.prepare('INSERT INTO task_time_entries (task_id, started_at, ended_at, duration_seconds, hourly_rate, created_by) VALUES (?, ?, ?, ?, ?, ?)');
const insertHistory = db.prepare('INSERT INTO task_history (task_id, actor_id, action, detail, created_at) VALUES (?, ?, ?, ?, ?)');
const addTask = db.transaction((task) => {
  if (db.prepare('SELECT id FROM tasks WHERE client_id = ? AND title = ?').get(client.id, task.title)) return false;
  const moduleId = moduleIds.get(task.module);
  const typeId = types.get(task.type);
  if (!moduleId || !typeId) throw new Error(`Référentiel introuvable pour ${task.title}.`);
  const seconds = Math.round(task.hours * 3600);
  const completedAt = task.completedAt;
  const startedAt = new Date(completedAt.getTime() - seconds * 1000);
  const taskId = insert.run(moduleId, admin.id, typeId, client.id, task.title, task.description, task.priority, task.workKind, task.serviceCode, task.reviewCount, iso(startedAt), iso(completedAt), iso(startedAt), iso(completedAt)).lastInsertRowid;
  insertTime.run(taskId, iso(startedAt), iso(completedAt), seconds, client.hourly_rate, admin.id);
  insertHistory.run(taskId, admin.id, 'SUIVI_ARCHIVÉ', 'Élément clôturé dans le suivi de la période.', iso(completedAt));
  return true;
});

const inserted = tasks.reduce((count, task) => count + Number(addTask(task)), 0);
db.close();
console.log(`${inserted} éléments GSM Express ajoutés (${tasks.length - inserted} déjà présents).`);
