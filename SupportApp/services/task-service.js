const now = () => new Date().toISOString();

function durationBetween(startedAt, endedAt = now()) {
  return Math.max(0, Math.floor((new Date(endedAt).getTime() - new Date(startedAt).getTime()) / 1000));
}

function durationLabel(seconds) {
  const hours = Math.floor(seconds / 3600);
  const minutes = Math.floor((seconds % 3600) / 60);
  if (hours) return `${hours} h ${String(minutes).padStart(2, '0')}`;
  if (minutes) return `${minutes} min`;
  return `${seconds} s`;
}

function taskSummary(tasks) {
  const durationSeconds = tasks.reduce((sum, task) => sum + task.durationSeconds, 0);
  return {
    total: tasks.length,
    durationSeconds,
    durationLabel: durationLabel(durationSeconds),
    cost: Math.round(tasks.reduce((sum, task) => sum + task.cost, 0) * 100) / 100,
  };
}

function assertText(value, label, min, max) {
  const text = String(value || '').trim();
  if (text.length < min || text.length > max) {
    throw new Error(`${label} doit contenir entre ${min} et ${max} caractères.`);
  }
  return text;
}

function addHistory(db, taskId, actorId, action, detail = null) {
  db.prepare('INSERT INTO task_history (task_id, actor_id, action, detail, created_at) VALUES (?, ?, ?, ?, ?)')
    .run(taskId, actorId, action, detail, now());
}

function addAttachment(db, taskId, actorId, phase, file) {
  if (!file) return;
  db.prepare(`INSERT INTO task_attachments (task_id, phase, stored_filename, original_filename, mime_type, created_by, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?)`)
    .run(taskId, phase, file.filename, file.originalname, file.mimetype, actorId, now());
}

function hydrateTask(db, raw) {
  if (!raw) return null;
  const entries = db.prepare('SELECT * FROM task_time_entries WHERE task_id = ? ORDER BY started_at').all(raw.id);
  const durationSeconds = entries.reduce((total, entry) => total + (entry.duration_seconds ?? durationBetween(entry.started_at)), 0);
  const hourlyRate = clientHourlyRate(db, raw.client_discount_percent);
  const cost = durationSeconds / 3600 * hourlyRate;

  return {
    id: raw.id,
    title: raw.title,
    description: raw.description,
    priority: raw.priority,
    status: raw.status,
    pinned: Boolean(raw.pinned),
    workKind: raw.work_kind || 'INTERVENTION',
    serviceCode: raw.service_code || null,
    reviewCount: Number(raw.review_count || 0),
    createdAt: raw.created_at,
    updatedAt: raw.updated_at,
    startedAt: raw.started_at,
    completedAt: raw.completed_at,
    fromQuote: Boolean(raw.origin_quote_id),
    originQuoteId: raw.origin_quote_id || null,
    module: { id: raw.module_id, name: raw.module_name },
    type: { id: raw.type_id, name: raw.type_name },
    client: { id: raw.client_id, name: raw.client_name, primaryColor: raw.client_color },
    creator: { id: raw.creator_id, name: raw.creator_name, role: raw.creator_role },
    durationSeconds,
    durationLabel: durationLabel(durationSeconds),
    hourlyRate,
    cost: Math.round(cost * 100) / 100,
    activeTimer: entries.some((entry) => !entry.ended_at),
    activeStartedAt: entries.find((entry) => !entry.ended_at)?.started_at ?? null,
    attachments: db.prepare('SELECT id, phase, original_filename AS originalFilename, mime_type AS mimeType, created_at AS createdAt FROM task_attachments WHERE task_id = ? ORDER BY id').all(raw.id)
      .map((attachment) => ({ ...attachment, url: `/api/attachments/${attachment.id}` })),
  };
}

const taskSelect = `
  SELECT t.*, m.name AS module_name, tt.name AS type_name,
         u.id AS creator_id, u.display_name AS creator_name, u.role AS creator_role,
         c.name AS client_name, c.primary_color AS client_color, c.discount_percent AS client_discount_percent
  FROM tasks t
  JOIN modules m ON m.id = t.module_id
  JOIN task_types tt ON tt.id = t.type_id
  JOIN users u ON u.id = t.created_by
  JOIN clients c ON c.id = t.client_id
`;

