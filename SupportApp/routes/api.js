import express from 'express';
import bcrypt from 'bcryptjs';
import fs from 'node:fs';
import { issueCsrfToken, requireAuth, requireCsrf, requireRole } from '../middleware/auth.js';
import { optionalImage, removeUploadedFile, uploadFilePath } from '../middleware/uploads.js';
import { canAccessTask, completeTask, createCompletedTask, createTask, getAttachment, getClientFinancials, getDashboard, getHistory, getTask, listTasks, listTasksPage, listTimeEntries, startTask, toggleTaskPin, updateTask, updateTimeEntry } from '../services/task-service.js';
import { CLIENT_SERVICE_CODES, ensureContractModules, listModulesForClient } from '../services/client-module-catalog.js';
import { getAppSettings, presentAppSettings } from '../services/app-settings.js';
import { cancelQuickQuote, convertQuickQuote, createQuickQuote, listQuickQuotes } from '../services/quote-service.js';
import { extendClientContract } from '../services/contract-service.js';
import { getGlobalOverview } from '../services/overview-service.js';

export function createApiRouter(db, loginLimiter) {
  const router = express.Router();
  const SERVICE_CODES = CLIENT_SERVICE_CODES;
  const respond = (res, data, message = null) => res.json({ success: true, ...(message ? { message } : {}), data });
  const failure = (res, status, error) => res.status(status).json({ success: false, message: error.message || 'Une erreur est survenue.' });
  const clientAccount = (clientId) => db.prepare(`SELECT id, username, last_login_at AS lastLoginAt
    FROM users WHERE client_id = ? AND role = 'CLIENT' LIMIT 1`).get(clientId) || null;
  const clientServices = (clientId) => db.prepare('SELECT service_code AS code FROM client_services WHERE client_id = ? ORDER BY service_code').all(clientId).map((service) => service.code);
  const presentClient = (client) => client && ({ id: client.id, name: client.name, primaryColor: client.primary_color, active: client.active, billingMode: client.billing_mode, contractStartedAt: client.contract_started_at, contractEndsAt: client.contract_ends_at, budgetInitial: client.budget_initial, discountPercent: Number(client.discount_percent || 0), hasLogo: Boolean(client.logo_filename), logoUrl: client.logo_filename ? `/api/clients/${client.id}/logo` : null, services: clientServices(client.id), account: clientAccount(client.id) });
  const presentUser = (user) => ({ id: user.id, username: user.username, name: user.display_name ?? user.name, role: user.role, clientId: user.client_id ?? user.clientId ?? null, client: presentClient(db.prepare('SELECT * FROM clients WHERE id = ?').get(user.client_id ?? user.clientId ?? null)) });
  const parseColor = (value) => {
    const color = String(value || '').trim();
    if (!/^#[0-9a-fA-F]{6}$/.test(color)) throw new Error('La couleur principale doit être au format #RRGGBB.');
    return color.toLowerCase();
  };
  const normalizeUsername = (value) => {
    const username = String(value || '').trim().toLowerCase();
    if (username.length < 3 || username.length > 160) throw new Error('L’identifiant doit contenir entre 3 et 160 caractères.');
    return username;
  };
  const validatePassword = (value) => {
    const password = String(value || '');
    if (password.length < 8 || password.length > 200) throw new Error('Le mot de passe doit contenir entre 8 et 200 caractères.');
    return password;
  };
  const parseMoney = (value, label) => {
    const amount = Number(value);
    if (!Number.isFinite(amount) || amount < 0) throw new Error(`${label} doit être un montant positif.`);
    return Math.round(amount * 100) / 100;
  };
  const parseContractStart = (value) => {
    const text = String(value || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(text)) throw new Error('La date de début de contrat est obligatoire.');
    const date = new Date(`${text}T00:00:00.000Z`);
    if (Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== text) throw new Error('La date de début de contrat est invalide.');
    return date.toISOString();
  };
  const contractMonthCount = (startDate, endDate) => (endDate.getUTCFullYear() - startDate.getUTCFullYear()) * 12 + endDate.getUTCMonth() - startDate.getUTCMonth() + 1;
  const legacyContractEnd = (startDate, durationMonths) => new Date(Date.UTC(startDate.getUTCFullYear(), startDate.getUTCMonth() + durationMonths, 0)).toISOString();
  const parseContractEnd = (value, startDate) => {
    const text = String(value || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(text)) throw new Error('La date de fin de contrat est obligatoire.');
    const date = new Date(`${text}T00:00:00.000Z`);
    if (Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== text || date < startDate) throw new Error('La date de fin de contrat est invalide.');
    if (contractMonthCount(startDate, date) > 60) throw new Error('Un contrat ne peut pas dépasser 60 mois.');
    return date.toISOString();
  };
  const parseServices = (value) => {
    const services = Array.isArray(value) ? value : [];
    const unique = [...new Set(services.map((service) => String(service || '').trim()).filter(Boolean))];
    if (unique.some((service) => !SERVICE_CODES.has(service))) throw new Error('Une prestation de contrat est invalide.');
    return unique;
  };
  const parseContract = (payload) => {
    const mode = String(payload.billingMode || '').trim();
    if (!['PACKAGE', 'ANNUAL_FIXED', 'ANNUAL_VARIABLE'].includes(mode)) throw new Error('Choisissez un type de contrat.');
    const startsAt = parseContractStart(payload.contractStartedAt);
    const startDate = new Date(startsAt);
    const discountPercent = Number(payload.discountPercent ?? 0);
    if (!Number.isFinite(discountPercent) || discountPercent < 0 || discountPercent > 100) throw new Error('La réduction commerciale doit être comprise entre 0 et 100 %.');
    const services = parseServices(payload.services);
    if (payload.contractEndsAt) {
      const endsAt = parseContractEnd(payload.contractEndsAt, startDate);
      const durationMonths = contractMonthCount(startDate, new Date(endsAt));
      return { mode: 'PACKAGE', startsAt, endsAt, discountPercent, durationMonths, budgetInitial: parseMoney(payload.totalAmount, 'Le budget total HT'), monthlyAmount: null, monthlyAmounts: [], services };
    }
    if (mode === 'PACKAGE') {
      const durationMonths = Number(payload.durationMonths);
      if (!Number.isInteger(durationMonths) || durationMonths < 1 || durationMonths > 60) throw new Error('La durée du forfait doit être comprise entre 1 et 60 mois.');
      return { mode, startsAt, endsAt: legacyContractEnd(startDate, durationMonths), discountPercent, durationMonths, budgetInitial: parseMoney(payload.totalAmount, 'Le montant du forfait'), monthlyAmount: null, monthlyAmounts: [], services };
    }
    if (mode === 'ANNUAL_FIXED') {
      const monthlyAmount = parseMoney(payload.monthlyAmount, 'Le montant mensuel');
      return { mode, startsAt, endsAt: legacyContractEnd(startDate, 12), discountPercent, durationMonths: 12, budgetInitial: Math.round(monthlyAmount * 12 * 100) / 100, monthlyAmount, monthlyAmounts: [], services };
    }
    let values;
    try { values = typeof payload.monthlyAmounts === 'string' ? JSON.parse(payload.monthlyAmounts) : payload.monthlyAmounts; } catch { throw new Error('La répartition mensuelle est invalide.'); }
    if (!Array.isArray(values)) throw new Error('Renseignez les montants des 12 mois.');
    const durationMonths = Number(payload.durationMonths || 12);
    if (!Number.isInteger(durationMonths) || durationMonths < 12 || durationMonths > 60) throw new Error('La durée du contrat variable doit être comprise entre 12 et 60 mois.');
    const expected = Array.from({ length: durationMonths }, (_, index) => {
      const date = new Date(Date.UTC(startDate.getUTCFullYear(), startDate.getUTCMonth() + index, 1));
      return date.toISOString().slice(0, 7);
    });
    const byMonth = new Map(values.map((item) => [String(item.monthKey || ''), parseMoney(item.amount, 'Le montant mensuel')]));
    if (expected.some((key) => !byMonth.has(key))) throw new Error('Renseignez les montants des 12 mois du contrat annuel.');
    const monthlyAmounts = expected.map((monthKey) => ({ monthKey, amount: byMonth.get(monthKey) }));
    return { mode, startsAt, endsAt: legacyContractEnd(startDate, durationMonths), discountPercent, durationMonths, budgetInitial: Math.round(monthlyAmounts.reduce((sum, item) => sum + item.amount, 0) * 100) / 100, monthlyAmount: null, monthlyAmounts, services };
  };

  router.use((req, res, next) => {
    if (req.path.startsWith('/auth/')) return next();
    const user = req.session.user;
    if (!user || user.role !== 'CLIENT') return next();
    const client = db.prepare('SELECT active FROM clients WHERE id = ?').get(user.clientId);
    if (client?.active) return next();
    req.session.destroy(() => res.status(403).json({ success: false, message: 'Cet espace client est désactivé.' }));
  });

  router.get('/auth/csrf', (req, res) => respond(res, { csrfToken: issueCsrfToken(req) }));
  router.get('/public-settings', (_req, res) => {
    const settings = presentAppSettings(getAppSettings(db));
    respond(res, { ...settings, logoUrl: settings?.logoUrl ? '/api/public-settings/logo' : null });
  });
  router.get('/public-settings/logo', (_req, res) => {
    const settings = getAppSettings(db);
    if (!settings?.logo_filename) return res.status(404).end();
    const file = uploadFilePath(settings.logo_filename);
    if (!fs.existsSync(file)) return res.status(404).end();
    res.type(settings.logo_mime_type).sendFile(file);
  });
  router.post('/auth/login', loginLimiter, requireCsrf, async (req, res) => {
    const username = String(req.body.username || '').trim().toLowerCase();
    const user = db.prepare('SELECT u.*, c.active AS client_active FROM users u LEFT JOIN clients c ON c.id = u.client_id WHERE lower(u.username) = ?').get(username);
    if (!user || !(await bcrypt.compare(String(req.body.password || ''), user.password_hash))) return res.status(401).json({ success: false, message: 'Identifiants incorrects.' });
    if (user.role === 'CLIENT' && !user.client_active) return res.status(403).json({ success: false, message: 'Cet espace client est désactivé.' });
    db.prepare('UPDATE users SET last_login_at = ? WHERE id = ?').run(new Date().toISOString(), user.id);
    req.session.regenerate((error) => {
      if (error) return failure(res, 500, error);
      req.session.user = { id: user.id, username: user.username, name: user.display_name, role: user.role, clientId: user.client_id };
      const csrfToken = issueCsrfToken(req);
      res.json({ success: true, data: { user: presentUser(req.session.user), csrfToken } });
    });
  });
  router.post('/auth/logout', requireAuth, requireCsrf, (req, res) => req.session.destroy(() => res.json({ success: true, message: 'Déconnexion effectuée.' })));
  router.get('/auth/me', requireAuth, (req, res) => respond(res, { user: presentUser(req.user), csrfToken: issueCsrfToken(req) }));

  router.get('/settings', requireAuth, (req, res) => respond(res, presentAppSettings(getAppSettings(db), req.user.role === 'ADMIN')));
  router.patch('/settings', requireAuth, requireRole('ADMIN'), requireCsrf, optionalImage('appLogo'), (req, res) => {
    try {
      const current = getAppSettings(db);
      const name = req.body.applicationName === undefined ? current.application_name : String(req.body.applicationName).trim();
      if (name.length < 2 || name.length > 80) throw new Error('Le nom de l’application doit contenir entre 2 et 80 caractères.');
      const color = req.body.primaryColor === undefined ? current.primary_color : parseColor(req.body.primaryColor);
      const developerRate = req.body.developerHourlyRate === undefined ? Number(current.developer_hourly_rate) : parseMoney(req.body.developerHourlyRate, 'Le taux standard développeur');
      const dailyWorkHours = req.body.dailyWorkHours === undefined ? Number(current.daily_work_hours) : Number(req.body.dailyWorkHours);
      if ((req.body.dailyWorkHours !== undefined && !['number', 'string'].includes(typeof req.body.dailyWorkHours)) || !Number.isFinite(dailyWorkHours) || dailyWorkHours <= 0 || dailyWorkHours > 24 || Math.round(dailyWorkHours * 100) / 100 !== dailyWorkHours) throw new Error('L’objectif quotidien doit être compris entre 0,01 et 24 heures, avec deux décimales au maximum.');
      db.prepare(`UPDATE app_settings SET application_name = ?, primary_color = ?, developer_hourly_rate = ?, daily_work_hours = ?, logo_filename = ?, logo_mime_type = ?, updated_at = ? WHERE id = 1`)
        .run(name, color, developerRate, dailyWorkHours, req.file?.filename || current.logo_filename, req.file?.mimetype || current.logo_mime_type, new Date().toISOString());
      respond(res, presentAppSettings(getAppSettings(db), true), 'Configuration de l’application enregistrée.');
    } catch (error) { removeUploadedFile(req.file); failure(res, 422, error); }
  });
  router.get('/settings/logo', requireAuth, (_req, res) => {
    const settings = getAppSettings(db);
    if (!settings?.logo_filename) return res.status(404).end();
    const file = uploadFilePath(settings.logo_filename);
    if (!fs.existsSync(file)) return res.status(404).end();
    res.type(settings.logo_mime_type).sendFile(file);
  });

  router.get('/dashboard', requireAuth, (req, res) => respond(res, getDashboard(db, req.user, req.query)));
  router.get('/overview', requireAuth, requireRole('ADMIN'), (req, res) => {
    try { respond(res, getGlobalOverview(db, req.user, req.query)); }
    catch (error) { failure(res, 422, error); }
  });
  router.get('/clients', requireAuth, (req, res) => {
    if (req.user.role === 'CLIENT') return respond(res, [presentClient(db.prepare('SELECT * FROM clients WHERE id = ?').get(req.user.clientId))].filter(Boolean));
    respond(res, db.prepare('SELECT * FROM clients ORDER BY active DESC, name').all().map(presentClient));
  });
  router.post('/clients', requireAuth, requireRole('ADMIN'), requireCsrf, optionalImage('logo'), async (req, res) => {
    try {
      const name = String(req.body.name || '').trim();
      if (name.length < 2 || name.length > 100) throw new Error('Le nom du client doit contenir entre 2 et 100 caractères.');
      const primaryColor = parseColor(req.body.primaryColor);
      const username = String(req.body.username || '').trim();
      const password = String(req.body.password || '');
      if ((username && !password) || (!username && password)) throw new Error('Renseignez ensemble l’identifiant et le mot de passe du compte client, ou laissez les deux champs vides.');
      const timestamp = new Date().toISOString();
      const save = db.transaction(() => {
        const result = db.prepare('INSERT INTO clients (name, primary_color, logo_filename, logo_mime_type, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
          .run(name, primaryColor, req.file?.filename || null, req.file?.mimetype || null, timestamp, timestamp);
        if (username) db.prepare('INSERT INTO users (username, display_name, password_hash, role, client_id) VALUES (?, ?, ?, ?, ?)')
          .run(normalizeUsername(username), name, bcrypt.hashSync(validatePassword(password), 12), 'CLIENT', result.lastInsertRowid);
        return result.lastInsertRowid;
      });
      const id = save();
      respond(res, presentClient(db.prepare('SELECT * FROM clients WHERE id = ?').get(id)), 'Client créé.');
    } catch (error) { removeUploadedFile(req.file); failure(res, 422, error); }
  });
  router.patch('/clients/:id', requireAuth, requireRole('ADMIN'), requireCsrf, optionalImage('logo'), (req, res) => {
    try {
      const client = db.prepare('SELECT * FROM clients WHERE id = ?').get(Number(req.params.id));
      if (!client) throw new Error('Client introuvable.');
      const name = req.body.name === undefined ? client.name : String(req.body.name).trim();
      if (name.length < 2 || name.length > 100) throw new Error('Le nom du client doit contenir entre 2 et 100 caractères.');
      const color = req.body.primaryColor === undefined ? client.primary_color : parseColor(req.body.primaryColor);
      const active = req.body.active === undefined ? client.active : Number(req.body.active) ? 1 : 0;
      const account = clientAccount(client.id);
      const usernameProvided = req.body.username !== undefined;
      const passwordProvided = String(req.body.password || '').length > 0;
      const username = usernameProvided ? String(req.body.username).trim() : account?.username;
      if (!account && (username || passwordProvided) && (!username || !passwordProvided)) throw new Error('Renseignez un identifiant et un mot de passe pour créer l’accès client.');
      const timestamp = new Date().toISOString();
      const save = db.transaction(() => {
        db.prepare('UPDATE clients SET name = ?, primary_color = ?, active = ?, logo_filename = ?, logo_mime_type = ?, updated_at = ? WHERE id = ?')
          .run(name, color, active, req.file?.filename || client.logo_filename, req.file?.mimetype || client.logo_mime_type, timestamp, client.id);
        if (account) {
          const nextUsername = normalizeUsername(username);
          const duplicate = db.prepare('SELECT id FROM users WHERE lower(username) = ? AND id != ?').get(nextUsername, account.id);
          if (duplicate) throw new Error('Cet identifiant est déjà utilisé.');
          const passwordHash = passwordProvided ? bcrypt.hashSync(validatePassword(req.body.password), 12) : db.prepare('SELECT password_hash FROM users WHERE id = ?').get(account.id).password_hash;
          db.prepare('UPDATE users SET username = ?, display_name = ?, password_hash = ? WHERE id = ?').run(nextUsername, name, passwordHash, account.id);
        } else if (username) {
          db.prepare('INSERT INTO users (username, display_name, password_hash, role, client_id) VALUES (?, ?, ?, ?, ?)')
            .run(normalizeUsername(username), name, bcrypt.hashSync(validatePassword(req.body.password), 12), 'CLIENT', client.id);
        }
      });
      save();
      respond(res, presentClient(db.prepare('SELECT * FROM clients WHERE id = ?').get(client.id)), 'Client mis à jour.');
    } catch (error) { removeUploadedFile(req.file); failure(res, 422, error); }
  });
  router.get('/clients/:id/contract', requireAuth, requireRole('ADMIN'), (req, res) => {
    const client = db.prepare('SELECT id FROM clients WHERE id = ?').get(Number(req.params.id));
    if (!client) return res.status(404).json({ success: false, message: 'Client introuvable.' });
    respond(res, getClientFinancials(db, client.id));
  });
  router.patch('/clients/:id/contract', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => {
    try {
      const client = db.prepare('SELECT * FROM clients WHERE id = ?').get(Number(req.params.id));
      if (!client) throw new Error('Client introuvable.');
      const contract = parseContract(req.body);
      const timestamp = new Date().toISOString();
      const save = db.transaction(() => {
        const current = getClientFinancials(db, client.id);
        if (req.body.revision !== undefined && req.body.revision !== current.revision) {
          throw Object.assign(new Error('Ce contrat a changé. Actualisez la page avant de l’enregistrer.'), { status: 409 });
        }
        const preserveSchedule = current.hasMonthlySchedule && contract.mode === 'PACKAGE'
          && contract.startsAt === current.contractStartedAt && contract.endsAt === current.contractEndsAt
          && Math.round(contract.budgetInitial * 100) === Math.round(current.budgetInitial * 100);
        db.prepare(`UPDATE clients SET contract_started_at = ?, contract_ends_at = ?, budget_initial = ?, discount_percent = ?, billing_mode = ?,
          contract_duration_months = ?, monthly_amount = ?, updated_at = ? WHERE id = ?`)
          .run(contract.startsAt, contract.endsAt, contract.budgetInitial, contract.discountPercent, contract.mode, contract.durationMonths, contract.monthlyAmount, timestamp, client.id);
        if (!preserveSchedule) db.prepare('DELETE FROM client_contract_months WHERE client_id = ?').run(client.id);
        if (contract.monthlyAmounts.length) {
          const insert = db.prepare('INSERT INTO client_contract_months (client_id, month_key, amount) VALUES (?, ?, ?)');
          contract.monthlyAmounts.forEach((month) => insert.run(client.id, month.monthKey, month.amount));
        }
        db.prepare('DELETE FROM client_services WHERE client_id = ?').run(client.id);
        if (contract.services.length) {
          const insertService = db.prepare('INSERT INTO client_services (client_id, service_code) VALUES (?, ?)');
          contract.services.forEach((serviceCode) => insertService.run(client.id, serviceCode));
        }
        ensureContractModules(db);
      });
      save.immediate();
      respond(res, getClientFinancials(db, client.id), 'Contrat et réduction commerciale enregistrés.');
    } catch (error) { failure(res, error.status || 422, error); }
  });
  router.post('/clients/:id/contract/extend', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => {
    try {
      respond(res, extendClientContract(db, Number(req.params.id), req.body), 'Contrat prolongé d’un mois.');
    } catch (error) { failure(res, error.status || 422, error); }
  });
  router.get('/clients/:id/logo', requireAuth, (req, res) => {
    const client = db.prepare('SELECT * FROM clients WHERE id = ?').get(Number(req.params.id));
    if (!client || !client.logo_filename || (req.user.role === 'CLIENT' && req.user.clientId !== client.id)) return res.status(404).end();
    const file = uploadFilePath(client.logo_filename);
    if (!fs.existsSync(file)) return res.status(404).end();
    res.type(client.logo_mime_type).sendFile(file);
  });
  router.get('/task-types', requireAuth, (_req, res) => respond(res, db.prepare('SELECT id, name FROM task_types WHERE active = 1 ORDER BY position, name').all()));
  router.get('/modules', requireAuth, (req, res) => {
    const clientId = req.user.role === 'CLIENT' ? req.user.clientId : Number(req.query.clientId);
    if (Number.isInteger(clientId) && clientId > 0) return respond(res, listModulesForClient(db, clientId));
    respond(res, db.prepare('SELECT id, name, active, position FROM modules WHERE is_contract_module = 0 ORDER BY position, name').all());
  });
  router.post('/modules', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => {
    try { const name = String(req.body.name || '').trim(); if (name.length < 2 || name.length > 80) throw new Error('Le nom du module doit contenir entre 2 et 80 caractères.'); const position = db.prepare('SELECT COALESCE(MAX(position), 0) + 1 AS value FROM modules').get().value; const result = db.prepare('INSERT INTO modules (name, position) VALUES (?, ?)').run(name, position); respond(res, db.prepare('SELECT id, name, active, position FROM modules WHERE id = ?').get(result.lastInsertRowid), 'Module ajouté.'); } catch (error) { failure(res, 422, error); }
  });
  router.patch('/modules/:id', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => {
    try { const module = db.prepare('SELECT * FROM modules WHERE id = ?').get(Number(req.params.id)); if (!module) throw new Error('Module introuvable.'); const name = req.body.name === undefined ? module.name : String(req.body.name).trim(); if (name.length < 2 || name.length > 80) throw new Error('Le nom du module doit contenir entre 2 et 80 caractères.'); const active = req.body.active === undefined ? module.active : req.body.active ? 1 : 0; db.prepare('UPDATE modules SET name = ?, active = ?, updated_at = ? WHERE id = ?').run(name, active, new Date().toISOString(), module.id); respond(res, db.prepare('SELECT id, name, active, position FROM modules WHERE id = ?').get(module.id), 'Module mis à jour.'); } catch (error) { failure(res, 422, error); }
  });
  router.post('/modules/reorder', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => {
    try { if (!Array.isArray(req.body.ids)) throw new Error('Ordre invalide.'); const update = db.prepare('UPDATE modules SET position = ? WHERE id = ?'); const transaction = db.transaction(() => req.body.ids.forEach((id, index) => update.run(index + 1, Number(id)))); transaction(); respond(res, null, 'Ordre des modules mis à jour.'); } catch (error) { failure(res, 422, error); }
  });

  router.get('/tasks', requireAuth, (req, res) => respond(res, req.query.limit ? listTasksPage(db, req.user, req.query) : listTasks(db, req.user, req.query)));
  router.get('/tasks/:id', requireAuth, (req, res) => { const task = getTask(db, Number(req.params.id)); if (!canAccessTask(task, req.user)) return res.status(404).json({ success: false, message: 'Tâche introuvable.' }); respond(res, task); });
  router.post('/tasks', requireAuth, requireCsrf, optionalImage('requestPhoto'), (req, res) => { try { respond(res, createTask(db, req.user, req.body, req.file), 'Tâche créée.'); } catch (error) { removeUploadedFile(req.file); failure(res, 422, error); } });
  router.post('/tasks/completed', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, createCompletedTask(db, req.user, req.body), 'Tâche réalisée enregistrée.'); } catch (error) { failure(res, 422, error); } });
  router.patch('/tasks/:id', requireAuth, requireCsrf, (req, res) => { try { respond(res, updateTask(db, Number(req.params.id), req.user, req.body), 'Tâche mise à jour.'); } catch (error) { failure(res, 422, error); } });
  router.post('/tasks/:id/pin', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, toggleTaskPin(db, Number(req.params.id), req.user), 'Épinglage mis à jour.'); } catch (error) { failure(res, 422, error); } });
  router.post('/tasks/:id/start', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, startTask(db, Number(req.params.id), req.user), 'Suivi du temps démarré.'); } catch (error) { failure(res, 422, error); } });
  router.post('/tasks/:id/complete', requireAuth, requireRole('ADMIN'), requireCsrf, optionalImage('resolutionPhoto'), (req, res) => { try { respond(res, completeTask(db, Number(req.params.id), req.user, req.file), 'Tâche terminée.'); } catch (error) { removeUploadedFile(req.file); failure(res, 422, error); } });
  router.get('/tasks/:id/history', requireAuth, (req, res) => { const task = getTask(db, Number(req.params.id)); if (!canAccessTask(task, req.user)) return res.status(404).json({ success: false, message: 'Tâche introuvable.' }); respond(res, getHistory(db, task.id)); });
  router.get('/tasks/:id/time-entries', requireAuth, requireRole('ADMIN'), (req, res) => { const task = getTask(db, Number(req.params.id)); if (!task) return res.status(404).json({ success: false, message: 'Tâche introuvable.' }); respond(res, { task, entries: listTimeEntries(db, task.id) }); });
  router.patch('/tasks/:taskId/time-entries/:entryId', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, updateTimeEntry(db, Number(req.params.taskId), Number(req.params.entryId), req.user, req.body), 'Temps enregistré mis à jour.'); } catch (error) { failure(res, 422, error); } });

  router.get('/quotes', requireAuth, requireRole('ADMIN'), (req, res) => {
    const clientId = Number(req.query.clientId);
    if (!Number.isInteger(clientId) || clientId < 1) return res.status(422).json({ success: false, message: 'Sélectionnez un client.' });
    respond(res, listQuickQuotes(db, clientId));
  });
  router.post('/quotes', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, createQuickQuote(db, req.user, req.body), 'Devis rapide estimé.'); } catch (error) { failure(res, 422, error); } });
  router.post('/quotes/:id/convert', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, convertQuickQuote(db, req.user, Number(req.params.id)), 'Devis intégré aux tâches à faire.'); } catch (error) { failure(res, 422, error); } });
  router.post('/quotes/:id/cancel', requireAuth, requireRole('ADMIN'), requireCsrf, (req, res) => { try { respond(res, cancelQuickQuote(db, Number(req.params.id)), 'Devis annulé.'); } catch (error) { failure(res, 422, error); } });

  router.get('/attachments/:id', requireAuth, (req, res) => {
    const attachment = getAttachment(db, Number(req.params.id));
    if (!attachment || (req.user.role === 'CLIENT' && req.user.clientId !== attachment.clientId)) return res.status(404).end();
    const file = uploadFilePath(attachment.stored_filename);
    if (!fs.existsSync(file)) return res.status(404).end();
    res.type(attachment.mime_type).sendFile(file);
  });
  return router;
}
