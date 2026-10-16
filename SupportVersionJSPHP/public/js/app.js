const root = document.querySelector('#app');
const state = { csrfToken: null, user: null, appSettings: null, view: 'dashboard', dashboard: null, overview: null, overviewMonth: '', overviewDay: '', overviewSearch: '', overviewScope: 'ALL', overviewRefreshing: false, clientFinancial: null, contractDraft: null, contractDraftClientId: '', tasks: [], modules: [], types: [], clients: [], selectedClientId: '', clientConfigId: '', filters: {}, wizard: null, taskPage: { offset: 0, hasMore: false, loading: false }, quoteDraft: { items: [] }, quotes: [], monthlyVisible: 4 };
const e = (value = '') => String(value).replace(/[&<>'"]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[char]);
const euros = (value) => new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number(value || 0));
const date = (value) => value ? new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—';
const statusLabel = { PENDING: 'En attente', IN_PROGRESS: 'En cours', DONE: 'Terminée', CANCELLED: 'Annulée' };
const statusClass = { PENDING: 'pending', IN_PROGRESS: 'in-progress', DONE: 'done', CANCELLED: 'pending' };
const SERVICE_OPTIONS = [
  { code: 'GOOGLE_POSTS', label: 'Publications Google', description: 'Référencement local et actualités Google.', countLabel: 'publication suivie' },
  { code: 'REVIEW_RESPONSES', label: 'Réponses aux avis', description: 'Réponses aux avis et retours clients.', countLabel: 'avis répondu' },
  { code: 'WEBSITE_MAINTENANCE', label: 'Maintenance site web', description: 'Mises à jour, sécurité et corrections du site.', countLabel: 'intervention' },
  { code: 'WEB_APP_MAINTENANCE', label: 'Maintenance application', description: 'Suivi d’une application ou d’un outil métier.', countLabel: 'intervention' },
  { code: 'SEO', label: 'Référencement naturel', description: 'Optimisations SEO et visibilité des pages.', countLabel: 'action réalisée' },
  { code: 'ECOMMERCE_CATALOG', label: 'Catalogue e-commerce', description: 'Produits, fiches et données catalogue.', countLabel: 'action réalisée' },
  { code: 'CONTENT_COMMUNICATION', label: 'Contenus & communication', description: 'Contenus éditoriaux et communication digitale.', countLabel: 'contenu publié' },
  { code: 'HOSTING_SECURITY', label: 'Hébergement & sécurité', description: 'Surveillance, sauvegardes et infrastructure.', countLabel: 'intervention' },
];

async function api(path, options = {}) {
  const headers = { Accept: 'application/json', ...(options.body && !(options.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}), ...(options.headers || {}) };
  if (options.method && options.method !== 'GET' && state.csrfToken) headers['X-CSRF-Token'] = state.csrfToken;
  const response = await fetch(`/api${path}`, { credentials: 'same-origin', ...options, headers });
  const payload = await response.json().catch(() => null);
  if (!payload) throw new Error('La réponse du serveur est invalide. La page actuelle est conservée.');
  if (!response.ok || !payload.success) throw Object.assign(new Error(payload.message || 'Une erreur est survenue.'), { status: response.status });
  return payload.data;
}
function notify(message, error = false) {
  const region = document.querySelector('#toast-region'), className = `toast${error ? ' error' : ''}`;
  if ([...region.children].some((item) => item.className === className && item.textContent === message)) return;
  while (region.children.length >= 3) region.firstElementChild.remove();
  const item = document.createElement('div');
  item.className = className; item.textContent = message; region.append(item);
  setTimeout(() => item.remove(), 4200);
}
function initials(name) { return name.split(/\s+/).map((word) => word[0]).join('').slice(0, 2).toUpperCase(); }
function duration(seconds) { const h = Math.floor(seconds / 3600), m = Math.floor((seconds % 3600) / 60), s = seconds % 60; return h ? `${h} h ${String(m).padStart(2, '0')}` : m ? `${m} min` : `${s} s`; }
function clientQuery() { return state.user?.role === 'ADMIN' && state.selectedClientId ? `clientId=${encodeURIComponent(state.selectedClientId)}` : ''; }
function selectedClient() { return state.clients.find((client) => String(client.id) === String(state.selectedClientId)) || null; }
function currentClient() { return state.user?.role === 'ADMIN' ? selectedClient() : state.clients.find((client) => String(client.id) === String(state.user?.clientId)) || state.user?.client; }
function configuredClient() { return state.clients.find((client) => String(client.id) === String(state.clientConfigId)) || null; }
function clientPreferenceKey() { return `supportapp.active-client.${state.user.id}`; }
function selectActiveClient(id) {
  if (state.user?.role !== 'ADMIN') return;
  const active = state.clients.filter((client) => client.active);
  const client = active.find((item) => String(item.id) === String(id))
    || active.find((item) => String(item.id) === state.selectedClientId) || active[0];
  const selectedId = client ? String(client.id) : '';
  if (selectedId !== state.selectedClientId) {
    state.filters = {};
    state.monthlyVisible = 4;
  }
  state.selectedClientId = selectedId;
  try {
    if (selectedId) localStorage.setItem(clientPreferenceKey(), selectedId);
    else localStorage.removeItem(clientPreferenceKey());
  } catch { /* Le suivi reste utilisable si le navigateur bloque le stockage. */ }
}
function discountedClientRate(standardRate, discountPercent) { return Math.round(Number(standardRate || 0) * (1 - Math.max(0, Math.min(100, Number(discountPercent) || 0)) / 100) * 100) / 100; }
function updateClientRatePreview() {
  const discount = document.querySelector('[name="discountPercent"]');
  const preview = document.querySelector('[data-client-rate-preview]');
  if (!discount || !preview) return;
  const standardRate = Number(state.clientFinancial?.developerHourlyRate ?? state.appSettings?.developerHourlyRate ?? 0);
  const reduction = Math.max(0, Math.min(100, Number(discount.value) || 0));
  preview.innerHTML = `<strong>Tarif client HT / heure</strong><span>${euros(discountedClientRate(standardRate, reduction))}/h</span><small>${euros(standardRate)}/h − ${reduction} % de réduction</small>`;
}
function mountClientRatePreview() {
  const discount = document.querySelector('[name="discountPercent"]');
  if (!discount || document.querySelector('[data-client-rate-preview]')) return;
  const preview = document.createElement('div');
  preview.className = 'finance-note client-rate-preview';
  preview.dataset.clientRatePreview = 'true';
  discount.closest('.field')?.insertAdjacentElement('afterend', preview);
  updateClientRatePreview();
}
function updateFinancialRateLabels() {
  const financial = state.dashboard?.financial;
  if (!financial?.configured) return;
  const chartCaption = document.querySelector('.gain-panel small');
  if (chartCaption) chartCaption.textContent = `Calculé avec le tarif client de ${euros(financial.clientHourlyRate)}/h après réduction.`;
}
function darken(color) { const value = String(color || '').replace('#', ''); if (!/^[0-9a-f]{6}$/i.test(value)) return '#c9131a'; return `#${[0, 2, 4].map((offset) => Math.max(0, Math.round(parseInt(value.slice(offset, offset + 2), 16) * .78)).toString(16).padStart(2, '0')).join('')}`; }
function applyClientTheme() { const client = state.user?.role === 'CLIENT' ? state.user.client : null; const color = client?.primaryColor || state.appSettings?.primaryColor || '#ed1c24'; document.documentElement.style.setProperty('--red', color); document.documentElement.style.setProperty('--red-dark', darken(color)); document.documentElement.style.setProperty('--soft', `${color}1f`); document.querySelector('meta[name="theme-color"]')?.setAttribute('content', color); document.title = client ? `${client.name} · ${state.appSettings?.name || 'SupportApp'}` : (state.appSettings?.name || 'SupportApp'); }
function clientBrand() { const identity = state.user?.role === 'CLIENT' ? state.user.client : state.appSettings; if (identity?.logoUrl) return `<img class="client-brand-logo" src="${identity.logoUrl}" alt="${e(identity.name)}">`; if (identity) return `<div class="brand"><b>${e(identity.name)}</b><br><small>SUPPORTAPP</small></div>`; return '<div class="brand"><b>SYM</b> BOOST<br><small>SUPPORTAPP</small></div>'; }

async function boot() {
  try { state.appSettings = await api('/public-settings'); applyClientTheme(); } catch { /* La page de connexion garde son identité locale. */ }
  try { state.csrfToken = (await api('/auth/csrf')).csrfToken; } catch { root.innerHTML = '<div class="boot">SupportApp est indisponible.</div>'; return; }
  try { const session = await api('/auth/me'); state.user = session.user; state.csrfToken = session.csrfToken; state.appSettings = await api('/settings'); applyClientTheme(); await loadClients(); await renderApp(); } catch { renderLogin(); }
}
function renderLogin() {
  closeNavigation();
  document.querySelector('#toast-region')?.replaceChildren();
  const settings = state.appSettings || { name: 'SYM Boost Support', logoUrl: null };
  const brand = settings.logoUrl ? `<img class="login-brand-logo" src="${settings.logoUrl}" alt="${e(settings.name)}">` : `<div class="brand"><b>${e(settings.name)}</b></div>`;
  root.innerHTML = `<section class="login-shell theme-login"><header class="login-brand">${brand}<span>Espace de suivi projet</span></header><section class="login-card"><span class="login-mark" aria-hidden="true">${icon('lock-keyhole')}</span><h1>Connexion</h1><p>Accédez à votre espace ${e(settings.name)}.</p><form id="login-form"><div class="field"><label for="username">Identifiant</label><input id="username" name="username" autocomplete="username" required></div><div class="field"><label for="password">Mot de passe</label><input id="password" name="password" type="password" autocomplete="current-password" required></div><button class="btn btn-primary wide">${icon('log-in')}Se connecter</button></form><p class="hint login-security">${icon('shield-check')}Connexion sécurisée</p></section><footer class="login-footer">${e(settings.name)} · SupportApp</footer></section>`;
}
function activeClientIdentity() {
  const global = state.view === 'overview';
  const client = global ? null : currentClient();
  const name = global ? 'Tous les projets' : client?.name || 'Aucun client actif';
  const color = /^#[0-9a-f]{6}$/i.test(client?.primaryColor || '') ? client.primaryColor : '#686b72';
  return `<a class="active-client" href="/" data-view="dashboard" title="Retour à l’accueil" aria-label="Accueil · ${e(name)}"${state.view === 'dashboard' ? ' aria-current="page"' : ''} style="--active-client-color:${color}" data-active-client-id="${e(client?.id || '')}">
    <span class="active-client-mark" aria-hidden="true">${global ? icon('layout-dashboard') : `<span class="active-client-initials">${e(client ? initials(name) : '—')}</span>${client?.logoUrl ? `<img class="active-client-logo" src="${e(client.logoUrl)}" alt="" width="52" height="52">` : ''}`}</span>
    <div class="active-client-text"><span class="active-client-label"><i aria-hidden="true"></i>${global ? 'Pilotage global' : client ? 'Client actif' : 'Sélection du client'}</span><strong class="active-client-name">${e(name)}</strong></div>
  </a>`;
}
document.addEventListener('error', (event) => {
  if (event.target.matches?.('.active-client-logo, .portfolio-client-logo')) event.target.hidden = true;
}, true);
function navigationMenu() {
  const admin = state.user.role === 'ADMIN';
  const items = [
    ...(admin ? [{ view: 'overview', label: 'Vue globale', icon: 'chart-pie' }] : []),
    { view: 'dashboard', label: 'Vue d’ensemble', icon: 'layout-dashboard' },
    { view: 'tasks', label: 'Demandes', icon: 'clipboard-list' },
    ...(admin ? [
      { view: 'quotes', label: 'Devis rapides', icon: 'receipt-text' },
      { view: 'clients', label: 'Clients', icon: 'users-round', active: ['clients', 'client-config', 'client-finance'].includes(state.view) },
      { view: 'settings', label: 'Application', icon: 'settings', active: ['settings', 'modules'].includes(state.view) },
    ] : []),
  ];
  const client = currentClient();
  return `<dialog id="app-navigation" class="navigation-drawer" aria-labelledby="app-navigation-title">
    <header class="navigation-header"><div class="navigation-brand">${clientBrand()}</div><button type="button" class="navigation-close" data-action="close-navigation" aria-label="Fermer le menu" title="Fermer le menu">${icon('x')}</button></header>
    <div class="navigation-body"><h2 id="app-navigation-title">Menu</h2>${client ? `<div class="navigation-client"><span>Client actif</span><strong>${e(client.name)}</strong></div>` : ''}<nav class="navigation-links" aria-label="Navigation principale">${items.map((item) => {
      const active = item.active ?? state.view === item.view;
      return `<button type="button" data-view="${item.view}" class="navigation-link${active ? ' active' : ''}"${active ? ' aria-current="page"' : ''}><span class="navigation-item-icon">${icon(item.icon)}</span><span>${e(item.label)}</span>${icon('chevron-right')}</button>`;
    }).join('')}</nav></div>
    <footer class="navigation-footer"><div class="navigation-account"><span class="avatar">${e(initials(state.user.name))}</span><div><strong>${e(state.user.name)}</strong><small>${admin ? 'Administrateur' : 'Espace client'}</small></div></div><button type="button" class="navigation-logout" data-action="logout">${icon('log-out')}Déconnexion</button></footer>
  </dialog>`;
}
function openNavigation() {
  const menu = document.querySelector('#app-navigation');
  if (!menu || menu.open) return;
  menu.showModal();
  document.body.classList.add('navigation-open');
  document.querySelector('[data-action="open-navigation"]')?.setAttribute('aria-expanded', 'true');
  (menu.querySelector('[aria-current="page"]') || menu.querySelector('[data-view]'))?.focus();
}
function closeNavigation() {
  const menu = document.querySelector('#app-navigation');
  if (menu?.open) menu.close();
  document.body.classList.remove('navigation-open');
  document.querySelector('[data-action="open-navigation"]')?.setAttribute('aria-expanded', 'false');
}
document.addEventListener('close', (event) => {
  if (event.target.matches?.('.navigation-drawer')) closeNavigation();
}, true);
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Tab') return;
  const menu = document.querySelector('#app-navigation[open]');
  if (!menu) return;
  const buttons = [...menu.querySelectorAll('button:not(:disabled)')];
  const first = buttons[0], last = buttons[buttons.length - 1];
  if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
  else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
});
document.addEventListener('click', (event) => {
  if (!event.target.matches?.('.navigation-drawer')) return;
  const box = event.target.getBoundingClientRect();
  if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) closeNavigation();
});
function shell(body) {
  const admin = state.user.role === 'ADMIN';
  const clientFilter = admin && state.view !== 'overview' ? `<label class="client-switcher">Changer de client<select data-action="select-client" aria-label="Client actif">${state.clients.filter((client) => client.active).map((client) => `<option value="${client.id}" ${String(state.selectedClientId) === String(client.id) ? 'selected' : ''}>${e(client.name)}</option>`).join('')}</select></label>` : '';
  return `<div class="app-shell"><section class="workspace"><header class="topbar"><div class="topbar-start"><button type="button" class="navigation-toggle" data-action="open-navigation" aria-controls="app-navigation" aria-expanded="false" aria-haspopup="dialog" title="Ouvrir le menu">${icon('menu')}<span>Menu</span></button>${activeClientIdentity()}</div><div class="topbar-user">${clientFilter}<div class="topbar-account"><span>${e(state.user.name)}</span><small>${admin ? 'Administration' : 'Espace client'} · ${e(state.appSettings?.name || 'SupportApp')}</small></div><span class="avatar" title="${e(state.user.name)}">${e(initials(state.user.name))}</span></div></header><main class="content view-${e(state.view)}">${body}</main></section>${navigationMenu()}</div>`;
}
// Keep the application shell and filter focus while a view is refreshed.
function renderWorkspace(html) {
  state.taskObserver?.disconnect();
  const template = document.createElement('template');
  template.innerHTML = html;
  const current = root.querySelector('.workspace > main.content');
  const next = template.content.querySelector('.workspace > main.content');
  if (!current || !next) { root.replaceChildren(template.content); return; }
  const active = document.activeElement;
  const filter = active?.matches('[data-filter]') ? active.dataset.filter : null;
  const selection = filter && typeof active.selectionStart === 'number' ? [active.selectionStart, active.selectionEnd] : null;
  const sameContext = current.className === next.className
    && root.querySelector('[data-active-client-id]')?.dataset.activeClientId === template.content.querySelector('[data-active-client-id]')?.dataset.activeClientId;
  const scroll = { top: window.scrollY, left: window.scrollX };
  current.className = next.className;
  current.replaceChildren(...next.childNodes);
  for (const selector of ['.topbar-user', '.active-client']) {
    const existing = root.querySelector(selector), replacement = template.content.querySelector(selector);
    if (existing && replacement && existing.outerHTML !== replacement.outerHTML) existing.replaceWith(replacement);
  }
  const menu = root.querySelector('#app-navigation'), newMenu = template.content.querySelector('#app-navigation');
  if (menu && newMenu && menu.innerHTML !== newMenu.innerHTML) menu.replaceChildren(...newMenu.childNodes);
  if (filter) {
    const field = current.querySelector(`[data-filter="${CSS.escape(filter)}"]`);
    field?.focus({ preventScroll: true });
    if (field && selection) field.setSelectionRange(...selection);
  }
  if (sameContext) window.scrollTo(scroll.left, scroll.top);
  else window.scrollTo(0, 0);
}