export function getTask(db, taskId) {
  return hydrateTask(db, db.prepare(`${taskSelect} WHERE t.id = ?`).get(taskId));
}

export function listTasks(db, user, filters = {}) {
  const conditions = [];
  const values = [];
  if (user.role === 'CLIENT') {
    if (!user.clientId) return [];
    conditions.push('t.client_id = ?');
    values.push(user.clientId);
  } else if (filters.clientId && Number.isInteger(Number(filters.clientId))) {
    conditions.push('t.client_id = ?');
    values.push(Number(filters.clientId));
  }
  if (filters.status && ['PENDING', 'IN_PROGRESS', 'DONE', 'CANCELLED'].includes(filters.status)) {
    conditions.push('t.status = ?');
    values.push(filters.status);
  }
  if (filters.moduleId && Number.isInteger(Number(filters.moduleId))) {
    conditions.push('t.module_id = ?');
    values.push(Number(filters.moduleId));
  }
  if (filters.typeId && Number.isInteger(Number(filters.typeId))) {
    conditions.push('t.type_id = ?');
    values.push(Number(filters.typeId));
  }
  if (/^\d{4}-(0[1-9]|1[0-2])$/.test(String(filters.month || ''))) {
    conditions.push('substr(t.created_at, 1, 7) = ?');
    values.push(filters.month);
  }
  if (filters.search && String(filters.search).trim()) {
    conditions.push('(lower(t.title) LIKE ? OR lower(t.description) LIKE ?)');
    const needle = `%${String(filters.search).trim().toLowerCase()}%`;
    values.push(needle, needle);
  }
  const where = conditions.length ? ` WHERE ${conditions.join(' AND ')}` : '';
  return db.prepare(`${taskSelect}${where} ORDER BY t.pinned DESC, CASE t.status WHEN 'IN_PROGRESS' THEN 0 WHEN 'PENDING' THEN 1 ELSE 2 END, t.created_at DESC`)
    .all(...values)
    .map((task) => hydrateTask(db, task));
}

export function listTasksPage(db, user, filters = {}) {
  const limit = Math.max(6, Math.min(40, Number(filters.limit) || 12));
  const offset = Math.max(0, Number(filters.offset) || 0);
  const all = listTasks(db, user, filters);
  const items = all.slice(offset, offset + limit);
  return { items, nextOffset: offset + items.length, hasMore: offset + items.length < all.length, total: all.length, summary: taskSummary(all) };
}

export function createTask(db, user, payload, requestPhoto = null) {
  const moduleId = Number(payload.moduleId);
  const typeId = Number(payload.typeId);
  const module = db.prepare('SELECT id FROM modules WHERE id = ? AND active = 1').get(moduleId);
  const type = db.prepare('SELECT id FROM task_types WHERE id = ? AND active = 1').get(typeId);
  if (!module || !type) throw new Error('Le module ou le type de demande est indisponible.');
  const title = assertText(payload.title, 'Le titre', 3, 160);
  const description = assertText(payload.description, 'La description', 5, 5000);
  const priority = ['NORMAL', 'IMPORTANTE', 'URGENTE'].includes(payload.priority) ? payload.priority : 'NORMAL';
  const clientId = user.role === 'CLIENT' ? user.clientId : Number(payload.clientId);
  const client = db.prepare('SELECT id FROM clients WHERE id = ? AND active = 1').get(clientId);
  if (!client) throw new Error('Sélectionnez un client actif pour cette demande.');
  if (!canUseModuleForClient(db, clientId, moduleId)) throw new Error('Ce module ne fait pas partie des prestations configurées pour ce client.');
  const allowedKinds = ['INTERVENTION', 'PLANNED', 'REVIEW_RESPONSE'];
  const workKind = user.role === 'ADMIN' && allowedKinds.includes(payload.workKind) ? payload.workKind : 'INTERVENTION';
  const configuredServices = new Set(db.prepare('SELECT service_code FROM client_services WHERE client_id = ?').all(clientId).map((item) => item.service_code));
  const serviceCode = user.role === 'ADMIN' && configuredServices.has(payload.serviceCode) ? payload.serviceCode : null;
  const reviewCount = workKind === 'REVIEW_RESPONSE' ? Math.max(0, Math.min(9999, Math.floor(Number(payload.reviewCount) || 0))) : 0;
  const timestamp = now();
  const result = db.prepare(`INSERT INTO tasks (module_id, created_by, type_id, client_id, title, description, priority, work_kind, service_code, review_count, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`)
    .run(moduleId, user.id, typeId, clientId, title, description, priority, workKind, serviceCode, reviewCount, timestamp, timestamp);
  addHistory(db, result.lastInsertRowid, user.id, 'CREATION', 'Demande créée.');
  addAttachment(db, result.lastInsertRowid, user.id, 'REQUEST', requestPhoto);
  return getTask(db, result.lastInsertRowid);
}

