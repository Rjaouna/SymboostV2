import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { initializeDatabase } from '../database/index.js';
import { createApp } from '../server/app.js';
import { config } from '../server/config.js';

const databasePath = path.join(os.tmpdir(), `supportapp-${Date.now()}.sqlite`);
const uploadPath = path.join(os.tmpdir(), `supportapp-uploads-${Date.now()}`);
let db;
let server;
let baseUrl;

before(async () => {
  config.uploadPath = uploadPath;
  fs.mkdirSync(uploadPath, { recursive: true });
  db = initializeDatabase(databasePath);
  server = createApp(db, { loginLimit: 100 }).listen(0);
  await new Promise((resolve) => server.once('listening', resolve));
  baseUrl = `http://127.0.0.1:${server.address().port}`;
});

after(() => {
  server.close();
  db.close();
  for (const suffix of ['', '-shm', '-wal']) fs.rmSync(`${databasePath}${suffix}`, { force: true });
  fs.rmSync(uploadPath, { recursive: true, force: true });
});

async function request(pathname, options = {}, cookie = '') {
  const headers = { Accept: 'application/json', ...(cookie ? { Cookie: cookie } : {}), ...(options.headers || {}) };
  const response = await fetch(`${baseUrl}${pathname}`, { ...options, headers });
  return { response, payload: await response.json(), cookie: response.headers.get('set-cookie')?.split(';')[0] || cookie };
}

async function login(username, password) {
  const csrf = await request('/api/auth/csrf');
  const result = await request('/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf.payload.data.csrfToken }, body: JSON.stringify({ username, password }) }, csrf.cookie);
  return result;
}

test('authentification : rejet sans session et mauvais mot de passe', async () => {
  const guest = await request('/api/dashboard');
  assert.equal(guest.response.status, 401);
  const invalid = await login('jaouna.ridouane', 'incorrect');
  assert.equal(invalid.response.status, 401);
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  await request('/api/auth/logout', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  const refreshedCsrf = await request('/api/auth/csrf', {}, admin.cookie);
  const relogin = await request('/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': refreshedCsrf.payload.data.csrfToken }, body: JSON.stringify({ username: 'jaouna.ridouane', password: 'ewEmRite_oj7' }) }, refreshedCsrf.cookie);
  assert.equal(relogin.response.status, 200);
});

