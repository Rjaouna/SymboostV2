import { getAppSettings, clientHourlyRate } from './app-settings.js';
import { getClientFinancials } from './task-service.js';

const cents = (value) => Math.round(value * 100);
const utcKey = (date) => date.toISOString().slice(0, 10);
const shiftDate = (key, days) => utcKey(new Date(Date.parse(`${key}T00:00:00.000Z`) + days * 86400000));

function calendar(timeZone) {
  if (typeof timeZone !== 'string' || timeZone.length > 80) throw new Error('Le fuseau horaire est invalide.');
  let formatter;
  try {
    formatter = new Intl.DateTimeFormat('en-CA', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
  } catch { throw new Error('Le fuseau horaire est invalide.'); }
  const parts = (date) => Object.fromEntries(formatter.formatToParts(date).map((part) => [part.type, part.value]));
  const key = (date) => { const p = parts(date); return `${p.year}-${p.month}-${p.day}`; };
  // Resolve local midnight through Intl, without assuming that a day is always 24 hours.
  const midnight = (dateKey) => {
    const target = Date.parse(`${dateKey}T00:00:00.000Z`);
    let instant = target;
    for (let attempt = 0; attempt < 4; attempt++) {
      const p = parts(new Date(instant));
      const wallTime = Date.UTC(Number(p.year), Number(p.month) - 1, Number(p.day), Number(p.hour), Number(p.minute), Number(p.second));
      const next = instant + target - wallTime;
      if (next === instant) return new Date(instant);
      instant = next;
    }
    throw new Error('Cette date est incompatible avec le fuseau horaire choisi.');
  };
  return { key, midnight };
}

function recordedSeconds(entry, from, to, at) {
  const start = Date.parse(entry.started_at);
  const end = entry.ended_at ? Date.parse(entry.ended_at) : at.getTime();
  if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) return 0;
  const duration = entry.duration_seconds ?? Math.floor((end - start) / 1000);
  if (!Number.isFinite(duration) || duration < 0) return 0;
  const overlap = Math.max(0, Math.min(end, to.getTime(), at.getTime()) - Math.max(start, from.getTime()));
  return duration * overlap / (end - start);
}

export function workStatus(seconds, targetSeconds, future = false) {
  if (future) return 'FUTURE';
  if (seconds > targetSeconds) return 'OVER';
  if (seconds === targetSeconds) return 'COMPLETE';
  return seconds ? 'INCOMPLETE' : 'EMPTY';
}