export function updateTask(db, taskId, user, payload) {
  const current = db.prepare('SELECT * FROM tasks WHERE id = ?').get(taskId);
  if (!current) throw new Error('Tâche introuvable.');
  if (user.role === 'CLIENT' && current.client_id !== user.clientId) throw new Error('Vous ne pouvez modifier que les demandes de votre organisation.');
  if (user.role === 'CLIENT' && current.status !== 'PENDING') throw new Error('Une demande ne peut plus être modifiée après sa prise en charge.');
  const title = payload.title === undefined ? current.title : assertText(payload.title, 'Le titre', 3, 160);
  const description = payload.description === undefined ? current.description : assertText(payload.description, 'La description', 5, 5000);
  const priority = payload.priority === undefined ? current.priority : (['NORMAL', 'IMPORTANTE', 'URGENTE'].includes(payload.priority) ? payload.priority : current.priority);
  const allowedKinds = ['INTERVENTION', 'PLANNED', 'REVIEW_RESPONSE'];
  const workKind = user.role === 'ADMIN' && payload.workKind !== undefined && allowedKinds.includes(payload.workKind) ? payload.workKind : current.work_kind;
  const configuredServices = new Set(db.prepare('SELECT service_code FROM client_services WHERE client_id = ?').all(current.client_id).map((item) => item.service_code));
  const serviceCode = user.role === 'ADMIN' && payload.serviceCode !== undefined && configuredServices.has(payload.serviceCode) ? payload.serviceCode : current.service_code;
  const reviewCount = workKind === 'REVIEW_RESPONSE' && user.role === 'ADMIN' && payload.reviewCount !== undefined
    ? Math.max(0, Math.min(9999, Math.floor(Number(payload.reviewCount) || 0)))
    : (workKind === 'REVIEW_RESPONSE' ? current.review_count : 0);
  db.prepare('UPDATE tasks SET title = ?, description = ?, priority = ?, work_kind = ?, service_code = ?, review_count = ?, updated_at = ? WHERE id = ?')
    .run(title, description, priority, workKind, serviceCode, reviewCount, now(), taskId);
  addHistory(db, taskId, user.id, 'MODIFICATION', 'Demande mise à jour.');
  return getTask(db, taskId);
}

export function toggleTaskPin(db, taskId, user) {
  if (user.role !== 'ADMIN') throw new Error('Seul un administrateur peut épingler une tâche.');
  const task = db.prepare('SELECT id, pinned FROM tasks WHERE id = ?').get(taskId);
  if (!task) throw new Error('Tâche introuvable.');
  const pinned = task.pinned ? 0 : 1;
  db.transaction(() => {
    db.prepare('UPDATE tasks SET pinned = ?, updated_at = ? WHERE id = ?').run(pinned, now(), taskId);
    addHistory(db, taskId, user.id, pinned ? 'EPINGLAGE' : 'DES_EPINGLAGE', pinned ? 'Tâche épinglée en haut de la liste.' : 'Tâche retirée des éléments épinglés.');
  })();
  return getTask(db, taskId);
}

