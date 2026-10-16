import fs from 'node:fs';
import path from 'node:path';
import Database from 'better-sqlite3';
import bcrypt from 'bcryptjs';
import { config, mainProjectRoot } from '../server/config.js';
import { scanProjectModules } from '../services/project-scanner.js';
import { ensureContractModules } from '../services/client-module-catalog.js';

const TASK_TYPES = ['Bug', 'Amélioration', 'Nouvelle fonctionnalité', 'Modification', 'Ergonomie / Design', 'Problème technique', 'Question', 'Autre'];

export function createDatabase(databasePath = config.databasePath) {
  fs.mkdirSync(path.dirname(databasePath), { recursive: true });
  const db = new Database(databasePath);
  db.pragma('foreign_keys = ON');
  db.pragma('journal_mode = WAL');
  return db;
}

export function migrate(db) {
  db.exec(`
    CREATE TABLE IF NOT EXISTS clients (
      id INTEGER PRIMARY KEY,
      name TEXT NOT NULL UNIQUE,
      primary_color TEXT NOT NULL DEFAULT '#ed1c24',
      logo_filename TEXT,
      logo_mime_type TEXT,
      contract_started_at TEXT,
      contract_ends_at TEXT,
      budget_initial REAL NOT NULL DEFAULT 0,
      hourly_rate REAL NOT NULL DEFAULT 45,
      discount_percent REAL NOT NULL DEFAULT 0,
      billing_mode TEXT NOT NULL DEFAULT 'UNCONFIGURED' CHECK(billing_mode IN ('UNCONFIGURED', 'PACKAGE', 'ANNUAL_FIXED', 'ANNUAL_VARIABLE')),
      contract_duration_months INTEGER,
      monthly_amount REAL,
      active INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS users (
      id INTEGER PRIMARY KEY,
      username TEXT NOT NULL UNIQUE,
      display_name TEXT NOT NULL,
      password_hash TEXT NOT NULL,
      role TEXT NOT NULL CHECK(role IN ('ADMIN', 'CLIENT')),
      client_id INTEGER REFERENCES clients(id),
      last_login_at TEXT,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS modules (
      id INTEGER PRIMARY KEY,
      name TEXT NOT NULL UNIQUE,
      active INTEGER NOT NULL DEFAULT 1,
      position INTEGER NOT NULL DEFAULT 0,
      service_code TEXT,
      is_contract_module INTEGER NOT NULL DEFAULT 0,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS task_types (
      id INTEGER PRIMARY KEY,
      name TEXT NOT NULL UNIQUE,
      active INTEGER NOT NULL DEFAULT 1,
      position INTEGER NOT NULL DEFAULT 0
    );
    CREATE TABLE IF NOT EXISTS tasks (
      id INTEGER PRIMARY KEY,
      module_id INTEGER NOT NULL REFERENCES modules(id),
      created_by INTEGER NOT NULL REFERENCES users(id),
      type_id INTEGER NOT NULL REFERENCES task_types(id),
      client_id INTEGER REFERENCES clients(id),
      title TEXT NOT NULL CHECK(length(title) BETWEEN 3 AND 160),
      description TEXT NOT NULL CHECK(length(description) BETWEEN 5 AND 5000),
      priority TEXT NOT NULL DEFAULT 'NORMAL' CHECK(priority IN ('NORMAL', 'IMPORTANTE', 'URGENTE')),
      status TEXT NOT NULL DEFAULT 'PENDING' CHECK(status IN ('PENDING', 'IN_PROGRESS', 'DONE', 'CANCELLED')),
      pinned INTEGER NOT NULL DEFAULT 0,
      work_kind TEXT NOT NULL DEFAULT 'INTERVENTION' CHECK(work_kind IN ('INTERVENTION', 'PLANNED', 'REVIEW_RESPONSE')),
      service_code TEXT,
      review_count INTEGER NOT NULL DEFAULT 0 CHECK(review_count >= 0),
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      started_at TEXT,
      completed_at TEXT
      ,origin_quote_id INTEGER
    );
    CREATE INDEX IF NOT EXISTS idx_tasks_status ON tasks(status);
    CREATE INDEX IF NOT EXISTS idx_tasks_creator ON tasks(created_by);
    CREATE INDEX IF NOT EXISTS idx_tasks_module ON tasks(module_id);
    CREATE TABLE IF NOT EXISTS task_time_entries (
      id INTEGER PRIMARY KEY,
      task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
      started_at TEXT NOT NULL,
      ended_at TEXT,
      duration_seconds INTEGER,
      hourly_rate REAL NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      CHECK((ended_at IS NULL AND duration_seconds IS NULL) OR (ended_at IS NOT NULL AND duration_seconds >= 0))
    );
    CREATE UNIQUE INDEX IF NOT EXISTS idx_one_active_timer ON task_time_entries(created_by) WHERE ended_at IS NULL;
    CREATE INDEX IF NOT EXISTS idx_time_entries_task ON task_time_entries(task_id);
    CREATE TABLE IF NOT EXISTS task_history (
      id INTEGER PRIMARY KEY,
      task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
      actor_id INTEGER NOT NULL REFERENCES users(id),
      action TEXT NOT NULL,
      detail TEXT,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
    CREATE INDEX IF NOT EXISTS idx_history_task ON task_history(task_id, created_at);
    CREATE TABLE IF NOT EXISTS task_attachments (
      id INTEGER PRIMARY KEY,
      task_id INTEGER NOT NULL REFERENCES tasks(id) ON DELETE CASCADE,
      phase TEXT NOT NULL CHECK(phase IN ('REQUEST', 'RESOLUTION')),
      stored_filename TEXT NOT NULL,
      original_filename TEXT NOT NULL,
      mime_type TEXT NOT NULL,
      created_by INTEGER NOT NULL REFERENCES users(id),
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      UNIQUE(task_id, phase)
    );
    CREATE INDEX IF NOT EXISTS idx_attachments_task ON task_attachments(task_id);
    CREATE TABLE IF NOT EXISTS client_contract_months (
      id INTEGER PRIMARY KEY,
      client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
      month_key TEXT NOT NULL,
      amount REAL NOT NULL CHECK(amount >= 0),
      UNIQUE(client_id, month_key)
    );
    CREATE INDEX IF NOT EXISTS idx_contract_months_client ON client_contract_months(client_id, month_key);
    CREATE TABLE IF NOT EXISTS client_services (
      client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
      service_code TEXT NOT NULL,
      PRIMARY KEY (client_id, service_code)
    );
    CREATE TABLE IF NOT EXISTS app_settings (
      id INTEGER PRIMARY KEY CHECK(id = 1),
      application_name TEXT NOT NULL DEFAULT 'SYM Boost Support',
      primary_color TEXT NOT NULL DEFAULT '#ed1c24',
      logo_filename TEXT,
      logo_mime_type TEXT,
      developer_hourly_rate REAL NOT NULL DEFAULT 45,
      daily_work_hours REAL NOT NULL DEFAULT 8 CHECK(daily_work_hours > 0 AND daily_work_hours <= 24),
      updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS quick_quotes (
      id INTEGER PRIMARY KEY,
      client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
      created_by INTEGER NOT NULL REFERENCES users(id),
      status TEXT NOT NULL CHECK(status IN ('ESTIMATED', 'CONVERTED')),
      rate_applied REAL NOT NULL,
      discount_percent REAL NOT NULL DEFAULT 0,
      uses_standard_rate INTEGER NOT NULL DEFAULT 1,
      estimated_minutes INTEGER NOT NULL,
      estimated_amount REAL NOT NULL,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
      converted_at TEXT,
      cancelled_at TEXT
    );
    CREATE TABLE IF NOT EXISTS quick_quote_items (
      id INTEGER PRIMARY KEY,
      quote_id INTEGER NOT NULL REFERENCES quick_quotes(id) ON DELETE CASCADE,
      title TEXT NOT NULL,
      estimated_minutes INTEGER NOT NULL,
      position INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS idx_quotes_client ON quick_quotes(client_id, created_at DESC);
    CREATE TABLE IF NOT EXISTS sessions (
      sid TEXT PRIMARY KEY,
      data TEXT NOT NULL,
      expires_at INTEGER NOT NULL
    );
    CREATE INDEX IF NOT EXISTS idx_sessions_expires ON sessions(expires_at);
    CREATE TABLE IF NOT EXISTS application_flags (
      key TEXT PRIMARY KEY,
      value TEXT,
      created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    );
  `);
  const addColumn = (table, column, definition) => {
    const columns = db.prepare(`PRAGMA table_info(${table})`).all();
    if (!columns.some((item) => item.name === column)) db.exec(`ALTER TABLE ${table} ADD COLUMN ${column} ${definition}`);
  };
  addColumn('users', 'client_id', 'INTEGER REFERENCES clients(id)');
  addColumn('users', 'last_login_at', 'TEXT');
  addColumn('clients', 'contract_started_at', 'TEXT');
  addColumn('clients', 'contract_ends_at', 'TEXT');
  addColumn('clients', 'budget_initial', 'REAL NOT NULL DEFAULT 0');
  addColumn('clients', 'hourly_rate', 'REAL NOT NULL DEFAULT 45');
  addColumn('clients', 'discount_percent', 'REAL NOT NULL DEFAULT 0');
  addColumn('clients', 'billing_mode', "TEXT NOT NULL DEFAULT 'UNCONFIGURED'");
  addColumn('clients', 'contract_duration_months', 'INTEGER');
  addColumn('clients', 'monthly_amount', 'REAL');
  addColumn('tasks', 'client_id', 'INTEGER REFERENCES clients(id)');
  addColumn('tasks', 'work_kind', "TEXT NOT NULL DEFAULT 'INTERVENTION'");
  addColumn('tasks', 'service_code', 'TEXT');
  addColumn('tasks', 'review_count', 'INTEGER NOT NULL DEFAULT 0');
  addColumn('tasks', 'origin_quote_id', 'INTEGER');
  addColumn('tasks', 'pinned', 'INTEGER NOT NULL DEFAULT 0');
  addColumn('quick_quotes', 'uses_standard_rate', 'INTEGER NOT NULL DEFAULT 1');
  addColumn('quick_quotes', 'cancelled_at', 'TEXT');
  addColumn('app_settings', 'daily_work_hours', 'REAL NOT NULL DEFAULT 8 CHECK(daily_work_hours > 0 AND daily_work_hours <= 24)');
  addColumn('modules', 'service_code', 'TEXT');
  addColumn('modules', 'is_contract_module', 'INTEGER NOT NULL DEFAULT 0');

  // Existing contracts keep their former duration while gaining an explicit inclusive end date.
  const contractsWithoutEnd = db.prepare(`SELECT id, contract_started_at, contract_duration_months
    FROM clients WHERE contract_ends_at IS NULL AND contract_started_at IS NOT NULL AND contract_duration_months IS NOT NULL`).all();
  const setContractEnd = db.prepare('UPDATE clients SET contract_ends_at = ? WHERE id = ?');
  contractsWithoutEnd.forEach((client) => {
    const start = new Date(client.contract_started_at);
    const duration = Number(client.contract_duration_months);
    if (Number.isNaN(start.getTime()) || !Number.isInteger(duration) || duration < 1) return;
    const end = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() + duration, 0));
    setContractEnd.run(end.toISOString(), client.id);
  });
  db.exec('CREATE INDEX IF NOT EXISTS idx_users_client ON users(client_id)');
  db.exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_one_client_account ON users(client_id) WHERE role = 'CLIENT'");
  db.exec('CREATE INDEX IF NOT EXISTS idx_tasks_client ON tasks(client_id)');
  db.exec('CREATE INDEX IF NOT EXISTS idx_tasks_pinned ON tasks(pinned, created_at DESC)');
  db.exec('CREATE INDEX IF NOT EXISTS idx_tasks_activity ON tasks(client_id, created_at, work_kind, service_code)');
  db.exec('CREATE UNIQUE INDEX IF NOT EXISTS idx_modules_service_code ON modules(service_code) WHERE service_code IS NOT NULL');
  db.prepare(`INSERT OR IGNORE INTO app_settings (id, application_name, primary_color, developer_hourly_rate, updated_at)
    VALUES (1, 'SYM Boost Support', '#ed1c24', 45, ?)`).run(new Date().toISOString());
  ensureContractModules(db);

  const activityBackfill = db.prepare("SELECT 1 FROM application_flags WHERE key = 'activity_metrics_backfill_20261006'").get();
  if (!activityBackfill) {
    const updateTask = db.prepare('UPDATE tasks SET work_kind = ?, service_code = ?, review_count = ? WHERE id = ?');
    db.prepare("SELECT id, title FROM tasks WHERE title LIKE 'Présence locale ·%'").all()
      .forEach((task) => updateTask.run('PLANNED', 'GOOGLE_POSTS', 0, task.id));
    db.prepare("SELECT id, title FROM tasks WHERE title LIKE 'Satisfaction clients ·%'").all()
      .forEach((task) => {
        const reviewCount = Number(task.title.match(/(\d+)\s+avis/i)?.[1] || 0);
        updateTask.run('REVIEW_RESPONSE', 'REVIEW_RESPONSES', reviewCount, task.id);
      });
    db.prepare("UPDATE tasks SET service_code = 'WEBSITE_MAINTENANCE' WHERE service_code IS NULL AND module_id IN (SELECT id FROM modules WHERE name = 'Site internet')").run();
    db.prepare("UPDATE tasks SET service_code = 'ECOMMERCE_CATALOG' WHERE service_code IS NULL AND module_id IN (SELECT id FROM modules WHERE name = 'Catalogue e-commerce')").run();
    const gsmExpress = db.prepare("SELECT id FROM clients WHERE name = 'GSM Express'").get();
    if (gsmExpress) {
      const insertService = db.prepare('INSERT OR IGNORE INTO client_services (client_id, service_code) VALUES (?, ?)');
      ['GOOGLE_POSTS', 'REVIEW_RESPONSES', 'WEBSITE_MAINTENANCE', 'ECOMMERCE_CATALOG'].forEach((serviceCode) => insertService.run(gsmExpress.id, serviceCode));
    }
    db.prepare("INSERT INTO application_flags (key, value, created_at) VALUES ('activity_metrics_backfill_20261006', '1', ?)").run(new Date().toISOString());
  }
}

