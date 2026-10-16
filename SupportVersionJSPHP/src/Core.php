<?php
declare(strict_types=1);

namespace Support;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

final class Problem extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422) { parent::__construct($message); }
}

function reject(string $message, int $status = 422): never { throw new Problem($message, $status); }
function utc(): DateTimeZone { return new DateTimeZone('UTC'); }
function instant(?string $value = null): DateTimeImmutable { return new DateTimeImmutable($value ?? 'now', utc()); }
function iso(DateTimeImmutable $date): string { return $date->setTimezone(utc())->format('Y-m-d\TH:i:s.v\Z'); }
function now(): string { return iso(instant()); }
function millis(DateTimeImmutable $date): float { return (float) $date->format('U.u') * 1000; }
function rounded(float|int $value): int { return (int) floor($value + 0.5); }
function money(float|int $value): float { return rounded($value * 100) / 100; }
function number(mixed $value): float { return is_numeric($value) ? (float) $value : (($value === null || $value === '' || $value === false) ? 0.0 : NAN); }
function text(mixed $value): string { return is_scalar($value) ? (string) $value : ''; }
function requireText(mixed $value, string $label, int $min, int $max): string
{
    $value = trim(text($value));
    $length = mb_strlen($value, 'UTF-8');
    if ($length < $min || $length > $max) reject("$label doit contenir entre $min et $max caractères.");
    return $value;
}
function monthStart(DateTimeImmutable $date): DateTimeImmutable { return $date->setTimezone(utc())->modify('first day of this month')->setTime(0, 0); }
function addMonths(DateTimeImmutable $date, int $count): DateTimeImmutable { return monthStart($date)->modify("$count months"); }
function monthCount(DateTimeImmutable $start, DateTimeImmutable $end): int { return ((int) $end->format('Y') - (int) $start->format('Y')) * 12 + (int) $end->format('n') - (int) $start->format('n') + 1; }
function durationBetween(string $start, ?string $end = null): int { return max(0, (int) floor((millis(instant($end)) - millis(instant($start))) / 1000)); }
function durationLabel(int $seconds): string
{
    $hours = intdiv($seconds, 3600); $minutes = intdiv($seconds % 3600, 60);
    return $hours ? "$hours h " . str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) : ($minutes ? "$minutes min" : "$seconds s");
}
function json(mixed $value): string { return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

final class Database
{
    public readonly PDO $pdo;
    private int $depth = 0;
    public function __construct(string $path)
    {
        if (!is_file($path)) throw new RuntimeException('Base de donnees absente. Importez la copie SQLite avant de demarrer.');
        $this->pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => false]);
        $this->pdo->exec('PRAGMA busy_timeout=10000; PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL;');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS php_login_attempts (fingerprint TEXT PRIMARY KEY, attempts INTEGER NOT NULL, expires_at INTEGER NOT NULL)');
    }
    public function all(string $sql, array $values = []): array { $s = $this->pdo->prepare($sql); $s->execute($values); return $s->fetchAll(); }
    public function one(string $sql, array $values = []): ?array { return $this->all($sql, $values)[0] ?? null; }
    public function run(string $sql, array $values = []): int { $s = $this->pdo->prepare($sql); $s->execute($values); return $s->rowCount(); }
    public function insert(string $sql, array $values = []): int { $this->run($sql, $values); return (int) $this->pdo->lastInsertId(); }
    public function transaction(callable $fn, bool $immediate = false): mixed
    {
        $level = $this->depth++;
        try {
            $this->pdo->exec($level ? "SAVEPOINT s$level" : ($immediate ? 'BEGIN IMMEDIATE' : 'BEGIN'));
            try { $result = $fn(); $this->pdo->exec($level ? "RELEASE SAVEPOINT s$level" : 'COMMIT'); return $result; }
            catch (Throwable $e) { $this->pdo->exec($level ? "ROLLBACK TO SAVEPOINT s$level" : 'ROLLBACK'); if ($level) $this->pdo->exec("RELEASE SAVEPOINT s$level"); throw $e; }
        } finally { $this->depth--; }
    }
}