async function renderApp() {
  if (state.view === 'overview') { state.overview = await api(overviewQuery()); state.overviewMonth = state.overview.month; selectOverviewDay(); renderWorkspace(shell(globalOverviewView())); }
  if (state.view === 'dashboard') { state.dashboard = await api(`/dashboard?${clientQuery()}`); renderWorkspace(shell(dashboardView())); }
  if (state.view === 'tasks') { state.taskPage = { offset: 0, hasMore: false, loading: false }; await loadTaskData(); renderWorkspace(shell(tasksView())); setupInfiniteScroll(); }
  if (state.view === 'clients') { await loadClients(); renderWorkspace(shell(clientsView())); }
  if (state.view === 'client-config') { await loadClients(); renderWorkspace(shell(clientConfigView(configuredClient()))); }
  if (state.view === 'client-finance') { await loadClients(); const client = configuredClient(); state.clientFinancial = client ? await api(`/clients/${client.id}/contract`) : null; if (state.contractDraftClientId !== String(client?.id || '')) { state.contractDraft = null; state.contractDraftClientId = String(client?.id || ''); } renderWorkspace(shell(clientFinanceView(client))); }
  if (state.view === 'modules') { state.modules = await api('/modules'); renderWorkspace(shell(modulesView())); }
  if (state.view === 'settings') { state.appSettings = await api('/settings'); renderWorkspace(shell(settingsView())); }
  if (state.view === 'quotes') { await loadQuotes(); renderWorkspace(shell(quotesView())); mountQuoteControls(); }
  if (state.view === 'client-finance') mountClientRatePreview();
  if (state.view === 'dashboard') updateFinancialRateLabels();
  refreshTimers();
}
function monthLabel(value) { return new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(new Date(`${value}-01T12:00:00`)); }
function marginTone(value) { return Number(value) < -0.005 ? 'loss' : Number(value) > 0.005 ? 'profit' : 'neutral'; }
function contractLabel(mode) { return ({ PACKAGE: 'Forfait à durée définie', ANNUAL_FIXED: 'Contrat annuel · montant fixe', ANNUAL_VARIABLE: 'Contrat annuel · montants variables' })[mode] || 'Contrat non configuré'; }
function serviceOption(code) { return SERVICE_OPTIONS.find((service) => service.code === code); }
function plural(count, singular, pluralLabel = `${singular}s`) { return `${count} ${count > 1 ? pluralLabel : singular}`; }
function icon(name) { return `<span class="ui-icon" style="--icon-source:url('/icons/lucide/${name}.svg')" aria-hidden="true"></span>`; }
function pageHeader({ eyebrow, title, subtitle = '', mark, actions = '', back = '', className = '' }) {
  return `<header class="page-header ${className}"><div class="page-heading-wrap">${back}<div class="page-heading"><span class="page-heading-mark" aria-hidden="true">${icon(mark)}</span><div><span class="eyebrow">${e(eyebrow)}</span><h1>${e(title)}</h1>${subtitle ? `<p>${e(subtitle)}</p>` : ''}</div></div></div>${actions}</header>`;
}
function configSectionHead(mark, title, subtitle, action = '', className = '') {
  return `<div class="config-section-head ${className}"><span class="config-index" aria-hidden="true">${icon(mark)}</span><div><h2>${e(title)}</h2>${subtitle ? `<p>${e(subtitle)}</p>` : ''}</div>${action}</div>`;
}
function metricCard(label, value, caption, mark, tone = 'blue') {
  return `<article class="metric theme-metric ${tone}"><span class="theme-metric-icon" aria-hidden="true">${icon(mark)}</span><div class="theme-metric-copy"><span>${e(label)}</span><strong>${e(value)}</strong><small>${e(caption)}</small></div></article>`;
}
function activityBadges(activity = {}) { return `<div class="activity-badges"><span class="activity-badge intervention">${icon('users-round')}${plural(Number(activity.interventions || 0), 'intervention')}</span><span class="activity-badge tasks">${icon('square-check')}${plural(Number(activity.tasks || 0), 'tâche')}</span><span class="activity-badge reviews">${icon('message-circle-more')}${plural(Number(activity.reviews || 0), 'avis répondu', 'avis répondus')}</span></div>`; }
function ledgerMonthParts(key) { const [month, year] = monthLabel(key).split(' '); return { month, year }; }
function monthlyLedger(financial) {
  const visible = Math.min(Math.max(4, state.monthlyVisible), financial.monthly.length);
  const months = financial.monthly.slice(0, visible);
  const remaining = financial.monthly.length - visible;
  const rows = months.map((item) => {
    const parts = ledgerMonthParts(item.key);
    const tone = marginTone(item.margin);
    return `<article class="ledger-row ${tone}">
      <button type="button" class="ledger-month" data-action="show-month-tasks" data-month="${item.key}" aria-label="Voir les tâches de ${e(monthLabel(item.key))}">
        <span class="ledger-calendar" aria-hidden="true">${icon('calendar-days')}</span><span><strong>${e(parts.month)}</strong><small>${e(parts.year)}</small></span>
      </button>
      <div class="ledger-amount ledger-revenue"><span class="ledger-cell-label">Budget mensuel</span><strong>${euros(item.revenue)}</strong></div>
      <button type="button" class="ledger-amount ledger-cost-link" data-action="show-month-tasks" data-month="${item.key}" aria-label="Voir les tâches consommées de ${e(monthLabel(item.key))}"><span class="ledger-cell-label">Consommé</span><strong>${euros(item.cost)}</strong></button>
      ${activityBadges(item.activity)}
      <div class="ledger-margin"><span class="ledger-cell-label">Solde</span><span class="ledger-margin-icon" aria-hidden="true">${icon(tone === 'loss' ? 'arrow-down' : 'arrow-up')}</span><strong>${euros(item.margin)}</strong></div>
    </article>`;
  }).join('');
  const more = remaining > 0 ? `<button type="button" class="ledger-more" data-action="show-more-ledger-months">Afficher 3 mois de plus</button>` : '';
  return `<section class="monthly-ledger" aria-label="Lecture mensuelle"><div class="ledger-title"><h3>${icon('chart-no-axes-column-increasing')}Lecture mensuelle</h3><span>Budget / consommé / activité / solde</span></div><div class="ledger-columns" aria-hidden="true"><span>Période</span><span>Budget mensuel</span><span>Consommé</span><span>Activité</span><span>Solde</span></div><div class="ledger-rows">${rows}</div>${more}</section>`;
}
function clientServiceCards(activity = {}, services = []) { if (!services.length) return ''; return `<section class="client-service-activity"><div class="client-activity-head"><div><span class="eyebrow">Prestations suivies</span><h2>Activité par prestation</h2></div><span>${e(monthLabel(new Date().toISOString().slice(0, 7)))}</span></div><div class="client-service-grid">${services.map((code) => { const service = serviceOption(code); if (!service) return ''; const metric = activity.services?.[code] || { tasks: 0, reviews: 0 }; const count = code === 'REVIEW_RESPONSES' ? metric.reviews : metric.tasks; return `<article><span>${e(service.label)}</span><strong>${count}</strong><small>${e(plural(count, service.countLabel))}</small></article>`; }).join('')}</div></section>`; }
function financeCharts(financial) { if (!financial?.configured) return ''; const data = financial.monthly.slice(-6); const ceiling = Math.max(1, ...data.flatMap((item) => [item.revenue, item.cost])); return `<section class="analytics-grid"><article class="panel chart-panel"><div class="panel-head"><div><span class="eyebrow">Revenus et production</span><h2>Lecture sur 6 mois</h2></div><span class="chart-key"><i></i> Revenu <i class="cost"></i> Valorisation</span></div><div class="bar-chart">${data.map((item) => `<div class="bar-group" title="${e(monthLabel(item.key))} : ${euros(item.revenue)} de revenu, ${euros(item.cost)} valorisés"><div class="bars"><span style="height:${Math.max(3, item.revenue / ceiling * 100)}%"></span><b style="height:${Math.max(3, item.cost / ceiling * 100)}%"></b></div><small>${e(monthLabel(item.key).slice(0, 4))}</small></div>`).join('')}</div></article><article class="panel gain-panel ${marginTone(financial.totals.margin)}"><span class="eyebrow">Niveau de gain</span><strong>${euros(financial.totals.margin)}</strong><p>${financial.totals.margin >= 0 ? 'La valeur contractuelle couvre la valorisation des heures réalisées.' : 'Le temps valorisé dépasse actuellement le revenu prévu. Ajustez le périmètre ou le contrat.'}</p><small>Calculé avec le taux standard développeur de ${euros(financial.developerHourlyRate)}/h.</small></article></section>`; }
function settingsView() {
  const settings = state.appSettings || {};
  return `${pageHeader({ eyebrow: 'Administration', title: 'Paramètres de l’application', subtitle: 'Marque, tarifs et objectif de travail quotidien.', mark: 'settings', actions: `<button type="button" class="btn btn-secondary" data-view="modules">${icon('clipboard-list')}Modules du projet</button>` })}
    <section class="settings-layout">
      <aside class="app-brand-preview" style="--brand-color:${e(settings.primaryColor || '#ed1c24')}">${settings.logoUrl ? `<img src="${e(settings.logoUrl)}" alt="${e(settings.name)}">` : `<strong>${e(initials(settings.name || 'SupportApp'))}</strong>`}<div><span>Marque de l’application</span><h2>${e(settings.name || 'SupportApp')}</h2><p>Identité de l’espace administrateur.</p></div></aside>
      <form id="app-settings-form" class="config-sections">
        <section class="config-section">${configSectionHead('pencil', 'Marque de l’application', 'Les chartes propres aux espaces clients sont conservées.')}
          <div class="config-fields two-columns"><div class="field"><label for="application-name">Nom de l’application</label><input id="application-name" name="applicationName" maxlength="80" value="${e(settings.name || '')}" required></div><div class="field"><label for="application-color">Couleur principale</label><input id="application-color" name="primaryColor" type="color" value="${e(settings.primaryColor || '#ed1c24')}" required></div><div class="field full"><label for="application-logo">Logo <small>JPG, PNG ou WebP · 5 Mo maximum</small></label><input id="application-logo" name="appLogo" type="file" accept="image/jpeg,image/png,image/webp"></div></div>
        </section>
        <section class="config-section">${configSectionHead('coins', 'Valorisation du temps', 'Le tarif de chaque client tient compte de sa réduction commerciale.')}
          <div class="config-fields two-columns"><div class="field"><label for="developer-rate">Taux standard développeur HT / heure</label><input id="developer-rate" name="developerHourlyRate" type="number" min="0" step="0.01" value="${e(settings.developerHourlyRate ?? 45)}" required></div><div class="finance-note"><strong>Consommation du budget</strong><span>Temps travaillé × tarif client après réduction</span></div></div>
        </section>
        <section class="config-section">${configSectionHead('clock-3', 'Objectif quotidien', 'Seuil de référence des journées travaillées et de la capacité théorique.')}
          <div class="config-fields two-columns"><div class="field"><label for="daily-work-hours">Heures de travail par jour</label><input id="daily-work-hours" name="dailyWorkHours" type="number" min="0.01" max="24" step="0.01" inputmode="decimal" value="${e(settings.dailyWorkHours ?? 8)}" required></div><div class="finance-note"><strong>Suivi de la journée</strong><span>Incomplète · objectif atteint · dépassement</span></div></div>
        </section>
        <div class="config-actions"><button class="btn btn-primary">${icon('save')}Enregistrer la configuration</button></div>
      </form>
    </section>`;
}
const PROJECT_STATUS = { CURRENT: 'En cours', UPCOMING: 'À venir', ENDED: 'Terminé', UNCONFIGURED: 'À configurer', SUSPENDED: 'Suspendu' };
const WORK_STATUS = { EMPTY: 'Aucune heure', INCOMPLETE: 'Journée incomplète', COMPLETE: 'Objectif atteint', OVER: 'Dépassement', FUTURE: 'À venir' };
const workHours = (seconds) => `${Math.floor(seconds / 3600)} h ${String(Math.floor(seconds % 3600 / 60)).padStart(2, '0')}`;
const compactWorkHours = (seconds) => `${Math.floor(seconds / 3600)}h${String(Math.floor(seconds % 3600 / 60)).padStart(2, '0')}`;
const frenchNumber = (number) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(number);
function overviewQuery() { return `/overview?month=${encodeURIComponent(state.overviewMonth)}&timeZone=${encodeURIComponent(Intl.DateTimeFormat().resolvedOptions().timeZone || 'Europe/Paris')}`; }
function selectOverviewDay() { const data = state.overview; if (!data.days.some((day) => day.key === state.overviewDay)) state.overviewDay = data.days.find((day) => day.today)?.key || data.days[0].key; }
function overviewBudgetSummary() {
  const data = state.overview, totals = data.totals, revenue = data.revenue;
  return `<article class="overview-monthly-revenue"><span class="overview-metric-icon blue">${icon('calendar-days')}</span><div><span>Revenu mensuel moyen</span><strong>${euros(revenue.monthlyAverage)}</strong><small>${euros(revenue.referenceBudget)} ÷ ${revenue.divisor} mois</small><small>${revenue.projectCount} contrat${revenue.projectCount > 1 ? 's' : ''} en cours et à venir · HT</small></div></article><article><span class="overview-metric-icon neutral">${icon('coins')}</span><div><span>Budgets cumulés</span><strong>${euros(totals.budget)}</strong><small>${totals.projectCount} projet${totals.projectCount > 1 ? 's' : ''} · toutes les périodes</small></div></article><article><span class="overview-metric-icon blue">${icon('chart-no-axes-column-increasing')}</span><div><span>Consommation totale</span><strong>${euros(totals.consumed)}</strong><small>Aux tarifs clients après réduction</small></div></article><article class="${totals.remaining < 0 ? 'over' : 'complete'}"><span class="overview-metric-icon">${icon('chart-pie')}</span><div><span>Solde global</span><strong>${euros(totals.remaining)}</strong><small>${totals.remaining < 0 ? 'Budgets cumulés dépassés' : 'Budget moins consommation'}</small></div></article><article><span class="overview-metric-icon amber">${icon('clock-3')}</span><div><span>Heures sur contrats</span><strong>${workHours(totals.durationSeconds)}</strong><small>Tous les intervenants · périodes contractuelles</small></div></article>`;
}
function overviewWorkSummary() {
  const data = state.overview, work = data.work, percent = work.todaySeconds / data.targetSeconds * 100;
  const difference = work.overSeconds ? `${duration(work.overSeconds)} au-delà de l’objectif` : work.remainingSeconds ? `${duration(work.remainingSeconds)} restantes` : 'Objectif quotidien atteint';
  return `<div class="overview-today ${work.status.toLowerCase()}"><div class="overview-today-head"><span>${icon('clock-3')} Aujourd’hui</span><span class="overview-status ${work.status.toLowerCase()}">${WORK_STATUS[work.status]}</span></div><div class="overview-today-hours"><strong>${workHours(work.todaySeconds)}</strong><span>sur ${frenchNumber(data.dailyWorkHours)} h</span></div><progress max="100" value="${Math.min(100, percent)}" aria-label="Objectif quotidien réalisé">${frenchNumber(percent)} %</progress><div class="overview-today-foot"><span>${e(difference)}</span><b>${frenchNumber(percent)} %</b></div>${work.activeTimers ? '<small class="overview-live">Chronomètre en cours</small>' : ''}</div><dl class="overview-work-totals"><div><dt>Cette semaine</dt><dd>${workHours(work.weekSeconds)}</dd></div><div><dt>${e(monthLabel(data.month))}</dt><dd>${workHours(work.monthSeconds)}</dd></div><div><dt>Total personnel</dt><dd>${workHours(work.totalSeconds)}</dd></div></dl>`;
}
function overviewCalendar() {
  const data = state.overview, offset = (data.days[0].weekday + 6) % 7;
  return `<div class="overview-weekdays" aria-hidden="true">${['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'].map((day) => `<span>${day}</span>`).join('')}</div><div class="overview-days">${'<span class="overview-calendar-gap" aria-hidden="true"></span>'.repeat(offset)}${data.days.map((day) => `<button type="button" class="overview-day ${day.status.toLowerCase()}${day.today ? ' today' : ''}" data-action="overview-day" data-day="${day.key}" aria-pressed="${day.key === state.overviewDay}" title="${day.key} · ${WORK_STATUS[day.status]} · ${workHours(day.durationSeconds)}"><span class="overview-day-date">${day.day}${day.today ? '<b>Aujourd’hui</b>' : ''}</span><strong>${compactWorkHours(day.durationSeconds)}</strong><progress max="100" value="${Math.min(100, day.percentage)}" aria-label="Objectif du ${day.key}"></progress><small>${day.status === 'FUTURE' ? 'À venir' : day.status === 'OVER' ? `+ ${compactWorkHours(day.overSeconds)}` : day.status === 'COMPLETE' ? 'Complet' : `${frenchNumber(day.percentage)} %`}</small></button>`).join('')}</div>`;
}
function overviewDayDetail() {
  const data = state.overview, day = data.days.find((item) => item.key === state.overviewDay);
  return `<header><span class="eyebrow">Détail de la journée</span><h3>${e(contractDateLabel(day.key))}</h3><span class="overview-status ${day.status.toLowerCase()}">${WORK_STATUS[day.status]}</span></header><dl><div><dt>Travaillé</dt><dd>${workHours(day.durationSeconds)}</dd></div><div><dt>Objectif</dt><dd>${frenchNumber(data.dailyWorkHours)} h</dd></div><div><dt>${day.overSeconds ? 'Dépassement' : 'Restant'}</dt><dd class="${day.overSeconds ? 'over-text' : ''}">${workHours(day.overSeconds || day.remainingSeconds)}</dd></div></dl><div class="overview-day-projects"><h4>Temps par projet</h4>${day.projects.length ? day.projects.map((project) => `<div><span>${e(project.name)}</span><strong>${workHours(project.durationSeconds)}</strong></div>`).join('') : `<p>${day.status === 'FUTURE' ? 'Aucune heure réalisée sur cette journée à venir.' : 'Aucune activité enregistrée.'}</p>`}</div>`;
}
function overviewForecast() {
  return `<div class="overview-table-wrap"><table class="overview-forecast-table"><thead><tr><th>Mois</th><th>Budget mensuel</th><th>Consommé</th><th>Charge restante estimée</th><th>Capacité calendaire restante</th><th>Équilibre</th></tr></thead><tbody>${state.overview.forecast.map((month) => `<tr class="${month.status.toLowerCase()}"><th scope="row">${e(monthLabel(month.key))}<small>${month.projectCount} projet${month.projectCount > 1 ? 's' : ''}</small></th><td data-label="Budget mensuel">${euros(month.budget)}</td><td data-label="Consommé">${euros(month.consumed)}</td><td data-label="Charge restante estimée">${month.unestimatedProjects ? 'Non estimable' : workHours(month.expectedSeconds)}</td><td data-label="Capacité restante">${workHours(month.capacitySeconds)}</td><td data-label="Équilibre"><span class="overview-status ${month.status.toLowerCase()}">${({ OVER: 'Surcharge théorique', AVAILABLE: 'Capacité disponible', UNKNOWN: 'Tarif nul', EMPTY: 'Aucun contrat' })[month.status]}</span></td></tr>`).join('')}</tbody></table></div>`;
}
function filteredOverviewProjects() {
  const needle = state.overviewSearch.trim().toLocaleLowerCase('fr');
  return state.overview.projects.filter((project) => (state.overviewScope === 'ALL' || project.status === state.overviewScope) && project.name.toLocaleLowerCase('fr').includes(needle));
}
function overviewProjectRows() {
  const projects = filteredOverviewProjects();
  return projects.length ? projects.map((project) => {
    const color = /^#[0-9a-f]{6}$/i.test(project.primaryColor || '') ? project.primaryColor : '#667085';
    return `<tr data-overview-project="${project.id}"><td class="overview-project-identity"><span class="overview-project-logo" style="--project-color:${color}">${e(initials(project.name))}${project.logoUrl ? `<img class="portfolio-client-logo" src="${e(project.logoUrl)}" alt="" loading="lazy">` : ''}</span><div><strong>${e(project.name)}</strong><small>${project.configured ? `${contractDateLabel(project.startsAt)} au ${contractDateLabel(project.endsAt)}` : 'Contrat à définir'}</small><span>${project.pendingTasks} en attente · ${project.inProgressTasks} en cours</span></div></td><td data-label="Budget">${project.configured ? euros(project.budget) : '—'}</td><td data-label="Consommé">${project.configured ? euros(project.consumed) : '—'}${project.configured ? `<progress max="100" value="${Math.min(100, project.percentage)}" class="${project.remaining < 0 ? 'over' : ''}" aria-label="Budget consommé de ${e(project.name)}"></progress>` : ''}</td><td data-label="Solde" class="${project.remaining < 0 ? 'over-text' : 'complete-text'}">${project.configured ? euros(project.remaining) : '—'}</td><td data-label="Heures">${workHours(project.durationSeconds)}</td><td data-label="Statut"><span class="overview-status ${project.status.toLowerCase()}">${PROJECT_STATUS[project.status]}</span></td><td class="overview-project-actions"><button type="button" data-action="select-client-card" data-id="${project.id}" title="Ouvrir le projet ${e(project.name)}" aria-label="Ouvrir le projet ${e(project.name)}" ${project.status === 'SUSPENDED' ? 'disabled' : ''}>${icon('chevron-right')}</button><button type="button" data-action="overview-contract" data-id="${project.id}" title="Gérer le contrat ${e(project.name)}" aria-label="Gérer le contrat ${e(project.name)}">${icon('settings')}</button></td></tr>`;
  }).join('') : '<tr><td colspan="7" class="overview-empty">Aucun projet pour cette sélection.</td></tr>';
}
function globalOverviewView() {
  const data = state.overview;
  const count = filteredOverviewProjects().length;
  return `<div class="global-overview">
    <header class="page-header overview-header"><div><span class="eyebrow">Pilotage de tous les projets</span><h1>Vue globale</h1><p>Budgets, activité réelle et capacité de travail.</p></div><div class="overview-header-actions"><span data-overview-updated>Actualisé à ${new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' }).format(new Date(data.generatedAt))}</span><button type="button" class="overview-icon-button" data-action="refresh-overview" title="Actualiser" aria-label="Actualiser la vue globale">${icon('refresh-cw')}</button><button type="button" class="btn btn-secondary" data-view="settings">${icon('settings')} Objectif quotidien</button></div></header>
    <section id="overview-budget-summary" class="overview-budget-summary" aria-label="Budgets de tous les projets">${overviewBudgetSummary()}</section>
    <section class="overview-section overview-work-section">
      <header class="overview-section-head"><div><h2>${icon('clock-3')} Mon activité quotidienne</h2><p>${e(data.work.userName)} · heures réellement enregistrées</p></div><span class="overview-goal">Objectif <strong>${frenchNumber(data.dailyWorkHours)} h/jour</strong></span></header>
      <div id="overview-work-summary" class="overview-work-summary">${overviewWorkSummary()}</div>
      <div class="overview-calendar-head"><h3 data-overview-month>${e(monthLabel(data.month))}</h3><label>Période<input type="month" data-overview-month-input value="${data.month}" aria-label="Mois d’activité"></label></div>
      <div class="overview-calendar-layout"><div id="overview-calendar">${overviewCalendar()}</div><aside id="overview-day-detail" class="overview-day-detail">${overviewDayDetail()}</aside></div>
      <div class="overview-legend"><span class="incomplete">Incomplète</span><span class="complete">Objectif atteint</span><span class="over">Dépassement</span><span class="future">À venir</span></div>
    </section>
    <section class="overview-section"><header class="overview-section-head"><div><h2>${icon('trending-up')} Prévision sur 6 mois</h2><p>Contrats en cours et à venir · budget disponible ÷ tarif client réduit · capacité sur les jours calendaires</p></div></header><div id="overview-forecast">${overviewForecast()}</div></section>
    <section class="overview-section">
      <header class="overview-section-head"><div><h2>${icon('users-round')} Tous les projets</h2><p data-overview-project-summary>${overviewProjectSummary()}</p></div><div class="overview-project-filters"><label class="overview-search">${icon('search')}<input type="search" data-overview-search value="${e(state.overviewSearch)}" placeholder="Rechercher un projet" aria-label="Rechercher un projet"></label><select data-overview-scope aria-label="Statut des projets"><option value="ALL">Tous les statuts</option>${Object.entries(PROJECT_STATUS).map(([status, label]) => `<option value="${status}" ${state.overviewScope === status ? 'selected' : ''}>${label}</option>`).join('')}</select></div></header>
      <div class="overview-project-count" data-overview-project-count aria-live="polite">${count} projet${count > 1 ? 's' : ''} affiché${count > 1 ? 's' : ''}</div>
      <div class="overview-table-wrap"><table class="overview-project-table"><thead><tr><th>Projet / contrat</th><th>Budget</th><th>Consommé</th><th>Solde</th><th>Temps travaillé</th><th>Statut</th><th>Actions</th></tr></thead><tbody id="overview-project-rows">${overviewProjectRows()}</tbody></table></div>
    </section>
  </div>`;
}
function overviewProjectSummary() {
  const totals = state.overview.totals;
  return `${totals.current} en cours · ${totals.upcoming} à venir · ${totals.ended} terminé${totals.ended > 1 ? 's' : ''}${totals.unconfigured ? ` · ${totals.unconfigured} à configurer` : ''}${totals.suspended ? ` · ${totals.suspended} suspendu${totals.suspended > 1 ? 's' : ''}` : ''}`;
}
function updateOverviewProjectList() {
  const rows = document.querySelector('#overview-project-rows'); if (!rows) return;
  rows.innerHTML = overviewProjectRows();
  const count = filteredOverviewProjects().length;
  document.querySelector('[data-overview-project-count]').textContent = `${count} projet${count > 1 ? 's' : ''} affiché${count > 1 ? 's' : ''}`;
  document.querySelector('[data-overview-project-summary]').textContent = overviewProjectSummary();
}
async function refreshOverview(manual = false) {
  if (state.overviewRefreshing || state.view !== 'overview') return;
  const month = state.overviewMonth; state.overviewRefreshing = true;
  const button = document.querySelector('[data-action="refresh-overview"]'); if (button) button.disabled = true;
  try {
    const data = await api(overviewQuery());
    if (state.view !== 'overview' || month !== state.overviewMonth) return;
    const focusedDay = document.activeElement?.matches('.overview-day') ? document.activeElement.dataset.day : null;
    state.overview = data; selectOverviewDay();
    for (const [id, markup] of [['overview-budget-summary', overviewBudgetSummary()], ['overview-work-summary', overviewWorkSummary()], ['overview-calendar', overviewCalendar()], ['overview-day-detail', overviewDayDetail()], ['overview-forecast', overviewForecast()]]) document.getElementById(id).innerHTML = markup;
    document.querySelector('[data-overview-month]').textContent = monthLabel(data.month);
    document.querySelector('.overview-goal strong').textContent = `${frenchNumber(data.dailyWorkHours)} h/jour`;
    document.querySelector('[data-overview-updated]').textContent = `Actualisé à ${new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' }).format(new Date(data.generatedAt))}`;
    updateOverviewProjectList();
    if (focusedDay) document.querySelector(`.overview-day[data-day="${focusedDay}"]`)?.focus({ preventScroll: true });
  } catch (error) {
    if (state.view === 'overview' && month === state.overviewMonth) {
      state.overviewMonth = state.overview.month;
      document.querySelector('[data-overview-month-input]').value = state.overview.month;
      document.querySelector('[data-overview-updated]').textContent = 'Actualisation indisponible';
    }
    if (manual) notify(error.message, true);
  }
  finally { state.overviewRefreshing = false; if (button?.isConnected) button.disabled = false; if (state.view === 'overview' && month !== state.overviewMonth) refreshOverview(manual); }
}
document.addEventListener('input', (event) => { if (event.target.matches('[data-overview-search]')) { state.overviewSearch = event.target.value; updateOverviewProjectList(); } });
document.addEventListener('change', (event) => {
  if (event.target.matches('[data-overview-scope]')) { state.overviewScope = event.target.value; updateOverviewProjectList(); }
  if (event.target.matches('[data-overview-month-input]')) { if (!event.target.value) { event.target.value = state.overviewMonth; return; } state.overviewMonth = event.target.value; refreshOverview(true); }
});
setInterval(() => { if (!document.hidden && state.view === 'overview') refreshOverview(); }, 30000);
function quoteDuration(value) { const minutes = Number(value || 0); return minutes >= 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60 ? String(minutes % 60).padStart(2, '0') : ''}`.trim() : `${minutes} min`; }
async function loadQuotes() { if (!state.selectedClientId) { state.quotes = []; return; } state.quotes = await api(`/quotes?clientId=${encodeURIComponent(state.selectedClientId)}`); }
function mountQuoteControls() {
  const footer = document.querySelector('.quote-footer');
  if (footer && state.quoteDraft.items.length && !footer.querySelector('[data-action="cancel-quote-draft"]')) {
    footer.insertAdjacentHTML('beforeend', `<button type="button" class="btn btn-secondary" data-action="cancel-quote-draft">${icon('x')}Annuler le brouillon</button>`);
  }
  document.querySelectorAll('.quote-history article').forEach((article, index) => {
    const quote = state.quotes[index];
    if (!quote) return;
    const badge = article.querySelector('.badge');
    if (quote.status === 'CANCELLED' && badge) {
      badge.textContent = 'Annulé';
      badge.className = 'badge pending';
      article.insertAdjacentHTML('beforeend', '<small>Cette estimation ne peut plus être intégrée aux tâches.</small>');
    }
    if (quote.status === 'ESTIMATED' && !article.querySelector('[data-action="cancel-quote"]')) {
      article.insertAdjacentHTML('beforeend', `<button type="button" class="btn btn-ghost small" data-action="cancel-quote" data-id="${quote.id}">${icon('x')}Annuler</button>`);
    }
  });
}
function openQuoteCancellation(id) {
  showModal(modal('Annuler le devis', 'Cette estimation et ses tâches à chiffrer seront supprimées de la liste.', `<div class="modal-actions"><button type="button" class="btn btn-secondary" data-action="close-modal">${icon('arrow-left')}Retour</button><button type="button" class="btn btn-danger" data-action="confirm-cancel-quote" data-id="${id}">${icon('x')}Annuler le devis</button></div>`, 'receipt-text'));
}
function quotesView() {
  const client = selectedClient(), items = state.quoteDraft.items || [];
  const quoteRows = items.length ? items.map((item, index) => `<div class="quote-item"><strong>${e(item.title)}</strong><span>${quoteDuration(item.estimatedMinutes)}</span><button type="button" class="btn btn-ghost small" data-action="remove-quote-item" data-id="${index}" title="Retirer cet élément" aria-label="Retirer ${e(item.title)}">${icon('x')}</button></div>`).join('') : '<div class="empty">Aucun élément à chiffrer.</div>';
  return `${pageHeader({ eyebrow: 'Chiffrage', title: 'Devis rapide', subtitle: `Estimation pour ${client?.name || 'le client sélectionné'}.`, mark: 'receipt-text', actions: `<button type="button" class="btn btn-secondary" data-view="dashboard">${icon('layout-dashboard')}Voir le tableau de bord</button>` })}
    <section class="quote-layout">
      <section class="panel quote-builder"><div class="panel-head"><div><h2>${icon('clipboard-list')}Éléments à chiffrer</h2><p>${e(client?.name || 'Client sélectionné')}</p></div><span class="badge pending">Brouillon</span></div>
        <form id="quote-item-form" class="quote-entry"><input name="title" placeholder="Nom de la tâche" aria-label="Nom de la tâche" maxlength="160" required><input name="estimatedMinutes" type="number" min="5" step="5" placeholder="Temps estimé (min)" aria-label="Temps estimé en minutes" required><button class="btn btn-primary">${icon('plus')}Ajouter</button></form>
        <div class="quote-items">${quoteRows}</div><div class="quote-footer"><span>${items.length} tâche${items.length > 1 ? 's' : ''} · ${quoteDuration(items.reduce((sum, item) => sum + Number(item.estimatedMinutes || 0), 0))}</span><button type="button" class="btn btn-primary" data-action="estimate-quote" ${items.length ? '' : 'disabled'}>${icon('coins')}Estimer le budget</button></div>
      </section>
      <aside class="panel quote-history"><div class="panel-head"><div><h2>${icon('history')}Estimations récentes</h2><p>Pour ${e(client?.name || 'ce client')}</p></div></div>
        ${state.quotes.length ? state.quotes.map((quote) => `<article><span class="badge ${quote.status === 'CONVERTED' ? 'done' : 'pending'}">${quote.status === 'CONVERTED' ? 'Intégré aux tâches' : 'À valider'}</span><strong>${euros(quote.estimatedAmount)}</strong><small>${quote.items.length} tâche${quote.items.length > 1 ? 's' : ''} · ${quoteDuration(quote.estimatedMinutes)} · ${euros(quote.rateApplied)}/h</small>${quote.status === 'ESTIMATED' ? `<button type="button" class="btn btn-secondary small" data-action="convert-quote" data-id="${quote.id}">${icon('square-check')}Intégrer aux tâches</button>` : ''}</article>`).join('') : '<div class="empty">Aucune estimation enregistrée.</div>'}
      </aside>
    </section>`;
}
function openQuoteRateModal() {
  const client = selectedClient(), standard = Number(state.appSettings?.developerHourlyRate ?? 45), discount = Number(client?.discountPercent || 0);
  const suggested = discountedClientRate(standard, discount);
  showModal(modal('Estimer le budget', `Taux standard : ${euros(standard)}/h${discount ? ` · réduction client : ${discount} %` : ''}`, `<form id="quote-rate-form"><p class="hint">Conserver le tarif client de <strong>${euros(suggested)}/h</strong> ?</p><div class="rate-choice"><button type="button" class="btn btn-secondary" data-action="quote-custom-rate">${icon('pencil')}Modifier le taux</button><button class="btn btn-primary" name="rateApplied" value="${suggested}">${icon('check')}Valider ce taux</button></div><div class="field quote-custom-rate" hidden><label for="custom-quote-rate">Taux appliqué HT / heure</label><input id="custom-quote-rate" name="customRate" type="number" min="0" step="0.01" value="${suggested}"></div></form>`, 'coins'));
}
function openCompletedTask() { loadTaskData().then(() => showModal(modal('Enregistrer une tâche réalisée', 'Saisissez une intervention déjà terminée, sans passer par une demande préalable.', `<form id="completed-task-form"><div class="config-fields two-columns"><div class="field"><label>Module</label><select name="moduleId">${state.modules.map((item) => `<option value="${item.id}">${e(item.name)}</option>`).join('')}</select></div><div class="field"><label>Type</label><select name="typeId">${state.types.map((item) => `<option value="${item.id}">${e(item.name)}</option>`).join('')}</select></div></div><div class="field"><label>Nom de la tâche</label><input name="title" maxlength="160" required></div><div class="field"><label>Détail</label><textarea name="description" required>Intervention réalisée.</textarea></div><div class="config-fields two-columns"><div class="field"><label>Date de réalisation</label><input name="completedAt" type="datetime-local" value="${new Date().toISOString().slice(0, 16)}" required></div><div class="field"><label>Temps passé (minutes)</label><input name="durationMinutes" type="number" min="1" step="1" required></div></div><div class="modal-actions"><button type="button" class="btn btn-secondary" data-action="close-modal">Annuler</button><button class="btn btn-primary">Enregistrer la tâche réalisée</button></div></form>`))).catch((error) => notify(error.message, true)); }
function clientRateBreakdown(contract) {
  const discount = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 }).format(contract.discountPercent);
  return `<dl class="client-rate-breakdown"><div><dt>Tarif standard</dt><dd data-client-rate="standard">${euros(contract.standardHourlyRate)}/h</dd></div><div><dt>Réduction commerciale</dt><dd data-client-rate="discount">${e(discount)} %</dd></div></dl><div class="client-rate-final"><span>Tarif final appliqué</span><strong data-client-rate="final">${euros(contract.clientHourlyRate)}/h</strong></div>`;
}
function clientContractSummary(contract) {
  if (!contract?.configured) return `<section class="client-contract-hero client-contract-empty"><div><span class="eyebrow">Votre contrat</span><h2>Contrat en cours de configuration</h2><p>Votre budget sera affiché dès sa confirmation.</p>${Number.isFinite(contract?.clientHourlyRate) ? `<div class="client-contract-pending-rate"><span>Votre tarif HT / heure</span>${clientRateBreakdown(contract)}</div>` : ''}</div></section>`;
  const consumption = contract.consumption;
  const exceeded = contract.remaining < 0;
  const percentage = contract.totalAmount > 0 ? `${frenchNumber(consumption.percentage)} %` : exceeded ? 'Budget dépassé' : '0 %';
  const progress = exceeded ? 100 : Math.max(0, Math.min(100, consumption.percentage));
  return `<section class="client-contract-hero" aria-label="Votre budget et votre consommation">
    <header class="client-contract-head"><div><span class="eyebrow">Votre contrat</span><h2>${contractLabel(contract.mode)}</h2><p>Du ${e(contractDateLabel(contract.contractStartedAt))} au ${e(contractDateLabel(contract.endsAt))} · ${contract.durationMonths} mois</p></div><span class="client-contract-status">${contract.alert?.level === 'EXPIRED' ? 'Contrat terminé' : 'Contrat actif'}</span></header>
    ${contract.alert ? `<div class="client-contract-alert ${contract.alert.level === 'EXPIRED' ? 'expired' : ''}">${e(contract.alert.message)}</div>` : ''}
    <div class="client-contract-kpis">
      <article data-client-budget="total"><span class="client-budget-icon" aria-hidden="true">${icon('coins')}</span><div><span>Budget total HT</span><strong>${euros(contract.totalAmount)}</strong><small>Pour toute la période</small></div></article>
      <article data-client-budget="rate"><span class="client-budget-icon blue" aria-hidden="true">${icon('clock-3')}</span><div><span>Votre tarif HT / heure</span>${clientRateBreakdown(contract)}</div></article>
      <article data-client-budget="consumed"><span class="client-budget-icon blue" aria-hidden="true">${icon('chart-no-axes-column-increasing')}</span><div><span>Consommé à ce jour HT</span><strong>${euros(consumption.total)}</strong><small>Temps réalisé au tarif de votre contrat</small></div></article>
      <article data-client-budget="remaining" class="${exceeded ? 'client-budget-over' : 'client-budget-available'}"><span class="client-budget-icon" aria-hidden="true">${icon(exceeded ? 'circle-alert' : 'chart-pie')}</span><div><span>${exceeded ? 'Dépassement du budget HT' : 'Reste à consommer HT'}</span><strong>${euros(Math.abs(contract.remaining))}</strong><small>${exceeded ? 'Au-delà du budget prévu' : 'Disponible sur toute la période'}</small></div></article>
    </div>
    <div class="client-budget-detail${exceeded ? ' over' : ''}"><div class="client-budget-progress"><div><span>Consommation du budget</span><strong>${e(percentage)}</strong></div><progress max="100" value="${progress}" aria-label="Consommation de votre budget">${e(percentage)}</progress></div><dl class="client-budget-month"><div><dt>Budget ${contract.current.key ? `· ${e(monthLabel(contract.current.key))}` : 'du mois'} HT</dt><dd>${euros(contract.current.amount)}</dd></div><div><dt>Consommé ce mois HT</dt><dd>${euros(consumption.month)}</dd></div></dl></div>
  </section>`;
}
function dashboardView() {
  const { stats, financial, contract, recentTasks } = state.dashboard, admin = state.user.role === 'ADMIN';
  const taskMetrics = `<section class="metrics task-metrics ${admin ? '' : 'client-task-metrics'}">${metricCard('En attente', stats.pending, 'À prendre en charge', 'clipboard-list', 'amber')}${metricCard('En cours', stats.inProgress, 'Suivi actif', 'play', 'blue')}${metricCard('Terminées', stats.done, `Sur ${stats.total} demandes`, 'square-check', 'green')}${metricCard('Temps cumulé', stats.durationLabel, 'Toutes demandes confondues', 'clock-3', 'blue')}</section>`;
  const adminFinance = !financial?.configured ? `<section class="finance-empty"><div><span class="eyebrow">Pilotage financier</span><h2>Le budget de ${e(selectedClient()?.name || 'ce client')} reste à configurer.</h2><p>Définissez la période, le budget global et la réduction commerciale pour suivre la consommation réelle.</p></div><button class="btn btn-primary" data-action="configure-selected-finance">Configurer le contrat</button></section>` : (() => {
    const consumption = financial.consumption || { total: 0, month: 0, week: 0, day: 0, percentage: 0 };
    const budgetRemaining = Math.max(0, Number(financial.totals.revenue || 0) - Number(consumption.total || 0));
    return `<section class="budget-overview" aria-label="Budget de ${e(financial.clientName)}">
      <header class="budget-contract-header">
        <span class="budget-contract-icon" aria-hidden="true">${icon('file-text')}</span>
        <div class="budget-contract-copy"><span class="eyebrow">Budget client · ${e(financial.clientName)}</span><h2>${euros(financial.totals.revenue)} sur ${financial.durationMonths} mois</h2><p>Du ${date(financial.contractStartedAt).split(' à ')[0]} au ${date(financial.endsAt).split(' à ')[0]} · tarif client ${euros(financial.clientHourlyRate)}/h après ${Number(financial.discountPercent || 0)} % de réduction</p></div>
        <button type="button" class="btn btn-secondary budget-contract-action" data-action="configure-selected-finance">${icon('settings')}Gérer le contrat</button>
      </header>
      ${financial.alert ? `<div class="contract-alert ${financial.alert.level === 'EXPIRED' ? 'expired' : ''}">${e(financial.alert.message)}</div>` : ''}
      <div class="budget-kpi-grid">
        <article class="budget-kpi budget-kpi-total"><span class="budget-kpi-icon" aria-hidden="true">${icon('coins')}</span><div class="budget-kpi-copy"><h3>Budget total</h3><strong>${euros(financial.totals.revenue)}</strong><small>${financial.durationMonths} mois de contrat</small></div></article>
        <article class="budget-kpi budget-kpi-consumed"><span class="budget-kpi-icon" aria-hidden="true">${icon('chart-no-axes-column-increasing')}</span><div class="budget-kpi-copy"><h3>Consommé à ce jour</h3><strong>${euros(consumption.total)}</strong><small>${consumption.percentage} % du budget</small></div></article>
        <article class="budget-kpi budget-kpi-remaining"><span class="budget-kpi-icon" aria-hidden="true">${icon('chart-pie')}</span><div class="budget-kpi-copy"><h3>Reste à consommer</h3><strong>${euros(budgetRemaining)}</strong><small>sur toute la période</small></div></article>
        <article class="budget-kpi budget-kpi-month"><span class="budget-kpi-icon" aria-hidden="true">${icon('calendar-days')}</span><div class="budget-kpi-copy"><h3>Ce mois</h3><strong>${euros(consumption.month)}</strong><small>au tarif client réduit</small></div></article>
        <article class="budget-kpi budget-kpi-periods"><div class="budget-period"><span class="budget-kpi-icon" aria-hidden="true">${icon('trending-up')}</span><div class="budget-kpi-copy"><h3>Cette semaine</h3><strong>${euros(consumption.week)}</strong></div><small>consommation hebdomadaire</small></div><div class="budget-period"><span class="budget-kpi-icon" aria-hidden="true">${icon('calendar')}</span><div class="budget-kpi-copy"><h3>Aujourd’hui</h3><strong>${euros(consumption.day)}</strong></div><small>consommation du jour</small></div></article>
      </div>
      ${monthlyLedger(financial)}
    </section>`;
  })();
  const clientAside = `<aside class="client-insight"><span class="eyebrow">Espace projet</span><h2>Vos demandes, en toute clarté.</h2><p>Suivez les demandes récentes et retrouvez leur historique au même endroit.</p><div class="insight-stat"><strong>${stats.done}</strong><span>demande${stats.done > 1 ? 's' : ''} finalisée${stats.done > 1 ? 's' : ''}</span></div></aside>`;
  const clientContract = admin ? '' : clientContractSummary(contract);
  const clientActivity = `<section class="client-activity-summary"><div class="client-activity-head"><div><span class="eyebrow">Activité du mois</span><h2>Suivi de vos prestations</h2></div><span>${e(monthLabel(new Date().toISOString().slice(0, 7)))}</span></div><div class="client-activity-kpis">${activityBadges(state.dashboard.activity)}</div><small>Les interventions excluent les tâches planifiées.</small></section>${clientServiceCards(state.dashboard.activity, contract?.services || [])}`;
  const actions = admin ? `<div class="header-actions"><button type="button" class="btn btn-secondary" data-action="open-completed-task">${icon('square-check')}Tâche réalisée</button><button type="button" class="btn btn-primary" data-action="open-wizard">${icon('plus')}Nouvelle tâche</button></div>` : `<button type="button" class="btn btn-primary" data-action="open-wizard">${icon('plus')}Nouvelle tâche</button>`;
  return `${pageHeader({ eyebrow: admin ? 'Pilotage client' : 'Espace client', title: admin ? 'Vue d’ensemble' : `Bonjour ${state.user.name}`, subtitle: admin ? 'Budget, consommation et activité du client.' : 'Activité et demandes de votre projet.', mark: 'layout-dashboard', actions, className: 'dashboard-header' })}${admin ? `${adminFinance}${financeCharts(financial)}` : `${clientContract}${taskMetrics}${clientActivity}`}<section class="grid-two dashboard-bottom ${admin ? '' : 'client-dashboard-bottom'}"><div class="panel recent-panel ${admin ? '' : 'client-recent-panel'}"><div class="panel-head"><div><h2>${icon('clipboard-list')}Dernières demandes</h2><p>Les évolutions les plus récentes du projet.</p></div><button type="button" class="btn btn-secondary small" data-view="tasks">${icon('chevron-right')}Tout voir</button></div>${taskList(recentTasks, true)}</div>${admin ? taskMetrics : clientAside}</section>`;
}
async function loadClients() {
  state.clients = await api('/clients');
  if (state.user?.role !== 'ADMIN') { state.selectedClientId = ''; return; }
  let preferredId = state.selectedClientId;
  if (!preferredId) {
    try { preferredId = localStorage.getItem(clientPreferenceKey()) || ''; }
    catch { /* Sans stockage disponible, le premier client actif est utilise. */ }
  }
  selectActiveClient(preferredId);
}
async function loadTaskData(append = false) { const params = new URLSearchParams({ ...state.filters, ...(state.selectedClientId ? { clientId: state.selectedClientId } : {}), limit: '12', offset: String(append ? state.taskPage.offset : 0) }); const client = selectedClient(); const moduleQuery = state.user.role === 'ADMIN' && state.selectedClientId ? `?clientId=${encodeURIComponent(state.selectedClientId)}` : ''; const [taskPage, modules, types] = await Promise.all([api(`/tasks?${params}`), api(`/modules${moduleQuery}`), api('/task-types')]); const serviceCodes = new Set(client?.services || []); const isContractClient = state.user.role === 'ADMIN' && client?.name !== 'SYM Boost'; state.tasks = append ? [...state.tasks, ...taskPage.items] : taskPage.items; state.taskPage = { ...state.taskPage, offset: taskPage.nextOffset, hasMore: taskPage.hasMore, loading: false, summary: taskPage.summary }; state.modules = isContractClient ? modules.filter((module) => module.serviceCode && (serviceCodes.size ? serviceCodes.has(module.serviceCode) : module.serviceCode === 'GENERAL_SUPPORT')) : modules; state.types = types; }
function taskFilterSummary() {
  const summary = state.taskPage.summary || { total: 0, durationLabel: '0 s', cost: 0 };
  return `<section class="task-filter-summary">${metricCard('Tâches trouvées', summary.total, 'Selon les filtres actifs', 'clipboard-list', 'blue')}${metricCard('Temps total', summary.durationLabel, 'Toutes les tâches sélectionnées', 'clock-3', 'amber')}${metricCard('Coût valorisé', euros(summary.cost), 'Au tarif client appliqué', 'coins', 'green')}</section>`;
}
function tasksView() {
  const actions = state.user.role === 'ADMIN' ? `<div class="header-actions"><button type="button" class="btn btn-secondary" data-action="open-completed-task">${icon('square-check')}Tâche réalisée</button><button type="button" class="btn btn-primary" data-action="open-wizard">${icon('plus')}Nouvelle tâche</button></div>` : `<button type="button" class="btn btn-primary" data-action="open-wizard">${icon('plus')}Nouvelle tâche</button>`;
  return `${pageHeader({ eyebrow: 'Demandes', title: 'Suivi des tâches', subtitle: 'Activité et demandes du client.', mark: 'clipboard-list', actions })}${taskFilterSummary()}
    <section class="panel"><div class="filters">
      <label class="filter-search">${icon('search')}<input data-filter="search" aria-label="Rechercher un titre ou une description" placeholder="Rechercher une tâche" value="${e(state.filters.search || '')}"></label>
      <select data-filter="status" aria-label="Statut des tâches"><option value="">Tous les statuts</option>${['PENDING', 'IN_PROGRESS', 'DONE'].map((item) => `<option value="${item}" ${state.filters.status === item ? 'selected' : ''}>${statusLabel[item]}</option>`).join('')}</select>
      <select data-filter="moduleId" aria-label="Module des tâches"><option value="">Tous les modules</option>${state.modules.filter((m) => m.active || state.user.role === 'ADMIN').map((m) => `<option value="${m.id}" ${String(state.filters.moduleId) === String(m.id) ? 'selected' : ''}>${e(m.name)}</option>`).join('')}</select>
      <select data-filter="typeId" aria-label="Type des tâches"><option value="">Tous les types</option>${state.types.map((type) => `<option value="${type.id}" ${String(state.filters.typeId) === String(type.id) ? 'selected' : ''}>${e(type.name)}</option>`).join('')}</select>
      <input type="month" data-filter="month" aria-label="Mois de création" value="${e(state.filters.month || '')}">
    </div>${state.user.role === 'ADMIN' ? `<label class="task-client-filter"><input type="checkbox" data-filter="creatorRole" value="CLIENT" ${state.filters.creatorRole === 'CLIENT' ? 'checked' : ''}><span>${icon('users-round')}Demandes du client uniquement</span></label>` : ''}${taskList(state.tasks)}<div class="task-sentinel" data-task-sentinel>${state.taskPage.hasMore ? '<span>Plus de demandes…</span>' : '<span>Toutes les demandes correspondantes sont affichées.</span>'}</div></section>`;
}
function taskList(tasks, compact = false) { if (!tasks.length) return '<div class="empty">Aucune demande ne correspond à ces critères.</div>'; return `<div class="task-list">${tasks.map((task) => taskCard(task, compact)).join('')}</div>`; }
function taskCard(task, compact) {
  const admin = state.user.role === 'ADMIN', pinLabel = task.pinned ? 'Retirer des tâches épinglées' : 'Épingler en haut de la liste';
  const pinControl = admin ? `<button type="button" class="task-pin-button ${task.pinned ? 'is-pinned' : ''}" data-action="toggle-task-pin" data-id="${task.id}" title="${pinLabel}" aria-label="${pinLabel}" aria-pressed="${Boolean(task.pinned)}">${icon(task.pinned ? 'pin-off' : 'pin')}</button>` : task.pinned ? `<span class="task-pin-indicator" title="Tâche épinglée en haut de la liste" aria-label="Tâche épinglée">${icon('pin')}</span>` : '';
  const timeControl = `<button type="button" class="btn btn-secondary small" data-action="edit-time" data-id="${task.id}">${icon('clock-3')}Temps</button>`;
  const viewControl = `<button type="button" class="btn btn-secondary small task-view-button" data-action="view-task" data-id="${task.id}" aria-label="Voir le ticket #${task.id}">${icon('file-text')}Voir</button>`;
  const compactActions = `<div class="task-actions">${pinControl}${viewControl}${admin ? timeControl : ''}</div>`;
  const actions = compact ? compactActions : `<div class="task-actions">${pinControl}${viewControl}${admin && task.status === 'PENDING' ? `<button type="button" class="btn btn-primary small" data-action="start-task" data-id="${task.id}">${icon('play')}Prendre en charge</button>` : ''}${admin && task.status === 'IN_PROGRESS' ? `<button type="button" class="btn btn-primary small" data-action="complete-task" data-id="${task.id}">${icon('check')}Terminer</button>` : ''}${(admin || (task.client.id === state.user.clientId && task.status === 'PENDING')) ? `<button type="button" class="btn btn-secondary small" data-action="edit-task" data-id="${task.id}">${icon('pencil')}Modifier</button>` : ''}${admin ? timeControl : ''}<button type="button" class="btn btn-secondary small" data-action="history" data-id="${task.id}">${icon('history')}Historique</button></div>`;
  const photos = task.attachments?.length ? `<div class="task-photos">${task.attachments.map((photo) => `<a href="${photo.url}" target="_blank" rel="noopener" title="Photo ${photo.phase === 'RESOLUTION' ? 'de résolution' : 'de demande'}"><img src="${photo.url}" alt="Photo liée à ${e(task.title)}"></a>`).join('')}</div>` : '';
  return `<article class="task-row ${task.pinned ? 'task-pinned' : ''}" data-task-id="${task.id}"><span class="task-number">#${task.id}</span><div class="task-body"><span class="task-module">${e(task.client.name)} · ${e(task.module.name)} · ${e(task.type.name)}${task.fromQuote ? ' · DEVIS VALIDÉ' : ''}</span><h3 class="task-title">${e(task.title)}</h3><div class="task-meta"><span>${e(task.creator.name)}</span><span>${date(task.createdAt)}</span><span class="badge ${statusClass[task.status]}">${task.fromQuote && task.status === 'PENDING' ? 'À faire' : statusLabel[task.status]}</span>${task.status === 'IN_PROGRESS' ? `<span class="timer" data-live-timer="${e(task.activeStartedAt)}">${e(task.durationLabel)}</span>` : `<span>${e(task.durationLabel)} · ${euros(task.cost)}</span>`}</div>${photos}</div>${actions}</article>`;
}
function taskSort(tasks) { const statusOrder = { IN_PROGRESS: 0, PENDING: 1, DONE: 2, CANCELLED: 2 }; return [...tasks].sort((left, right) => Number(right.pinned) - Number(left.pinned) || (statusOrder[left.status] ?? 3) - (statusOrder[right.status] ?? 3) || new Date(right.createdAt).getTime() - new Date(left.createdAt).getTime()); }
function refreshPinnedTask(task) { const replaceTask = (tasks) => taskSort(tasks.map((item) => item.id === task.id ? task : item)); if (state.view === 'tasks') state.tasks = replaceTask(state.tasks); if (state.dashboard?.recentTasks?.some((item) => item.id === task.id)) state.dashboard.recentTasks = replaceTask(state.dashboard.recentTasks); const list = document.querySelector('.task-list'); if (!list) return; const compact = state.view === 'dashboard'; const tasks = compact ? state.dashboard?.recentTasks || [] : state.tasks; list.outerHTML = taskList(tasks, compact); }
function clientsView() {
  const activeCount = state.clients.filter((client) => client.active).length;
  const accessCount = state.clients.filter((client) => client.account).length;
  const metrics = [
    { label: 'Clients configurés', value: state.clients.length, icon: 'users-round', tone: 'blue' },
    { label: 'Espaces actifs', value: activeCount, icon: 'square-check', tone: 'green' },
    { label: 'Accès créés', value: accessCount, icon: 'key-round', tone: 'amber' },
  ];
  const cards = state.clients.map((client) => {
    const current = String(client.id) === String(state.selectedClientId);
    const color = /^#[0-9a-f]{6}$/i.test(client.primaryColor || '') ? client.primaryColor : '#7183a2';
    const contract = client.billingMode === 'UNCONFIGURED' ? 'À configurer' : contractLabel(client.billingMode);
    const lastLogin = client.account?.lastLoginAt ? `Dernière connexion · ${date(client.account.lastLoginAt)}` : client.account ? 'Jamais connecté' : 'Aucun compte client';
    return `<article class="client-card${client.active ? '' : ' inactive'}${current ? ' selected' : ''}" data-client-card="${client.id}" style="--portfolio-client-color:${color}">
      <div class="portfolio-card-topline"><span class="portfolio-card-context">${icon(current ? 'square-check' : 'users-round')}${current ? 'Client affiché' : 'Espace client'}</span><span class="badge ${client.active ? 'done' : 'pending'}">${client.active ? 'Actif' : 'Suspendu'}</span></div>
      <div class="portfolio-card-identity"><span class="portfolio-client-mark" aria-hidden="true"><span>${e(initials(client.name))}</span>${client.logoUrl ? `<img class="portfolio-client-logo" src="${e(client.logoUrl)}" alt="" width="72" height="72">` : ''}</span><h2>${e(client.name)}</h2></div>
      <div class="client-access${client.account ? '' : ' unconfigured'}">${icon('key-round')}<div><span class="portfolio-detail-label">Accès client</span><strong>${e(client.account?.username || 'Non configuré')}</strong><small>${e(lastLogin)}</small></div></div>
      <dl class="client-card-stats"><div><dt>Contrat</dt><dd>${e(contract)}</dd></div><div class="portfolio-client-budget"><dt>Budget global HT</dt><dd>${euros(client.budgetInitial)}</dd></div></dl>
      <div class="client-card-actions"><button type="button" class="btn btn-secondary" data-action="configure-client" data-id="${client.id}" aria-label="Ouvrir la fiche de ${e(client.name)}">${icon('settings')}Fiche</button><button type="button" class="btn btn-secondary" data-action="configure-finance" data-id="${client.id}" aria-label="Gérer le contrat de ${e(client.name)}">${icon('file-text')}Contrat</button>${client.active ? `<button type="button" class="btn ${current ? 'portfolio-current-button' : 'btn-primary'}" data-action="select-client-card" data-id="${client.id}" aria-label="${current ? 'Client affiché' : 'Afficher'} : ${e(client.name)}" ${current ? 'disabled' : ''}>${icon(current ? 'square-check' : 'chevron-right')}${current ? 'Affiché' : 'Afficher'}</button>` : ''}</div>
    </article>`;
  }).join('');
  return `<section class="clients-portfolio"><header class="page-header"><div class="portfolio-page-heading"><span class="portfolio-heading-icon" aria-hidden="true">${icon('users-round')}</span><div><span class="eyebrow">Portefeuille clients</span><h1>Clients</h1></div></div><button type="button" class="btn btn-primary portfolio-add-client" data-action="new-client">${icon('plus')}Ajouter un client</button></header>
    <section class="portfolio-metrics" aria-label="Statistiques clients">${metrics.map((metric) => `<article class="portfolio-metric ${metric.tone}"><span class="portfolio-metric-icon" aria-hidden="true">${icon(metric.icon)}</span><div><span>${metric.label}</span><strong>${metric.value}</strong></div></article>`).join('')}</section>
    ${cards ? `<section class="client-grid" aria-label="Liste des clients">${cards}</section>` : `<div class="portfolio-empty">${icon('users-round')}<h2>Aucun client</h2><button type="button" class="btn btn-primary" data-action="new-client">${icon('plus')}Ajouter un client</button></div>`}
  </section>`;
}
function modulesView() {
  const active = state.modules.filter((module) => module.active).length;
  return `${pageHeader({ eyebrow: 'Paramètres', title: 'Modules du projet', subtitle: 'Organisation des modules et conservation de leur historique.', mark: 'settings', actions: `<button type="button" class="btn btn-primary" data-action="add-module">${icon('plus')}Ajouter un module</button>` })}
    <section class="metrics module-metrics">${metricCard('Modules', state.modules.length, 'Catalogue du projet', 'clipboard-list')}${metricCard('Actifs', active, 'Disponibles dans les demandes', 'square-check', 'green')}${metricCard('Inactifs', state.modules.length - active, 'Historique conservé', 'history', 'amber')}</section>
    <section class="panel"><div class="module-list">${state.modules.map((module, index) => `<div class="module-row ${module.active ? '' : 'inactive'}">
      <div class="module-identity"><span class="module-mark" aria-hidden="true">${icon('clipboard-list')}</span><div><strong>${e(module.name)}</strong><small>${module.active ? 'Module actif' : 'Module désactivé'}</small></div></div>
      <button type="button" class="btn btn-secondary small" data-action="rename-module" data-id="${module.id}">${icon('pencil')}Renommer</button>
      <button type="button" class="module-toggle" role="switch" aria-checked="${Boolean(module.active)}" aria-label="Activer ${e(module.name)}" data-action="toggle-module" data-id="${module.id}" data-active="${module.active ? 0 : 1}"><span class="module-switch-track" aria-hidden="true"></span>${module.active ? 'Activé' : 'Désactivé'}</button>
      <span class="module-order"><button type="button" class="btn btn-ghost small" data-action="move-module" data-id="${module.id}" data-direction="-1" title="Monter le module" aria-label="Monter ${e(module.name)}" ${index === 0 ? 'disabled' : ''}>${icon('chevron-up')}</button><button type="button" class="btn btn-ghost small" data-action="move-module" data-id="${module.id}" data-direction="1" title="Descendre le module" aria-label="Descendre ${e(module.name)}" ${index === state.modules.length - 1 ? 'disabled' : ''}>${icon('chevron-down')}</button></span>
    </div>`).join('') || '<div class="empty">Aucun module configuré.</div>'}</div></section>`;
}
function clientConfigView(client) {
  return clientIdentityView(client);
  const isNew = !client;
  const account = client?.account;
  const report = state.clientDashboard?.settings;
  const contractDate = client?.contractStartedAt ? String(client.contractStartedAt).slice(0, 10) : '';
  const selected = String(client?.id || '') === String(state.selectedClientId);
  const logo = client?.logoUrl ? `<img src="${client.logoUrl}" alt="Logo ${e(client.name)}">` : `<span class="client-logo-placeholder large">${initials(client?.name || 'Nouveau client')}</span>`;
  const contractStats = report ? `<div class="contract-kpis"><article><span>Ce mois</span><strong>${euros(report.monthlyConsumed)}</strong></article><article><span>Depuis le début</span><strong>${euros(report.contractConsumed)}</strong></article><article><span>Reste disponible</span><strong>${euros(report.budgetRemaining)}</strong></article></div>` : '';
  return `<header class="page-header config-header"><div><button type="button" class="back-link" data-view="clients">← Retour aux clients</button><span class="eyebrow">${isNew ? 'Nouveau client' : 'Configuration client'}</span><h1>${e(client?.name || 'Créer un client')}</h1><p>${isNew ? 'Créez son espace, son contrat et ses accès dans une seule fiche structurée.' : 'Identité, charte, contrat et accès de cet espace client.'}</p></div>${!isNew ? `<div class="config-status"><span class="badge ${client.active ? 'done' : 'pending'}">${client.active ? 'Espace actif' : 'Espace suspendu'}</span>${selected ? '<span class="current-client">Client affiché</span>' : `<button type="button" class="btn btn-secondary small" data-action="select-config-client" data-id="${client.id}">Afficher ses données</button>`}</div>` : ''}</header><form id="client-config-form" data-id="${client?.id || ''}" enctype="multipart/form-data"><section class="client-config-layout"><aside class="brand-preview"><div class="brand-preview-mark" style="--client-color:${e(client?.primaryColor || '#ed1c24')}">${logo}</div><h2>${e(client?.name || 'Votre client')}</h2><p>${isNew ? 'L’aperçu sera disponible après l’enregistrement.' : 'La couleur et le logo seront appliqués automatiquement à son espace.'}</p>${contractStats}</aside><div class="config-sections"><section class="config-section"><div class="config-section-head"><span class="config-index">01</span><div><h2>Identité et charte</h2><p>Informations visibles dans l’espace client.</p></div></div><div class="config-fields two-columns"><div class="field"><label>Nom du client</label><input name="name" maxlength="100" value="${e(client?.name || '')}" required></div><div class="field"><label>Couleur principale</label><input name="primaryColor" type="color" value="${e(client?.primaryColor || '#ed1c24')}" required></div><div class="field full"><label>Logo <small>Optionnel · JPG, PNG ou WebP · 5 Mo maximum</small></label><input name="logo" type="file" accept="image/jpeg,image/png,image/webp"></div></div></section><section class="config-section"><div class="config-section-head"><span class="config-index">02</span><div><h2>Contrat et budget</h2><p>Les consommations sont calculées exclusivement pour ce client.</p></div></div><div class="config-fields three-columns"><div class="field"><label>Début du contrat</label><input name="contractStartedAt" type="date" value="${e(contractDate)}" required></div><div class="field"><label>Budget contractuel</label><input name="budgetInitial" type="number" min="0" step="0.01" value="${e(client?.budgetInitial ?? '')}" required></div><div class="field"><label>Taux horaire</label><input name="hourlyRate" type="number" min="0" step="0.01" value="${e(client?.hourlyRate ?? '45')}" required></div></div></section><section class="config-section"><div class="config-section-head"><span class="config-index">03</span><div><h2>Accès client</h2><p>${account?.lastLoginAt ? `Dernière connexion : ${date(account.lastLoginAt)}.` : account ? 'Le client ne s’est pas encore connecté.' : 'Aucun accès n’est encore créé.'}</p></div></div><div class="config-fields two-columns"><div class="field"><label>Identifiant</label><input name="username" autocomplete="username" value="${e(account?.username || '')}"></div><div class="field"><label>${account ? 'Nouveau mot de passe' : 'Mot de passe initial'}</label><input name="password" type="password" autocomplete="new-password" placeholder="${account ? 'Laisser vide pour conserver' : '8 caractères minimum'}"></div></div>${!isNew ? `<label class="toggle-row"><input name="active" type="checkbox" ${client.active ? 'checked' : ''}> Autoriser l’accès à cet espace client</label>` : ''}</section><div class="config-actions"><button type="button" class="btn btn-secondary" data-view="clients">Annuler</button><button class="btn btn-primary">${isNew ? 'Créer le client' : 'Enregistrer les modifications'}</button></div></div></section></form>`;
}
function clientIdentityView(client) {
  const isNew = !client;
  const account = client?.account;
  const selected = String(client?.id || '') === String(state.selectedClientId);
  const logo = client?.logoUrl ? `<img src="${client.logoUrl}" alt="Logo ${e(client.name)}">` : `<span class="client-logo-placeholder large">${initials(client?.name || 'Nouveau client')}</span>`;
  const actions = !isNew ? `<div class="config-status"><span class="badge ${client.active ? 'done' : 'pending'}">${client.active ? 'Espace actif' : 'Espace suspendu'}</span>${selected ? '<span class="current-client">Client affiché</span>' : `<button type="button" class="btn btn-secondary small" data-action="select-config-client" data-id="${client.id}">${icon('chevron-right')}Afficher ses données</button>`}</div>` : '';
  return `${pageHeader({ eyebrow: isNew ? 'Nouveau client' : 'Fiche client', title: client?.name || 'Créer un client', subtitle: 'Identité visuelle et accès à l’espace client.', mark: 'users-round', actions, className: 'config-header', back: `<button type="button" class="back-link" data-view="clients">${icon('arrow-left')}Retour aux clients</button>` })}
    <section class="client-config-layout">
      <aside class="brand-preview"><div class="brand-preview-mark" style="--client-color:${e(client?.primaryColor || '#ed1c24')}">${logo}</div><h2>${e(client?.name || 'Votre client')}</h2><p>${isNew ? 'Nouveau profil client' : 'Identité de l’espace client'}</p>${!isNew ? `<div class="identity-actions"><button type="button" class="btn btn-primary wide" data-action="configure-finance" data-id="${client.id}">${icon('file-text')}Contrat et budget</button><small>Budget, période et prestations.</small></div>` : ''}</aside>
      <form id="client-config-form" data-id="${client?.id || ''}" enctype="multipart/form-data" class="config-sections">
        <section class="config-section">${configSectionHead('pencil', 'Identité et charte', 'Informations visibles dans l’espace client.')}
          <div class="config-fields two-columns"><div class="field"><label for="client-name">Nom du client</label><input id="client-name" name="name" maxlength="100" value="${e(client?.name || '')}" required></div><div class="field"><label for="client-color">Couleur principale</label><input id="client-color" name="primaryColor" type="color" value="${e(client?.primaryColor || '#ed1c24')}" required></div><div class="field full"><label for="client-logo">Logo <small>JPG, PNG ou WebP · 5 Mo maximum</small></label><input id="client-logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp"></div></div>
        </section>
        <section class="config-section">${configSectionHead('key-round', 'Accès client', account?.lastLoginAt ? `Dernière connexion : ${date(account.lastLoginAt)}.` : account ? 'Le client ne s’est pas encore connecté.' : 'Aucun accès créé.')}
          <div class="config-fields two-columns"><div class="field"><label for="client-username">Identifiant</label><input id="client-username" name="username" autocomplete="username" value="${e(account?.username || '')}"></div><div class="field"><label for="client-password">${account ? 'Nouveau mot de passe' : 'Mot de passe initial'}</label><input id="client-password" name="password" type="password" autocomplete="new-password" placeholder="${account ? 'Laisser vide pour conserver' : '8 caractères minimum'}"></div></div>
          ${!isNew ? `<label class="toggle-row"><input name="active" type="checkbox" ${client.active ? 'checked' : ''}>Autoriser l’accès à cet espace client</label>` : ''}
        </section>
        <div class="config-actions"><button type="button" class="btn btn-secondary" data-view="clients">${icon('x')}Annuler</button><button class="btn btn-primary">${icon(isNew ? 'plus' : 'save')}${isNew ? 'Créer le client' : 'Enregistrer les modifications'}</button></div>
      </form>
    </section>`;
}
function contractMonthCount(startDate, endDate) {
  const start = new Date(`${startDate}T12:00:00`);
  const end = new Date(`${endDate}T12:00:00`);
  if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;
  return (end.getFullYear() - start.getFullYear()) * 12 + end.getMonth() - start.getMonth() + 1;
}
function defaultContractEnd(startDate, durationMonths = 3) {
  const start = new Date(`${startDate}T12:00:00`);
  const end = new Date(start.getFullYear(), start.getMonth() + Math.max(1, Number(durationMonths) || 3), 0);
  return end.toISOString().slice(0, 10);
}
function financialDraft(financial) {
  if (state.contractDraft) return state.contractDraft;
  const contractStartedAt = financial?.contractStartedAt?.slice(0, 10) || new Date().toISOString().slice(0, 10);
  return { billingMode: 'PACKAGE', revision: financial?.revision, contractStartedAt, contractEndsAt: financial?.contractEndsAt?.slice(0, 10) || financial?.endsAt?.slice(0, 10) || defaultContractEnd(contractStartedAt, financial?.durationMonths || 3), discountPercent: financial?.discountPercent ?? 0, totalAmount: financial?.budgetInitial ?? '', services: financial?.services || [] };
}
function contractBudgetPreview(financial, draft) {
  const preserved = financial?.hasMonthlySchedule
    && draft.contractStartedAt === financial.contractStartedAt?.slice(0, 10)
    && draft.contractEndsAt === financial.contractEndsAt?.slice(0, 10)
    && Math.round(Number(draft.totalAmount) * 100) === Math.round(financial.budgetInitial * 100);
  if (preserved) return `<strong>Répartition mensuelle conservée</strong><span>${financial.durationMonths} mois · ${euros(financial.totals.revenue)} au total</span><details class="contract-schedule"><summary>Montants par mois</summary><dl>${financial.monthly.map((month) => `<div><dt>${e(monthLabel(month.key))}</dt><dd>${euros(month.revenue)}</dd></div>`).join('')}</dl></details>`;
  const months = contractMonthCount(draft.contractStartedAt, draft.contractEndsAt);
  return `<strong>Répartition automatique</strong><span>${months ? `${months} mois · ${euros(Math.round(Number(draft.totalAmount || 0) / months * 100) / 100)}/mois` : 'Choisissez une période valide'}</span><small>Le dernier mois reçoit l’éventuel écart d’arrondi.</small>`;
}
function clientFinanceView(client) {
  if (!client) return '<section class="finance-empty"><h2>Client introuvable</h2><p>Sélectionnez un client dans le portefeuille.</p></section>';
  const financial = state.clientFinancial;
  const draft = financialDraft(financial);
  const serviceChoices = SERVICE_OPTIONS.map((service) => `<label class="service-choice ${draft.services?.includes(service.code) ? 'selected' : ''}"><input name="services" type="checkbox" value="${service.code}" ${draft.services?.includes(service.code) ? 'checked' : ''}><span><strong>${e(service.label)}</strong><small>${e(service.description)}</small></span></label>`).join('');
  const consumption = financial?.consumption || { total: 0, percentage: 0 };
  const remaining = financial?.configured ? financial.totals.revenue - consumption.total : 0;
  const percentage = financial?.totals.revenue > 0 ? consumption.total / financial.totals.revenue * 100 : 0;
  const summary = financial?.configured ? `<aside class="finance-summary">
    <span class="finance-summary-mark" aria-hidden="true">${icon('file-text')}</span><span class="eyebrow">Budget actuel</span><h2>${euros(financial.totals.revenue)}</h2>
    <div class="finance-summary-progress${remaining < 0 ? ' over' : ''}"><div><span>Budget consommé</span><b>${frenchNumber(percentage)} %</b></div><progress max="100" value="${Math.min(100, percentage)}" aria-label="Budget consommé"></progress></div>
    <dl><div class="summary-consumed"><dt>${icon('chart-no-axes-column-increasing')}Consommé à ce jour</dt><dd>${euros(consumption.total)}</dd></div><div class="${remaining < 0 ? 'summary-over' : 'summary-remaining'}"><dt>${icon(remaining < 0 ? 'circle-alert' : 'chart-pie')}${remaining < 0 ? 'Dépassement du budget' : 'Reste disponible'}</dt><dd>${euros(Math.abs(remaining))}</dd></div><div><dt>${icon('coins')}Taux client</dt><dd>${euros(financial.clientHourlyRate)}/h</dd></div><div><dt>${icon('calendar-days')}Fin de contrat</dt><dd>${e(contractDateLabel(financial.endsAt))}</dd></div></dl>
  </aside>` : `<aside class="finance-summary empty-summary"><span class="finance-summary-mark" aria-hidden="true">${icon('file-text')}</span><span class="eyebrow">Budget client</span><h2>Contrat à définir</h2><p>Période, budget global et prestations incluses.</p></aside>`;
  const extension = financial?.configured ? `<button type="button" class="btn btn-secondary contract-extend-button" data-action="extend-contract" data-id="${client.id}" ${financial.durationMonths >= 60 ? 'disabled title="Durée maximale de 60 mois atteinte"' : ''}>${icon('calendar-days')} Prolonger d’un mois</button>` : '';
  return `${pageHeader({ eyebrow: 'Contrat et budget', title: client.name, subtitle: 'Consommation au tarif client après réduction.', mark: 'file-text', className: 'config-header', back: `<button type="button" class="back-link" data-action="configure-client" data-id="${client.id}">${icon('arrow-left')}Retour à la fiche client</button>`, actions: `<button type="button" class="btn btn-secondary" data-view="dashboard">${icon('layout-dashboard')}Voir le tableau de bord</button>` })}
    <section class="finance-config-layout">${summary}
      <form id="client-finance-form" data-id="${client.id}" class="finance-form">
        <input name="billingMode" type="hidden" value="PACKAGE"><input name="revision" type="hidden" value="${e(draft.revision || '')}">
        <section class="config-section">${configSectionHead('calendar-days', 'Période et budget', 'Les prolongations conservent les montants des mois précédents.', extension, 'contract-period-head')}
          <div class="config-fields two-columns finance-basics">
            <div class="field"><label for="contract-start">Début du contrat</label><input id="contract-start" data-contract-date name="contractStartedAt" type="date" value="${e(draft.contractStartedAt)}" required></div>
            <div class="field"><label for="contract-end">Fin du contrat</label><input id="contract-end" data-contract-date name="contractEndsAt" type="date" min="${e(draft.contractStartedAt)}" value="${e(draft.contractEndsAt)}" required></div>
            <div class="field"><label for="contract-budget">Budget global HT</label><input id="contract-budget" name="totalAmount" type="number" min="0" step="0.01" value="${e(draft.totalAmount)}" required></div>
            <div class="field"><label for="contract-discount">Réduction commerciale (%)</label><input id="contract-discount" name="discountPercent" type="number" min="0" max="100" step="0.01" value="${e(draft.discountPercent)}" required></div>
            <div class="finance-note budget-split-preview">${contractBudgetPreview(financial, draft)}</div>
          </div>
        </section>
        <section class="config-section">${configSectionHead('square-check', 'Prestations suivies', 'Prestations incluses dans le suivi de ce client.')}<div class="service-choice-grid">${serviceChoices}</div></section>
        <div class="config-actions"><button type="button" class="btn btn-secondary" data-action="configure-client" data-id="${client.id}">${icon('arrow-left')}Retour</button><button class="btn btn-primary">${icon('save')}Enregistrer le contrat</button></div>
      </form>
    </section>`;
}
const contractDateLabel = (value) => new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeZone: 'UTC' }).format(new Date(value));
function extensionEndDate(value) {
  const end = new Date(value), year = end.getUTCFullYear(), month = end.getUTCMonth(), day = end.getUTCDate();
  const last = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
  const nextLast = new Date(Date.UTC(year, month + 2, 0)).getUTCDate();
  return new Date(Date.UTC(year, month + 1, day === last ? nextLast : Math.min(day, nextLast))).toISOString();
}
function openContractExtension() {
  const financial = state.clientFinancial, form = document.querySelector('#client-finance-form');
  if (!financial?.configured || !form || document.querySelector('#contract-extension-dialog')) return;
  const values = Object.fromEntries(new FormData(form));
  const services = [...form.querySelectorAll('[name="services"]:checked')].map((input) => input.value).sort();
  const dirty = values.contractStartedAt !== financial.contractStartedAt.slice(0, 10)
    || values.contractEndsAt !== financial.contractEndsAt.slice(0, 10)
    || Number(values.totalAmount) !== Number(financial.budgetInitial)
    || Number(values.discountPercent) !== Number(financial.discountPercent)
    || JSON.stringify(services) !== JSON.stringify([...financial.services].sort());
  if (dirty) { notify('Enregistrez les modifications du contrat avant de le prolonger.', true); return; }
  const lastMonth = financial.monthly.at(-1), end = extensionEndDate(financial.contractEndsAt);
  const start = new Date(financial.contractEndsAt); start.setUTCDate(start.getUTCDate() + 1);
  const html = `<dialog id="contract-extension-dialog" class="contract-extension-dialog" aria-labelledby="contract-extension-title"><header class="extension-head"><span class="extension-icon">${icon('calendar-days')}</span><div><span class="eyebrow">${e(financial.clientName)}</span><h2 id="contract-extension-title">Prolonger le contrat</h2></div><button type="button" class="extension-close" data-action="close-contract-extension" aria-label="Fermer" title="Fermer">${icon('x')}</button></header><form id="contract-extension-form" data-id="${financial.clientId}" data-price="${lastMonth.revenue}" data-budget="${financial.totals.revenue}"><input name="revision" type="hidden" value="${e(financial.revision)}"><div class="extension-period"><span>Mois ajouté · ${e(monthLabel(end.slice(0, 7)))}</span><strong>${contractDateLabel(start)} au ${contractDateLabel(end)}</strong></div><fieldset class="extension-pricing"><legend>Prix du mois de prolongation</legend><label><input type="radio" name="pricingMode" value="SAME" checked autofocus><span>Même prix<strong>${euros(lastMonth.revenue)} HT</strong></span></label><label><input type="radio" name="pricingMode" value="CUSTOM"><span>Nouveau prix<strong>Montant personnalisé</strong></span></label></fieldset><div class="field extension-custom-price" hidden><label for="extension-amount">Montant du mois HT (€)</label><input id="extension-amount" name="amount" type="number" min="0" step="0.01" inputmode="decimal" value="${lastMonth.revenue}" disabled required></div><dl class="extension-summary"><div><dt>Prix du mois ajouté</dt><dd data-extension-price>${euros(lastMonth.revenue)}</dd></div><div><dt>Budget total après prolongation</dt><dd data-extension-total>${euros(Math.round((financial.totals.revenue + lastMonth.revenue) * 100) / 100)}</dd></div><div><dt>Nouvelle fin de contrat</dt><dd>${contractDateLabel(end)}</dd></div></dl><p class="extension-error" role="alert" hidden></p><footer class="extension-actions"><button type="button" class="btn btn-secondary" data-action="close-contract-extension">Annuler</button><button type="button" class="btn btn-secondary" data-action="refresh-contract-extension" hidden>Actualiser le contrat</button><button type="submit" class="btn btn-primary">${icon('plus')} Valider la prolongation</button></footer></form></dialog>`;
  document.body.insertAdjacentHTML('beforeend', html);
  const dialog = document.querySelector('#contract-extension-dialog');
  dialog.addEventListener('cancel', (event) => { event.preventDefault(); closeContractExtension(); });
  dialog.addEventListener('click', (event) => {
    const bounds = dialog.getBoundingClientRect();
    if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) closeContractExtension();
  });
  dialog.showModal();
}
function closeContractExtension(force = false) {
  const dialog = document.querySelector('#contract-extension-dialog');
  if (!dialog || (!force && dialog.querySelector('form').dataset.pending === 'true')) return;
  dialog.close(); dialog.remove();
  document.querySelector('[data-action="extend-contract"]')?.focus({ preventScroll: true });
}
function updateExtensionPreview(form) {
  const custom = form.elements.pricingMode.value === 'CUSTOM';
  form.querySelector('.extension-custom-price').hidden = !custom;
  form.elements.amount.disabled = !custom;
  const amount = custom ? form.elements.amount.valueAsNumber : Number(form.dataset.price);
  const valid = Number.isFinite(amount) && amount >= 0;
  form.querySelector('[data-extension-price]').textContent = valid ? euros(amount) : '—';
  form.querySelector('[data-extension-total]').textContent = valid ? euros(Math.round((Number(form.dataset.budget) + amount) * 100) / 100) : '—';
}
function modal(title, subtitle, body, mark = 'clipboard-list', variant = '') {
  return `<dialog class="modal app-modal ${e(variant)}" data-modal aria-label="${e(title)}"><header class="modal-head"><span class="modal-mark" aria-hidden="true">${icon(mark)}</span><div class="modal-heading"><h2>${e(title)}</h2>${subtitle ? `<p>${e(subtitle)}</p>` : ''}</div><button type="button" class="close" data-action="close-modal" title="Fermer" aria-label="Fermer">${icon('x')}</button></header><div class="modal-body">${body}</div></dialog>`;
}
const modalClosers = new WeakMap();
function showModal(html, trigger = document.activeElement) {
  closeModal();
  document.body.insertAdjacentHTML('beforeend', html);
  const dialog = document.querySelector('[data-modal]');
  const finish = () => {
    if (!modalClosers.has(dialog)) return;
    modalClosers.delete(dialog);
    dialog.remove();
    if (trigger?.isConnected && !document.querySelector('dialog[open]')) trigger.focus({ preventScroll: true });
  };
  modalClosers.set(dialog, finish);
  dialog.addEventListener('close', finish, { once: true });
  dialog.addEventListener('click', (event) => {
    if (event.target !== dialog) return;
    const bounds = dialog.getBoundingClientRect();
    if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) closeModal();
  });
  dialog.addEventListener('keydown', (event) => {
    if (event.key !== 'Tab') return;
    const controls = [...dialog.querySelectorAll('button, a[href], input, select, textarea, [tabindex]')]
      .filter((control) => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length);
    const first = controls[0], last = controls[controls.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
  });
  dialog.showModal();
}
function closeModal() {
  const dialog = document.querySelector('[data-modal]');
  if (!dialog) return;
  dialog.close();
  modalClosers.get(dialog)?.();
}
function ticketDetails(task) {
  const priority = { NORMAL: ['Normale', 'normal'], IMPORTANTE: ['Importante', 'important'], URGENTE: ['Urgente', 'urgent'] }[task.priority] || ['Normale', 'normal'];
  const kind = { INTERVENTION: 'Intervention', PLANNED: 'Tâche planifiée', REVIEW_RESPONSE: 'Réponses aux avis' }[task.workKind] || 'Intervention';
  const service = serviceOption(task.serviceCode);
  const details = [
    ['Demandé par', `${task.creator.name} · ${task.creator.role === 'CLIENT' ? 'Client' : 'Administration'}`],
    ['Créé le', date(task.createdAt)],
    ['Module', task.module.name],
    ['Type', task.type.name],
    ...(service ? [['Prestation', service.label]] : []),
    ...(task.startedAt ? [['Pris en charge le', date(task.startedAt)]] : []),
    ...(task.completedAt ? [['Terminé le', date(task.completedAt)]] : []),
    ...(task.workKind === 'REVIEW_RESPONSE' ? [['Avis répondus', task.reviewCount]] : []),
  ];
  const photos = ['REQUEST', 'RESOLUTION'].map((phase) => {
    const attachments = (task.attachments || []).filter((photo) => photo.phase === phase);
    if (!attachments.length) return '';
    return `<section class="ticket-attachments"><h3>${icon(phase === 'REQUEST' ? 'file-text' : 'square-check')}${phase === 'REQUEST' ? 'Photos de la demande' : 'Photos de résolution'}<span>${attachments.length}</span></h3><div class="ticket-photo-grid">${attachments.map((photo) => `<a class="ticket-photo" href="/api/attachments/${Number(photo.id)}" target="_blank" rel="noopener" aria-label="Ouvrir ${e(photo.originalFilename)} dans un nouvel onglet"><img src="/api/attachments/${Number(photo.id)}" alt="${e(photo.originalFilename)}"><span>${e(photo.originalFilename)}</span></a>`).join('')}</div></section>`;
  }).join('');
  return `<div class="ticket-intro"><div class="ticket-labels"><span class="badge ${statusClass[task.status] || 'pending'}">${e(statusLabel[task.status] || task.status)}</span><span class="ticket-priority ${priority[1]}">Priorité ${priority[0]}</span><span class="ticket-kind">${icon('clipboard-list')}${e(kind)}</span>${task.fromQuote ? '<span class="ticket-kind">Devis validé</span>' : ''}</div><h3 class="ticket-title">${e(task.title)}</h3></div>
    <dl class="ticket-metrics"><div><dt>${icon('clock-3')}Temps passé</dt><dd>${e(task.durationLabel)}</dd>${task.activeTimer ? '<small>Chronomètre en cours</small>' : ''}</div><div><dt>${icon('coins')}Coût valorisé HT</dt><dd>${euros(task.cost)}</dd></div><div><dt>${icon('receipt-text')}Tarif appliqué HT</dt><dd>${euros(task.hourlyRate)}<span>/h</span></dd></div></dl>
    <div class="ticket-columns"><section class="ticket-description"><h3>${icon('file-text')}Description</h3><p>${e(task.description || 'Aucune description renseignée.')}</p></section><aside class="ticket-information" aria-label="Informations du ticket"><h3>${icon('clipboard-list')}Informations</h3><dl>${details.map(([label, value]) => `<div><dt>${e(label)}</dt><dd>${e(value)}</dd></div>`).join('')}</dl></aside></div>
    ${photos}<div class="modal-actions"><button type="button" class="btn btn-secondary" data-action="close-modal">Fermer</button></div>`;
}
let ticketDetailRequest = 0;
async function openTicket(id, trigger) {
  const request = ++ticketDetailRequest;
  const initialModal = document.querySelector('[data-modal]');
  trigger.disabled = true;
  trigger.setAttribute('aria-busy', 'true');
  try {
    const task = await api(`/tasks/${id}`);
    if (request !== ticketDetailRequest || !trigger.isConnected || document.querySelector('[data-modal]') !== initialModal) return;
    showModal(modal(`Ticket #${task.id}`, task.client.name, ticketDetails(task), 'file-text', 'ticket-detail-modal'), trigger);
  } catch (error) {
    if (request === ticketDetailRequest && trigger.isConnected) notify(error.message, true);
  } finally {
    trigger.disabled = false;
    trigger.removeAttribute('aria-busy');
  }
}
async function openMonthTaskList(month) { try { const tasks = await api(`/tasks?clientId=${encodeURIComponent(state.selectedClientId)}&month=${encodeURIComponent(month)}`); const body = tasks.length ? `<div class="month-task-list">${tasks.map((task) => `<button type="button" class="month-task-link" data-action="go-month-task" data-id="${task.id}" data-month="${month}"><span><strong>${e(task.title)}</strong><small>${e(task.module.name)} · ${e(task.durationLabel)} · ${euros(task.cost)}</small></span><b>Voir</b></button>`).join('')}</div>` : '<div class="empty">Aucune tâche ne compose ce coût pour ce mois.</div>'; showModal(modal(`Tâches · ${monthLabel(month)}`, 'Sélectionnez une tâche pour l’ouvrir dans le suivi.', body)); } catch (error) { notify(error.message, true); } }
function taskServiceChoices(clientId, selectedCode = '') { const client = state.clients.find((item) => String(item.id) === String(clientId)); const services = client?.services || []; return `<option value="">Aucune prestation associée</option>${SERVICE_OPTIONS.filter((service) => services.includes(service.code)).map((service) => `<option value="${service.code}" ${selectedCode === service.code ? 'selected' : ''}>${e(service.label)}</option>`).join('')}`; }
function taskTrackingFields(task = {}) { if (state.user.role !== 'ADMIN') return ''; const clientId = task.client?.id || state.selectedClientId; return `<div class="form-divider">Suivi de prestation</div><div class="config-fields two-columns task-tracking-fields"><div class="field"><label>Nature de l’activité</label><select name="workKind"><option value="INTERVENTION" ${task.workKind === 'INTERVENTION' || !task.workKind ? 'selected' : ''}>Intervention</option><option value="PLANNED" ${task.workKind === 'PLANNED' ? 'selected' : ''}>Tâche planifiée</option><option value="REVIEW_RESPONSE" ${task.workKind === 'REVIEW_RESPONSE' ? 'selected' : ''}>Réponses aux avis</option></select></div><div class="field"><label>Prestation du contrat</label><select name="serviceCode">${taskServiceChoices(clientId, task.serviceCode || '')}</select></div><div class="field full"><label>Avis / commentaires répondus <small>À renseigner uniquement pour « Réponses aux avis ».</small></label><input name="reviewCount" type="number" min="0" max="9999" step="1" value="${e(task.reviewCount || '')}" placeholder="0"></div></div>`; }
function wizard() { const w = state.wizard; const steps = ['Module','Type','Description','Confirmation']; const stepper = `<div class="steps">${steps.map((name, index) => `<span class="step ${w.step === index + 1 ? 'current' : w.step > index + 1 ? 'done' : ''}"><b>${index + 1}</b>${name}</span>`).join('')}</div>`; let body = stepper;
  if (w.step === 1) body += state.modules.length ? `<div class="wizard-module-intro">Les modules affichés sont propres au contrat du client sélectionné.</div><div class="choice-grid">${state.modules.filter((m) => m.active).map((m) => `<button class="choice" data-action="wizard-module" data-id="${m.id}"><strong>${e(m.name)}</strong><small>Sélectionner ce module</small></button>`).join('')}</div>` : '<div class="empty">Aucun module n’est disponible. Configurez d’abord les prestations du contrat client.</div>';
  if (w.step === 2) body += `<div class="choice-grid">${state.types.map((t) => `<button class="choice" data-action="wizard-type" data-id="${t.id}"><strong>${e(t.name)}</strong><small>Choisir ce type</small></button>`).join('')}</div>`;
  if (w.step === 3) body += `<form id="wizard-description"><div class="field"><label>Titre de la demande</label><input name="title" maxlength="160" value="${e(w.title || '')}" required></div><div class="field"><label>Description détaillée</label><textarea name="description" maxlength="5000" required>${e(w.description || '')}</textarea></div><div class="field"><label>Priorité</label><select name="priority"><option value="NORMAL" ${w.priority === 'NORMAL' ? 'selected' : ''}>Normale</option><option value="IMPORTANTE" ${w.priority === 'IMPORTANTE' ? 'selected' : ''}>Importante</option><option value="URGENTE" ${w.priority === 'URGENTE' ? 'selected' : ''}>Urgente</option></select></div>${taskTrackingFields({ workKind: w.workKind, serviceCode: w.serviceCode, reviewCount: w.reviewCount })}<div class="field"><label>Photo de la demande <small>Optionnelle · JPG, PNG ou WebP · 5 Mo maximum</small></label><input name="requestPhoto" type="file" accept="image/jpeg,image/png,image/webp"></div><div class="modal-actions"><button class="btn btn-secondary" type="button" data-action="wizard-back">Retour</button><button class="btn btn-primary">Continuer</button></div></form>`;
  if (w.step === 4) { const moduleName = state.modules.find((m) => m.id === w.moduleId)?.name; const typeName = state.types.find((t) => t.id === w.typeId)?.name; const serviceName = serviceOption(w.serviceCode)?.label; body += `<dl class="summary"><div><dt>Client</dt><dd>${e(state.user.role === 'CLIENT' ? state.user.client?.name : state.clients.find((client) => String(client.id) === String(state.selectedClientId))?.name)}</dd></div><div><dt>Module</dt><dd>${e(moduleName)}</dd></div><div><dt>Type</dt><dd>${e(typeName)}</dd></div><div><dt>Titre</dt><dd>${e(w.title)}</dd></div><div><dt>Description</dt><dd>${e(w.description)}</dd></div>${state.user.role === 'ADMIN' ? `<div><dt>Suivi</dt><dd>${e(w.workKind === 'PLANNED' ? 'Tâche planifiée' : w.workKind === 'REVIEW_RESPONSE' ? `${w.reviewCount || 0} avis répondus` : 'Intervention')}${serviceName ? ` · ${e(serviceName)}` : ''}</dd></div>` : ''}<div><dt>Photo</dt><dd>${e(w.requestPhoto?.name || 'Aucune')}</dd></div><div><dt>Créée par</dt><dd>${e(state.user.name)}</dd></div></dl><div class="modal-actions"><button class="btn btn-secondary" data-action="wizard-back">Retour</button><button class="btn btn-primary" data-action="create-task">Envoyer la demande</button></div>`; }
  showModal(modal('Ajouter une tâche', 'Une demande claire est plus simple à suivre.', body)); }