test('tableau de bord : le contrat attendu par l’interface est complet', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  assert.equal(admin.payload.data.user.name, 'Jaouna Ridouane');
  const clients = await request('/api/clients', {}, admin.cookie);
  const proMobile = clients.payload.data.find((client) => client.name === 'Pro-Mobile');
  const dashboard = await request(`/api/dashboard?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.equal(dashboard.response.status, 200);
  assert.equal(typeof dashboard.payload.data.stats.total, 'number');
  assert.ok(Array.isArray(dashboard.payload.data.recentTasks));
  assert.ok(dashboard.payload.data.financial);
  assert.equal(typeof dashboard.payload.data.financial.configured, 'boolean');
  const octoberTasks = await request(`/api/tasks?clientId=${proMobile.id}&month=2026-10`, {}, admin.cookie);
  assert.ok(octoberTasks.payload.data.every((task) => task.createdAt.startsWith('2026-10')));
  const taskPage = await request(`/api/tasks?clientId=${proMobile.id}&limit=12`, {}, admin.cookie);
  assert.equal(taskPage.payload.data.summary.total, taskPage.payload.data.total);
  assert.equal(typeof taskPage.payload.data.summary.durationSeconds, 'number');
  assert.equal(typeof taskPage.payload.data.summary.cost, 'number');
  const module = db.prepare('SELECT id FROM modules ORDER BY id LIMIT 1').get();
  const type = db.prepare('SELECT id FROM task_types ORDER BY id LIMIT 1').get();
  const adminUser = db.prepare("SELECT id FROM users WHERE role = 'ADMIN' LIMIT 1").get();
  const timestamp = new Date().toISOString();
  const taskToPin = { id: Number(db.prepare(`INSERT INTO tasks (module_id, created_by, type_id, client_id, title, description, priority, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`).run(module.id, adminUser.id, type.id, proMobile.id, 'Tâche à épingler', 'Vérifier que la tâche reste en haut de la liste.', 'NORMAL', timestamp, timestamp).lastInsertRowid) };
  const pinned = await request(`/api/tasks/${taskToPin.id}/pin`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(pinned.payload.data.pinned, true);
  const orderedTasks = await request(`/api/tasks?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.equal(orderedTasks.payload.data[0].id, taskToPin.id);
  const unpinned = await request(`/api/tasks/${taskToPin.id}/pin`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(unpinned.payload.data.pinned, false);
});

test('client : création et modification possible tant que la tâche est en attente', async () => {
  const client = await login('promobile59810@gmail.com', 'promobile59810@gmail.com');
  assert.equal(client.response.status, 200);
  const dashboard = await request('/api/dashboard', {}, client.cookie);
  assert.equal(dashboard.response.status, 200);
  assert.ok(dashboard.payload.data.contract);
  assert.equal(typeof dashboard.payload.data.contract.totalAmount, 'number');
  assert.equal('hourlyRate' in dashboard.payload.data.contract, false);
  assert.equal('cost' in dashboard.payload.data.contract, false);
  const modules = await request('/api/modules', {}, client.cookie);
  const types = await request('/api/task-types', {}, client.cookie);
  const created = await request('/api/tasks', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': client.payload.data.csrfToken }, body: JSON.stringify({ moduleId: modules.payload.data[0].id, typeId: types.payload.data[0].id, title: 'Corriger le détail facture', description: 'Le rendu de la modale doit suivre le document PDF.', priority: 'IMPORTANTE' }) }, client.cookie);
  assert.equal(created.response.status, 200);
  const updated = await request(`/api/tasks/${created.payload.data.id}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': client.payload.data.csrfToken }, body: JSON.stringify({ title: 'Corriger le détail de facture', description: 'Le rendu de la modale doit suivre le document PDF et les informations légales.', priority: 'URGENTE' }) }, client.cookie);
  assert.equal(updated.payload.data.priority, 'URGENTE');
});

test('temps : un seul chronomètre admin, clôture et coût calculé', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const tasks = await request('/api/tasks', {}, admin.cookie);
  const task = tasks.payload.data.find((item) => item.status === 'PENDING');
  const started = await request(`/api/tasks/${task.id}/start`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(started.payload.data.status, 'IN_PROGRESS');
  db.prepare('UPDATE task_time_entries SET started_at = ? WHERE task_id = ? AND ended_at IS NULL').run(new Date(Date.now() - 90 * 60 * 1000).toISOString(), task.id);
  const completed = await request(`/api/tasks/${task.id}/complete`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(completed.payload.data.status, 'DONE');
  assert.ok(completed.payload.data.durationSeconds >= 5399);
  assert.ok(completed.payload.data.cost >= 67.49);
  const entries = await request(`/api/tasks/${task.id}/time-entries`, {}, admin.cookie);
  assert.equal(entries.response.status, 200);
  const adjusted = await request(`/api/tasks/${task.id}/time-entries/${entries.payload.data.entries[0].id}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ durationMinutes: 100 }) }, admin.cookie);
  assert.equal(adjusted.response.status, 200);
  assert.equal(adjusted.payload.data.durationSeconds, 6000);
  const client = await login('promobile59810@gmail.com', 'promobile59810@gmail.com');
  const denied = await request(`/api/tasks/${task.id}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': client.payload.data.csrfToken }, body: JSON.stringify({ title: 'Tentative tardive', description: 'Cette modification doit être refusée.' }) }, client.cookie);
  assert.equal(denied.response.status, 422);
});

test('modules : désactivation sans suppression historique et contrat administrateur', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const modules = await request('/api/modules', {}, admin.cookie);
  const module = modules.payload.data[0];
  const changed = await request(`/api/modules/${module.id}`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ active: false, name: module.name }) }, admin.cookie);
  assert.equal(changed.payload.data.active, 0);
  const clients = await request('/api/clients', {}, admin.cookie);
  const proMobile = clients.payload.data.find((client) => client.name === 'Pro-Mobile');
  const contract = { billingMode: 'PACKAGE', contractStartedAt: '2026-01-01', durationMonths: 12, totalAmount: 6000, discountPercent: 12.5, services: ['WEBSITE_MAINTENANCE'] };
  const settings = await request(`/api/clients/${proMobile.id}/contract`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify(contract) }, admin.cookie);
  assert.equal(settings.payload.data.discountPercent, 12.5);
  assert.equal(settings.payload.data.clientHourlyRate, 39.38);
  assert.equal(settings.payload.data.mode, 'PACKAGE');
  assert.equal(settings.payload.data.monthly.length, 12);
  const contractModules = await request(`/api/modules?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.deepEqual(contractModules.payload.data.map((module) => module.name), ['Maintenance site web']);
  const recalculated = await request(`/api/dashboard?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.equal(recalculated.payload.data.financial.discountPercent, 12.5);
  assert.ok(recalculated.payload.data.financial.totals.cost > 0);
});

test('configuration applicative, tâche réalisée et devis rapide', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const appSettings = await request('/api/settings', {}, admin.cookie);
  assert.ok(appSettings.payload.data.name);
  const updatedSettings = await request('/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ applicationName: 'Support Pilotage', primaryColor: '#1267a1', developerHourlyRate: 60 }) }, admin.cookie);
  assert.equal(updatedSettings.payload.data.developerHourlyRate, 60);
  const clients = await request('/api/clients', {}, admin.cookie);
  const proMobile = clients.payload.data.find((client) => client.name === 'Pro-Mobile');
  const modules = await request(`/api/modules?clientId=${proMobile.id}`, {}, admin.cookie);
  const types = await request('/api/task-types', {}, admin.cookie);
  const completed = await request('/api/tasks/completed', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ clientId: proMobile.id, moduleId: modules.payload.data[0].id, typeId: types.payload.data[0].id, title: 'Intervention déjà réalisée', description: 'Intervention saisie après réalisation.', completedAt: '2026-10-01T12:00', durationMinutes: 75 }) }, admin.cookie);
  assert.equal(completed.payload.data.status, 'DONE');
  assert.equal(completed.payload.data.durationSeconds, 4500);
  assert.equal(completed.payload.data.hourlyRate, 52.5);
  assert.equal(completed.payload.data.cost, 65.63);
  const quote = await request('/api/quotes', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ clientId: proMobile.id, items: [{ title: 'Préparer la nouvelle page', estimatedMinutes: 90 }] }) }, admin.cookie);
  assert.equal(quote.payload.data.rateApplied, 52.5);
  assert.equal(quote.payload.data.estimatedAmount, 78.75);
  const converted = await request(`/api/quotes/${quote.payload.data.id}/convert`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(converted.payload.data.status, 'CONVERTED');

  const liveQuote = await request('/api/quotes', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ clientId: proMobile.id, items: [{ title: 'Estimation au tarif client', estimatedMinutes: 30 }] }) }, admin.cookie);
  assert.equal(liveQuote.payload.data.rateApplied, 52.5);
  assert.equal(liveQuote.payload.data.estimatedAmount, 26.25);

  const discountedContract = await request(`/api/clients/${proMobile.id}/contract`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ billingMode: 'PACKAGE', contractStartedAt: '2026-01-01', durationMonths: 12, totalAmount: 6000, discountPercent: 50, services: ['WEBSITE_MAINTENANCE'] }) }, admin.cookie);
  assert.equal(discountedContract.payload.data.clientHourlyRate, 30);
  assert.equal(discountedContract.payload.data.totals.paidToDate, discountedContract.payload.data.monthly.filter((item) => new Date(item.startsAt) <= new Date()).reduce((sum, item) => sum + item.revenue, 0));

  const recalculatedTask = await request(`/api/tasks/${completed.payload.data.id}`, {}, admin.cookie);
  assert.equal(recalculatedTask.payload.data.hourlyRate, 30);
  assert.equal(recalculatedTask.payload.data.cost, 37.5);
  const recalculatedEntries = await request(`/api/tasks/${completed.payload.data.id}/time-entries`, {}, admin.cookie);
  assert.equal(recalculatedEntries.payload.data.entries[0].hourlyRate, 30);
  assert.equal(recalculatedEntries.payload.data.entries[0].cost, 37.5);
  const recalculatedQuotes = await request(`/api/quotes?clientId=${proMobile.id}`, {}, admin.cookie);
  const recalculatedLiveQuote = recalculatedQuotes.payload.data.find((item) => item.id === liveQuote.payload.data.id);
  const recalculatedConvertedQuote = recalculatedQuotes.payload.data.find((item) => item.id === quote.payload.data.id);
  assert.equal(recalculatedLiveQuote.rateApplied, 30);
  assert.equal(recalculatedLiveQuote.estimatedAmount, 15);
  assert.equal(recalculatedConvertedQuote.rateApplied, 30);
  assert.equal(recalculatedConvertedQuote.estimatedAmount, 45);

  const higherGlobalRate = await request('/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ developerHourlyRate: 80 }) }, admin.cookie);
  assert.equal(higherGlobalRate.payload.data.developerHourlyRate, 80);
  const taskAfterGlobalChange = await request(`/api/tasks/${completed.payload.data.id}`, {}, admin.cookie);
  assert.equal(taskAfterGlobalChange.payload.data.hourlyRate, 40);
  assert.equal(taskAfterGlobalChange.payload.data.cost, 50);
  const dashboardAfterGlobalChange = await request(`/api/dashboard?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.equal(dashboardAfterGlobalChange.payload.data.financial.clientHourlyRate, 40);
  const quotesAfterGlobalChange = await request(`/api/quotes?clientId=${proMobile.id}`, {}, admin.cookie);
  const liveQuoteAfterGlobalChange = quotesAfterGlobalChange.payload.data.find((item) => item.id === liveQuote.payload.data.id);
  const convertedQuoteAfterGlobalChange = quotesAfterGlobalChange.payload.data.find((item) => item.id === quote.payload.data.id);
  assert.equal(liveQuoteAfterGlobalChange.rateApplied, 40);
  assert.equal(liveQuoteAfterGlobalChange.estimatedAmount, 20);
  assert.equal(convertedQuoteAfterGlobalChange.rateApplied, 40);
  assert.equal(convertedQuoteAfterGlobalChange.estimatedAmount, 60);

  const cancellable = await request('/api/quotes', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ clientId: proMobile.id, items: [{ title: 'Estimation à abandonner', estimatedMinutes: 30 }] }) }, admin.cookie);
  const cancelled = await request(`/api/quotes/${cancellable.payload.data.id}/cancel`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(cancelled.payload.data.deleted, true);
  const quotesAfterCancellation = await request(`/api/quotes?clientId=${proMobile.id}`, {}, admin.cookie);
  assert.equal(quotesAfterCancellation.payload.data.some((item) => item.id === cancellable.payload.data.id), false);
  const refusedConversion = await request(`/api/quotes/${cancellable.payload.data.id}/convert`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  assert.equal(refusedConversion.response.status, 422);
});

test('clients : branding, demandes partagées et photos optionnelles', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const clientForm = new FormData();
  clientForm.set('name', 'Client Photo');
  clientForm.set('primaryColor', '#1267a1');
  clientForm.set('username', 'client.photo@example.test');
  clientForm.set('password', 'MotDePasseTest_2026');
  clientForm.set('logo', new Blob(['logo'], { type: 'image/png' }), 'logo.png');
  const createdClient = await request('/api/clients', { method: 'POST', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: clientForm }, admin.cookie);
  assert.equal(createdClient.response.status, 200);
  assert.equal(createdClient.payload.data.primaryColor, '#1267a1');
  assert.equal(createdClient.payload.data.billingMode, 'UNCONFIGURED');
  assert.equal(createdClient.payload.data.hasLogo, true);

  const clientContract = await request(`/api/clients/${createdClient.payload.data.id}/contract`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ billingMode: 'ANNUAL_VARIABLE', contractStartedAt: '2026-01-01', durationMonths: 13, hourlyRate: 65, services: ['REVIEW_RESPONSES', 'WEBSITE_MAINTENANCE'], monthlyAmounts: Array.from({ length: 13 }, (_, index) => ({ monthKey: `${2026 + Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`, amount: index < 3 ? 700 : index < 7 ? 400 : 300 })) }) }, admin.cookie);
  assert.equal(clientContract.response.status, 200);
  assert.equal(clientContract.payload.data.mode, 'ANNUAL_VARIABLE');
  assert.equal(clientContract.payload.data.monthly.length, 13);
  assert.equal(clientContract.payload.data.totals.revenue, 5500);
  assert.deepEqual(clientContract.payload.data.services, ['REVIEW_RESPONSES', 'WEBSITE_MAINTENANCE']);

  const modules = await request(`/api/modules?clientId=${createdClient.payload.data.id}`, {}, admin.cookie);
  const types = await request('/api/task-types', {}, admin.cookie);
  const taskForm = new FormData();
  taskForm.set('moduleId', modules.payload.data.find((module) => module.active).id);
  taskForm.set('typeId', types.payload.data[0].id);
  taskForm.set('clientId', createdClient.payload.data.id);
  taskForm.set('title', 'Photo de la demande client');
  taskForm.set('description', 'Vérifier que les pièces jointes restent privées pour le client concerné.');
  taskForm.set('priority', 'NORMAL');
  taskForm.set('workKind', 'REVIEW_RESPONSE');
  taskForm.set('serviceCode', 'REVIEW_RESPONSES');
  taskForm.set('reviewCount', '7');
  taskForm.set('requestPhoto', new Blob(['request'], { type: 'image/png' }), 'request.png');
  const createdTask = await request('/api/tasks', { method: 'POST', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: taskForm }, admin.cookie);
  assert.equal(createdTask.response.status, 200, JSON.stringify(createdTask.payload));
  assert.equal(createdTask.payload.data.attachments[0].phase, 'REQUEST');
  await request(`/api/tasks/${createdTask.payload.data.id}/start`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: '{}' }, admin.cookie);
  const completionForm = new FormData();
  completionForm.set('resolutionPhoto', new Blob(['resolution'], { type: 'image/png' }), 'resolution.png');
  const completed = await request(`/api/tasks/${createdTask.payload.data.id}/complete`, { method: 'POST', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: completionForm }, admin.cookie);
  assert.equal(completed.payload.data.attachments.length, 2);
  const filteredAdminTasks = await request(`/api/tasks?clientId=${createdClient.payload.data.id}`, {}, admin.cookie);
  assert.deepEqual(filteredAdminTasks.payload.data.map((task) => task.id), [createdTask.payload.data.id]);

  const client = await login('client.photo@example.test', 'MotDePasseTest_2026');
  const session = await request('/api/auth/me', {}, client.cookie);
  assert.equal(session.payload.data.user.client.primaryColor, '#1267a1');
  const clientTasks = await request('/api/tasks', {}, client.cookie);
  assert.ok(clientTasks.payload.data.some((task) => task.id === createdTask.payload.data.id));
  const clientDashboard = await request('/api/dashboard', {}, client.cookie);
  assert.equal(clientDashboard.payload.data.activity.reviews, 7);
  assert.equal(clientDashboard.payload.data.activity.services.REVIEW_RESPONSES.reviews, 7);
  const image = await fetch(`${baseUrl}${createdTask.payload.data.attachments[0].url}`, { headers: { Cookie: client.cookie } });
  assert.equal(image.status, 200);
});

