import { mainProjectRoot } from '../server/config.js';
import { scanProjectModules } from '../services/project-scanner.js';

console.table(scanProjectModules(mainProjectRoot));
