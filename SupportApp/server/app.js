import express from 'express';
import session from 'express-session';
import helmet from 'helmet';
import rateLimit from 'express-rate-limit';
import path from 'node:path';
import { config, appRoot } from './config.js';
import { SQLiteSessionStore } from './session-store.js';
import { createApiRouter } from '../routes/api.js';

export function createApp(db, { loginLimit = 10 } = {}) {
  const app = express();
  app.disable('x-powered-by');
  app.use(helmet({ contentSecurityPolicy: false, crossOriginEmbedderPolicy: false }));
  app.use(express.json({ limit: '100kb' }));
  app.use(session({
    store: new SQLiteSessionStore(db), secret: config.sessionSecret, resave: false, saveUninitialized: false,
    cookie: { httpOnly: true, sameSite: 'lax', secure: config.isProduction, maxAge: 1000 * 60 * 60 * 12 },
  }));
  const loginLimiter = rateLimit({ windowMs: 15 * 60 * 1000, limit: loginLimit, standardHeaders: true, legacyHeaders: false, message: { success: false, message: 'Trop de tentatives. Réessayez dans quelques minutes.' } });
  // Financial data depends on the selected client's current reduction.
  // Never allow a browser to reuse a previous API response after it changes.
  app.use('/api', (_req, res, next) => {
    res.set({
      'Cache-Control': 'no-store, no-cache, must-revalidate, private',
      Pragma: 'no-cache',
      Expires: '0',
    });
    next();
  });
  app.use('/api', createApiRouter(db, loginLimiter));
  app.use(express.static(path.join(appRoot, 'public'), { index: 'index.html', maxAge: 0, setHeaders: (res) => res.setHeader('Cache-Control', 'no-store') }));
  app.use((error, _req, res, _next) => { console.error(error); res.status(500).json({ success: false, message: 'Erreur serveur.' }); });
  return app;
}
