export function getAppSettings(db) {
  return db.prepare('SELECT * FROM app_settings WHERE id = 1').get() || null;
}

export function developerHourlyRate(db) {
  return Number(getAppSettings(db)?.developer_hourly_rate ?? 45);
}

export function clientHourlyRate(db, discountPercent = 0) {
  const discount = Math.max(0, Math.min(100, Number(discountPercent) || 0));
  return Math.round(developerHourlyRate(db) * (1 - discount / 100) * 100) / 100;
}

export function presentAppSettings(settings, isAdmin = false) {
  if (!settings) return null;
  return {
    name: settings.application_name,
    primaryColor: settings.primary_color,
    logoUrl: settings.logo_filename ? '/api/settings/logo' : null,
    ...(isAdmin ? { developerHourlyRate: Number(settings.developer_hourly_rate ?? 45), dailyWorkHours: Number(settings.daily_work_hours ?? 8) } : {}),
  };
}
