import { initializeDatabase } from '../database/index.js';
import { createApp } from './app.js';
import { config } from './config.js';

const db = initializeDatabase();
const app = createApp(db);
app.listen(config.port, config.host, () => console.log(`SupportApp disponible sur http://${config.host}:${config.port}`));