export function startTask(db, taskId, user) {
  const task = db.prepare('SELECT * FROM tasks WHERE id = ?').get(taskId);
  if (!task) throw new Error('Tâche introuvable.');
  if (task.status !== 'PENDING') throw new Error('Seule une tâche en attente peut être démarrée.');
  const existing = db.prepare('SELECT task_id FROM task_time_entries WHERE created_by = ? AND ended_at IS NULL').get(user.id);
  if (existing) throw new Error(`La tâche #${existing.task_id} est déjà en cours. Terminez-la avant d'en démarrer une autre.`);
  const client = db.prepare('SELECT id FROM clients WHERE id = ?').get(task.client_id);
  if (!client) throw new Error('Le contrat client associé à cette tâche est introuvable.');
  const timestamp = now();
  const transaction = db.transaction(() => {
    db.prepare('INSERT INTO task_time_entries (task_id, started_at, hourly_rate, created_by) VALUES (?, ?, ?, ?)')
      .run(taskId, timestamp, developerHourlyRate(db), user.id);
    db.prepare('UPDATE tasks SET status = ?, started_at = ?, updated_at = ? WHERE id = ?')
      .run('IN_PROGRESS', timestamp, timestamp, taskId);
    addHistory(db, taskId, user.id, 'DEMARRAGE', 'Suivi du temps démarré.');
  });
  transaction();
  return getTask(db, taskId);
}

export function createCompletedTask(db, user, payload) {
  if (user.role !== 'ADMIN') throw new Error('Seul un administrateur peut enregistrer une tâche déjà réalisée.');
  const completedAt = new Date(String(payload.completedAt || ''));
  if (Number.isNaN(completedAt.getTime()) || completedAt.getTime() > Date.now() + 60000) throw new Error('La date de réalisation est invalide.');
  const durationMinutes = Math.round(Number(payload.durationMinutes));
  if (!Number.isInteger(durationMinutes) || durationMinutes < 1 || durationMinutes > 44640) throw new Error('Le temps passé doit être compris entre 1 minute et 31 jours.');
  const task = createTask(db, user, { ...payload, workKind: payload.workKind || 'INTERVENTION' });
  const completedAtIso = completedAt.toISOString();
  const startedAtIso = new Date(completedAt.getTime() - durationMinutes * 60000).toISOString();
  const save = db.transaction(() => {
    db.prepare('INSERT INTO task_time_entries (task_id, started_at, ended_at, duration_seconds, hourly_rate, created_by) VALUES (?, ?, ?, ?, ?, ?)')
      .run(task.id, startedAtIso, completedAtIso, durationMinutes * 60, developerHourlyRate(db), user.id);
    db.prepare('UPDATE tasks SET status = ?, started_at = ?, completed_at = ?, created_at = ?, updated_at = ? WHERE id = ?')
      .run('DONE', startedAtIso, completedAtIso, completedAtIso, completedAtIso, task.id);
    addHistory(db, task.id, user.id, 'SAISIE_RETROSPECTIVE', `Tâche réalisée saisie avec ${durationMinutes} minutes.`);
  });
  save();
  return getTask(db, task.id);
}

export function completeTask(db, taskId, user, resolutionPhoto = null) {
  const task = db.prepare('SELECT * FROM tasks WHERE id = ?').get(taskId);
  if (!task) throw new Error('Tâche introuvable.');
  if (task.status !== 'IN_PROGRESS') throw new Error('Seule une tâche en cours peut être terminée.');
  const entry = db.prepare('SELECT * FROM task_time_entries WHERE task_id = ? AND ended_at IS NULL').get(taskId);
  if (!entry) throw new Error('Aucun suivi de temps actif n’a été trouvé pour cette tâche.');
  const timestamp = now();
  const duration = durationBetween(entry.started_at, timestamp);
  const transaction = db.transaction(() => {
    db.prepare('UPDATE task_time_entries SET ended_at = ?, duration_seconds = ? WHERE id = ?').run(timestamp, duration, entry.id);
    db.prepare('UPDATE tasks SET status = ?, completed_at = ?, updated_at = ? WHERE id = ?')
      .run('DONE', timestamp, timestamp, taskId);
    addHistory(db, taskId, user.id, 'CLOTURE', `Tâche terminée après ${duration} secondes.`);
    addAttachment(db, taskId, user.id, 'RESOLUTION', resolutionPhoto);
  });
  transaction();
  return getTask(db, taskId);
}

