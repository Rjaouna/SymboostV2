import { initializeDatabase } from '../database/index.js';
import { config } from '../server/config.js';

const db = initializeDatabase();
db.close();
console.log(`Base SQLite initialisée : ${config.databasePath}`);
