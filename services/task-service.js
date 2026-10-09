const now = () => new Date().toISOString();

export function formatDuration(seconds) {
  const total = Math.max(0, Math.round(Number(seconds) || 0));
  const hours = Math.floor(total / 3600);
  const minutes = Math.floor((total % 3600) / 60);
  const remaining = total % 60;
  if (hours) return `${hours} h ${String(minutes).padStart(2, '0')}`;
  if (minutes) return `${minutes} min`;
  return `${remaining} s`;
}

const taskSelect = `
  SELECT t.*, m.name AS module_name, ty.name AS type_name,
         u.display_name AS creator_name, u.role AS creator_role,
         COALESCE(SUM(CASE WHEN te.ended_at IS NOT NULL THEN te.duration_seconds ELSE 0 END), 0) AS recorded_seconds,
         MAX(CASE WHEN te.ended_at IS NULL THEN te.started_at END) AS active_started_at,
         MAX(CASE WHEN te.ended_at IS NULL THEN te.hourly_rate END) AS active_hourly_rate,
         COALESCE(SUM(CASE WHEN te.ended_at IS NOT NULL THEN te.duration_seconds * te.hourly_rate ELSE 0 END), 0) AS recorded_cost
  FROM tasks t
  JOIN modules m ON m.id = t.module_id
  JOIN task_types ty ON ty.id = t.type_id
  JOIN users u ON u.id = t.created_by
  LEFT JOIN task_time_entries te ON te.task_id = t.id
`;

function hydrateTask(row) {
  if (!row) return null;
  const activeSeconds = row.active_started_at ? Math.max(0, Math.floor((Date.now() - new Date(row.active_started_at).getTime()) / 1000)) : 0;
  const durationSeconds = Number(row.recorded_seconds) + activeSeconds;
  const cost = Number(row.recorded_cost) + activeSeconds * Number(row.active_hourly_rate || 0);
  return {
    id: row.id, title: row.title, description: row.description, priority: row.priority, status: row.status,
    createdAt: row.created_at, updatedAt: row.updated_at, startedAt: row.started_at, completedAt: row.completed_at,
    module: { id: row.module_id, name: row.module_name }, type: { id: row.type_id, name: row.type_name },
    creator: { id: row.created_by, name: row.creator_name, role: row.creator_role },
    durationSeconds, durationLabel: formatDuration(durationSeconds), cost: Number(cost.toFixed(2)),
    activeStartedAt: row.active_started_at || null,
  };
}

export function getTask(db, id) {
  const row = db.prepare(`${taskSelect} WHERE t.id = ? GROUP BY t.id`).get(id);
  return hydrateTask(row);
}

export function listTasks(db, user, filters = {}) {
  const where = [];
  const values = [];
  if (user.role === 'CLIENT') { where.push('t.created_by = ?'); values.push(user.id); }
  if (filters.status) { where.push('t.status = ?'); values.push(filters.status); }
  if (filters.moduleId) { where.push('t.module_id = ?'); values.push(Number(filters.moduleId)); }
  if (filters.typeId) { where.push('t.type_id = ?'); values.push(Number(filters.typeId)); }
  if (filters.creatorId && user.role === 'ADMIN') { where.push('t.created_by = ?'); values.push(Number(filters.creatorId)); }
  if (filters.search) { where.push('(t.title LIKE ? OR t.description LIKE ?)'); values.push(`%${filters.search}%`, `%${filters.search}%`); }
  const statement = `${taskSelect} ${where.length ? `WHERE ${where.join(' AND ')}` : ''} GROUP BY t.id ORDER BY CASE t.status WHEN 'IN_PROGRESS' THEN 0 WHEN 'PENDING' THEN 1 ELSE 2 END, t.created_at DESC`;
  return db.prepare(statement).all(...values).map(hydrateTask);
}

function history(db, taskId, actorId, action, detail = null) {
  db.prepare('INSERT INTO task_history (task_id, actor_id, action, detail, created_at) VALUES (?, ?, ?, ?, ?)').run(taskId, actorId, action, detail, now());
}

export function createTask(db, user, input) {
  const title = String(input.title || '').trim();
  const description = String(input.description || '').trim();
  const priority = ['NORMAL', 'IMPORTANTE', 'URGENTE'].includes(input.priority) ? input.priority : 'NORMAL';
  const module = db.prepare('SELECT id FROM modules WHERE id = ? AND active = 1').get(Number(input.moduleId));
  const type = db.prepare('SELECT id FROM task_types WHERE id = ? AND active = 1').get(Number(input.typeId));
  if (!module || !type) throw new Error('Le module ou le type sélectionné n’est plus disponible.');
  if (title.length < 3 || title.length > 160 || description.length < 5 || description.length > 5000) throw new Error('Le titre ou la description n’est pas valide.');
  const createdAt = now();
  const result = db.prepare(`INSERT INTO tasks (module_id, created_by, type_id, title, description, priority, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)`).run(module.id, user.id, type.id, title, description, priority, createdAt, createdAt);
  history(db, result.lastInsertRowid, user.id, 'CREATED', 'Tâche créée.');
  return getTask(db, result.lastInsertRowid);
}