export function listTimeEntries(db, taskId) {
  const client = db.prepare('SELECT c.discount_percent AS discountPercent FROM tasks t JOIN clients c ON c.id = t.client_id WHERE t.id = ?').get(taskId);
  const hourlyRate = clientHourlyRate(db, client?.discountPercent);
  return db.prepare(`SELECT e.id, e.started_at AS startedAt, e.ended_at AS endedAt,
      e.duration_seconds AS durationSeconds, e.hourly_rate AS hourlyRate,
      u.display_name AS recordedBy
    FROM task_time_entries e JOIN users u ON u.id = e.created_by
    WHERE e.task_id = ? ORDER BY e.started_at DESC, e.id DESC`)
    .all(taskId)
    .map((entry) => ({
      ...entry,
      hourlyRate,
      durationSeconds: entry.durationSeconds ?? durationBetween(entry.startedAt),
      durationLabel: durationLabel(entry.durationSeconds ?? durationBetween(entry.startedAt)),
      cost: Math.round(((entry.durationSeconds ?? durationBetween(entry.startedAt)) / 3600 * hourlyRate) * 100) / 100,
      editable: Boolean(entry.endedAt),
    }));
}

export function updateTimeEntry(db, taskId, entryId, user, payload) {
  const entry = db.prepare('SELECT * FROM task_time_entries WHERE id = ? AND task_id = ?').get(entryId, taskId);
  if (!entry) throw new Error('Saisie de temps introuvable.');
  if (!entry.ended_at) throw new Error('Terminez d’abord le chronomètre actif avant de modifier sa durée.');
  const durationSeconds = Math.round(Number(payload.durationMinutes) * 60);
  if (!Number.isInteger(durationSeconds) || durationSeconds < 60 || durationSeconds > 31 * 24 * 3600) {
    throw new Error('La durée doit être comprise entre 1 minute et 31 jours.');
  }
  const transaction = db.transaction(() => {
    db.prepare('UPDATE task_time_entries SET duration_seconds = ? WHERE id = ?').run(durationSeconds, entry.id);
    db.prepare('UPDATE tasks SET updated_at = ? WHERE id = ?').run(now(), taskId);
    addHistory(db, taskId, user.id, 'AJUSTEMENT_TEMPS', `Temps ajusté à ${durationLabel(durationSeconds)}.`);
  });
  transaction();
  return { ...getTask(db, taskId), timeEntries: listTimeEntries(db, taskId) };
}

export function getHistory(db, taskId) {
  return db.prepare(`SELECT h.action, h.detail, h.created_at AS createdAt, u.display_name AS actor
    FROM task_history h JOIN users u ON u.id = h.actor_id WHERE h.task_id = ? ORDER BY h.created_at DESC, h.id DESC`).all(taskId);
}

export function getAttachment(db, attachmentId) {
  return db.prepare(`SELECT a.*, t.client_id AS clientId
    FROM task_attachments a JOIN tasks t ON t.id = a.task_id WHERE a.id = ?`).get(attachmentId);
}

export function canAccessTask(task, user) {
  return Boolean(task) && (user.role === 'ADMIN' || task.client?.id === user.clientId);
}

function monthKey(date) {
  return date.toISOString().slice(0, 7);
}

function monthStart(date) {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1));
}

function addMonths(date, count) {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + count, 1));
}

function addDays(date, count) {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate() + count));
}

function contractMonthCount(startDate, endDate) {
  return (endDate.getUTCFullYear() - startDate.getUTCFullYear()) * 12 + endDate.getUTCMonth() - startDate.getUTCMonth() + 1;
}

function weekStart(date) {
  const midnight = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), date.getUTCDate()));
  return addDays(midnight, -((midnight.getUTCDay() + 6) % 7));
}

