export const CONTRACT_SERVICE_MODULES = [
  { code: 'GENERAL_SUPPORT', name: 'Demande générale' },
  { code: 'GOOGLE_POSTS', name: 'Publications Google' },
  { code: 'REVIEW_RESPONSES', name: 'Réponses aux avis' },
  { code: 'WEBSITE_MAINTENANCE', name: 'Maintenance site web' },
  { code: 'WEB_APP_MAINTENANCE', name: 'Maintenance application' },
  { code: 'SEO', name: 'Référencement naturel' },
  { code: 'ECOMMERCE_CATALOG', name: 'Catalogue e-commerce' },
  { code: 'CONTENT_COMMUNICATION', name: 'Contenus & communication' },
  { code: 'HOSTING_SECURITY', name: 'Hébergement & sécurité' },
];

export const CLIENT_SERVICE_CODES = new Set(CONTRACT_SERVICE_MODULES.filter((service) => service.code !== 'GENERAL_SUPPORT').map((service) => service.code));

export function ensureContractModules(db) {
  const insert = db.prepare('INSERT OR IGNORE INTO modules (name, active, position, service_code, is_contract_module) VALUES (?, 1, ?, ?, 1)');
  CONTRACT_SERVICE_MODULES.forEach((service, index) => insert.run(service.name, 1000 + index, service.code));
}

export function listModulesForClient(db, clientId) {
  const client = db.prepare('SELECT id, name FROM clients WHERE id = ?').get(clientId);
  if (!client) return [];
  if (client.name === 'SYM Boost') {
    return db.prepare('SELECT id, name, active, position, service_code AS serviceCode FROM modules WHERE active = 1 AND is_contract_module = 0 ORDER BY position, name').all();
  }
  const services = db.prepare('SELECT service_code FROM client_services WHERE client_id = ? ORDER BY service_code').all(client.id).map((service) => service.service_code);
  const codes = services.length ? services : ['GENERAL_SUPPORT'];
  const modules = db.prepare(`SELECT id, name, active, position, service_code AS serviceCode FROM modules
    WHERE active = 1 AND is_contract_module = 1 AND service_code IN (${codes.map(() => '?').join(', ')})
    ORDER BY position, name`).all(...codes);

  // "Catalogue e-commerce" is also a historic SYM Boost module. Reuse that
  // record for a client contract instead of losing the selectable service.
  const missingCodes = codes.filter((code) => !modules.some((module) => module.serviceCode === code));
  const findByName = db.prepare('SELECT id, name, active, position FROM modules WHERE name = ? AND active = 1');
  const fallbackModules = missingCodes.flatMap((code) => {
    const service = CONTRACT_SERVICE_MODULES.find((item) => item.code === code);
    const module = service ? findByName.get(service.name) : null;
    return module ? [{ ...module, serviceCode: code }] : [];
  });

  return [...modules, ...fallbackModules].sort((left, right) => left.position - right.position || left.name.localeCompare(right.name, 'fr'));
}

export function canUseModuleForClient(db, clientId, moduleId) {
  return listModulesForClient(db, clientId).some((module) => module.id === Number(moduleId));
}
