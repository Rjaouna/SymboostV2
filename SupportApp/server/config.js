import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
export const appRoot = path.resolve(here, '..');
export const mainProjectRoot = path.resolve(appRoot, '..');

export const config = {
  port: Number(process.env.PORT || 3010),
  // A production reverse proxy connects locally; never expose the Node process directly.
  host: process.env.HOST || '127.0.0.1',
  sessionSecret: process.env.SESSION_SECRET || 'supportapp-development-secret-change-me',
  databasePath: path.resolve(appRoot, process.env.DATABASE_PATH || './database/supportapp.sqlite'),
  uploadPath: path.resolve(appRoot, process.env.UPLOAD_PATH || './uploads'),
  isProduction: process.env.NODE_ENV === 'production',
};