function consumptionForPeriod(db, clientId, from, to = null, hourlyRate = developerHourlyRate(db)) {
  const entries = db.prepare(`SELECT e.started_at, e.ended_at, e.duration_seconds, e.hourly_rate
    FROM task_time_entries e JOIN tasks t ON t.id = e.task_id
    WHERE t.client_id = ?`).all(clientId);
  const fromTime = from.getTime();
  const toTime = to?.getTime() ?? Date.now();
  const rate = Number(hourlyRate || 0);
  return Math.round(entries.reduce((total, entry) => {
    const startedAt = new Date(entry.started_at).getTime();
    const endedAt = entry.ended_at ? new Date(entry.ended_at).getTime() : Date.now();
    if (Number.isNaN(startedAt) || Number.isNaN(endedAt) || endedAt <= fromTime || startedAt >= toTime) return total;
    const actualDuration = Math.max(1, endedAt - startedAt);
    const recordedDuration = entry.duration_seconds ?? Math.floor(actualDuration / 1000);
    const overlap = Math.max(0, Math.min(endedAt, toTime) - Math.max(startedAt, fromTime));
    return total + (recordedDuration * (overlap / actualDuration) / 3600 * rate);
  }, 0) * 100) / 100;
}

function money(value) {
  return Math.round(value * 100) / 100;
}

function activityForPeriod(db, clientId, from, to) {
  const result = db.prepare(`SELECT
      COUNT(*) AS task_count,
      SUM(CASE WHEN work_kind = 'INTERVENTION' AND status = 'DONE' THEN 1 ELSE 0 END) AS intervention_count,
      SUM(CASE WHEN work_kind = 'PLANNED' THEN 1 ELSE 0 END) AS planned_count,
      SUM(CASE WHEN work_kind = 'REVIEW_RESPONSE' AND status = 'DONE' THEN review_count ELSE 0 END) AS review_count
    FROM tasks
    WHERE client_id = ? AND status != 'CANCELLED' AND created_at >= ? AND created_at < ?`)
    .get(clientId, from.toISOString(), to.toISOString());
  const serviceRows = db.prepare(`SELECT service_code, COUNT(*) AS task_count,
      SUM(CASE WHEN work_kind = 'REVIEW_RESPONSE' AND status = 'DONE' THEN review_count ELSE 0 END) AS review_count
    FROM tasks
    WHERE client_id = ? AND status != 'CANCELLED' AND created_at >= ? AND created_at < ? AND service_code IS NOT NULL
    GROUP BY service_code`)
    .all(clientId, from.toISOString(), to.toISOString());
  return {
    interventions: Number(result?.intervention_count || 0),
    tasks: Number(result?.task_count || 0),
    planned: Number(result?.planned_count || 0),
    reviews: Number(result?.review_count || 0),
    services: Object.fromEntries(serviceRows.map((row) => [row.service_code, { tasks: Number(row.task_count || 0), reviews: Number(row.review_count || 0) }])),
  };
}