function openEdit(task) {
  showModal(modal('Modifier la tâche', `Demande #${task.id} · ${task.client.name}`, `<form id="edit-task" data-id="${task.id}"><div class="field"><label for="edit-task-title">Titre</label><input id="edit-task-title" name="title" value="${e(task.title)}" required></div><div class="field"><label for="edit-task-description">Description</label><textarea id="edit-task-description" name="description" required>${e(task.description)}</textarea></div><div class="field"><label for="edit-task-priority">Priorité</label><select id="edit-task-priority" name="priority">${['NORMAL', 'IMPORTANTE', 'URGENTE'].map((p) => `<option value="${p}" ${task.priority === p ? 'selected' : ''}>${p[0] + p.slice(1).toLowerCase()}</option>`).join('')}</select></div>${taskTrackingFields(task)}<div class="modal-actions"><button class="btn btn-secondary" type="button" data-action="close-modal">${icon('x')}Annuler</button><button class="btn btn-primary">${icon('save')}Enregistrer</button></div></form>`, 'pencil'));
}
function openCompleteTask(task) {
  showModal(modal('Terminer la tâche', task.title, `<form id="complete-task-form" data-id="${task.id}"><div class="field"><label for="resolution-photo">Photo de résolution <small>Optionnelle · JPG, PNG ou WebP · 5 Mo maximum</small></label><input id="resolution-photo" name="resolutionPhoto" type="file" accept="image/jpeg,image/png,image/webp"></div><div class="modal-actions"><button class="btn btn-secondary" type="button" data-action="close-modal">${icon('x')}Annuler</button><button class="btn btn-primary">${icon('check')}Terminer la tâche</button></div></form>`, 'square-check'));
}
async function openHistory(id) {
  try {
    const [task, history] = await Promise.all([api(`/tasks/${id}`), api(`/tasks/${id}/history`)]);
    showModal(modal(`Historique · #${task.id}`, task.title, `<ul class="history-list">${history.map((item) => `<li><span><strong>${e(item.actor)}</strong><br><small>${e(item.detail || item.action)}</small></span><time>${date(item.createdAt)}</time></li>`).join('')}</ul>`, 'history'));
  } catch (error) { notify(error.message, true); }
}
async function openTimeEntries(id) {
  try {
    const { task, entries } = await api(`/tasks/${id}/time-entries`);
    const body = entries.length ? `<div class="time-entries">${entries.map((entry) => `<form class="time-entry" data-id="${entry.id}" data-task-id="${task.id}"><div><strong>${e(entry.recordedBy)}</strong><small>${date(entry.startedAt)} · ${euros(entry.hourlyRate)}/h · ${euros(entry.cost)}</small></div><div class="time-editor"><label>Minutes<input name="durationMinutes" type="number" min="1" max="44640" step="1" value="${Math.max(1, Math.round(entry.durationSeconds / 60))}" ${entry.editable ? '' : 'disabled'}></label><button class="btn btn-primary small" ${entry.editable ? '' : 'disabled'}>${icon('save')}Enregistrer</button></div></form>`).join('')}</div>` : '<div class="empty">Aucun temps enregistré pour cette tâche.</div>';
    showModal(modal(`Temps · #${task.id}`, task.title, body, 'clock-3'));
  } catch (error) { notify(error.message, true); }
}
function setupInfiniteScroll() { const sentinel = document.querySelector('[data-task-sentinel]'); if (!sentinel || !state.taskPage.hasMore || !('IntersectionObserver' in window)) return; const observer = state.taskObserver = new IntersectionObserver(async (entries) => { if (!entries.some((entry) => entry.isIntersecting) || state.taskPage.loading || !state.taskPage.hasMore) return; state.taskPage.loading = true; try { await loadTaskData(true); renderWorkspace(shell(tasksView())); setupInfiniteScroll(); } catch (error) { state.taskPage.loading = false; notify(error.message, true); } finally { observer.disconnect(); } }, { rootMargin: '180px' }); observer.observe(sentinel); }
function openModuleForm(module = null) {
  showModal(modal(module ? 'Renommer le module' : 'Ajouter un module', 'Catalogue du projet', `<form id="module-form" data-id="${module?.id || ''}"><div class="field"><label for="module-name">Nom du module</label><input id="module-name" name="name" value="${e(module?.name || '')}" maxlength="80" required></div><div class="modal-actions"><button class="btn btn-secondary" type="button" data-action="close-modal">${icon('x')}Annuler</button><button class="btn btn-primary">${icon('save')}Enregistrer</button></div></form>`, 'settings'));
}
async function refreshTimers() { document.querySelectorAll('[data-live-timer]').forEach((element) => { const start = new Date(element.dataset.liveTimer).getTime(); element.textContent = `En cours depuis ${duration(Math.max(0, Math.floor((Date.now() - start) / 1000)))}`; }); }
setInterval(refreshTimers, 1000);

