import fs from 'node:fs';
import path from 'node:path';

const MODULE_RULES = [
  [/syma.*business|espaceusers/, 'Tableau de bord'],
  [/user|registration|profile/, 'Utilisateurs et clients'],
  [/commercial/, 'Commerciaux'],
  [/commande/, 'Commandes'],
  [/facture|invoice/, 'Facturation'],
  [/tournee/, 'Tournées'],
  [/zone|geoloc|geocoding|map/, 'Zones et géolocalisation'],
  [/carte.?sim|simtype|pending.*sim/, 'Cartes SIM'],
  [/chapelet/, 'Chapelets'],
  [/quota|limitation|usage/, 'Quotas et limitations'],
  [/bonus/, 'Bonus'],
  [/serial|qrcode/, 'Numéros de série et QR codes'],
  [/import|migration|publication/, 'Import et production'],
  [/banner/, 'Bannières et communication'],
  [/config|emailsettings|mailer/, 'Configuration'],
];

function collectPhpFiles(directory) {
  if (!fs.existsSync(directory)) return [];
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const fullPath = path.join(directory, entry.name);
    return entry.isDirectory() ? collectPhpFiles(fullPath) : entry.name.endsWith('.php') ? [fullPath] : [];
  });
}

export function scanProjectModules(projectRoot) {
  const controllerNames = collectPhpFiles(path.join(projectRoot, 'src', 'Controller'))
    .map((file) => path.basename(file, '.php').toLowerCase());
  const templateNames = fs.existsSync(path.join(projectRoot, 'templates'))
    ? fs.readdirSync(path.join(projectRoot, 'templates'), { withFileTypes: true }).filter((entry) => entry.isDirectory()).map((entry) => entry.name.toLowerCase())
    : [];
  const source = `${controllerNames.join(' ')} ${templateNames.join(' ')}`;
  const modules = MODULE_RULES.filter(([pattern]) => pattern.test(source)).map(([, name]) => name);

  return [...new Set(modules)].map((name, index) => ({ name, position: index + 1 }));
}