export function getClientFinancials(db, clientId, { includeActivity = true, at = new Date() } = {}) {
  const client = db.prepare('SELECT * FROM clients WHERE id = ?').get(clientId);
  if (!client) return null;
  const start = client.contract_started_at ? new Date(client.contract_started_at) : null;
  const storedEnd = client.contract_ends_at ? new Date(client.contract_ends_at) : null;
  const mode = client.billing_mode || 'UNCONFIGURED';
  const discountedClientRate = clientHourlyRate(db, client.discount_percent);
  const storedMonths = db.prepare('SELECT month_key, amount FROM client_contract_months WHERE client_id = ? ORDER BY month_key').all(client.id);
  const services = db.prepare('SELECT service_code AS code FROM client_services WHERE client_id = ? ORDER BY service_code').all(client.id).map((service) => service.code);
  const revision = createHash('sha256').update(JSON.stringify([
    mode, client.contract_started_at, client.contract_ends_at, client.budget_initial,
    client.contract_duration_months, client.monthly_amount, client.discount_percent, storedMonths, services,
  ])).digest('hex');
  const base = {
    clientId: client.id,
    clientName: client.name,
    mode,
    contractStartedAt: client.contract_started_at,
    contractEndsAt: client.contract_ends_at,
    durationMonths: client.contract_duration_months,
    developerHourlyRate: developerHourlyRate(db),
    discountPercent: Number(client.discount_percent || 0),
    clientHourlyRate: discountedClientRate,
    budgetInitial: client.budget_initial,
    monthlyAmount: client.monthly_amount,
    revision,
    hasMonthlySchedule: mode === 'PACKAGE' && storedMonths.length > 0,
    configured: false,
    monthly: [],
    current: { revenue: 0, cost: 0, margin: 0, status: 'NEUTRAL' },
    totals: { revenue: 0, paidToDate: 0, cost: 0, margin: 0 },
    consumption: { total: 0, month: 0, week: 0, day: 0, percentage: 0 },
    alert: null,
    services,
  };
  const validStart = start && !Number.isNaN(start.getTime());
  const legacyDuration = mode === 'PACKAGE' || mode === 'ANNUAL_VARIABLE' ? Number(client.contract_duration_months) : mode === 'ANNUAL_FIXED' ? 12 : 0;
  const contractEnd = storedEnd && !Number.isNaN(storedEnd.getTime())
    ? storedEnd
    : validStart && legacyDuration > 0 ? new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + legacyDuration, 0)) : null;
  const durationMonths = validStart && contractEnd && contractEnd >= start ? contractMonthCount(start, contractEnd) : 0;
  if (!validStart || !contractEnd || !durationMonths || durationMonths < 1) return base;
  const variableAmounts = new Map(storedMonths.map((item) => [item.month_key, item.amount]));
  const startOfContract = monthStart(start);
  const totalPackage = Number(client.budget_initial || 0);
  const totalPackageCents = Math.round(totalPackage * 100);
  const baseMonthlyCents = durationMonths > 1
    ? Math.min(Math.round(totalPackageCents / durationMonths), Math.floor(totalPackageCents / (durationMonths - 1)))
    : totalPackageCents;
  const fixedMonthly = Number(client.monthly_amount || 0);
  const now = at;
  const currentMonth = monthStart(now);
  const contractEndExclusive = addDays(contractEnd, 1);
  // Extensions snapshot the existing allocation, so a new price never changes past months.
  const automaticBudget = mode === 'PACKAGE' && !base.hasMonthlySchedule;
  const monthly = Array.from({ length: durationMonths }, (_, index) => {
    const periodStart = addMonths(startOfContract, index);
    const periodEnd = addMonths(periodStart, 1);
    const key = monthKey(periodStart);
    let revenue = 0;
    if (automaticBudget) {
      const cents = index === durationMonths - 1
        ? totalPackageCents - baseMonthlyCents * index
        : baseMonthlyCents;
      revenue = cents / 100;
    }
    if (!automaticBudget && mode === 'ANNUAL_FIXED') revenue = fixedMonthly;
    if (!automaticBudget && (mode === 'ANNUAL_VARIABLE' || mode === 'PACKAGE')) revenue = Number(variableAmounts.get(key) || 0);
    const effectiveStart = new Date(Math.max(start.getTime(), periodStart.getTime()));
    const effectiveEnd = new Date(Math.min(periodEnd.getTime(), contractEndExclusive.getTime(), now.getTime()));
    const cost = effectiveEnd > effectiveStart ? consumptionForPeriod(db, client.id, effectiveStart, effectiveEnd, discountedClientRate) : 0;
    const margin = money(revenue - cost);
    return { key, startsAt: periodStart.toISOString(), endsAt: periodEnd.toISOString(), revenue: money(revenue), cost, margin, status: margin < -0.005 ? 'LOSS' : margin > 0.005 ? 'PROFIT' : 'NEUTRAL', current: key === monthKey(currentMonth), ...(includeActivity ? { activity: activityForPeriod(db, client.id, periodStart, periodEnd) } : {}) };
  });
  const current = monthly.find((item) => item.current) || { revenue: 0, cost: consumptionForPeriod(db, client.id, currentMonth, now, discountedClientRate), margin: 0, status: 'NEUTRAL', ...(includeActivity ? { activity: activityForPeriod(db, client.id, currentMonth, addMonths(currentMonth, 1)) } : {}) };
  current.margin = money(current.revenue - current.cost);
  current.status = current.margin < -0.005 ? 'LOSS' : current.margin > 0.005 ? 'PROFIT' : 'NEUTRAL';
  const consumptionEnd = new Date(Math.min(now.getTime(), contractEndExclusive.getTime()));
  const currentDay = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate()));
  const consumption = {
    total: consumptionEnd > start ? consumptionForPeriod(db, client.id, start, consumptionEnd, discountedClientRate) : 0,
    month: consumptionEnd > currentMonth ? consumptionForPeriod(db, client.id, new Date(Math.max(start.getTime(), currentMonth.getTime())), consumptionEnd, discountedClientRate) : 0,
    week: consumptionEnd > weekStart(now) ? consumptionForPeriod(db, client.id, new Date(Math.max(start.getTime(), weekStart(now).getTime())), consumptionEnd, discountedClientRate) : 0,
    day: consumptionEnd > currentDay ? consumptionForPeriod(db, client.id, new Date(Math.max(start.getTime(), currentDay.getTime())), consumptionEnd, discountedClientRate) : 0,
  };
  const totals = {
    revenue: money(monthly.reduce((sum, item) => sum + item.revenue, 0)),
    paidToDate: money(monthly.filter((item) => new Date(item.startsAt).getTime() <= now.getTime()).reduce((sum, item) => sum + item.revenue, 0)),
    cost: consumption.total,
    margin: 0,
  };
  totals.margin = money(totals.revenue - totals.cost);
  consumption.percentage = totals.revenue > 0 ? money(Math.min(100, consumption.total / totals.revenue * 100)) : 0;
  const remainingDays = Math.ceil((contractEndExclusive.getTime() - now.getTime()) / 86400000);
  const alert = remainingDays < 0 ? { level: 'EXPIRED', message: 'Le contrat est arrivé à son terme.' } : remainingDays <= 30 ? { level: 'WARNING', message: `Le contrat se termine dans ${remainingDays} jour${remainingDays > 1 ? 's' : ''}.` } : null;
  return { ...base, configured: true, contractEndsAt: contractEnd.toISOString(), endsAt: contractEnd.toISOString(), durationMonths, monthly, current, totals, consumption, alert };
}