export function getGlobalOverview(db, user, filters = {}, at = new Date()) {
  if (user.role !== 'ADMIN') throw new Error('Acces reserve aux administrateurs.');
  const timeZone = filters.timeZone || 'Europe/Paris';
  const dates = calendar(timeZone);
  const todayKey = dates.key(at);
  const month = filters.month || todayKey.slice(0, 7);
  if (typeof month !== 'string' || !/^[1-9]\d{3}-(0[1-9]|1[0-2])$/.test(month)) throw new Error('La periode est invalide.');
  const firstKey = `${month}-01`;
  const firstDate = new Date(`${firstKey}T00:00:00.000Z`);
  const daysInMonth = new Date(Date.UTC(firstDate.getUTCFullYear(), firstDate.getUTCMonth() + 1, 0)).getUTCDate();
  return db.transaction(() => {
    const dailyWorkHours = Number(getAppSettings(db)?.daily_work_hours ?? 8);
    const targetSeconds = Math.round(dailyWorkHours * 3600);
    const clients = db.prepare('SELECT * FROM clients ORDER BY name').all();
    const entries = db.prepare(`SELECT e.*, t.client_id, c.name AS client_name, c.discount_percent
      FROM task_time_entries e JOIN tasks t ON t.id = e.task_id LEFT JOIN clients c ON c.id = t.client_id`).all();
    const mine = entries.filter((entry) => entry.created_by === user.id);
    const taskCounts = new Map(db.prepare(`SELECT client_id, COUNT(*) AS total,
      SUM(CASE WHEN status = 'PENDING' THEN 1 ELSE 0 END) AS pending,
      SUM(CASE WHEN status = 'IN_PROGRESS' THEN 1 ELSE 0 END) AS in_progress
      FROM tasks WHERE status != 'CANCELLED' GROUP BY client_id`).all().map((row) => [row.client_id, row]));
    const financials = new Map();
    const projects = clients.map((client) => {
      const financial = getClientFinancials(db, client.id, { includeActivity: false, at });
      financials.set(client.id, financial);
      const startKey = financial.contractStartedAt?.slice(0, 10);
      const endKey = financial.contractEndsAt?.slice(0, 10);
      const status = !client.active ? 'SUSPENDED' : !financial.configured ? 'UNCONFIGURED'
        : startKey > todayKey ? 'UPCOMING' : endKey < todayKey ? 'ENDED' : 'CURRENT';
      const contractStart = financial.configured ? new Date(financial.contractStartedAt) : new Date(0);
      const contractEnd = financial.configured ? new Date(`${shiftDate(endKey, 1)}T00:00:00.000Z`) : at;
      const seconds = entries.filter((entry) => entry.client_id === client.id).reduce((sum, entry) => sum + recordedSeconds(entry, contractStart, contractEnd, at), 0);
      const counts = taskCounts.get(client.id);
      return {
        id: client.id, name: client.name, primaryColor: client.primary_color,
        logoUrl: client.logo_filename ? `/api/clients/${client.id}/logo` : null,
        status, configured: financial.configured, startsAt: financial.contractStartedAt, endsAt: financial.contractEndsAt,
        budget: financial.totals.revenue, consumed: financial.totals.cost,
        remaining: (cents(financial.totals.revenue) - cents(financial.totals.cost)) / 100,
        durationSeconds: Math.round(seconds), hourlyRate: financial.clientHourlyRate,
        percentage: financial.totals.revenue > 0 ? financial.totals.cost / financial.totals.revenue * 100 : 0,
        pendingTasks: Number(counts?.pending || 0), inProgressTasks: Number(counts?.in_progress || 0), totalTasks: Number(counts?.total || 0),
      };
    });
    const rank = ['CURRENT', 'UPCOMING', 'UNCONFIGURED', 'ENDED', 'SUSPENDED'];
    projects.sort((a, b) => rank.indexOf(a.status) - rank.indexOf(b.status) || a.name.localeCompare(b.name, 'fr'));
    const measureWork = (from, to) => Math.round(mine.reduce((sum, entry) => sum + recordedSeconds(entry, from, to, at), 0));
    const startOfToday = dates.midnight(todayKey);
    const weekDay = new Date(`${todayKey}T00:00:00.000Z`).getUTCDay();
    const weekStart = dates.midnight(shiftDate(todayKey, -((weekDay + 6) % 7)));
    const todaySeconds = measureWork(startOfToday, at);
    const days = Array.from({ length: daysInMonth }, (_, index) => {
      const key = shiftDate(firstKey, index), start = dates.midnight(key), end = dates.midnight(shiftDate(key, 1));
      const byProject = new Map();
      mine.forEach((entry) => {
        const seconds = recordedSeconds(entry, start, end, at);
        if (!seconds) return;
        const row = byProject.get(entry.client_id) || { clientId: entry.client_id, name: entry.client_name || 'Sans client', durationSeconds: 0 };
        row.durationSeconds += seconds; byProject.set(entry.client_id, row);
      });
      const durationSeconds = Math.round([...byProject.values()].reduce((sum, row) => sum + row.durationSeconds, 0));
      return {
        key, day: index + 1, weekday: new Date(`${key}T00:00:00.000Z`).getUTCDay(), durationSeconds,
        targetSeconds, percentage: durationSeconds / targetSeconds * 100,
        remainingSeconds: Math.max(0, targetSeconds - durationSeconds), overSeconds: Math.max(0, durationSeconds - targetSeconds),
        today: key === todayKey, status: workStatus(durationSeconds, targetSeconds, key > todayKey),
        projects: [...byProject.values()].map((row) => ({ ...row, durationSeconds: Math.round(row.durationSeconds) })).sort((a, b) => b.durationSeconds - a.durationSeconds),
      };
    });
    const futureProjects = projects.filter((project) => ['CURRENT', 'UPCOMING'].includes(project.status));
    const forecast = Array.from({ length: 6 }, (_, index) => {
      const date = new Date(Date.UTC(Number(todayKey.slice(0, 4)), Number(todayKey.slice(5, 7)) - 1 + index, 1));
      const key = date.toISOString().slice(0, 7);
      const lastDay = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0)).getUTCDate();
      const capacitySeconds = index ? lastDay * targetSeconds : Math.max(0, lastDay - Number(todayKey.slice(8))) * targetSeconds + Math.max(0, targetSeconds - todaySeconds);
      let budgetCents = 0, consumedCents = 0, expectedSeconds = 0, unestimatedProjects = 0, projectCount = 0;
      futureProjects.forEach((project) => {
        const period = financials.get(project.id).monthly.find((row) => row.key === key);
        if (!period) return;
        projectCount++;
        budgetCents += cents(period.revenue); consumedCents += cents(period.cost);
        const remaining = Math.max(0, period.revenue - period.cost);
        if (remaining && project.hourlyRate > 0) expectedSeconds += remaining / project.hourlyRate * 3600;
        else if (remaining) unestimatedProjects++;
      });
      return { key, budget: budgetCents / 100, consumed: consumedCents / 100, expectedSeconds: Math.round(expectedSeconds), capacitySeconds, unestimatedProjects, projectCount,
        status: unestimatedProjects ? 'UNKNOWN' : expectedSeconds > capacitySeconds ? 'OVER' : projectCount ? 'AVAILABLE' : 'EMPTY' };
    });
    const budgetCents = projects.reduce((sum, project) => sum + cents(project.budget), 0);
    const consumedCents = projects.reduce((sum, project) => sum + cents(project.consumed), 0);
    const revenueReferenceCents = futureProjects.reduce((sum, project) => sum + cents(project.budget), 0);
    return {
      generatedAt: at.toISOString(), month, timeZone, todayKey, dailyWorkHours, targetSeconds, projects, forecast, days,
      revenue: { referenceBudget: revenueReferenceCents / 100, monthlyAverage: Math.round(revenueReferenceCents / 12) / 100,
        projectCount: futureProjects.length, divisor: 12 },
      totals: { budget: budgetCents / 100, consumed: consumedCents / 100, remaining: (budgetCents - consumedCents) / 100,
        durationSeconds: projects.filter((project) => project.configured).reduce((sum, project) => sum + project.durationSeconds, 0),
        projectCount: projects.length, current: projects.filter((project) => project.status === 'CURRENT').length,
        upcoming: projects.filter((project) => project.status === 'UPCOMING').length, ended: projects.filter((project) => project.status === 'ENDED').length,
        unconfigured: projects.filter((project) => project.status === 'UNCONFIGURED').length, suspended: projects.filter((project) => project.status === 'SUSPENDED').length },
      work: { userId: user.id, userName: user.name, todaySeconds, weekSeconds: measureWork(weekStart, at),
        monthSeconds: measureWork(dates.midnight(firstKey), dates.midnight(shiftDate(firstKey, daysInMonth))),
        totalSeconds: measureWork(new Date(0), at), status: workStatus(todaySeconds, targetSeconds),
        remainingSeconds: Math.max(0, targetSeconds - todaySeconds), overSeconds: Math.max(0, todaySeconds - targetSeconds),
        activeTimers: mine.filter((entry) => !entry.ended_at && Date.parse(entry.started_at) <= at.getTime()).length },
    };
  })();
}