final class App
{
    public const SERVICES = [
        'GENERAL_SUPPORT' => 'Demande générale', 'GOOGLE_POSTS' => 'Publications Google',
        'REVIEW_RESPONSES' => 'Réponses aux avis', 'WEBSITE_MAINTENANCE' => 'Maintenance site web',
        'WEB_APP_MAINTENANCE' => 'Maintenance application', 'SEO' => 'Référencement naturel',
        'ECOMMERCE_CATALOG' => 'Catalogue e-commerce', 'CONTENT_COMMUNICATION' => 'Contenus & communication',
        'HOSTING_SECURITY' => 'Hébergement & sécurité',
    ];
    public function __construct(public readonly Database $db) {}
    public function settings(): array { return $this->db->one('SELECT * FROM app_settings WHERE id=1') ?? throw new RuntimeException('Configuration absente.'); }
    public function rate(mixed $discount = 0): float { return money((float) $this->settings()['developer_hourly_rate'] * (1 - max(0, min(100, number($discount))) / 100)); }
    public function presentSettings(bool $admin = false): array
    {
        $s = $this->settings();
        return ['name' => $s['application_name'], 'primaryColor' => $s['primary_color'], 'logoUrl' => $s['logo_filename'] ? '/api/settings/logo' : null] + ($admin ? ['developerHourlyRate' => (float) $s['developer_hourly_rate'], 'dailyWorkHours' => (float) $s['daily_work_hours']] : []);
    }
    public function services(int $id): array { return array_column($this->db->all('SELECT service_code FROM client_services WHERE client_id=? ORDER BY service_code', [$id]), 'service_code'); }
    public function account(int $id): ?array { return $this->db->one("SELECT id, username, last_login_at AS lastLoginAt FROM users WHERE client_id=? AND role='CLIENT' LIMIT 1", [$id]); }
    public function presentClient(?array $c): ?array
    {
        if (!$c) return null;
        return ['id'=>$c['id'], 'name'=>$c['name'], 'primaryColor'=>$c['primary_color'], 'active'=>$c['active'], 'billingMode'=>$c['billing_mode'], 'contractStartedAt'=>$c['contract_started_at'], 'contractEndsAt'=>$c['contract_ends_at'], 'budgetInitial'=>$c['budget_initial'], 'discountPercent'=>(float) $c['discount_percent'], 'hasLogo'=>(bool) $c['logo_filename'], 'logoUrl'=>$c['logo_filename'] ? "/api/clients/{$c['id']}/logo" : null, 'services'=>$this->services($c['id']), 'account'=>$this->account($c['id'])];
    }
    public function presentUser(array $u): array
    {
        return ['id'=>$u['id'], 'username'=>$u['username'], 'name'=>$u['display_name'], 'role'=>$u['role'], 'clientId'=>$u['client_id'], 'client'=>$this->presentClient($this->db->one('SELECT * FROM clients WHERE id=?', [$u['client_id']]))];
    }
    public function ensureModules(): void
    {
        $i = 0;
        foreach (self::SERVICES as $code => $name) $this->db->run('INSERT OR IGNORE INTO modules (name,active,position,service_code,is_contract_module) VALUES (?,1,?,?,1)', [$name,1000+$i++,$code]);
    }
    public function modules(int $clientId): array
    {
        $c = $this->db->one('SELECT * FROM clients WHERE id=?', [$clientId]);
        if (!$c) return [];
        if ($c['name'] === 'SYM Boost') return $this->db->all('SELECT id,name,active,position,service_code AS serviceCode FROM modules WHERE active=1 AND is_contract_module=0 ORDER BY position,name');
        $codes = $this->services($clientId) ?: ['GENERAL_SUPPORT'];
        $rows = $this->db->all('SELECT id,name,active,position,service_code AS serviceCode FROM modules WHERE active=1 AND is_contract_module=1 AND service_code IN (' . implode(',', array_fill(0,count($codes),'?')) . ') ORDER BY position,name', $codes);
        foreach (array_diff($codes, array_column($rows,'serviceCode')) as $code) {
            $row = $this->db->one('SELECT id,name,active,position FROM modules WHERE name=? AND active=1', [self::SERVICES[$code] ?? '']);
            if ($row) $rows[] = $row + ['serviceCode'=>$code];
        }
        usort($rows, fn($a,$b) => ($a['position'] <=> $b['position']) ?: strcoll($a['name'],$b['name']));
        return $rows;
    }
}
