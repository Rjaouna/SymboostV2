import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { initializeDatabase } from '../database/index.js';
import { createApp } from '../server/app.js';
import { config } from '../server/config.js';
import { nextContractEnd } from '../services/contract-service.js';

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
  assert.equal(typeof dashboard.payload.data.contract.standardHourlyRate, 'number');
  assert.equal(typeof dashboard.payload.data.contract.discountPercent, 'number');
  assert.equal(typeof dashboard.payload.data.contract.clientHourlyRate, 'number');
  assert.equal(typeof dashboard.payload.data.contract.consumption.total, 'number');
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

test('budget global : répartition automatique et consommation au tarif client réduit', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const settings = await request('/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ developerHourlyRate: 30 }) }, admin.cookie);
  assert.equal(settings.payload.data.developerHourlyRate, 30);

  const clientForm = new FormData();
  clientForm.set('name', 'Budget automatique');
  clientForm.set('primaryColor', '#1267a1');
  const client = await request('/api/clients', { method: 'POST', headers: { 'X-CSRF-Token': admin.payload.data.csrfToken }, body: clientForm }, admin.cookie);
  assert.equal(client.response.status, 200);

  const contract = await request(`/api/clients/${client.payload.data.id}/contract`, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify({ billingMode: 'PACKAGE', contractStartedAt: '2026-10-01', contractEndsAt: '2026-12-31', totalAmount: 2000, discountPercent: 60, services: [] }) }, admin.cookie);
  assert.equal(contract.response.status, 200);
  assert.equal(contract.payload.data.mode, 'PACKAGE');
  assert.equal(contract.payload.data.durationMonths, 3);
  assert.equal(contract.payload.data.clientHourlyRate, 12);
  assert.deepEqual(contract.payload.data.monthly.map((item) => item.revenue), [666.67, 666.67, 666.66]);
  assert.equal(contract.payload.data.totals.revenue, 2000);
  assert.deepEqual(contract.payload.data.consumption, { total: 0, month: 0, week: 0, day: 0, percentage: 0 });
});

const authenticatedJson = (admin, method, body) => ({ method, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': admin.payload.data.csrfToken }, body: JSON.stringify(body) });
let contractTestNumber = 0;
async function createTestContract(admin, overrides = {}) {
  const created = await request('/api/clients', authenticatedJson(admin, 'POST', { name: `Prolongation test ${++contractTestNumber}`, primaryColor: '#1267a1' }), admin.cookie);
  assert.equal(created.response.status, 200);
  const id = created.payload.data.id;
  const values = { billingMode: 'PACKAGE', contractStartedAt: '2026-10-01', contractEndsAt: '2026-10-31', totalAmount: 400, discountPercent: 60, services: ['WEBSITE_MAINTENANCE'], ...overrides };
  const saved = await request(`/api/clients/${id}/contract`, authenticatedJson(admin, 'PATCH', values), admin.cookie);
  assert.equal(saved.response.status, 200, JSON.stringify(saved.payload));
  return { id, financial: saved.payload.data, values };
}

test('prolongation : meme prix puis prix personnalise, sans modifier les mois precedents', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin);
  const untouched = db.prepare('SELECT * FROM clients WHERE id != ? ORDER BY id').all(id);
  const first = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: financial.revision, amount: 1 }), admin.cookie);
  assert.equal(first.response.status, 200);
  assert.equal(first.payload.data.contractEndsAt, '2026-11-30T00:00:00.000Z');
  assert.equal(first.payload.data.budgetInitial, 800);
  assert.equal(first.payload.data.hasMonthlySchedule, true);
  assert.deepEqual(first.payload.data.monthly.map((month) => month.revenue), [400, 400]);
  assert.equal(first.payload.data.clientHourlyRate, 12);
  assert.deepEqual(first.payload.data.services, financial.services);
  assert.equal(first.payload.data.contractStartedAt, financial.contractStartedAt);

  const second = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'CUSTOM', amount: '250.25', revision: first.payload.data.revision }), admin.cookie);
  assert.equal(second.response.status, 200);
  assert.equal(second.payload.data.contractEndsAt, '2026-12-31T00:00:00.000Z');
  assert.equal(second.payload.data.budgetInitial, 1050.25);
  assert.deepEqual(second.payload.data.monthly.map((month) => month.revenue), [400, 400, 250.25]);

  const third = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: second.payload.data.revision }), admin.cookie);
  assert.equal(third.response.status, 200);
  assert.equal(third.payload.data.contractEndsAt, '2027-01-31T00:00:00.000Z');
  assert.equal(third.payload.data.budgetInitial, 1300.5);
  assert.deepEqual(third.payload.data.monthly.map((month) => month.revenue), [400, 400, 250.25, 250.25]);
  assert.deepEqual(db.prepare('SELECT * FROM clients WHERE id != ? ORDER BY id').all(id), untouched);
  const dashboard = await request(`/api/dashboard?clientId=${id}`, {}, admin.cookie);
  assert.equal(dashboard.payload.data.financial.totals.revenue, 1300.5);
  assert.deepEqual(dashboard.payload.data.financial.monthly.map((month) => month.revenue), [400, 400, 250.25, 250.25]);
});

