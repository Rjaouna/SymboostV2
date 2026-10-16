import { getClientFinancials } from './task-service.js';

function reject(message, status = 422) {
  throw Object.assign(new Error(message), { status });
}

export function nextContractEnd(value) {
  const end = new Date(value);
  if (Number.isNaN(end.getTime())) reject('La date de fin de contrat est invalide.');
  const year = end.getUTCFullYear();
  const month = end.getUTCMonth();
  const day = end.getUTCDate();
  const lastDay = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
  const nextLastDay = new Date(Date.UTC(year, month + 2, 0)).getUTCDate();
  return new Date(Date.UTC(year, month + 1, day === lastDay ? nextLastDay : Math.min(day, nextLastDay))).toISOString();
}

function amountInCents(value) {
  if (!['number', 'string'].includes(typeof value) || !/^\d+(?:\.\d{1,2})?$/.test(String(value).trim())) {
    reject('Renseignez un montant HT positif ou nul, avec deux decimales au maximum.');
  }
  const cents = Math.round(Number(value) * 100);
  if (!Number.isSafeInteger(cents) || cents < 0) reject('Le montant HT est trop eleve ou invalide.');
  return cents;
}

export function extendClientContract(db, clientId, payload) {
  const extend = db.transaction(() => {
    const financial = getClientFinancials(db, clientId);
    if (!financial) reject('Client introuvable.', 404);
    if (!financial.configured) reject('Enregistrez un contrat avant de le prolonger.');
    if (typeof payload.revision !== 'string' || payload.revision !== financial.revision) {
      reject('Ce contrat a change. Actualisez la page avant de confirmer la prolongation.', 409);
    }
    if (financial.durationMonths >= 60) reject('Un contrat ne peut pas depasser 60 mois.');
    if (!['SAME', 'CUSTOM'].includes(payload.pricingMode)) reject('Choisissez le prix du mois ajoute.');
    const lastMonth = financial.monthly.at(-1);
    const addedCents = amountInCents(payload.pricingMode === 'SAME' ? lastMonth.revenue : payload.amount);
    const previousCents = financial.monthly.reduce((sum, month) => sum + amountInCents(month.revenue), 0);
    const totalCents = previousCents + addedCents;
    if (!Number.isSafeInteger(totalCents)) reject('Le budget total est trop eleve.');
    const endsAt = nextContractEnd(financial.contractEndsAt);
    const monthKey = endsAt.slice(0, 7);
    if (db.prepare('SELECT id FROM client_contract_months WHERE client_id = ? AND month_key = ?').get(clientId, monthKey)) {
      reject('Ce mois est deja configure. Actualisez le contrat.', 409);
    }
    const snapshot = db.prepare('INSERT OR IGNORE INTO client_contract_months (client_id, month_key, amount) VALUES (?, ?, ?)');
    financial.monthly.forEach((month) => snapshot.run(clientId, month.key, month.revenue));
    db.prepare('INSERT INTO client_contract_months (client_id, month_key, amount) VALUES (?, ?, ?)').run(clientId, monthKey, addedCents / 100);
    db.prepare(`UPDATE clients SET contract_ends_at = ?, budget_initial = ?, billing_mode = 'PACKAGE',
      contract_duration_months = ?, monthly_amount = NULL, updated_at = ? WHERE id = ?`)
      .run(endsAt, totalCents / 100, financial.durationMonths + 1, new Date().toISOString(), clientId);
    return getClientFinancials(db, clientId);
  });
  // Acquire the write lock before reading the revision, including across server processes.
  return extend.immediate();
}