test('clients : accès modifiable, dernière connexion et désactivation immédiate', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const clients = await request('/api/clients', {}, admin.cookie);
  const client = clients.payload.data.find((item) => item.name === 'Client Photo');
  assert.ok(client?.account);

  const form = new FormData();
  form.set('name', client.name);
  form.set('primaryColor', client.primaryColor);
  form.set('username', 'client.photo.modifie@example.test');
  form.set('password', 'NouveauMotDePasse_2026');
  form.set('active', '1');
  const changed = await request(`/api/clients/${client.id}`, { method: 'PATCH', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: form }, admin.cookie);
  assert.equal(changed.response.status, 200);
  assert.equal(changed.payload.data.account.username, 'client.photo.modifie@example.test');

  const clientLogin = await login('client.photo.modifie@example.test', 'NouveauMotDePasse_2026');
  assert.equal(clientLogin.response.status, 200);
  const afterLogin = await request('/api/clients', {}, admin.cookie);
  assert.ok(afterLogin.payload.data.find((item) => item.id === client.id).account.lastLoginAt);

  const disable = new FormData();
  disable.set('name', client.name);
  disable.set('primaryColor', client.primaryColor);
  disable.set('active', '0');
  const disabled = await request(`/api/clients/${client.id}`, { method: 'PATCH', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: disable }, admin.cookie);
  assert.equal(disabled.response.status, 200);
  const blockedSession = await request('/api/dashboard', {}, clientLogin.cookie);
  assert.equal(blockedSession.response.status, 403);
  const blockedLogin = await login('client.photo.modifie@example.test', 'NouveauMotDePasse_2026');
  assert.equal(blockedLogin.response.status, 403);
});