export function updateTask(db, taskId, user, input) {
  const task = getTask(db, taskId);
  if (!task) throw new Error('Tâche introuvable.');
  if (user.role === 'CLIENT' && (task.creator.id !== user.id || task.status !== 'PENDING')) throw new Error('Cette tâche ne peut plus être modifiée.');
  const title = String(input.title || task.title).trim();
  const description = String(input.description || task.description).trim();
  const priority = ['NORMAL', 'IMPORTANTE', 'URGENTE'].includes(input.priority) ? input.priority : task.priority;
  if (title.length < 3 || title.length > 160 || description.length < 5 || description.length > 5000) throw new Error('Le titre ou la description n’est pas valide.');
  db.prepare('UPDATE tasks SET title = ?, description = ?, priority = ?, updated_at = ? WHERE id = ?').run(title, description, priority, now(), taskId);
  history(db, taskId, user.id, 'UPDATED', 'Tâche modifiée.');
  return getTask(db, taskId);
}

export function startTask(db, taskId, admin) {
  const task = getTask(db, taskId);
  if (!task) throw new Error('Tâche introuvable.');
  if (task.status !== 'PENDING') throw new Error('Seule une tâche en attente peut être prise en charge.');
  const active = db.prepare('SELECT task_id FROM task_time_entries WHERE created_by = ? AND ended_at IS NULL').get(admin.id);
  if (active) throw new Error(`Tâche #${active.task_id} déjà en cours. Terminez-la avant d’en démarrer une nouvelle.`);
  const rate = Number(db.prepare('SELECT hourly_rate FROM project_settings WHERE id = 1').get().hourly_rate);
  const startedAt = now();
  const transaction = db.transaction(() => {
    db.prepare('UPDATE tasks SET status = ?, started_at = ?, updated_at = ? WHERE id = ?').run('IN_PROGRESS', startedAt, startedAt, taskId);
    db.prepare('INSERT INTO task_time_entries (task_id, started_at, hourly_rate, created_by) VALUES (?, ?, ?, ?)').run(taskId, startedAt, rate, admin.id);
    history(db, taskId, admin.id, 'STARTED', 'Tâche prise en charge.');
  });
  transaction();
  return getTask(db, taskId);
}

export function completeTask(db, taskId, admin) {
  const task = getTask(db, taskId);
  if (!task) throw new Error('Tâche introuvable.');
  if (task.status !== 'IN_PROGRESS') throw new Error('Seule une tâche en cours peut être terminée.');
  const entry = db.prepare('SELECT * FROM task_time_entries WHERE task_id = ? AND created_by = ? AND ended_at IS NULL').get(taskId, admin.id);
  if (!entry) throw new Error('Aucune session de travail active n’a été trouvée pour cette tâche.');
  const endedAt = now();
  const duration = Math.max(0, Math.floor((new Date(endedAt).getTime() - new Date(entry.started_at).getTime()) / 1000));
  const transaction = db.transaction(() => {
    db.prepare('UPDATE task_time_entries SET ended_at = ?, duration_seconds = ? WHERE id = ?').run(endedAt, duration, entry.id);
    db.prepare('UPDATE tasks SET status = ?, completed_at = ?, updated_at = ? WHERE id = ?').run('DONE', endedAt, endedAt, taskId);
    history(db, taskId, admin.id, 'COMPLETED', `Tâche terminée : ${formatDuration(duration)} enregistrées.`);
  });
  transaction();
  return getTask(db, taskId);
}

export function getHistory(db, taskId) {
  return db.prepare(`SELECT h.*, u.display_name AS actor_name FROM task_history h JOIN users u ON u.id = h.actor_id
    WHERE h.task_id = ? ORDER BY h.created_at ASC, h.id ASC`).all(taskId).map((row) => ({ id: row.id, action: row.action, detail: row.detail, createdAt: row.created_at, actor: row.actor_name }));
}

export function getDashboard(db, user) {
  const tasks = listTasks(db, user, {});
  const stats = { pending: 0, inProgress: 0, done: 0, durationSeconds: 0, cost: 0, total: tasks.length };
  for (const task of tasks) {
    if (task.status === 'PENDING') stats.pending++;
    if (task.status === 'IN_PROGRESS') stats.inProgress++;
    if (task.status === 'DONE') stats.done++;
    stats.durationSeconds += task.durationSeconds;
    stats.cost += task.cost;
  }
  const settings = db.prepare('SELECT budget_initial AS budgetInitial, hourly_rate AS hourlyRate FROM project_settings WHERE id = 1').get();
  return { stats: { ...stats, durationLabel: formatDuration(stats.durationSeconds), cost: Number(stats.cost.toFixed(2)) }, settings: { ...settings, budgetConsumed: Number(stats.cost.toFixed(2)), budgetRemaining: Number((settings.budgetInitial - stats.cost).toFixed(2)) }, recentTasks: tasks.slice(0, 6) };
}
