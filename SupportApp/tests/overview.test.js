import assert from 'node:assert/strict';
import { beforeEach, afterEach, test } from 'node:test';
import { createDatabase, migrate } from '../database/index.js';
import { getGlobalOverview, workStatus } from '../services/overview-service.js';
import { getClientFinancials } from '../services/task-service.js';

let db, moduleId, typeId;
const at = new Date('2026-10-09T18:00:00.000Z');
const admin = { id: 1, name: 'Admin test', role: 'ADMIN' };
beforeEach(() => {
  db = createDatabase(':memory:'); migrate(db);
  db.prepare("INSERT INTO users (id, username, display_name, password_hash, role) VALUES (1, 'admin.one', 'Admin test', 'test', 'ADMIN'), (2, 'admin.two', 'Second admin', 'test', 'ADMIN')").run();
  moduleId = Number(db.prepare("INSERT INTO modules (name) VALUES ('Module de test global')").run().lastInsertRowid);
  typeId = Number(db.prepare("INSERT INTO task_types (name) VALUES ('Type de test global')").run().lastInsertRowid);
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 30 WHERE id = 1').run();
});
afterEach(() => db.close());

function client(name, overrides = {}) {
  const values = { start: '2026-10-01', end: '2026-10-31', budget: 400, discount: 60, active: 1, mode: 'PACKAGE', ...overrides };
  return Number(db.prepare(`INSERT INTO clients (name, primary_color, contract_started_at, contract_ends_at, budget_initial, discount_percent,
    active, billing_mode, contract_duration_months) VALUES (?, '#00884d', ?, ?, ?, ?, ?, ?, 1)`)
    .run(name, values.start ? `${values.start}T00:00:00.000Z` : null, values.end ? `${values.end}T00:00:00.000Z` : null, values.budget, values.discount, values.active, values.mode).lastInsertRowid);
}
function entry(clientId, start, end, recorded = null, owner = 1) {
  const taskId = Number(db.prepare(`INSERT INTO tasks (module_id, type_id, created_by, client_id, title, description, status)
    VALUES (?, ?, ?, ?, 'Test global', 'Verification des statistiques', ?)`)
    .run(moduleId, typeId, owner, clientId, end ? 'DONE' : 'IN_PROGRESS').lastInsertRowid);
  const duration = end ? recorded ?? (Date.parse(end) - Date.parse(start)) / 1000 : null;
  db.prepare('INSERT INTO task_time_entries (task_id, started_at, ended_at, duration_seconds, hourly_rate, created_by) VALUES (?, ?, ?, ?, 999, ?)')
    .run(taskId, start, end, duration, owner);
}

test('global : tous les projets, tarifs reduits et heures personnelles isolees', () => {
  const current = client('Courant');
  client('Futur', { start: '2026-11-01', end: '2026-11-30', budget: 600, discount: 50 });
  client('Termine', { start: '2026-09-01', end: '2026-09-30', budget: 100 });
  client('Sans contrat', { start: null, end: null, budget: 0, mode: 'UNCONFIGURED' });
  client('Suspendu', { active: 0, budget: 200 });
  entry(current, '2026-10-09T08:00:00Z', '2026-10-09T10:00:00Z');
  entry(current, '2026-10-09T10:00:00Z', '2026-10-09T13:00:00Z', null, 2);
  const result = getGlobalOverview(db, admin, {}, at);
  assert.equal(result.totals.projectCount, 5);
  assert.equal(result.totals.budget, 1300);
  assert.equal(result.totals.consumed, 60);
  assert.equal(result.totals.remaining, 1240);
  assert.equal(result.totals.durationSeconds, 5 * 3600);
  assert.equal(result.totals.current, 1);
  assert.equal(result.totals.upcoming, 1);
  assert.equal(result.totals.ended, 1);
  assert.equal(result.totals.unconfigured, 1);
  assert.equal(result.totals.suspended, 1);
  assert.deepEqual(result.revenue, { referenceBudget: 1000, monthlyAverage: 83.33, projectCount: 2, divisor: 12 });
  assert.equal(result.work.todaySeconds, 2 * 3600);
  assert.equal(result.work.monthSeconds, 2 * 3600);
  assert.equal(result.work.totalSeconds, 2 * 3600);
  assert.equal(result.work.remainingSeconds, 6 * 3600);
  assert.equal(result.days.find((day) => day.today).projects[0].durationSeconds, 2 * 3600);
  assert.equal(result.projects.find((project) => project.id === current).consumed, getClientFinancials(db, current, { at }).totals.cost);
  assert.equal(result.forecast[1].budget, 600);
  assert.equal(result.forecast[1].expectedSeconds, 40 * 3600);
  assert.equal(result.forecast[1].capacitySeconds, 30 * 8 * 3600);
  db.prepare('UPDATE clients SET discount_percent = 50 WHERE id = ?').run(current);
  const reduced = getGlobalOverview(db, admin, {}, at);
  assert.equal(reduced.totals.consumed, 75);
  assert.equal(reduced.work.todaySeconds, result.work.todaySeconds);
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 60 WHERE id = 1').run();
  assert.equal(getGlobalOverview(db, admin, {}, at).totals.consumed, 150);
});