export function getDashboard(db, user, filters = {}) {
  const tasks = listTasks(db, user, filters);
  const durationSeconds = tasks.reduce((sum, task) => sum + task.durationSeconds, 0);
  const cost = Math.round(tasks.reduce((sum, task) => sum + task.cost, 0) * 100) / 100;
  const base = {
    stats: {
      pending: tasks.filter((task) => task.status === 'PENDING').length,
      inProgress: tasks.filter((task) => task.status === 'IN_PROGRESS').length,
      done: tasks.filter((task) => task.status === 'DONE').length,
      total: tasks.length,
      durationSeconds,
      durationLabel: durationLabel(durationSeconds),
      cost,
    },
    recentTasks: tasks.slice(0, 5),
  };
  const clientId = user.role === 'CLIENT' ? user.clientId : Number(filters.clientId);
  const financial = Number.isInteger(clientId) && clientId > 0 ? getClientFinancials(db, clientId) : null;
  if (user.role === 'CLIENT') {
    const contract = financial ? {
      configured: financial.configured,
      mode: financial.mode,
      contractStartedAt: financial.contractStartedAt,
      endsAt: financial.endsAt,
      durationMonths: financial.durationMonths,
      totalAmount: financial.totals.revenue,
      standardHourlyRate: financial.developerHourlyRate,
      discountPercent: financial.discountPercent,
      clientHourlyRate: financial.clientHourlyRate,
      remaining: money(financial.totals.revenue - financial.consumption.total),
      consumption: { total: financial.consumption.total, month: financial.consumption.month,
        percentage: financial.totals.revenue > 0 ? money(financial.consumption.total / financial.totals.revenue * 100) : 0 },
      current: { key: financial.current?.key || null, amount: financial.current?.revenue || 0 },
      alert: financial.alert,
      services: financial.services,
    } : null;
    const currentMonth = monthStart(new Date());
    return { ...base, contract, activity: activityForPeriod(db, user.clientId, currentMonth, addMonths(currentMonth, 1)) };
  }
  return { ...base, financial };
}
import { canUseModuleForClient } from './client-module-catalog.js';
import { clientHourlyRate, developerHourlyRate } from './app-settings.js';
import { createHash } from 'node:crypto';