test('prolongation : protection contre double envoi et formulaires obsoletes', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial, values } = await createTestContract(admin);
  const options = authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: financial.revision });
  const attempts = await Promise.all([request(`/api/clients/${id}/contract/extend`, options, admin.cookie), request(`/api/clients/${id}/contract/extend`, options, admin.cookie)]);
  assert.deepEqual(attempts.map((attempt) => attempt.response.status).sort(), [200, 409]);
  const staleForm = await request(`/api/clients/${id}/contract`, authenticatedJson(admin, 'PATCH', { ...values, revision: financial.revision }), admin.cookie);
  assert.equal(staleForm.response.status, 409);
  const missingRevision = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME' }), admin.cookie);
  assert.equal(missingRevision.response.status, 409);
  const current = await request(`/api/clients/${id}/contract`, {}, admin.cookie);
  assert.equal(current.payload.data.durationMonths, 2);
  assert.equal(current.payload.data.budgetInitial, 800);
});

test('prolongation : reduction et prestations modifiables sans redistribution des prix', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial, values } = await createTestContract(admin);
  const extended = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'CUSTOM', amount: 200, revision: financial.revision }), admin.cookie);
  const changed = await request(`/api/clients/${id}/contract`, authenticatedJson(admin, 'PATCH', { ...values, totalAmount: 600, contractEndsAt: '2026-11-30', discountPercent: 50, services: ['REVIEW_RESPONSES'], revision: extended.payload.data.revision }), admin.cookie);
  assert.equal(changed.response.status, 200);
  assert.equal(changed.payload.data.clientHourlyRate, 15);
  assert.deepEqual(changed.payload.data.services, ['REVIEW_RESPONSES']);
  assert.deepEqual(changed.payload.data.monthly.map((month) => month.revenue), [400, 200]);
  assert.equal(changed.payload.data.hasMonthlySchedule, true);
  const rebudgeted = await request(`/api/clients/${id}/contract`, authenticatedJson(admin, 'PATCH', { ...values, totalAmount: 1000, contractEndsAt: '2026-11-30', revision: changed.payload.data.revision }), admin.cookie);
  assert.equal(rebudgeted.response.status, 200);
  assert.equal(rebudgeted.payload.data.hasMonthlySchedule, false);
  assert.deepEqual(rebudgeted.payload.data.monthly.map((month) => month.revenue), [500, 500]);
});