test('global : objectifs, seuil exact, depassement et actualisation du chronometre', () => {
  assert.equal(workStatus(0, 28800), 'EMPTY');
  assert.equal(workStatus(28799, 28800), 'INCOMPLETE');
  assert.equal(workStatus(28800, 28800), 'COMPLETE');
  assert.equal(workStatus(28801, 28800), 'OVER');
  assert.equal(workStatus(0, 28800, true), 'FUTURE');
  const id = client('Chronometre');
  db.prepare('UPDATE app_settings SET daily_work_hours = 2 WHERE id = 1').run();
  entry(id, '2026-10-09T16:00:00Z', null);
  const result = getGlobalOverview(db, admin, {}, at);
  assert.equal(result.work.todaySeconds, 7200);
  assert.equal(result.work.status, 'COMPLETE');
  assert.equal(result.work.activeTimers, 1);
  const later = getGlobalOverview(db, admin, {}, new Date(at.getTime() + 60000));
  assert.equal(later.work.todaySeconds, 7260);
  assert.equal(later.work.status, 'OVER');
  assert.equal(later.work.overSeconds, 60);
  db.prepare('UPDATE app_settings SET daily_work_hours = 4 WHERE id = 1').run();
  assert.equal(getGlobalOverview(db, admin, {}, at).work.remainingSeconds, 7200);
});

test('global : passage de minuit local et durees corrigees', () => {
  const id = client('Minuit');
  entry(id, '2026-10-08T21:00:00Z', '2026-10-08T23:00:00Z', 4 * 3600);
  const result = getGlobalOverview(db, admin, { month: '2026-10', timeZone: 'Europe/Paris' }, at);
  assert.equal(result.todayKey, '2026-10-09');
  assert.equal(result.days[7].durationSeconds, 7200);
  assert.equal(result.days[8].durationSeconds, 7200);
  assert.equal(result.work.todaySeconds, 7200);
  assert.equal(result.work.monthSeconds, 14400);
  const utc = getGlobalOverview(db, admin, { month: '2026-10', timeZone: 'UTC' }, at);
  assert.equal(utc.work.todaySeconds, 0);
  assert.equal(utc.days[7].durationSeconds, 14400);
});

test('global : changement heure ete et hiver, jours de 23 et 25 heures', () => {
  const id = client('Heures saisonnieres', { start: '2026-01-01', end: '2026-12-31' });
  entry(id, '2026-03-28T23:00:00Z', '2026-03-29T22:00:00Z');
  entry(id, '2026-10-24T22:00:00Z', '2026-10-25T23:00:00Z');
  const futureClock = new Date('2026-11-01T12:00:00Z');
  assert.equal(getGlobalOverview(db, admin, { month: '2026-03' }, futureClock).days[28].durationSeconds, 23 * 3600);
  assert.equal(getGlobalOverview(db, admin, { month: '2026-10' }, futureClock).days[24].durationSeconds, 25 * 3600);
});

test('global : prevision independante des jours travailles et tarif nul sans division par zero', () => {
  const id = client('Gros contrat', { budget: 10000 });
  const result = getGlobalOverview(db, admin, {}, at);
  assert.equal(result.forecast[0].status, 'OVER');
  assert.equal(result.forecast[0].capacitySeconds, 23 * 8 * 3600);
  db.prepare('UPDATE clients SET discount_percent = 100 WHERE id = ?').run(id);
  entry(id, '2026-10-09T09:00:00Z', '2026-10-09T10:00:00Z');
  const free = getGlobalOverview(db, admin, {}, at);
  assert.equal(free.totals.consumed, 0);
  assert.equal(free.totals.durationSeconds, 3600);
  assert.equal(free.work.todaySeconds, 3600);
  assert.equal(free.forecast[0].status, 'UNKNOWN');
  assert.equal(free.forecast[0].unestimatedProjects, 1);
  assert.equal(free.forecast[0].expectedSeconds, 0);
  assert.ok(Number.isFinite(free.forecast[0].expectedSeconds));
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 0 WHERE id = 1').run();
  db.prepare('UPDATE clients SET discount_percent = 0 WHERE id = ?').run(id);
  assert.equal(getGlobalOverview(db, admin, {}, at).projects[0].hourlyRate, 0);
});