export function seed(db, projectRoot = mainProjectRoot) {
  const now = new Date().toISOString();
  db.prepare('INSERT OR IGNORE INTO clients (name, primary_color, created_at, updated_at) VALUES (?, ?, ?, ?)').run('SYM Boost', '#ed1c24', now, now);
  db.prepare('INSERT OR IGNORE INTO clients (name, primary_color, created_at, updated_at) VALUES (?, ?, ?, ?)').run('Pro-Mobile', '#006eb8', now, now);
  const proMobile = db.prepare('SELECT id FROM clients WHERE name = ?').get('Pro-Mobile');
  const insertUser = db.prepare('INSERT OR IGNORE INTO users (username, display_name, password_hash, role, client_id) VALUES (?, ?, ?, ?, ?)');
  insertUser.run('jaouna.ridouane', 'Jaouna Ridouane', bcrypt.hashSync('ewEmRite_oj7', 12), 'ADMIN', null);
  insertUser.run('promobile59810@gmail.com', 'Promobile', bcrypt.hashSync('promobile59810@gmail.com', 12), 'CLIENT', proMobile.id);
  db.prepare("UPDATE users SET client_id = ? WHERE lower(username) = 'promobile59810@gmail.com' AND client_id IS NULL").run(proMobile.id);
  db.prepare('UPDATE tasks SET client_id = ? WHERE client_id IS NULL').run(proMobile.id);
  const transferred = db.prepare("SELECT 1 FROM application_flags WHERE key = 'historical_tasks_assigned_to_promobile'").get();
  if (!transferred) {
    db.prepare("UPDATE tasks SET client_id = ? WHERE client_id = (SELECT id FROM clients WHERE name = 'SYM Boost')").run(proMobile.id);
    db.prepare("INSERT INTO application_flags (key, value, created_at) VALUES ('historical_tasks_assigned_to_promobile', '1', ?)").run(now);
  }

  const insertType = db.prepare('INSERT OR IGNORE INTO task_types (name, position) VALUES (?, ?)');
  TASK_TYPES.forEach((name, index) => insertType.run(name, index + 1));
  const insertModule = db.prepare('INSERT OR IGNORE INTO modules (name, position) VALUES (?, ?)');
  scanProjectModules(projectRoot).forEach(({ name, position }) => insertModule.run(name, position));
}

export function initializeDatabase(databasePath = config.databasePath) {
  const db = createDatabase(databasePath);
  migrate(db);
  seed(db);
  return db;
}