test('prolongation : validation des montants, mois gratuit et limite de duree', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin);
  for (const amount of ['', ' ', null, true, {}, -1, 'NaN', 'Infinity', '400.001', '1e30', Number.MAX_VALUE]) {
    const result = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'CUSTOM', amount, revision: financial.revision }), admin.cookie);
    assert.equal(result.response.status, 422, `Invalid amount ${JSON.stringify(amount)}`);
  }
  const invalidMode = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'OTHER', revision: financial.revision }), admin.cookie);
  assert.equal(invalidMode.response.status, 422);
  const unchanged = await request(`/api/clients/${id}/contract`, {}, admin.cookie);
  assert.equal(unchanged.payload.data.revision, financial.revision);
  const free = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'CUSTOM', amount: '0', revision: financial.revision }), admin.cookie);
  assert.equal(free.response.status, 200);
  assert.deepEqual(free.payload.data.monthly.map((month) => month.revenue), [400, 0]);
  const anotherFree = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: free.payload.data.revision }), admin.cookie);
  assert.equal(anotherFree.response.status, 200);
  assert.deepEqual(anotherFree.payload.data.monthly.map((month) => month.revenue), [400, 0, 0]);
  const maximum = await createTestContract(admin, { contractStartedAt: '2022-01-01', contractEndsAt: '2026-12-31', totalAmount: 6000 });
  const tooLong = await request(`/api/clients/${maximum.id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: maximum.financial.revision }), admin.cookie);
  assert.equal(tooLong.response.status, 422);
  assert.equal(db.prepare('SELECT budget_initial FROM clients WHERE id = ?').get(maximum.id).budget_initial, 6000);
});

test('prolongation : arrondis conserves et fin de mois calendaire', async () => {
  assert.equal(nextContractEnd('2026-01-31'), '2026-02-28T00:00:00.000Z');
  assert.equal(nextContractEnd('2026-02-28'), '2026-03-31T00:00:00.000Z');
  assert.equal(nextContractEnd('2024-01-31'), '2024-02-29T00:00:00.000Z');
  assert.equal(nextContractEnd('2024-02-29'), '2024-03-31T00:00:00.000Z');
  assert.equal(nextContractEnd('2026-12-31'), '2027-01-31T00:00:00.000Z');
  assert.equal(nextContractEnd('2026-10-15'), '2026-11-15T00:00:00.000Z');
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin, { contractEndsAt: '2026-12-31', totalAmount: 2000 });
  const rounded = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: financial.revision }), admin.cookie);
  assert.equal(rounded.response.status, 200);
  assert.deepEqual(rounded.payload.data.monthly.map((month) => month.revenue), [666.67, 666.67, 666.66, 666.66]);
  assert.equal(rounded.payload.data.totals.revenue, 2666.66);
  const tiny = await createTestContract(admin, { contractStartedAt: '2026-09-01', contractEndsAt: '2026-12-31', totalAmount: 0.02 });
  assert.equal(tiny.financial.monthly.reduce((sum, month) => sum + month.revenue, 0), 0.02);
  assert.ok(tiny.financial.monthly.every((month) => month.revenue >= 0));
});

test('prolongation : autorisations et CSRF obligatoires', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin);
  const body = { pricingMode: 'SAME', revision: financial.revision };
  const guest = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', body));
  assert.equal(guest.response.status, 401);
  const noCsrf = await request(`/api/clients/${id}/contract/extend`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, admin.cookie);
  assert.equal(noCsrf.response.status, 403);
  const client = await login('promobile59810@gmail.com', 'promobile59810@gmail.com');
  const denied = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(client, 'POST', body), client.cookie);
  assert.equal(denied.response.status, 403);
  const missing = await request('/api/clients/999999/contract/extend', authenticatedJson(admin, 'POST', body), admin.cookie);
  assert.equal(missing.response.status, 404);
  const unconfigured = await request('/api/clients', authenticatedJson(admin, 'POST', { name: 'Contrat non configure pour prolongation', primaryColor: '#1267a1' }), admin.cookie);
  const invalid = await request(`/api/clients/${unconfigured.payload.data.id}/contract/extend`, authenticatedJson(admin, 'POST', body), admin.cookie);
  assert.equal(invalid.response.status, 422);
  assert.equal(db.prepare('SELECT budget_initial FROM clients WHERE id = ?').get(id).budget_initial, 400);
});

test('prolongation : transaction annulee integralement si une ecriture echoue', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin);
  const before = db.prepare('SELECT * FROM clients WHERE id = ?').get(id);
  db.exec(`CREATE TRIGGER refuse_test_extension BEFORE UPDATE OF contract_ends_at ON clients WHEN NEW.id = ${id} BEGIN SELECT RAISE(ABORT, 'Simulated failure'); END`);
  try {
    const result = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'SAME', revision: financial.revision }), admin.cookie);
    assert.equal(result.response.status, 422);
    assert.deepEqual(db.prepare('SELECT * FROM clients WHERE id = ?').get(id), before);
    assert.deepEqual(db.prepare('SELECT * FROM client_contract_months WHERE client_id = ?').all(id), []);
  } finally { db.exec('DROP TRIGGER refuse_test_extension'); }
});

test('prolongation : les anciens contrats fixes et variables gardent leurs prix', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  for (const mode of ['ANNUAL_FIXED', 'ANNUAL_VARIABLE']) {
    const { id, financial } = await createTestContract(admin, { billingMode: mode, contractStartedAt: '2025-01-01', contractEndsAt: undefined, durationMonths: 12, monthlyAmount: 200, monthlyAmounts: Array.from({ length: 12 }, (_, index) => ({ monthKey: `2025-${String(index + 1).padStart(2, '0')}`, amount: 100 + index })) });
    const result = await request(`/api/clients/${id}/contract/extend`, authenticatedJson(admin, 'POST', { pricingMode: 'CUSTOM', amount: 50, revision: financial.revision }), admin.cookie);
    assert.equal(result.response.status, 200);
    assert.deepEqual(result.payload.data.monthly.slice(0, 12).map((month) => month.revenue), financial.monthly.map((month) => month.revenue));
    assert.equal(result.payload.data.monthly.at(-1).revenue, 50);
    assert.equal(result.payload.data.totals.revenue, financial.totals.revenue + 50);
  }
});

test('vue globale : objectif quotidien persistant, validation et donnees privees', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const settings = await request('/api/settings', {}, admin.cookie);
  assert.equal(settings.payload.data.dailyWorkHours, 8);
  const changed = await request('/api/settings', authenticatedJson(admin, 'PATCH', { dailyWorkHours: '6.5' }), admin.cookie);
  assert.equal(changed.response.status, 200);
  assert.equal(changed.payload.data.dailyWorkHours, 6.5);
  assert.equal(changed.payload.data.developerHourlyRate, settings.payload.data.developerHourlyRate);
  for (const hours of ['', 0, -1, 24.01, 'Infinity', 'bad', null, true, {}, 1.001]) {
    const invalid = await request('/api/settings', authenticatedJson(admin, 'PATCH', { dailyWorkHours: hours, applicationName: 'Invalid settings' }), admin.cookie);
    assert.equal(invalid.response.status, 422, `Invalid daily hours ${JSON.stringify(hours)}`);
  }
  const persisted = await request('/api/settings', {}, admin.cookie);
  assert.equal(persisted.payload.data.dailyWorkHours, 6.5);
  assert.equal(persisted.payload.data.name, settings.payload.data.name);
  const overview = await request('/api/overview?month=2026-10&timeZone=Europe%2FParis', {}, admin.cookie);
  assert.equal(overview.response.status, 200, JSON.stringify(overview.payload));
  assert.equal(overview.payload.data.dailyWorkHours, 6.5);
  assert.equal(overview.payload.data.targetSeconds, 23400);
  assert.equal(overview.payload.data.days.length, 31);
  const allClients = await request('/api/clients', {}, admin.cookie);
  assert.equal(overview.payload.data.totals.projectCount, allClients.payload.data.length);
  const guest = await request('/api/overview');
  assert.equal(guest.response.status, 401);
  const client = await login('promobile59810@gmail.com', 'promobile59810@gmail.com');
  const denied = await request('/api/overview', {}, client.cookie);
  assert.equal(denied.response.status, 403);
  const clientSettings = await request('/api/settings', {}, client.cookie);
  assert.equal('dailyWorkHours' in clientSettings.payload.data, false);
  const publicSettings = await request('/api/public-settings');
  assert.equal('dailyWorkHours' in publicSettings.payload.data, false);
  const malformed = await request('/api/overview?month=2026-99', {}, admin.cookie);
  assert.equal(malformed.response.status, 422);
  const malicious = await request('/api/overview?timeZone=not-a-timezone', {}, admin.cookie);
  assert.equal(malicious.response.status, 422);
  const noCsrf = await request('/api/settings', { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ dailyWorkHours: 1 }) }, admin.cookie);
  assert.equal(noCsrf.response.status, 403);
});

test('vue globale : les contrats futurs sont configurables et apparaissent sans consommation', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const { id, financial } = await createTestContract(admin, { contractStartedAt: '2027-01-01', contractEndsAt: '2027-01-31', totalAmount: 1200 });
  assert.equal(financial.consumption.total, 0);
  const overview = await request('/api/overview', {}, admin.cookie);
  const project = overview.payload.data.projects.find((row) => row.id === id);
  assert.equal(project.status, 'UPCOMING');
  assert.equal(project.budget, 1200);
  assert.equal(project.consumed, 0);
  assert.equal(project.durationSeconds, 0);
});

test('espace client : tarif reduit, budget et consommation propres au client, recalcules apres modification', async () => {
  const admin = await login('jaouna.ridouane', 'ewEmRite_oj7');
  const now = new Date(), year = now.getUTCFullYear(), month = now.getUTCMonth();
  const start = new Date(Date.UTC(year, month, 1)).toISOString().slice(0, 10);
  const end = new Date(Date.UTC(year, month + 3, 0)).toISOString().slice(0, 10);
  const { id } = await createTestContract(admin, { contractStartedAt: start, contractEndsAt: end, totalAmount: 2000 });
  const other = await createTestContract(admin, { contractStartedAt: start, contractEndsAt: end, totalAmount: 9000 });
  const owner = db.prepare("SELECT id, password_hash FROM users WHERE username = 'jaouna.ridouane'").get();
  db.prepare(`INSERT INTO users (username, display_name, password_hash, role, client_id)
    VALUES ('client.budget.test', 'Client budget test', ?, 'CLIENT', ?)`).run(owner.password_hash, id);
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 30 WHERE id = 1').run();
  const moduleId = db.prepare('SELECT id FROM modules LIMIT 1').get().id;
  const typeId = db.prepare('SELECT id FROM task_types LIMIT 1').get().id;
  const taskId = db.prepare(`INSERT INTO tasks (module_id, type_id, created_by, client_id, title, description, status)
    VALUES (?, ?, ?, ?, 'Intervention client', 'Verification du budget client', 'DONE')`).run(moduleId, typeId, owner.id, id).lastInsertRowid;
  db.prepare(`INSERT INTO task_time_entries (task_id, started_at, ended_at, duration_seconds, hourly_rate, created_by)
    VALUES (?, ?, ?, 1800, 999, ?)`).run(taskId, new Date(now.getTime() - 1860000).toISOString(), new Date(now.getTime() - 60000).toISOString(), owner.id);
  const client = await login('client.budget.test', 'ewEmRite_oj7');
  assert.equal(client.response.status, 200);
  const readContract = async () => {
    const response = await request(`/api/dashboard?clientId=${other.id}`, {}, client.cookie);
    assert.equal(response.response.status, 200);
    assert.equal('financial' in response.payload.data, false);
    const contract = response.payload.data.contract;
    for (const field of ['developerHourlyRate', 'margin', 'revision', 'monthly']) assert.equal(field in contract, false, field);
    return contract;
  };
  const initial = await readContract();
  assert.equal(initial.totalAmount, 2000);
  assert.equal(initial.standardHourlyRate, 30);
  assert.equal(initial.discountPercent, 60);
  assert.equal(initial.clientHourlyRate, 12);
  assert.deepEqual(initial.consumption, { total: 6, month: 6, percentage: .3 });
  assert.equal(initial.remaining, 1994);
  assert.equal(initial.current.amount, 666.67);
  const adminDashboard = await request(`/api/dashboard?clientId=${id}`, {}, admin.cookie);
  assert.equal(initial.consumption.total, adminDashboard.payload.data.financial.consumption.total);

  db.prepare('UPDATE clients SET discount_percent = 50 WHERE id = ?').run(id);
  const afterDiscount = await readContract();
  assert.equal(afterDiscount.standardHourlyRate, 30);
  assert.equal(afterDiscount.discountPercent, 50);
  assert.equal(afterDiscount.clientHourlyRate, 15);
  assert.equal(afterDiscount.consumption.total, 7.5);
  assert.equal(afterDiscount.remaining, 1992.5);
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 60 WHERE id = 1').run();
  const afterRate = await readContract();
  assert.equal(afterRate.standardHourlyRate, 60);
  assert.equal(afterRate.discountPercent, 50);
  assert.equal(afterRate.clientHourlyRate, 30);
  assert.equal(afterRate.consumption.total, 15);
  assert.equal(afterRate.remaining, 1985);
  db.prepare('UPDATE clients SET budget_initial = 5 WHERE id = ?').run(id);
  const exceeded = await readContract();
  assert.equal(exceeded.totalAmount, 5);
  assert.equal(exceeded.remaining, -10);
  assert.equal(exceeded.consumption.percentage, 300);
  db.prepare('UPDATE clients SET discount_percent = 100 WHERE id = ?').run(id);
  const free = await readContract();
  assert.equal(free.standardHourlyRate, 60);
  assert.equal(free.discountPercent, 100);
  assert.equal(free.clientHourlyRate, 0);
  assert.deepEqual(free.consumption, { total: 0, month: 0, percentage: 0 });
  assert.equal(free.remaining, 5);
  db.prepare('UPDATE clients SET discount_percent = 0 WHERE id = ?').run(id);
  const noDiscount = await readContract();
  assert.equal(noDiscount.discountPercent, 0);
  assert.equal(noDiscount.clientHourlyRate, noDiscount.standardHourlyRate);
  db.prepare('UPDATE clients SET discount_percent = 12.55 WHERE id = ?').run(id);
  const fractionalDiscount = await readContract();
  assert.equal(fractionalDiscount.discountPercent, 12.55);
  assert.equal(fractionalDiscount.clientHourlyRate, 52.47);
  db.prepare('UPDATE clients SET contract_started_at = NULL, contract_ends_at = NULL WHERE id = ?').run(id);
  const pendingContract = await readContract();
  assert.equal(pendingContract.configured, false);
  assert.equal(pendingContract.standardHourlyRate, 60);
  assert.equal(pendingContract.discountPercent, 12.55);
  assert.equal(pendingContract.clientHourlyRate, 52.47);
  assert.equal((await request(`/api/clients/${other.id}/contract`, {}, client.cookie)).response.status, 403);
});