test('global : dates invalides, annees bissextiles, portefeuille vide et aucun travail futur compte', () => {
  const empty = getGlobalOverview(db, admin, { month: '2024-02' }, at);
  assert.equal(empty.days.length, 29);
  assert.equal(empty.totals.projectCount, 0);
  assert.deepEqual(empty.revenue, { referenceBudget: 0, monthlyAverage: 0, projectCount: 0, divisor: 12 });
  assert.equal(empty.work.totalSeconds, 0);
  assert.equal(empty.forecast.length, 6);
  for (const month of ['2026-13', '2026-00', 'not-a-month', '0000-10', ['2026-10']]) assert.throws(() => getGlobalOverview(db, admin, { month }, at));
  assert.throws(() => getGlobalOverview(db, admin, { timeZone: 'Invalid/Timezone' }, at));
  assert.throws(() => getGlobalOverview(db, { role: 'CLIENT', id: 1 }, {}, at));
  const id = client('Avenir');
  entry(id, '2026-10-10T08:00:00Z', '2026-10-10T10:00:00Z');
  const future = getGlobalOverview(db, admin, {}, at);
  assert.equal(future.work.totalSeconds, 0);
  assert.equal(future.days[9].status, 'FUTURE');
  assert.equal(future.days[9].durationSeconds, 0);
});

test('global : revenu mensuel lisse sur 12 mois sans modifier les budgets contractuels', () => {
  const quarterly = client('Forfait trimestriel', { budget: 2000, end: '2026-12-31' });
  client('Forfait futur', { budget: 1000, start: '2027-01-01', end: '2027-01-31' });
  client('Ancien forfait', { budget: 12000, start: '2026-01-01', end: '2026-09-30' });
  client('Forfait suspendu', { budget: 12000, active: 0 });
  entry(quarterly, '2026-10-09T08:00:00Z', '2026-10-09T10:00:00Z');
  const result = getGlobalOverview(db, admin, {}, at);
  assert.deepEqual(result.revenue, { referenceBudget: 3000, monthlyAverage: 250, projectCount: 2, divisor: 12 });
  assert.equal(result.forecast[0].budget, 666.67);
  assert.equal(result.totals.consumed, 24);
  db.prepare('UPDATE clients SET budget_initial = 2600, discount_percent = 50 WHERE id = ?').run(quarterly);
  const updated = getGlobalOverview(db, admin, { month: '2027-01' }, at);
  assert.equal(updated.revenue.monthlyAverage, 300);
  assert.equal(updated.revenue.referenceBudget, 3600);
  assert.equal(updated.totals.consumed, 30);
  assert.equal(updated.forecast[0].budget, 866.67);
  db.prepare('UPDATE app_settings SET developer_hourly_rate = 60 WHERE id = 1').run();
  assert.equal(getGlobalOverview(db, admin, {}, at).revenue.monthlyAverage, 300);
});

test('global : revenu arrondi apres cumul et compatibilite des anciens contrats annuels', () => {
  for (let index = 0; index < 12; index++) client(`Petit forfait ${index}`, { budget: .01 });
  assert.equal(getGlobalOverview(db, admin, {}, at).revenue.monthlyAverage, .01);
  const fixed = client('Annuel fixe', { mode: 'ANNUAL_FIXED', budget: 0, end: '2027-09-30' });
  db.prepare('UPDATE clients SET monthly_amount = 100 WHERE id = ?').run(fixed);
  const variable = client('Annuel variable', { mode: 'ANNUAL_VARIABLE', budget: 0, end: '2027-09-30' });
  db.prepare('INSERT INTO client_contract_months (client_id, month_key, amount) VALUES (?, ?, ?)').run(variable, '2026-10', 100);
  db.prepare('INSERT INTO client_contract_months (client_id, month_key, amount) VALUES (?, ?, ?)').run(variable, '2026-11', 200);
  const result = getGlobalOverview(db, admin, {}, at);
  assert.equal(result.revenue.referenceBudget, 1500.12);
  assert.equal(result.revenue.monthlyAverage, 125.01);
  assert.equal(result.revenue.projectCount, 14);
});
