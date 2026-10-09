import { canUseModuleForClient, listModulesForClient } from './client-module-catalog.js';
import { createTask } from './task-service.js';
import { clientHourlyRate } from './app-settings.js';

const now = () => new Date().toISOString();
const money = (value) => Math.round(Number(value || 0) * 100) / 100;

function requireText(value, label, min = 3, max = 160) {
  const text = String(value || '').trim();
  if (text.length < min || text.length > max) throw new Error(`${label} doit contenir entre ${min} et ${max} caractères.`);
  return text;
}

function quoteRecord(db, quoteId) {
  const quote = db.prepare(`SELECT q.*, c.name AS client_name, c.discount_percent AS client_discount_percent FROM quick_quotes q JOIN clients c ON c.id = q.client_id WHERE q.id = ?`).get(quoteId);
  if (!quote) return null;
  const items = db.prepare('SELECT id, title, estimated_minutes AS estimatedMinutes FROM quick_quote_items WHERE quote_id = ? ORDER BY position, id').all(quote.id);
  const cancelled = Boolean(quote.cancelled_at);
  const usesStandardRate = Boolean(quote.uses_standard_rate);
  const liveRate = clientHourlyRate(db, quote.client_discount_percent);
  // A cancelled automatic estimate remains an historical item, but its displayed value
  // must stay aligned with the current client tariff like every other automatic value.
  const followsClientRate = usesStandardRate;
  const rateApplied = followsClientRate ? liveRate : Number(quote.rate_applied);
  return {
    id: quote.id, clientId: quote.client_id, clientName: quote.client_name, status: cancelled ? 'CANCELLED' : quote.status,
    rateApplied, usesStandardRate, discountPercent: followsClientRate ? Number(quote.client_discount_percent || 0) : Number(quote.discount_percent || 0),
    estimatedMinutes: Number(quote.estimated_minutes), estimatedAmount: followsClientRate ? money(quote.estimated_minutes / 60 * rateApplied) : Number(quote.estimated_amount),
    createdAt: quote.created_at, convertedAt: quote.converted_at, cancelledAt: quote.cancelled_at, items,
  };
}

export function listQuickQuotes(db, clientId) {
  return db.prepare('SELECT id FROM quick_quotes WHERE client_id = ? AND cancelled_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 12').all(clientId).map(({ id }) => quoteRecord(db, id));
}

export function createQuickQuote(db, user, payload) {
  const clientId = Number(payload.clientId);
  const client = db.prepare('SELECT * FROM clients WHERE id = ? AND active = 1').get(clientId);
  if (!client) throw new Error('Sélectionnez un client actif pour le devis.');
  const items = Array.isArray(payload.items) ? payload.items : [];
  if (!items.length || items.length > 40) throw new Error('Ajoutez entre une et quarante lignes au devis.');
  const normalizedItems = items.map((item) => {
    const estimatedMinutes = Math.round(Number(item.estimatedMinutes));
    if (!Number.isInteger(estimatedMinutes) || estimatedMinutes < 5 || estimatedMinutes > 28800) throw new Error('Chaque durée estimée doit être comprise entre 5 minutes et 20 jours.');
    return { title: requireText(item.title, 'Le nom de la tâche'), estimatedMinutes };
  });
  const discountPercent = Math.max(0, Math.min(100, Number(client.discount_percent || 0)));
  const standardRate = clientHourlyRate(db, discountPercent);
  const submittedRate = payload.rateApplied === undefined || payload.rateApplied === '' ? null : Number(payload.rateApplied);
  const usesStandardRate = submittedRate === null || Math.abs(submittedRate - standardRate) < 0.005;
  const requestedRate = usesStandardRate ? standardRate : submittedRate;
  if (!Number.isFinite(requestedRate) || requestedRate < 0 || requestedRate > 10000) throw new Error('Le taux appliqué au devis est invalide.');
  const estimatedMinutes = normalizedItems.reduce((sum, item) => sum + item.estimatedMinutes, 0);
  const estimatedAmount = money(estimatedMinutes / 60 * requestedRate);
  const timestamp = now();
  const save = db.transaction(() => {
    const quote = db.prepare(`INSERT INTO quick_quotes (client_id, created_by, status, rate_applied, discount_percent, uses_standard_rate, estimated_minutes, estimated_amount, created_at)
      VALUES (?, ?, 'ESTIMATED', ?, ?, ?, ?, ?, ?)`)
      .run(clientId, user.id, money(requestedRate), discountPercent, usesStandardRate ? 1 : 0, estimatedMinutes, estimatedAmount, timestamp);
    const insertItem = db.prepare('INSERT INTO quick_quote_items (quote_id, title, estimated_minutes, position) VALUES (?, ?, ?, ?)');
    normalizedItems.forEach((item, index) => insertItem.run(quote.lastInsertRowid, item.title, item.estimatedMinutes, index + 1));
    return quote.lastInsertRowid;
  });
  return quoteRecord(db, save());
}

export function convertQuickQuote(db, user, quoteId) {
  const quote = quoteRecord(db, quoteId);
  if (!quote) throw new Error('Devis introuvable.');
  if (quote.status !== 'ESTIMATED') throw new Error('Seul un devis à valider peut être intégré aux tâches.');
  const module = listModulesForClient(db, quote.clientId)[0];
  const type = db.prepare('SELECT id FROM task_types WHERE active = 1 ORDER BY position, name LIMIT 1').get();
  if (!module || !type || !canUseModuleForClient(db, quote.clientId, module.id)) throw new Error('Configurez au moins un module et un type avant de convertir ce devis.');
  const save = db.transaction(() => {
    quote.items.forEach((item) => {
      const task = createTask(db, user, {
        clientId: quote.clientId, moduleId: module.id, typeId: type.id, title: item.title,
        description: `À faire · issue du devis rapide #${quote.id}. Estimation initiale : ${item.estimatedMinutes} min.`, priority: 'NORMAL', workKind: 'PLANNED',
      });
      db.prepare('UPDATE tasks SET origin_quote_id = ? WHERE id = ?').run(quote.id, task.id);
    });
    db.prepare("UPDATE quick_quotes SET status = 'CONVERTED', converted_at = ? WHERE id = ?").run(now(), quote.id);
  });
  save();
  return quoteRecord(db, quote.id);
}

export function cancelQuickQuote(db, quoteId) {
  const quote = quoteRecord(db, quoteId);
  if (!quote) throw new Error('Devis introuvable.');
  if (quote.status !== 'ESTIMATED') throw new Error('Seul un devis à valider peut être annulé.');
  db.prepare("DELETE FROM quick_quotes WHERE id = ? AND status = 'ESTIMATED' AND cancelled_at IS NULL").run(quote.id);
  return { id: quote.id, deleted: true };
}