document.addEventListener('submit', async (event) => {
  if (event.target.id === 'contract-extension-form') {
    event.preventDefault();
    const form = event.target;
    if (form.dataset.pending === 'true' || form.dataset.stale === 'true') return;
    const values = Object.fromEntries(new FormData(form));
    form.dataset.pending = 'true'; form.setAttribute('aria-busy', 'true');
    const controls = [...form.querySelectorAll('button,input:not([type="hidden"])')];
    const disabled = controls.map((control) => control.disabled);
    controls.forEach((control) => { control.disabled = true; });
    const errorMessage = form.querySelector('.extension-error'); errorMessage.hidden = true;
    try {
      const financial = await api(`/clients/${form.dataset.id}/contract/extend`, { method: 'POST', body: JSON.stringify(values) });
      state.clientFinancial = financial; state.contractDraft = null;
      state.clients = state.clients.map((client) => String(client.id) === form.dataset.id ? { ...client, budgetInitial: financial.budgetInitial, contractEndsAt: financial.contractEndsAt, billingMode: financial.mode } : client);
      closeContractExtension(true);
      renderWorkspace(shell(clientFinanceView(configuredClient()))); mountClientRatePreview();
      document.querySelector('[data-action="extend-contract"]')?.focus({ preventScroll: true });
      notify('Contrat prolongé d’un mois. Les prix des mois précédents sont conservés.');
    } catch (error) {
      controls.forEach((control, index) => { control.disabled = disabled[index]; });
      form.dataset.pending = 'false'; form.removeAttribute('aria-busy');
      errorMessage.textContent = error.message; errorMessage.hidden = false;
      if (error.status === 409) { form.dataset.stale = 'true'; form.querySelector('[type="submit"]').disabled = true; form.querySelector('[data-action="refresh-contract-extension"]').hidden = false; }
    }
    return;
  }
  if (event.target.id === 'login-form') { event.preventDefault(); const form = new FormData(event.target); try { const data = await api('/auth/login', { method: 'POST', body: JSON.stringify(Object.fromEntries(form)) }); state.user = data.user; state.csrfToken = data.csrfToken; state.appSettings = await api('/settings'); applyClientTheme(); await loadClients(); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'wizard-description') { event.preventDefault(); const form = new FormData(event.target); state.wizard.title = form.get('title'); state.wizard.description = form.get('description'); state.wizard.priority = form.get('priority'); state.wizard.workKind = form.get('workKind') || 'INTERVENTION'; state.wizard.serviceCode = form.get('serviceCode') || ''; state.wizard.reviewCount = form.get('reviewCount') || 0; state.wizard.requestPhoto = form.get('requestPhoto')?.size ? form.get('requestPhoto') : null; closeModal(); state.wizard.step = 4; wizard(); }
  if (event.target.id === 'edit-task') { event.preventDefault(); const taskId = event.target.dataset.id; try { await api(`/tasks/${taskId}`, { method: 'PATCH', body: JSON.stringify(Object.fromEntries(new FormData(event.target))) }); closeModal(); notify('Tâche mise à jour.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'module-form') { event.preventDefault(); const id = event.target.dataset.id, body = Object.fromEntries(new FormData(event.target)); try { await api(id ? `/modules/${id}` : '/modules', { method: id ? 'PATCH' : 'POST', body: JSON.stringify(body) }); closeModal(); notify('Module enregistré.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'complete-task-form') { event.preventDefault(); const taskId = event.target.dataset.id; try { await api(`/tasks/${taskId}/complete`, { method: 'POST', body: new FormData(event.target) }); closeModal(); notify('Tâche terminée.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'client-config-form') { event.preventDefault(); const id = event.target.dataset.id; const form = new FormData(event.target); if (id) form.set('active', event.target.querySelector('[name="active"]').checked ? '1' : '0'); try { const client = await api(id ? `/clients/${id}` : '/clients', { method: id ? 'PATCH' : 'POST', body: form }); await loadClients(); selectActiveClient(client.id); state.clientConfigId = String(client.id); notify(id ? 'Configuration client enregistrée.' : 'Client créé et configuré.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'client-finance-form') { event.preventDefault(); const form = event.target; const id = form.dataset.id; const values = Object.fromEntries(new FormData(form)); values.services = [...form.querySelectorAll('[name="services"]:checked')].map((input) => input.value); values.monthlyAmounts = [...form.querySelectorAll('[data-contract-month]')].map((input) => ({ monthKey: input.dataset.contractMonth, amount: input.value })); try { state.clientFinancial = await api(`/clients/${id}/contract`, { method: 'PATCH', body: JSON.stringify(values) }); state.contractDraft = null; await loadClients(); notify('Contrat, prestations et réduction commerciale enregistrés.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'app-settings-form') { event.preventDefault(); try { state.appSettings = await api('/settings', { method: 'PATCH', body: new FormData(event.target) }); applyClientTheme(); notify('Configuration de l’application enregistrée.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'completed-task-form') { event.preventDefault(); try { const body = Object.fromEntries(new FormData(event.target)); body.clientId = state.selectedClientId; await api('/tasks/completed', { method: 'POST', body: JSON.stringify(body) }); closeModal(); notify('Tâche réalisée enregistrée.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (event.target.id === 'quote-item-form') { event.preventDefault(); const form = new FormData(event.target); state.quoteDraft.items.push({ title: form.get('title'), estimatedMinutes: Number(form.get('estimatedMinutes')) }); renderWorkspace(shell(quotesView())); mountQuoteControls(); }
  if (event.target.id === 'quote-rate-form') { event.preventDefault(); const form = new FormData(event.target); const rateApplied = form.get('rateApplied') || form.get('customRate'); try { await api('/quotes', { method: 'POST', body: JSON.stringify({ clientId: state.selectedClientId, rateApplied, items: state.quoteDraft.items }) }); state.quoteDraft = { items: [] }; closeModal(); await loadQuotes(); notify('Devis rapide estimé. Vous pouvez maintenant l’intégrer aux tâches après validation.'); renderWorkspace(shell(quotesView())); mountQuoteControls(); } catch (error) { notify(error.message, true); } }
  if (event.target.matches('.time-entry')) { event.preventDefault(); const taskId = event.target.dataset.taskId, entryId = event.target.dataset.id; try { await api(`/tasks/${taskId}/time-entries/${entryId}`, { method: 'PATCH', body: JSON.stringify(Object.fromEntries(new FormData(event.target))) }); closeModal(); notify('Temps enregistré mis à jour.'); await renderApp(); } catch (error) { notify(error.message, true); } }
});
let filterTimeout;
function updateBudgetSplitPreview(form) {
  const preview = form?.querySelector('.budget-split-preview');
  if (!preview) return;
  preview.innerHTML = contractBudgetPreview(state.clientFinancial, Object.fromEntries(new FormData(form)));
}
document.addEventListener('input', (event) => { if (event.target.matches('#contract-extension-form [name="amount"]')) updateExtensionPreview(event.target.form); });
document.addEventListener('change', (event) => { if (event.target.matches('#contract-extension-form [name="pricingMode"]')) { updateExtensionPreview(event.target.form); if (event.target.value === 'CUSTOM') event.target.form.elements.amount.focus(); } });
document.addEventListener('input', (event) => { if (event.target.matches('[name="discountPercent"]')) updateClientRatePreview(); if (event.target.matches('#client-finance-form [name="totalAmount"]')) updateBudgetSplitPreview(event.target.form); if (!event.target.matches('[data-filter]') || event.target.type === 'checkbox') return; state.filters[event.target.dataset.filter] = event.target.value; clearTimeout(filterTimeout); filterTimeout = setTimeout(() => renderApp(), 250); });
function saveContractDraft(form) { const values = Object.fromEntries(new FormData(form)); state.contractDraft = { ...state.contractDraft, ...values, services: [...form.querySelectorAll('[name="services"]:checked')].map((input) => input.value), monthlyAmounts: Object.fromEntries([...form.querySelectorAll('[data-contract-month]')].map((input) => [input.dataset.contractMonth, input.value])) }; }
document.addEventListener('change', (event) => { if (event.target.dataset.action === 'select-client') { selectActiveClient(event.target.value); state.filters = {}; state.monthlyVisible = 4; renderApp(); return; } if (event.target.matches('[data-contract-mode],[data-contract-date]')) { saveContractDraft(event.target.form); if (event.target.matches('[data-contract-mode]')) state.contractDraft.billingMode = event.target.value; renderApp(); return; } if (!event.target.matches('[data-filter]')) return; clearTimeout(filterTimeout); const checkbox = event.target.type === 'checkbox'; state.filters[event.target.dataset.filter] = checkbox && !event.target.checked ? '' : event.target.value; const rendering = renderApp(); if (checkbox) rendering.then(() => document.querySelector('[data-filter="creatorRole"]')?.focus({ preventScroll: true })); });
document.addEventListener('click', async (event) => { const target = event.target.closest('[data-action],[data-view]'); if (!target) return; const action = target.dataset.action, id = Number(target.dataset.id);
  if (action === 'open-navigation') { openNavigation(); return; }
  if (action === 'close-navigation') { closeNavigation(); return; }
  if (action === 'refresh-overview') { await refreshOverview(true); return; }
  if (action === 'overview-day') { if (state.overview.days.some((day) => day.key === target.dataset.day)) { state.overviewDay = target.dataset.day; document.querySelectorAll('.overview-day').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.day === state.overviewDay))); document.querySelector('#overview-day-detail').innerHTML = overviewDayDetail(); } return; }
  if (action === 'overview-contract') { selectActiveClient(id); state.clientConfigId = String(id); state.contractDraft = null; state.view = 'client-finance'; await renderApp(); return; }
  if (action === 'extend-contract') { openContractExtension(); return; }
  if (action === 'close-contract-extension') { closeContractExtension(); return; }
  if (action === 'refresh-contract-extension') { closeContractExtension(); state.contractDraft = null; try { await renderApp(); openContractExtension(); } catch (error) { notify(error.message, true); } return; }
  if (target.dataset.view) {
    closeNavigation();
    if (target.matches('a')) {
      if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
    }
    const fromMenu = Boolean(target.closest('.navigation-drawer'));
    const fromHome = target.matches('.active-client');
    closeNavigation();
    state.view = target.dataset.view;
    try {
      await renderApp();
      if (fromMenu || fromHome) {
        scrollTo(0, 0);
        const heading = document.querySelector('.content h1');
        if (heading) { heading.tabIndex = -1; heading.focus({ preventScroll: true }); }
      }
    } catch (error) { notify(error.message, true); }
    return;
  }
  if (action === 'logout') { closeNavigation(); try { await api('/auth/logout', { method: 'POST', body: '{}' }); state.user = null; state.view = 'dashboard'; state.selectedClientId = ''; state.csrfToken = (await api('/auth/csrf')).csrfToken; applyClientTheme(); renderLogin(); } catch (error) { notify(error.message, true); } }
  if (action === 'open-wizard') { if (state.user.role === 'ADMIN' && !state.selectedClientId) { notify('Sélectionnez d’abord un client dans la barre supérieure.', true); return; } await loadTaskData(); state.wizard = { step: 1 }; wizard(); } if (action === 'close-modal') closeModal(); if (action === 'wizard-module') { const module = state.modules.find((item) => item.id === id); state.wizard.moduleId = id; state.wizard.serviceCode = module?.serviceCode || ''; state.wizard.step = 2; closeModal(); wizard(); } if (action === 'wizard-type') { state.wizard.typeId = id; state.wizard.step = 3; closeModal(); wizard(); } if (action === 'wizard-back') { state.wizard.step--; closeModal(); wizard(); }
  if (action === 'open-completed-task') openCompletedTask();
  if (action === 'remove-quote-item') { state.quoteDraft.items.splice(id, 1); renderWorkspace(shell(quotesView())); mountQuoteControls(); }
  if (action === 'cancel-quote-draft') { state.quoteDraft = { items: [] }; renderWorkspace(shell(quotesView())); notify('Brouillon de devis annulé.'); }
  if (action === 'estimate-quote') openQuoteRateModal();
  if (action === 'quote-custom-rate') { const field = document.querySelector('.quote-custom-rate'); const approval = target.closest('form')?.querySelector('[name="rateApplied"]'); if (field) { field.hidden = false; if (approval) approval.name = 'useSuggestedRate'; field.querySelector('input')?.focus(); } }
  if (action === 'convert-quote') { try { await api(`/quotes/${id}/convert`, { method: 'POST', body: '{}' }); await loadQuotes(); notify('Devis intégré aux tâches à faire.'); renderWorkspace(shell(quotesView())); mountQuoteControls(); } catch (error) { notify(error.message, true); } }
  if (action === 'cancel-quote') openQuoteCancellation(id);
  if (action === 'confirm-cancel-quote') { try { await api(`/quotes/${id}/cancel`, { method: 'POST', body: '{}' }); closeModal(); await loadQuotes(); notify('Devis supprimé.'); renderWorkspace(shell(quotesView())); mountQuoteControls(); } catch (error) { notify(error.message, true); } }
  if (action === 'show-month-tasks') openMonthTaskList(target.dataset.month);
  if (action === 'show-more-ledger-months') { state.monthlyVisible += 3; renderWorkspace(shell(dashboardView())); updateFinancialRateLabels(); }
  if (action === 'go-month-task') { closeModal(); state.filters = { ...state.filters, month: target.dataset.month }; state.view = 'tasks'; await renderApp(); const row = document.querySelector(`[data-task-id="${id}"]`); row?.classList.add('task-focus'); row?.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
  if (action === 'create-task') { try { const form = new FormData(); ['moduleId', 'typeId', 'title', 'description', 'priority'].forEach((key) => form.set(key, state.wizard[key] || '')); if (state.user.role === 'ADMIN') { form.set('clientId', state.selectedClientId); form.set('workKind', state.wizard.workKind || 'INTERVENTION'); form.set('serviceCode', state.wizard.serviceCode || ''); form.set('reviewCount', state.wizard.reviewCount || 0); } if (state.wizard.requestPhoto) form.set('requestPhoto', state.wizard.requestPhoto); await api('/tasks', { method: 'POST', body: form }); closeModal(); notify('Tâche créée.'); state.view = 'dashboard'; await renderApp(); } catch (error) { notify(error.message, true); } }
  if (action === 'start-task') { try { await api(`/tasks/${id}/start`, { method: 'POST', body: '{}' }); notify('Suivi du temps démarré.'); await renderApp(); } catch (error) { notify(error.message, true); } } if (action === 'complete-task') { const task = state.tasks.find((item) => item.id === id) || state.dashboard?.recentTasks.find((item) => item.id === id); if (task) openCompleteTask(task); }
  if (action === 'toggle-task-pin') { event.preventDefault(); try { const task = await api(`/tasks/${id}/pin`, { method: 'POST', body: '{}' }); refreshPinnedTask(task); notify(task.pinned ? 'Tâche épinglée en haut de la liste.' : 'Épinglage retiré.'); } catch (error) { notify(error.message, true); } return; }
  if (action === 'view-task') { await openTicket(id, target); return; }
  if (action === 'history') openHistory(id); if (action === 'edit-time') openTimeEntries(id); if (action === 'edit-task') { const task = state.tasks.find((item) => item.id === id) || state.dashboard?.recentTasks.find((item) => item.id === id); if (task) openEdit(task); }
  if (action === 'new-client') { state.clientConfigId = ''; state.view = 'client-config'; await renderApp(); } if (action === 'configure-client') { state.clientConfigId = String(id); state.view = 'client-config'; await renderApp(); } if (action === 'configure-finance') { state.clientConfigId = String(id); state.contractDraft = null; state.view = 'client-finance'; await renderApp(); } if (action === 'configure-selected-client') { state.clientConfigId = String(state.selectedClientId); state.view = 'client-config'; await renderApp(); } if (action === 'configure-selected-finance') { state.clientConfigId = String(state.selectedClientId); state.contractDraft = null; state.view = 'client-finance'; await renderApp(); } if (action === 'select-config-client') { selectActiveClient(id); state.filters = {}; state.monthlyVisible = 4; notify('Client affiché dans le suivi.'); await renderApp(); } if (action === 'select-client-card') { selectActiveClient(id); state.filters = {}; state.monthlyVisible = 4; state.view = 'dashboard'; await renderApp(); }
  if (action === 'extend-variable-contract') { const form = target.closest('form'); saveContractDraft(form); state.contractDraft.durationMonths = Math.min(60, Number(state.contractDraft.durationMonths || 12) + 1); await renderApp(); }
  if (action === 'add-module') openModuleForm(); if (action === 'rename-module') openModuleForm(state.modules.find((item) => item.id === id)); if (action === 'toggle-module') { try { await api(`/modules/${id}`, { method: 'PATCH', body: JSON.stringify({ active: Number(target.dataset.active) }) }); notify('Module mis à jour.'); await renderApp(); } catch (error) { notify(error.message, true); } }
  if (action === 'move-module') { const index = state.modules.findIndex((item) => item.id === id), other = index + Number(target.dataset.direction); if (other >= 0 && other < state.modules.length) { const reordered = [...state.modules]; [reordered[index], reordered[other]] = [reordered[other], reordered[index]]; try { await api('/modules/reorder', { method: 'POST', body: JSON.stringify({ ids: reordered.map((item) => item.id) }) }); state.modules = reordered; renderWorkspace(shell(modulesView())); } catch (error) { notify(error.message, true); } } }
});
boot();
