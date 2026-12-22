<?php
declare(strict_types=1);

// Mitgliederbereich – gemeinsame Funktionen (Datenbank, Sitzung, Sperren, Audit, Mail).
// Wird nur von api.php, datei.php und freigabe.php eingebunden; direkt aufgerufen
// liefert die Datei nichts aus.
//
// Datenablage: Alles Persistente (SQLite, Dateien, Vorschaubilder, Secret) liegt in
// ../fwvj-mitglieder/ EINE EBENE ÜBER httpdocs – der Deploy-Hook tauscht httpdocs
// bei jedem Deploy komplett aus, und das Repo ist öffentlich. Lokal per
// Umgebungsvariable FWVJ_MITGLIEDER_DIR umlenkbar (z. B. /tmp/fwvj-mitglieder).

if (!defined('FWVJ_MITGLIEDER')) {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Europe/Zurich'); // Zeiten in Mails/Seiten + Monat im Dateinamen

// ── Einstellungen (bewusst als Konstanten, leicht änderbar) ──
const FWVJ_ERST_ADMIN = 'it@ferienwohnungsverein-jungfrau.ch';
const FWVJ_IT_ADRESSE = 'it@ferienwohnungsverein-jungfrau.ch';
const FWVJ_SEKRETARIAT_ADRESSE = 'sekretariat@ferienwohnungsverein-jungfrau.ch';
const FWVJ_VORSTAND_ADRESSE = 'vorstand@ferienwohnungsverein-jungfrau.ch';
const FWVJ_FINANZEN_ADRESSE = 'finanzen@ferienwohnungsverein-jungfrau.ch';
// Zugangsanfragen gehen an Sekretariat UND it@ (Stefan 30.10.2026) – beide können akzeptieren/ablehnen.
const FWVJ_ANFRAGE_EMPFAENGER = FWVJ_SEKRETARIAT_ADRESSE . ', ' . FWVJ_IT_ADRESSE;
const FWVJ_ABSENDER = 'Ferienwohnungsverein Jungfrau <noreply@ferienwohnungsverein-jungfrau.ch>';
const FWVJ_BASIS_URL_STANDARD = 'https://ferienwohnungsverein-jungfrau.ch';

const MAX_DATEI_BYTES = 5 * 1024 * 1024;          // 5 MB je Datei (Stefan 16.10.2026)
const MAX_VORSCHAU_BYTES = 1024 * 1024;           // vom Browser erzeugtes Vorschaubild
const MAX_VOLUMEN_JE_KONTO = 500 * 1024 * 1024;   // 500 MB Gesamtvolumen je Konto
const MAX_BILD_PIXEL_SEITE = 2500;                // grössere Bilder werden verkleinert
const MAX_BILD_PIXEL_EINGANG = 6000;              // noch grösser = abgelehnt (Speicher)

const CODE_GUELTIG_SEK = 600;                     // Login-Code 10 Minuten
const CODE_MAX_VERSUCHE = 5;
const SITZUNG_TAGE = 30;

const LIMIT_CODE_ADRESSE_15MIN = 3;
const LIMIT_CODE_ADRESSE_TAG = 10;
const LIMIT_CODE_IP_STUNDE = 20;
const LIMIT_CODE_ADRESSEN_JE_IP_STUNDE = 5;       // mehr verschiedene Adressen = Drosselung + Alarm
const LIMIT_FEHLCODES_IP_STUNDE = 20;
const LIMIT_UPLOADS_STUNDE = 20;                  // je Konto UND je IP
const LIMIT_UPLOADS_TAG = 100;
const LIMIT_DOWNLOADS_STUNDE = 200;               // je Konto (gegen Absaugen)
const LIMIT_MELDUNGEN_STUNDE = 10;
const ALARM_LOESCHUNGEN_STUNDE = 10;
const MELDUNGEN_BIS_AUSBLENDEN = 2;               // verschiedene Mitglieder

const AUFBEWAHRUNG_TAGE = 90;                     // Audit + IP (Uploads: solange online + 90 Tage)
const SIGNATUR_GUELTIG_TAGE = 7;                  // Freigabe-Links in Mails an it@
const ANFRAGE_GUELTIG_TAGE = 14;                  // Akzeptieren/Ablehnen-Links für Zugangsanfragen
const LIMIT_ANFRAGEN_IP_STUNDE = 5;
const LIMIT_ANFRAGEN_ADRESSE_TAG = 2;

// ── Hilfen ──

function basis_url(): string
{
    return rtrim(getenv('FWVJ_BASIS_URL') ?: FWVJ_BASIS_URL_STANDARD, '/');
}

function daten_dir(): string
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $dir = getenv('FWVJ_MITGLIEDER_DIR') ?: dirname(__DIR__, 3) . '/fwvj-mitglieder';
    foreach (['', '/dateien', '/vorschau'] as $sub) {
        $pfad = $dir . $sub;
        if (!is_dir($pfad)) {
            if (!@mkdir($pfad, 0700, true) && !is_dir($pfad)) {
                antwort(['success' => false, 'message' => 'Datenablage nicht verfügbar.'], 500);
            }
            @chmod($pfad, 0700);
        }
    }
    // Zweite Sicherung, falls der Ordner je doch unter einem Webroot landet.
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "Require all denied\nDeny from all\n");
        @chmod($ht, 0600);
    }
    return $dir;
}

function secret(): string
{
    static $s = null;
    if ($s !== null) {
        return $s;
    }
    $datei = daten_dir() . '/secret.key';
    $s = is_readable($datei) ? trim((string) file_get_contents($datei)) : '';
    if ($s === '') {
        // Erstlauf: Secret einmalig auf dem Server erzeugen (Muster mitgliedschaft-anmeldung.php)
        $s = bin2hex(random_bytes(32));
        if (@file_put_contents($datei, $s . "\n", LOCK_EX) === false) {
            antwort(['success' => false, 'message' => 'Secret konnte nicht angelegt werden.'], 500);
        }
        @chmod($datei, 0600);
    }
    return $s;
}

function antwort(array $daten, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fehler(string $de, string $en, int $code = 422): never
{
    antwort(['success' => false, 'message' => sprache() === 'en' ? $en : $de], $code);
}

function sprache(): string
{
    $l = $_POST['locale'] ?? $_GET['locale'] ?? $_SERVER['HTTP_X_LOCALE'] ?? 'de';
    return $l === 'en' ? 'en' : 'de';
}

function jetzt(): int
{
    return time();
}

function client_ip(): string
{
    // Bewusst nur REMOTE_ADDR: X-Forwarded-For kann jeder selbst setzen.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 64);
}

function user_agent(): string
{
    return mb_substr(preg_replace('/[\x00-\x1F\x7F]/', '', (string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300);
}

function zufall_id(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function sauber(string $s, int $max): string
{
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}

/** Mehrzeiliger Text: Steuerzeichen raus, Zeilenumbrüche behalten, Länge begrenzen. */
function text_sauber(string $s, int $max): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

const BEITRAG_ARTEN = ['vorstand', 'news', 'community'];
const BEITRAG_GEMEINDEN = ['interlaken', 'unterseen', 'matten', 'wilderswil', 'boenigen', 'region'];

function email_norm(string $e): string
{
    return mb_strtolower(trim($e));
}

function katalog(): array
{
    static $k = null;
    if ($k === null) {
        $k = json_decode((string) file_get_contents(__DIR__ . '/katalog.json'), true) ?: [];
    }
    return $k;
}

function katalog_keys(string $teil): array
{
    return array_map(fn($e) => $e['key'], katalog()[$teil] ?? []);
}

function slug(string $s, int $max = 60): string
{
    $s = mb_strtolower($s);
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', 'ì' => 'i', 'ò' => 'o', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    if (function_exists('iconv')) {
        $s = (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim(substr($s, 0, $max), '-');
    return $s !== '' ? $s : 'dokument';
}

/** Einheitlicher Anzeige-/Downloadname: <kategorie>_<titel>_<sprache>_<JJJJ-MM>.<ext> */
function anzeige_name(string $kategorie, string $titel, string $sprache, string $ext, int $zeit): string
{
    $sp = ['mehrsprachig' => 'multi', 'neutral' => 'xx'][$sprache] ?? $sprache;
    return $kategorie . '_' . slug($titel) . '_' . $sp . '_' . date('Y-m', $zeit) . '.' . $ext;
}

// ── Datenbank ──

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $pfad = daten_dir() . '/mitglieder.sqlite';
    $neu = !is_file($pfad);
    $pdo = new PDO('sqlite:' . $pfad, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if ($neu) {
        @chmod($pfad, 0600);
    }
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrieren($pdo);
    return $pdo;
}

function migrieren(PDO $pdo): void
{
    $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($version < 1) {
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS mitglieder (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL UNIQUE,
  vorname TEXT NOT NULL DEFAULT '',
  name TEXT NOT NULL DEFAULT '',
  rolle TEXT NOT NULL DEFAULT 'mitglied' CHECK (rolle IN ('mitglied','admin')),
  status TEXT NOT NULL DEFAULT 'aktiv' CHECK (status IN ('aktiv','gesperrt')),
  angelegt_am INTEGER NOT NULL,
  angelegt_von TEXT NOT NULL DEFAULT '',
  letzte_anmeldung INTEGER
);
CREATE TABLE IF NOT EXISTS login_codes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  code_hash TEXT NOT NULL,
  erstellt INTEGER NOT NULL,
  ablauf INTEGER NOT NULL,
  versuche INTEGER NOT NULL DEFAULT 0,
  verbraucht INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS ix_codes_email ON login_codes(email);
CREATE TABLE IF NOT EXISTS sitzungen (
  token_hash TEXT PRIMARY KEY,
  mitglied_id INTEGER NOT NULL REFERENCES mitglieder(id) ON DELETE CASCADE,
  csrf TEXT NOT NULL,
  erstellt INTEGER NOT NULL,
  ablauf INTEGER NOT NULL,
  zuletzt INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS dokumente (
  id TEXT PRIMARY KEY,
  titel TEXT NOT NULL,
  kategorie TEXT NOT NULL,
  sprache TEXT NOT NULL,
  format TEXT NOT NULL,
  mime TEXT NOT NULL,
  tags TEXT NOT NULL DEFAULT '',
  seitenformat TEXT NOT NULL DEFAULT '',
  anzeige_name TEXT NOT NULL,
  original_name TEXT NOT NULL DEFAULT '',
  speicher_id TEXT,
  vorschau_id TEXT,
  groesse INTEGER NOT NULL DEFAULT 0,
  sha256 TEXT NOT NULL DEFAULT '',
  erkannter_text TEXT NOT NULL DEFAULT '',
  autor_id INTEGER REFERENCES mitglieder(id) ON DELETE SET NULL,
  anonym INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL CHECK (status IN ('sichtbar','wartet','versteckt','abgelehnt','geloescht')),
  versteckt_grund TEXT NOT NULL DEFAULT '',
  version INTEGER NOT NULL DEFAULT 1,
  erstellt INTEGER NOT NULL,
  geaendert INTEGER NOT NULL,
  geloescht_am INTEGER
);
CREATE INDEX IF NOT EXISTS ix_dok_status ON dokumente(status);
CREATE INDEX IF NOT EXISTS ix_dok_autor ON dokumente(autor_id);
CREATE TABLE IF NOT EXISTS meldungen (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  dokument_id TEXT NOT NULL,
  mitglied_id INTEGER NOT NULL,
  grund TEXT NOT NULL DEFAULT '',
  zeit INTEGER NOT NULL,
  erledigt INTEGER NOT NULL DEFAULT 0,
  UNIQUE (dokument_id, mitglied_id)
);
CREATE TABLE IF NOT EXISTS audit (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  zeit INTEGER NOT NULL,
  mitglied_id INTEGER,
  email TEXT NOT NULL DEFAULT '',
  aktion TEXT NOT NULL,
  dokument_id TEXT,
  ip TEXT NOT NULL DEFAULT '',
  user_agent TEXT NOT NULL DEFAULT '',
  details TEXT NOT NULL DEFAULT '',
  haengt_an_datei INTEGER NOT NULL DEFAULT 0,
  datei_weg_am INTEGER
);
CREATE INDEX IF NOT EXISTS ix_audit_zeit ON audit(zeit);
CREATE INDEX IF NOT EXISTS ix_audit_dok ON audit(dokument_id);
CREATE TABLE IF NOT EXISTS ereignisse (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  art TEXT NOT NULL,
  schluessel TEXT NOT NULL,
  wert TEXT NOT NULL DEFAULT '',
  zeit INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_ereignisse ON ereignisse(art, schluessel, zeit);
CREATE TABLE IF NOT EXISTS ip_sperren (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  netz TEXT NOT NULL,
  bis INTEGER NOT NULL,
  grund TEXT NOT NULL DEFAULT '',
  erstellt INTEGER NOT NULL,
  erstellt_von TEXT NOT NULL DEFAULT ''
);
CREATE TABLE IF NOT EXISTS hash_sperren (
  sha256 TEXT PRIMARY KEY,
  grund TEXT NOT NULL DEFAULT '',
  zeit INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS einstellungen (
  schluessel TEXT PRIMARY KEY,
  wert TEXT NOT NULL
);
SQL);
        $st = $pdo->prepare('INSERT OR IGNORE INTO mitglieder (email, vorname, name, rolle, status, angelegt_am, angelegt_von) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $st->execute([FWVJ_ERST_ADMIN, 'Vorstand', 'IT', 'admin', 'aktiv', jetzt(), 'system']);
        $pdo->exec("INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES ('mail_bei_veroeffentlichung', '1')");
        $pdo->exec('PRAGMA user_version = 1');
    }
    if ($version < 2) {
        // Vorstands-Postfächer des Vereins freischalten (Stefan 16.10.2026). Nur die
        // Funktionsadressen der Vereinsdomain – persönliche Adressen gehören nie ins
        // öffentliche Repo, die schaltet it@ im Admin-Reiter frei. OR IGNORE: eine
        // spätere Sperre oder Namensänderung durch den Admin bleibt bestehen.
        $st = $pdo->prepare("INSERT OR IGNORE INTO mitglieder (email, vorname, name, rolle, status, angelegt_am, angelegt_von) VALUES (?, ?, ?, 'mitglied', 'aktiv', ?, 'system')");
        foreach ([
            ['vorstand@ferienwohnungsverein-jungfrau.ch', 'Vorstand', ''],
            ['sekretariat@ferienwohnungsverein-jungfrau.ch', 'Sekretariat', ''],
            ['medien@ferienwohnungsverein-jungfrau.ch', 'Medien und Kommunikation', ''],
            ['finanzen@ferienwohnungsverein-jungfrau.ch', 'Finanzen', ''],
        ] as [$email, $vorname, $name]) {
            $st->execute([$email, $vorname, $name, jetzt()]);
        }
        $pdo->exec('PRAGMA user_version = 2');
    }
    if ($version < 3) {
        // Zugangsanfragen über das Formular auf der Login-Seite → Mail an it@ mit Knöpfen.
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS zugangsanfragen (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  email TEXT NOT NULL,
  vorname TEXT NOT NULL,
  name TEXT NOT NULL,
  angaben TEXT NOT NULL DEFAULT '',
  locale TEXT NOT NULL DEFAULT 'de',
  zeit INTEGER NOT NULL,
  ip TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'offen' CHECK (status IN ('offen','angenommen','abgelehnt')),
  erledigt_am INTEGER,
  erledigt_von TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS ix_anfragen_status ON zugangsanfragen(status);
SQL);
        $pdo->exec('PRAGMA user_version = 3');
    }
    if ($version < 4) {
        // Anmeldelink (Magic-Link) zusätzlich zum Code (Stefan 04.11.2026). Gleiche Zeile, gleiche
        // Gültigkeit; wer Link ODER Code nutzt, verbraucht beides.
        $spalten = array_column($pdo->query('PRAGMA table_info(login_codes)')->fetchAll(), 'name');
        if (!in_array('link_hash', $spalten, true)) {
            $pdo->exec("ALTER TABLE login_codes ADD COLUMN link_hash TEXT NOT NULL DEFAULT ''");
        }
        $pdo->exec('PRAGMA user_version = 4');
    }
    if ($version < 5) {
        // it@ bekam live keine Login-Mail (04.11.2026), obwohl Mails an it@ ankommen → Erst-Admin
        // sicherstellen: anlegen falls weg, sonst wieder aktiv + admin. Nur die Funktionsadresse.
        $pdo->prepare("INSERT OR IGNORE INTO mitglieder (email, vorname, name, rolle, status, angelegt_am, angelegt_von) VALUES (?, 'Vorstand', 'IT', 'admin', 'aktiv', ?, 'system')")
            ->execute([FWVJ_ERST_ADMIN, jetzt()]);
        $pdo->prepare("UPDATE mitglieder SET rolle = 'admin', status = 'aktiv' WHERE email = ?")->execute([FWVJ_ERST_ADMIN]);
        $pdo->exec('PRAGMA user_version = 5');
    }
    if ($version < 6) {
        // Beiträge für das Dashboard (Stefan 04.11.2026): Vorstandsinfos, News – später weitere Arten.
        // Inhalte kommen NIE aus dem öffentlichen Repo, sondern über den Admin-Reiter (Erfassen/Import).
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS beitraege (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  schluessel TEXT NOT NULL UNIQUE,
  art TEXT NOT NULL,
  datum TEXT NOT NULL,
  titel_de TEXT NOT NULL,
  titel_en TEXT NOT NULL DEFAULT '',
  text_de TEXT NOT NULL,
  text_en TEXT NOT NULL DEFAULT '',
  gemeinden TEXT NOT NULL DEFAULT '',
  autor TEXT NOT NULL DEFAULT '',
  link TEXT NOT NULL DEFAULT '',
  erstellt INTEGER NOT NULL,
  geaendert INTEGER NOT NULL,
  erstellt_von TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS ix_beitraege_datum ON beitraege(datum);
SQL);
        $pdo->exec('PRAGMA user_version = 6');
    }
    if ($version < 7) {
        // Anhänge zu Beiträgen (PDFs, Fotos aus den WhatsApp-Kanälen, Stefan 04.11.2026)
        $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS beitrag_anhaenge (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  beitrag_id INTEGER NOT NULL,
  speicher_id TEXT NOT NULL,
  name TEXT NOT NULL,
  mime TEXT NOT NULL,
  groesse INTEGER NOT NULL,
  reihenfolge INTEGER NOT NULL DEFAULT 0,
  erstellt INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS ix_anhaenge_beitrag ON beitrag_anhaenge(beitrag_id);
SQL);
        $pdo->exec('PRAGMA user_version = 7');
    }
    if ($version < 8) {
        // 24.11.2026: automatischer News-Lauf (Kennzeichen «automatisch veröffentlicht») und
        // Wochenmail «Neu im Mitgliederbereich» (je Mitglied abschaltbar). Die Wochenmail an die
        // Mitglieder ist zuerst AUS – bis dahin geht sie nur als Vorschau an it@ (Stefan prüft sie).
        $spalten = static fn (string $t): array => array_column($pdo->query("PRAGMA table_info({$t})")->fetchAll(), 'name');
        if (!in_array('automatisch', $spalten('beitraege'), true)) {
            $pdo->exec('ALTER TABLE beitraege ADD COLUMN automatisch INTEGER NOT NULL DEFAULT 0');
        }
        if (!in_array('wochenmail', $spalten('mitglieder'), true)) {
            $pdo->exec('ALTER TABLE mitglieder ADD COLUMN wochenmail INTEGER NOT NULL DEFAULT 1');
        }
        $pdo->exec("INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES ('wochenmail_aktiv', '0')");
        $st = $pdo->prepare("INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES ('letzte_wochenmail', ?)");
        $st->execute([(string) time()]); // Erste Wochenmail zeigt nur, was ab jetzt neu ist
        $pdo->exec("INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES ('maschinen_schluessel_hash', '')");
        $pdo->exec('PRAGMA user_version = 8');
    }
    if ($version < 9) {
        // 24.11.2026 (Stefan): Admin ist NUR it@. Neue Berechtigung «Redaktion» = Beiträge erfassen/bearbeiten/
        // importieren (Reiter «Beiträge»), ohne übrigen Admin-Bereich. vorstand@ + sekretariat@ erhalten sie.
        $spalten = array_column($pdo->query('PRAGMA table_info(mitglieder)')->fetchAll(), 'name');
        if (!in_array('redaktion', $spalten, true)) {
            $pdo->exec('ALTER TABLE mitglieder ADD COLUMN redaktion INTEGER NOT NULL DEFAULT 0');
        }
        $st = $pdo->prepare("UPDATE mitglieder SET redaktion = 1 WHERE email IN (?, ?)");
        $st->execute([FWVJ_SEKRETARIAT_ADRESSE, 'vorstand@ferienwohnungsverein-jungfrau.ch']);
        $st = $pdo->prepare("SELECT id, email FROM mitglieder WHERE rolle = 'admin' AND email <> ?");
        $st->execute([FWVJ_ERST_ADMIN]);
        foreach ($st->fetchAll() as $alt) {
            $pdo->prepare("UPDATE mitglieder SET rolle = 'mitglied', redaktion = 1 WHERE id = ?")->execute([$alt['id']]);
            $pdo->prepare('INSERT INTO audit (zeit, mitglied_id, email, aktion, dokument_id, ip, user_agent, details, haengt_an_datei) VALUES (?, NULL, ?, ?, NULL, ?, ?, ?, 0)')
                ->execute([time(), $alt['email'], 'admin_entzogen', '', 'migration', 'Admin nur it@ (Stefan 24.11.2026) – neu Redaktion']);
        }
        $pdo->exec('PRAGMA user_version = 9');
    }
    if ($version < 10) {
        // 26.11.2026 (Stefan): Handynummer aus «Mitglied werden» mitführen, damit der Vorstand das neue
        // Mitglied beim Aufnehmen in den WhatsApp-Kanal des Vorstands einladen kann.
        $spalten = array_column($pdo->query('PRAGMA table_info(zugangsanfragen)')->fetchAll(), 'name');
        if (!in_array('telefon', $spalten, true)) {
            $pdo->exec("ALTER TABLE zugangsanfragen ADD COLUMN telefon TEXT NOT NULL DEFAULT ''");
        }
        $pdo->exec('PRAGMA user_version = 10');
    }
    if ($version < 11) {
        // 15.12.2026 (Stefan): Community-Beiträge werden eingereicht und von einer anderen Person freigegeben.
        // status: entwurf (Anhänge laden noch) · wartet · sichtbar · abgelehnt. sichtbar_seit steuert die Wochenmail.
        $spalten = static fn (string $t): array => array_column($pdo->query("PRAGMA table_info({$t})")->fetchAll(), 'name');
        foreach ([
            'status' => "TEXT NOT NULL DEFAULT 'sichtbar'",
            'version' => 'INTEGER NOT NULL DEFAULT 1',
            'sichtbar_seit' => 'INTEGER NOT NULL DEFAULT 0',
            'entschieden_von' => "TEXT NOT NULL DEFAULT ''",
            'entschieden_am' => 'INTEGER NOT NULL DEFAULT 0',
            'ablehn_grund' => "TEXT NOT NULL DEFAULT ''",
        ] as $name => $typ) {
            if (!in_array($name, $spalten('beitraege'), true)) {
                $pdo->exec("ALTER TABLE beitraege ADD COLUMN {$name} {$typ}");
            }
        }
        $pdo->exec("UPDATE beitraege SET sichtbar_seit = erstellt WHERE status = 'sichtbar' AND sichtbar_seit = 0");
        if (!in_array('postfaecher', $spalten('mitglieder'), true)) {
            $pdo->exec("ALTER TABLE mitglieder ADD COLUMN postfaecher TEXT NOT NULL DEFAULT ''");
        }
        $pdo->exec('PRAGMA user_version = 11');
    }
    // Künftige Schemaänderungen: if ($version < 12) { … PRAGMA user_version = 12 } – idempotent halten.
}

function einstellung_setzen(string $schluessel, string $wert): void
{
    db()->prepare('INSERT OR REPLACE INTO einstellungen (schluessel, wert) VALUES (?, ?)')->execute([$schluessel, $wert]);
}

function einstellung(string $schluessel, string $standard = ''): string
{
    $st = db()->prepare('SELECT wert FROM einstellungen WHERE schluessel = ?');
    $st->execute([$schluessel]);
    $w = $st->fetchColumn();
    return $w === false ? $standard : (string) $w;
}

// ── Mengenbremsen ──

function ereignis(string $art, string $schluessel, string $wert = ''): void
{
    db()->prepare('INSERT INTO ereignisse (art, schluessel, wert, zeit) VALUES (?, ?, ?, ?)')
        ->execute([$art, $schluessel, $wert, jetzt()]);
}

function anzahl(string $art, string $schluessel, int $fensterSek): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM ereignisse WHERE art = ? AND schluessel = ? AND zeit > ?');
    $st->execute([$art, $schluessel, jetzt() - $fensterSek]);
    return (int) $st->fetchColumn();
}

function anzahl_verschieden(string $art, string $schluessel, int $fensterSek): int
{
    $st = db()->prepare('SELECT COUNT(DISTINCT wert) FROM ereignisse WHERE art = ? AND schluessel = ? AND zeit > ?');
    $st->execute([$art, $schluessel, jetzt() - $fensterSek]);
    return (int) $st->fetchColumn();
}

/** Alarm-Mail an it@ – höchstens einmal je Stunde und Anlass. */
function alarm(string $anlass, string $betreff, string $text): void
{
    if (anzahl('alarm', $anlass, 3600) > 0) {
        return;
    }
    ereignis('alarm', $anlass);
    mail_an_it('Auffälligkeit: ' . $betreff, $text . "\n\nDas System drosselt automatisch. Admin-Ansicht: " . basis_url() . "/mitglieder/#admin\n");
}

// ── IP-Sperren ──

/** Netz normalisieren: IPv4 einzeln (/32) oder /24, IPv6 /64 (oder /128). */
function ip_netz(string $ip, string $umfang): ?string
{
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return null;
    }
    $v6 = strlen($bin) === 16;
    $bits = $v6 ? ($umfang === 'einzeln' ? 128 : 64) : ($umfang === 'einzeln' ? 32 : 24);
    $maskiert = ip_maskieren($bin, $bits);
    return inet_ntop($maskiert) . '/' . $bits;
}

function ip_maskieren(string $bin, int $bits): string
{
    $out = '';
    for ($i = 0; $i < strlen($bin); $i++) {
        $b = max(0, min(8, $bits - $i * 8));
        $maske = $b === 0 ? 0 : (0xFF << (8 - $b)) & 0xFF;
        $out .= chr(ord($bin[$i]) & $maske);
    }
    return $out;
}

function ip_im_netz(string $ip, string $netz): bool
{
    [$basis, $bits] = array_pad(explode('/', $netz, 2), 2, null);
    $a = @inet_pton($ip);
    $b = @inet_pton((string) $basis);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    return ip_maskieren($a, (int) $bits) === $b;
}

function ip_gesperrt(?string $ip = null): bool
{
    $ip ??= client_ip();
    $st = db()->prepare('SELECT netz FROM ip_sperren WHERE bis > ?');
    $st->execute([jetzt()]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $netz) {
        if (ip_im_netz($ip, (string) $netz)) {
            return true;
        }
    }
    return false;
}

// ── Sitzung ──

const SITZUNG_COOKIE = 'fwvj_mitglied';

function cookie_sicher(): bool
{
    return getenv('FWVJ_UNSICHER_LOKAL') !== '1';
}

function sitzung_setzen(int $mitgliedId): string
{
    $token = zufall_id(32);
    $csrf = zufall_id(16);
    $ablauf = jetzt() + SITZUNG_TAGE * 86400;
    db()->prepare('INSERT INTO sitzungen (token_hash, mitglied_id, csrf, erstellt, ablauf, zuletzt) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $token), $mitgliedId, $csrf, jetzt(), $ablauf, jetzt()]);
    setcookie(SITZUNG_COOKIE, $token, [
        'expires' => $ablauf,
        'path' => '/',
        'secure' => cookie_sicher(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return $csrf;
}

function sitzung_beenden(): void
{
    $token = (string) ($_COOKIE[SITZUNG_COOKIE] ?? '');
    if ($token !== '') {
        db()->prepare('DELETE FROM sitzungen WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
    setcookie(SITZUNG_COOKIE, '', ['expires' => 1, 'path' => '/', 'secure' => cookie_sicher(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Angemeldetes, aktives Mitglied samt csrf – oder null. */
function sitzung(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $token = (string) ($_COOKIE[SITZUNG_COOKIE] ?? '');
    if ($token === '' || !ctype_xdigit($token)) {
        return null;
    }
    $st = db()->prepare('SELECT m.*, s.csrf, s.token_hash, s.zuletzt FROM sitzungen s JOIN mitglieder m ON m.id = s.mitglied_id WHERE s.token_hash = ? AND s.ablauf > ?');
    $st->execute([hash('sha256', $token), jetzt()]);
    $row = $st->fetch();
    if (!$row || $row['status'] !== 'aktiv') {
        return null;
    }
    if (jetzt() - (int) $row['zuletzt'] > 300) {
        db()->prepare('UPDATE sitzungen SET zuletzt = ? WHERE token_hash = ?')->execute([jetzt(), $row['token_hash']]);
    }
    $cache = $row;
    return $row;
}

/** Beiträge erfassen/bearbeiten/importieren: Admin (it@) oder Mitglied mit Berechtigung «Redaktion». */
function redaktion_pflicht(): array
{
    $m = sitzung_pflicht();
    if ($m['rolle'] !== 'admin' && (int) ($m['redaktion'] ?? 0) !== 1) {
        fehler('Nur für die Redaktion (Vorstand/Sekretariat).', 'Editors only (board/secretariat).', 403);
    }
    return $m;
}

function sitzung_pflicht(): array
{
    $m = sitzung();
    if (!$m) {
        fehler('Bitte melde dich an.', 'Please sign in.', 401);
    }
    return $m;
}

function admin_pflicht(): array
{
    $m = sitzung_pflicht();
    if ($m['rolle'] !== 'admin') {
        fehler('Nur für Admins.', 'Admins only.', 403);
    }
    return $m;
}

/** Schreibende Aufrufe: gleiche Herkunft + CSRF-Token (sofern angemeldet). */
function post_pruefen(bool $csrfNoetig = true): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        fehler('Methode nicht erlaubt.', 'Method not allowed.', 405);
    }
    // Fremde Seiten dürfen nicht schreiben: Origin (falls gesendet) muss unser Host sein.
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') {
        $erlaubt = [explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0], parse_url(basis_url(), PHP_URL_HOST)];
        if (!in_array(parse_url($origin, PHP_URL_HOST), $erlaubt, true)) {
            fehler('Ungültige Herkunft.', 'Invalid origin.', 403);
        }
    }
    if ($csrfNoetig) {
        $m = sitzung_pflicht();
        $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($token === '' || !hash_equals((string) $m['csrf'], $token)) {
            fehler('Sitzung abgelaufen – bitte Seite neu laden.', 'Session expired – please reload the page.', 403);
        }
    }
}

// ── Audit ──

/**
 * Jede Aktion protokollieren. $haengtAnDatei = 1 für Upload/Ersetzen: dieser Eintrag
 * (mit IP) bleibt, solange die Datei online ist, und wird 90 Tage danach gelöscht.
 */
function audit(string $aktion, ?array $mitglied, ?string $dokumentId = null, string $details = '', int $haengtAnDatei = 0, ?string $email = null): void
{
    db()->prepare('INSERT INTO audit (zeit, mitglied_id, email, aktion, dokument_id, ip, user_agent, details, haengt_an_datei) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([
            jetzt(),
            $mitglied['id'] ?? null,
            $email ?? ($mitglied['email'] ?? ''),
            $aktion,
            $dokumentId,
            client_ip(),
            user_agent(),
            mb_substr($details, 0, 1000),
            $haengtAnDatei,
        ]);
}

/** Datei ist nicht mehr online → Aufbewahrungsfrist der Upload-Einträge beginnt. */
function audit_datei_weg(string $dokumentId): void
{
    db()->prepare('UPDATE audit SET datei_weg_am = ? WHERE dokument_id = ? AND haengt_an_datei = 1 AND datei_weg_am IS NULL')
        ->execute([jetzt(), $dokumentId]);
}

/** Aufräumen ohne Cron: läuft höchstens einmal pro Stunde beim nächsten Aufruf. */
function aufraeumen(): void
{
    $pdo = db();
    if ((int) einstellung('letztes_aufraeumen', '0') > jetzt() - 3600) {
        return;
    }
    $pdo->prepare("INSERT OR REPLACE INTO einstellungen (schluessel, wert) VALUES ('letztes_aufraeumen', ?)")->execute([(string) jetzt()]);
    $grenze = jetzt() - AUFBEWAHRUNG_TAGE * 86400;
    $pdo->prepare('DELETE FROM audit WHERE haengt_an_datei = 0 AND zeit < ?')->execute([$grenze]);
    $pdo->prepare('DELETE FROM audit WHERE haengt_an_datei = 1 AND datei_weg_am IS NOT NULL AND datei_weg_am < ?')->execute([$grenze]);
    $pdo->prepare('DELETE FROM meldungen WHERE zeit < ? AND (erledigt = 1 OR dokument_id IN (SELECT id FROM dokumente WHERE status IN (\'geloescht\',\'abgelehnt\')))')->execute([$grenze]);
    $pdo->prepare("DELETE FROM dokumente WHERE status IN ('geloescht','abgelehnt') AND geloescht_am < ?")->execute([$grenze]);
    $pdo->prepare('DELETE FROM login_codes WHERE erstellt < ?')->execute([jetzt() - 86400]);
    $pdo->prepare('DELETE FROM sitzungen WHERE ablauf < ?')->execute([jetzt()]);
    $pdo->prepare('DELETE FROM ereignisse WHERE zeit < ?')->execute([jetzt() - 2 * 86400]);
    $pdo->prepare('DELETE FROM ip_sperren WHERE bis < ?')->execute([jetzt()]);
    // Community-Beiträge: abgebrochene Entwürfe nach 1 Stunde, abgelehnte nach 90 Tagen samt Anhängen weg
    $st = $pdo->prepare("SELECT id FROM beitraege WHERE (status = 'entwurf' AND erstellt < ?) OR (status = 'abgelehnt' AND entschieden_am < ?)");
    $st->execute([jetzt() - 3600, $grenze]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $alt) {
        anhaenge_entfernen((int) $alt);
        $pdo->prepare('DELETE FROM beitraege WHERE id = ?')->execute([(int) $alt]);
    }
    // Erledigte Anfragen nach 90 Tagen weg; unbeantwortete ebenfalls (Links sind längst abgelaufen)
    // CAST nötig: PDO bindet als Text, und COALESCE(...) hat keine Spalten-Affinität → Zahl < Text war in
    // SQLite IMMER wahr und löschte stündlich ALLE Anfragen (Fehler bis 09.12.2026, Joel «Link ungültig»).
    $pdo->prepare('DELETE FROM zugangsanfragen WHERE COALESCE(erledigt_am, zeit) < CAST(? AS INTEGER)')->execute([$grenze]);
}

// ── Mail ──

function mail_senden(string $an, string $betreff, string $text, string $replyTo = FWVJ_IT_ADRESSE): bool
{
    $an = str_replace(["\r", "\n"], '', $an);
    $headers = 'From: ' . FWVJ_ABSENDER . "\r\n"
        . 'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo) . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "X-Auto-Response-Suppress: All\r\n";
    $subject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], ' ', $betreff)) . '?=';
    // base64 statt 8bit: Mailserver brechen Zeilen über 998 Zeichen sonst irgendwo um – auch mitten
    // in Links (23.11.2026: englischer Bestätigungslink dadurch ungültig).
    return @mail($an, $subject, chunk_split(base64_encode($text)), $headers);
}

/** Mail mit Text- und HTML-Teil (für Knöpfe). */
function mail_senden_html(string $an, string $betreff, string $text, string $html, string $replyTo = FWVJ_IT_ADRESSE): bool
{
    $an = str_replace(["\r", "\n"], '', $an);
    $grenze = 'fwvj-' . bin2hex(random_bytes(8));
    $headers = 'From: ' . FWVJ_ABSENDER . "\r\n"
        . 'Reply-To: ' . str_replace(["\r", "\n"], '', $replyTo) . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: multipart/alternative; boundary=\"{$grenze}\"\r\n"
        . "X-Auto-Response-Suppress: All\r\n";
    // base64 statt 8bit (siehe mail_senden): kurze Zeilen, nichts wird umgebrochen.
    $body = "--{$grenze}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "\r\n"
        . "--{$grenze}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n"
        . "--{$grenze}--";
    $subject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], ' ', $betreff)) . '?=';
    return @mail($an, $subject, $body, $headers);
}

/** HTML-Rahmen im Stil der übrigen Vereinsmails (blauer Kopf, oranger Knopf). $inhalt ist bereits HTML. */
/** Hash des Anmeldelink-Schlüssels (nur der Hash liegt in der DB). */
function link_hash(string $token): string
{
    return hash_hmac('sha256', 'anmeldelink|' . $token, secret());
}

function mail_html_rahmen(string $inhalt, string $lang = 'de'): string
{
    $l = $lang === 'en' ? 'en' : 'de-CH';
    return <<<HTML
<!doctype html>
<html lang="{$l}"><body style="margin:0;padding:0;background:#F9F9F9;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F9F9F9;padding:32px 16px;"><tr><td align="center">
<table role="presentation" width="100%" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
<tr><td style="background:#004D7A;padding:24px 32px;"><span style="color:#ffffff;font-size:18px;font-weight:700;">Ferienwohnungsverein Jungfrau</span></td></tr>
<tr><td style="padding:32px;color:#1a1a1a;font-size:15px;line-height:1.6;">{$inhalt}</td></tr>
</table></td></tr></table></body></html>
HTML;
}

function mail_knopf(string $url, string $text, bool $haupt = true): string
{
    $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $t = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $stil = $haupt ? 'background:#F4A261;color:#1e293b;' : 'background:#ffffff;color:#b91c1c;border:2px solid #fecaca;';
    return "<a href=\"{$u}\" style=\"{$stil}text-decoration:none;font-weight:700;padding:14px 28px;border-radius:6px;display:inline-block;margin:0 8px 8px 0;\">{$t}</a>";
}

/** Zweisprachige Mails (Stefan 04.11.2026): Deutsch oben, Englisch darunter, Hinweis ganz oben. */
function zweisprachig_betreff(string $de, string $en): string
{
    return $de . ' / ' . $en;
}

function zweisprachig_text(string $de, string $en): string
{
    return "English version below.\n\n" . rtrim($de) . "\n\n--- English ---\n\n" . rtrim($en) . "\n";
}

function zweisprachig_html(string $de, string $en): string
{
    return '<p style="margin:0 0 20px;color:#666666;font-size:13px;">English version below ↓</p>' . $de
        . '<hr style="border:0;border-top:1px solid #e3e7eb;margin:28px 0 20px;">'
        . '<p style="margin:0 0 12px;color:#666666;font-size:12px;letter-spacing:.08em;text-transform:uppercase;">English</p>' . $en;
}

/** Einladungslink der WhatsApp-Gruppe (nur https://chat.whatsapp.com/…, sonst leer). */
function whatsapp_gruppe_link(): string
{
    $l = trim(einstellung('whatsapp_gruppe_link', ''));
    return preg_match('~^https://chat\.whatsapp\.com/[A-Za-z0-9]{10,40}$~', $l) ? $l : '';
}

/** Begrüssungsmail nach der Freischaltung (Formular-Anfrage oder Admin-Reiter). */
function begruessung_senden(string $email, string $vorname, string $locale): bool
{
    $de = basis_url() . '/mitglieder/';
    $en = basis_url() . '/en/members/';
    $hallo = trim($vorname);
    $h = htmlspecialchars($hallo, ENT_QUOTES, 'UTF-8');
    $wa = whatsapp_gruppe_link(); // auch hier (Stefan 26.11.)
    $waTextDe = $wa !== '' ? "Noch nicht in unserer Community-Gruppe auf WhatsApp? Dort tauschen sich die Mitglieder aus: {$wa}\n\n" : '';
    $waTextEn = $wa !== '' ? "Not yet in our community group on WhatsApp? Members exchange ideas there: {$wa}\n\n" : '';
    $waHtml = static fn (string $satz, string $knopf): string => $wa === '' ? ''
        : '<p style="margin:20px 0 12px;">' . $satz . '</p><p style="margin:0 0 16px;">' . mail_knopf($wa, $knopf) . '</p>';
    $betreff = zweisprachig_betreff('Dein Zugang zum Mitgliederbereich ist freigeschaltet', 'Your access to the members’ area is active');
    $text = zweisprachig_text(
        "Hallo {$hallo}\n\nDeine Adresse ist für den Mitgliederbereich des Ferienwohnungsvereins Jungfrau freigeschaltet.\n\n"
            . "Anmelden: {$de}\nDiese E-Mail-Adresse eingeben – du bekommst einen Anmeldelink per Mail, kein Passwort nötig.\n\n"
            . "Dort findest du die Infos des Vorstands, News aus der Region, die Community und Vorlagen für die Vermietung (Schilder, Hausordnungen, Checklisten …) – eigene kannst du hochladen.\n\n"
            . $waTextDe
            . "Freundliche Grüsse\nFerienwohnungsverein Jungfrau",
        "Hello {$hallo}\n\nYour address has been activated for the members’ area of the Ferienwohnungsverein Jungfrau.\n\n"
            . "Log in: {$en}\nEnter this email address – you will receive a log-in link by email, no password needed.\n\n"
            . "There you will find updates from the board, regional news, the community and templates for renting (signs, house rules, checklists …) – you can upload your own.\n\n"
            . $waTextEn
            . "Kind regards\nFerienwohnungsverein Jungfrau"
    );
    $html = zweisprachig_html(
        "<p style=\"margin:0 0 16px;\">Hallo {$h}</p><p style=\"margin:0 0 16px;\">Deine Adresse ist für den Mitgliederbereich freigeschaltet. Dort findest du die Infos des Vorstands, News aus der Region, die Community und Vorlagen für die Vermietung – eigene kannst du hochladen.</p>"
            . '<p style="margin:0 0 16px;">' . mail_knopf($de, 'Zum Mitgliederbereich') . '</p>'
            . '<p style="margin:0;color:#666666;font-size:13px;">Diese E-Mail-Adresse eingeben – du bekommst einen Anmeldelink per Mail, kein Passwort nötig.</p>'
            . $waHtml('Noch nicht in unserer Community-Gruppe auf WhatsApp? Dort tauschen sich die Mitglieder aus.', 'Community-Gruppe beitreten'),
        "<p style=\"margin:0 0 16px;\">Hello {$h}</p><p style=\"margin:0 0 16px;\">Your address has been activated for the members’ area. There you will find updates from the board, regional news, the community and templates for renting – you can upload your own.</p>"
            . '<p style="margin:0 0 16px;">' . mail_knopf($en, 'Go to the members’ area') . '</p>'
            . '<p style="margin:0;color:#666666;font-size:13px;">Enter this email address – you will receive a log-in link by email, no password needed.</p>'
            . $waHtml('Not yet in our community group on WhatsApp? Members exchange ideas there.', 'Join the community group')
    );
    return mail_senden_html($email, $betreff, $text, mail_html_rahmen($html, 'de'), FWVJ_SEKRETARIAT_ADRESSE); // Antworten → Sekretariat
}

/**
 * Neues Mitglied aufgenommen → Mail an vorstand@ mit Handynummer, damit der Vorstand es in den
 * WhatsApp-Kanal des Vorstands (nur lesen, nur Vorstand lädt ein) aufnehmen kann (Stefan 26.11.2026).
 */
function vorstand_kanal_melden(array $anfrage, string $vorname, string $name, string $von, string $an = FWVJ_VORSTAND_ADRESSE): bool
{
    $tel = trim((string) ($anfrage['telefon'] ?? ''));
    $wer = trim($vorname . ' ' . $name);
    $angaben = preg_replace('~^Neue Mitgliedschaft / New membership · ~', '', (string) ($anfrage['angaben'] ?? ''));
    $telZeile = $tel !== '' ? $tel : 'nicht hinterlegt – bitte in der Anmeldemail nachsehen oder beim Sekretariat fragen';
    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $text = "Hallo Vorstand\n\n{$wer} ist neu im Verein aufgenommen (von {$von}). Bitte in den WhatsApp-Kanal des Vorstands einladen.\n\n"
        . "Name: {$wer}\nHandy: {$telZeile}\nE-Mail: {$anfrage['email']}\nAngaben: {$angaben}\n\n"
        . "Den Link zur Community-Gruppe hat das neue Mitglied mit der Willkommensmail bekommen.\n\nMitgliederbereich – automatische Meldung";
    $html = '<p style="margin:0 0 16px;">Hallo Vorstand</p>'
        . '<p style="margin:0 0 16px;"><strong>' . $e($wer) . '</strong> ist neu im Verein aufgenommen (von ' . $e($von) . '). Bitte in den <strong>WhatsApp-Kanal des Vorstands</strong> einladen.</p>'
        . '<table style="border-collapse:collapse;margin:0 0 16px;font-size:15px;">'
        . '<tr><td style="padding:4px 16px 4px 0;color:#666666;">Name</td><td style="padding:4px 0;">' . $e($wer) . '</td></tr>'
        . '<tr><td style="padding:4px 16px 4px 0;color:#666666;">Handy</td><td style="padding:4px 0;"><strong>' . $e($telZeile) . '</strong></td></tr>'
        . '<tr><td style="padding:4px 16px 4px 0;color:#666666;">E-Mail</td><td style="padding:4px 0;">' . $e((string) $anfrage['email']) . '</td></tr>'
        . '<tr><td style="padding:4px 16px 4px 0;color:#666666;">Angaben</td><td style="padding:4px 0;">' . $e($angaben) . '</td></tr></table>'
        . '<p style="margin:0;color:#666666;font-size:13px;">Den Link zur Community-Gruppe hat das neue Mitglied mit der Willkommensmail bekommen.</p>';
    return mail_senden_html($an, 'WhatsApp-Kanal: neues Mitglied ' . $wer . ' einladen', $text, mail_html_rahmen($html, 'de'), FWVJ_SEKRETARIAT_ADRESSE);
}

/** Stammt die Zugangsanfrage aus «Mitglied werden» (neues Vereinsmitglied, nicht nur Zugang)? */
function anfrage_ist_neues_mitglied(array $anfrage): bool
{
    return str_starts_with((string) ($anfrage['angaben'] ?? ''), 'Neue Mitgliedschaft');
}

/**
 * Willkommensmail für NEUE Vereinsmitglieder (Anmeldung über «Mitglied werden»), Stefan 25.11.2026.
 * Sie-Form wie Formular und Eingangsbestätigung. Beitrag: laufendes (angebrochenes) Vereinsjahr gratis,
 * erster Beitrag nach der nächsten GV (meist Frühling). Betrag aus der Bettenzahl der Anmeldung, falls lesbar.
 */
function willkommen_senden(string $email, string $vorname, array $anfrage): bool
{
    $de = basis_url() . '/mitglieder/';
    $en = basis_url() . '/en/members/';
    $statDe = basis_url() . '/statuten/';
    $statEn = basis_url() . '/en/statutes/';
    $hallo = trim($vorname);
    $h = htmlspecialchars($hallo, ENT_QUOTES, 'UTF-8');
    $betten = preg_match('/(\d+)\s*Betten/', (string) ($anfrage['angaben'] ?? ''), $m) ? (int) $m[1] : 0;
    $betragDe = $betten > 0 ? ' Bei Ihren ' . $betten . ' Gästebetten sind das CHF ' . ($betten <= 10 ? '100' : '200') . ' pro Jahr.' : '';
    $betragEn = $betten > 0 ? ' With your ' . $betten . ' guest beds, that is CHF ' . ($betten <= 10 ? '100' : '200') . ' per year.' : '';
    $beitragDe = 'Für das laufende Vereinsjahr bezahlen Sie nichts. Der erste Mitgliederbeitrag wird nach der nächsten Generalversammlung fällig (in der Regel im Frühling): '
        . 'CHF 100 pro Jahr bis 10 Gästebetten, CHF 200 ab 11 Gästebetten.' . $betragDe . ' Die erste Rechnung erhalten Sie nach der nächsten Generalversammlung (GV).';
    $beitragEn = 'There is nothing to pay for the current association year. Your first membership fee is due after the next General Assembly (usually in spring): '
        . 'CHF 100 per year for up to 10 guest beds, CHF 200 for 11 or more.' . $betragEn . ' You will receive your first invoice after the next General Assembly.';
    // WhatsApp-Gruppe der Mitglieder (Juliet 26.11.): Link nur in der Datenbank (Repo ist öffentlich),
    // gesetzt über maschine.php?aktion=whatsapp_link. Ohne Eintrag fehlt der Absatz.
    $wa = whatsapp_gruppe_link();
    // Zwei Wege (Stefan 26.11.): Community-Gruppe (Link, alle schreiben) und Kanal des Vorstands (nur lesen,
    // nur der Vorstand lädt ein → vorstand_kanal_melden() schickt ihm die Handynummer).
    $kanalDe = 'Die Infos des Vorstands kommen zusätzlich über den WhatsApp-Kanal des Vorstands (nur lesen). Dort nimmt Sie der Vorstand mit der Handynummer aus Ihrer Anmeldung auf.';
    $kanalEn = 'Updates from the board are also shared in the board’s WhatsApp channel (read-only). The board will add you using the mobile number from your application.';
    $waTextDe = "WHATSAPP\n" . ($wa !== '' ? "In unserer Community-Gruppe auf WhatsApp tauschen sich die Mitglieder aus. Beitreten: {$wa}\n" : '') . $kanalDe . "\n\n";
    $waTextEn = "WHATSAPP\n" . ($wa !== '' ? "In our community group on WhatsApp, members exchange ideas. Join: {$wa}\n" : '') . $kanalEn . "\n\n";
    $betreff = zweisprachig_betreff('Willkommen im Ferienwohnungsverein Jungfrau', 'Welcome to the Ferienwohnungsverein Jungfrau');
    $text = zweisprachig_text(
        "Guten Tag {$hallo}\n\nherzlich willkommen im Ferienwohnungsverein Jungfrau! Ihre Mitgliedschaft ist bestätigt – wir freuen uns, dass Sie dabei sind.\n\n"
            . "MITGLIEDERBEITRAG\n{$beitragDe}\n\n"
            . "MITGLIEDERBEREICH\nIhr Zugang ist bereits freigeschaltet. Dort finden Sie die Infos des Vorstands, News aus der Region, die Community und Vorlagen für die Vermietung (Schilder, Hausordnungen, Checklisten …).\n"
            . "Anmelden: {$de}\nDiese E-Mail-Adresse eingeben – Sie bekommen einen Anmeldelink per Mail, kein Passwort nötig.\n\n"
            . $waTextDe
            . "Statuten: {$statDe}\nFragen? Antworten Sie einfach auf diese Mail – sie geht an unser Sekretariat.\n\n"
            . "Freundliche Grüsse\nVorstand und Sekretariat\nFerienwohnungsverein Jungfrau",
        "Hello {$hallo}\n\nWelcome to the Ferienwohnungsverein Jungfrau! Your membership is confirmed – we are glad to have you with us.\n\n"
            . "MEMBERSHIP FEE\n{$beitragEn}\n\n"
            . "MEMBERS’ AREA\nYour access is already active. There you will find updates from the board, regional news, the community and templates for renting (signs, house rules, checklists …).\n"
            . "Log in: {$en}\nEnter this email address – you will receive a log-in link by email, no password needed.\n\n"
            . $waTextEn
            . "Statutes: {$statEn}\nQuestions? Simply reply to this email – it goes to our secretariat.\n\n"
            . "Kind regards\nBoard and Secretariat\nFerienwohnungsverein Jungfrau"
    );
    $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $zw = 'margin:24px 0 6px;font-weight:700;color:#004D7A;';
    $waHtml = static fn (string $titel, string $satz, string $knopf, string $kanal): string => "<p style=\"{$zw}\">{$titel}</p>"
        . ($wa === '' ? '' : "<p style=\"margin:0 0 12px;\">{$satz}</p><p style=\"margin:0 0 12px;\">" . mail_knopf($wa, $knopf) . '</p>')
        . "<p style=\"margin:0 0 20px;\">{$kanal}</p>";
    $html = zweisprachig_html(
        "<p style=\"margin:0 0 16px;\">Guten Tag {$h}</p><p style=\"margin:0 0 16px;\"><strong>Herzlich willkommen im Ferienwohnungsverein Jungfrau!</strong> Ihre Mitgliedschaft ist bestätigt – wir freuen uns, dass Sie dabei sind.</p>"
            . "<p style=\"{$zw}\">Mitgliederbeitrag</p><p style=\"margin:0 0 16px;\">" . $e($beitragDe) . '</p>'
            . "<p style=\"{$zw}\">Mitgliederbereich</p><p style=\"margin:0 0 16px;\">Ihr Zugang ist bereits freigeschaltet. Dort finden Sie die Infos des Vorstands, News aus der Region, die Community und Vorlagen für die Vermietung.</p>"
            . '<p style="margin:0 0 8px;">' . mail_knopf($de, 'Zum Mitgliederbereich') . '</p>'
            . '<p style="margin:0 0 20px;color:#666666;font-size:13px;">Diese E-Mail-Adresse eingeben – Sie bekommen einen Anmeldelink per Mail, kein Passwort nötig.</p>'
            . $waHtml('WhatsApp', 'In unserer Community-Gruppe auf WhatsApp tauschen sich die Mitglieder aus.', 'Community-Gruppe beitreten', $e($kanalDe))
            . '<p style="margin:0 0 16px;font-size:14px;"><a href="' . $e($statDe) . '" style="color:#004D7A;">Statuten</a> · Fragen? Antworten Sie einfach auf diese Mail – sie geht an unser Sekretariat.</p>'
            . '<p style="margin:0;">Freundliche Grüsse<br>Vorstand und Sekretariat<br>Ferienwohnungsverein Jungfrau</p>',
        "<p style=\"margin:0 0 16px;\">Hello {$h}</p><p style=\"margin:0 0 16px;\"><strong>Welcome to the Ferienwohnungsverein Jungfrau!</strong> Your membership is confirmed – we are glad to have you with us.</p>"
            . "<p style=\"{$zw}\">Membership fee</p><p style=\"margin:0 0 16px;\">" . $e($beitragEn) . '</p>'
            . "<p style=\"{$zw}\">Members’ area</p><p style=\"margin:0 0 16px;\">Your access is already active. There you will find updates from the board, regional news, the community and templates for renting.</p>"
            . '<p style="margin:0 0 8px;">' . mail_knopf($en, 'Go to the members’ area') . '</p>'
            . '<p style="margin:0 0 20px;color:#666666;font-size:13px;">Enter this email address – you will receive a log-in link by email, no password needed.</p>'
            . $waHtml('WhatsApp', 'In our community group on WhatsApp, members exchange ideas.', 'Join the community group', $e($kanalEn))
            . '<p style="margin:0 0 16px;font-size:14px;"><a href="' . $e($statEn) . '" style="color:#004D7A;">Statutes</a> · Questions? Simply reply to this email – it goes to our secretariat.</p>'
            . '<p style="margin:0;">Kind regards<br>Board and Secretariat<br>Ferienwohnungsverein Jungfrau</p>'
    );
    return mail_senden_html($email, $betreff, $text, mail_html_rahmen($html, 'de'), FWVJ_SEKRETARIAT_ADRESSE);
}

/**
 * Eingangsbestätigung für «Zugang anfragen» (Stefan 15.12.2026). Die Adresse ist hier noch NICHT bestätigt,
 * jeder kann eine fremde eintippen: darum keine Formularangaben in der Mail, und der Vorname nur, wenn er
 * wie ein Name aussieht (sonst liesse sich über das Formular Werbung an Dritte verschicken).
 */
function eingang_senden(string $email, string $vorname): bool
{
    $vn = preg_match("~^[\\p{L}\\p{M} '’&-]{1,40}$~u", trim($vorname)) ? ' ' . trim($vorname) : '';
    $de = [
        "Hallo{$vn}",
        'Danke, deine Anfrage für den Mitgliederbereich des Ferienwohnungsvereins Jungfrau ist bei uns eingegangen.',
        'Das Sekretariat prüft jetzt deine Mitgliedschaft. Wir bitten dich um ein wenig Geduld – du bekommst eine E-Mail, sobald entschieden ist.',
        'Fragen, oder die Anfrage kam nicht von dir? Antworte einfach auf diese Mail.',
    ];
    $en = [
        "Hello{$vn}",
        'Thank you, we have received your request for the members’ area of the Ferienwohnungsverein Jungfrau.',
        'The secretariat is now checking your membership. Please bear with us – you will receive an email as soon as a decision has been made.',
        'Questions, or was this request not made by you? Simply reply to this email.',
    ];
    $e = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    $html = static fn (array $z): string => '<p style="margin:0 0 16px;">' . $e($z[0]) . '</p><p style="margin:0 0 16px;">' . $e($z[1]) . '</p>'
        . '<p style="margin:0 0 16px;">' . $e($z[2]) . '</p><p style="margin:0;color:#666666;font-size:13px;">' . $e($z[3]) . '</p>';
    return mail_senden_html(
        $email,
        zweisprachig_betreff('Deine Anfrage ist eingegangen', 'We have received your request'),
        zweisprachig_text(
            implode("\n\n", $de) . "\n\nFreundliche Grüsse\nFerienwohnungsverein Jungfrau",
            implode("\n\n", $en) . "\n\nKind regards\nFerienwohnungsverein Jungfrau"
        ),
        mail_html_rahmen(zweisprachig_html($html($de), $html($en))),
        FWVJ_SEKRETARIAT_ADRESSE
    );
}

/**
 * Erledigt-Mail nach jedem Entscheid (Stefan 15.12.2026), an die Postfächer, die die Anfrage bekommen haben –
 * auch an das, aus dem geklickt wurde. Neues Mitglied aufgenommen: Das Sekretariat bekommt den Auftrag für die
 * Mitgliederliste, der Vorstand stattdessen vorstand_kanal_melden() (keine zwei Mails zum selben Entscheid).
 * $personMail: 'gesendet' | 'ohne' | 'fehler'. Rückgabe: Kurztext fürs Protokoll.
 */
function entscheid_melden(array $anfrage, bool $annehmen, string $vorname, string $name, string $von, string $personMail): string
{
    $neu = anfrage_ist_neues_mitglied($anfrage);
    $person = trim("{$vorname} {$name}");
    $wann = date('d.m.Y H:i', jetzt());
    $vom = date('d.m.Y', (int) $anfrage['zeit']);
    $tel = trim((string) ($anfrage['telefon'] ?? ''));
    $angaben = preg_replace('~^Neue Mitgliedschaft / New membership · ~', '', (string) ($anfrage['angaben'] ?? ''));
    $vonEn = str_replace(['Knopf in der Mail', 'Empfänger unbekannt'], ['button in the email', 'recipient unknown'], $von);
    $mailDe = ['gesendet' => 'verschickt', 'ohne' => 'keine verschickt (Häkchen war nicht gesetzt)', 'fehler' => 'FEHLGESCHLAGEN – bitte der Person selbst Bescheid geben'][$personMail];
    $mailEn = ['gesendet' => 'sent', 'ohne' => 'none sent (box was not ticked)', 'fehler' => 'FAILED – please let the person know yourself'][$personMail];
    $e = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');

    $empfaenger = [FWVJ_SEKRETARIAT_ADRESSE, FWVJ_IT_ADRESSE];
    if ($neu && !$annehmen) {
        $empfaenger[] = FWVJ_VORSTAND_ADRESSE;
    }
    $ok = [];
    $fehler = [];
    foreach ($empfaenger as $an) {
        $liste = $neu && $annehmen && $an === FWVJ_SEKRETARIAT_ADRESSE;
        if ($annehmen) {
            $satzDe = $neu ? "{$person} ist als neues Mitglied aufgenommen." : "{$person} hat jetzt Zugang zum Mitgliederbereich.";
            $satzEn = $neu ? "{$person} has been admitted as a new member." : "{$person} now has access to the members’ area.";
        } else {
            $satzDe = $neu ? "Die Anmeldung von {$person} ist abgelehnt." : "Die Zugangsanfrage von {$person} ist abgelehnt.";
            $satzEn = $neu ? "The application from {$person} has been declined." : "The access request from {$person} has been declined.";
        }
        $original = trim($anfrage['vorname'] . ' ' . $anfrage['name']);   // Name wie im Betreff der Anmeldemail
        $aufgabeDe = $liste ? "Bitte in die Mitgliederliste aufnehmen. Adresse, Geburtsdatum und die übrigen Angaben stehen in der Mail «Neue Mitglied-Anmeldung – {$original}» vom {$vom}." : '';
        $aufgabeEn = $liste ? "Please add this person to the membership list. Address, date of birth and the other details are in the email “New membership application – {$original}” of {$vom}." : '';
        $schlussDe = $liste ? 'Die Knöpfe in der Anmeldemail sind damit erledigt.' : 'Nichts weiter zu tun. Die Knöpfe in der ursprünglichen Mail sind damit erledigt.';
        $schlussEn = $liste ? 'The buttons in the application email no longer need to be clicked.' : 'Nothing else to do. The buttons in the original email no longer need to be clicked.';
        $zeilen = [
            ['Name', 'Name', $person, $person],
            ['E-Mail', 'Email', (string) $anfrage['email'], (string) $anfrage['email']],
            ['Telefon', 'Phone', $tel, $tel],
            ['Angaben', 'Details', $angaben, $angaben],
            ['Entschieden', 'Decided', "{$wann}, {$von}", "{$wann}, {$vonEn}"],
            ['Mail an die Person', 'Email to the person', $mailDe, $mailEn],
        ];
        $zeilen = array_filter($zeilen, static fn (array $z): bool => $z[2] !== '');
        $text = static function (int $i, string $satz, string $aufgabe, string $schluss) use ($zeilen): string {
            $t = $satz . "\n\n" . ($aufgabe !== '' ? $aufgabe . "\n\n" : '');
            foreach ($zeilen as $z) {
                $t .= "{$z[$i]}: {$z[$i + 2]}\n";
            }
            return $t . "\n" . $schluss;
        };
        $html = static function (int $i, string $satz, string $aufgabe, string $schluss) use ($zeilen, $e): string {
            $t = '<p style="margin:0 0 16px;"><strong>' . $e($satz) . '</strong></p>'
                . ($aufgabe !== '' ? '<p style="margin:0 0 16px;padding:12px 16px;background:#FFF4EA;border-left:4px solid #F4A261;">' . $e($aufgabe) . '</p>' : '')
                . '<table role="presentation" style="border-collapse:collapse;margin:0 0 16px;font-size:15px;">';
            foreach ($zeilen as $z) {
                $t .= '<tr><td style="padding:4px 16px 4px 0;color:#666666;vertical-align:top;">' . $e($z[$i]) . '</td><td style="padding:4px 0;">' . $e($z[$i + 2]) . '</td></tr>';
            }
            return $t . '</table><p style="margin:0;color:#666666;font-size:13px;">' . $e($schluss) . '</p>';
        };
        $betreff = $liste
            ? zweisprachig_betreff("Bitte in Mitgliederliste aufnehmen: {$person}", 'Please add to membership list')
            : zweisprachig_betreff('Erledigt: ' . $person . ($annehmen ? ($neu ? ' aufgenommen' : ' freigeschaltet') : ' abgelehnt'), $annehmen ? 'Done: accepted' : 'Done: declined');
        $gesendet = mail_senden_html(
            $an,
            $betreff,
            zweisprachig_text($text(0, $satzDe, $aufgabeDe, $schlussDe), $text(1, $satzEn, $aufgabeEn, $schlussEn)),
            mail_html_rahmen(zweisprachig_html($html(0, $satzDe, $aufgabeDe, $schlussDe), $html(1, $satzEn, $aufgabeEn, $schlussEn)))
        );
        if ($gesendet) {
            $ok[] = empfaenger_kurz($an);
        } else {
            $fehler[] = empfaenger_kurz($an);
        }
    }
    return ($ok ? ', Erledigt-Mail an ' . implode(' + ', $ok) : '') . ($fehler ? ', Erledigt-Mail FEHLGESCHLAGEN an ' . implode(' + ', $fehler) : '');
}

/** Absage an die anfragende Person (neutral formuliert). */
function absage_senden(string $email, string $vorname, string $locale): bool
{
    $hallo = trim($vorname);
    $betreff = zweisprachig_betreff('Deine Anfrage für den Mitgliederbereich', 'Your request for the members’ area');
    $text = zweisprachig_text(
        "Hallo {$hallo}\n\nleider konnten wir zu dieser Adresse keine Mitgliedschaft bestätigen und den Zugang zum Mitgliederbereich deshalb nicht freischalten.\n\n"
            . "Falls das ein Irrtum ist (z. B. weil du mit einer anderen Adresse eingetragen bist), antworte einfach auf diese Mail.\n\nFreundliche Grüsse\nFerienwohnungsverein Jungfrau",
        "Hello {$hallo}\n\nUnfortunately we could not confirm a membership for this address, so we cannot activate access to the members’ area.\n\n"
            . "If this is a mistake (e.g. you are registered with a different address), simply reply to this email.\n\nKind regards\nFerienwohnungsverein Jungfrau"
    );
    return mail_senden($email, $betreff, $text, FWVJ_SEKRETARIAT_ADRESSE); // Antworten von Mitgliedern → Sekretariat
}

/**
 * Zugangsanfrage entscheiden – gemeinsam für zugang.php (Knopf in der Mail) und den Admin-Reiter.
 * Rückgabe: Kurztext für die Bestätigung.
 */
function anfrage_entscheiden(array $anfrage, bool $annehmen, string $vorname, string $name, bool $mailSenden, ?array $admin, string $knopfVon = ''): string
{
    $pdo = db();
    // Knopf in der Mail: der Link trägt den Empfänger der Mail (siehe anfrage_link); ältere Links nicht.
    $von = $admin['email'] ?? ($knopfVon !== '' ? "{$knopfVon} (Knopf in der Mail)" : 'Knopf in der Mail (Empfänger unbekannt)');
    $email = $anfrage['email'];
    if ($annehmen) {
        $st = $pdo->prepare('SELECT * FROM mitglieder WHERE email = ?');
        $st->execute([$email]);
        $vorhanden = $st->fetch();
        if ($vorhanden && $vorhanden['status'] === 'gesperrt') {
            return 'gesperrt';
        }
        if (!$vorhanden) {
            $pdo->prepare("INSERT INTO mitglieder (email, vorname, name, rolle, status, angelegt_am, angelegt_von) VALUES (?, ?, ?, 'mitglied', 'aktiv', ?, ?)")
                ->execute([$email, $vorname, $name, jetzt(), $von]);
        }
    }
    $pdo->prepare('UPDATE zugangsanfragen SET status = ?, erledigt_am = ?, erledigt_von = ? WHERE id = ?')
        ->execute([$annehmen ? 'angenommen' : 'abgelehnt', jetzt(), $von, $anfrage['id']]);
    // Weitere offene Anfragen derselben Adresse gleich mit erledigen
    $pdo->prepare("UPDATE zugangsanfragen SET status = ?, erledigt_am = ?, erledigt_von = ? WHERE email = ? AND status = 'offen'")
        ->execute([$annehmen ? 'angenommen' : 'abgelehnt', jetzt(), $von, $email]);
    $gesendet = false;
    if ($mailSenden) {
        $gesendet = !$annehmen ? absage_senden($email, $vorname, $anfrage['locale'])
            : (anfrage_ist_neues_mitglied($anfrage) ? willkommen_senden($email, $vorname, $anfrage) : begruessung_senden($email, $vorname, $anfrage['locale']));
    }
    $kanal = '';
    if ($annehmen && anfrage_ist_neues_mitglied($anfrage)) {
        $kanal = vorstand_kanal_melden($anfrage, $vorname, $name, $von) ? ', Vorstand für WhatsApp-Kanal informiert' : ', Meldung an Vorstand FEHLGESCHLAGEN';
    }
    $kanal .= entscheid_melden($anfrage, $annehmen, $vorname, $name, $von, !$mailSenden ? 'ohne' : ($gesendet ? 'gesendet' : 'fehler'));
    audit($annehmen ? 'anfrage_angenommen' : 'anfrage_abgelehnt', $admin, null, "{$email}: {$vorname} {$name}" . ($mailSenden ? ($gesendet ? ', Mail gesendet' : ', Mail FEHLGESCHLAGEN') : ', ohne Mail') . $kanal, 0, $admin ? null : $von);
    return $annehmen ? 'angenommen' : 'abgelehnt';
}

/**
 * Link für die Knöpfe in der Entscheid-Mail. $wer = Empfänger der Mail (z. B. «sekretariat@»): Jede
 * Adresse bekommt ihre eigene Mail mit eigenem, signiertem Link, damit das Protokoll zeigt, WER geklickt
 * hat (Stefan 25.11.2026: Juliets Klick stand fälschlich als «it@» im Protokoll).
 */
function anfrage_link(string $aktion, int $id, string $wer = ''): string
{
    $ablauf = jetzt() + ANFRAGE_GUELTIG_TAGE * 86400;
    $q = ['a' => $aktion, 'id' => $id, 'exp' => $ablauf];
    if ($wer !== '') {
        $q['w'] = $wer;
    }
    $q['s'] = signatur('zugang_' . $aktion, $wer === '' ? (string) $id : "{$id}|{$wer}", $ablauf);
    return basis_url() . '/php/mitglieder/zugang.php?' . http_build_query($q);
}

/** Prüft einen Knopf-Link; Links ohne $wer (vor dem 25.11.2026 verschickt) bleiben gültig. */
function anfrage_link_pruefen(string $aktion, int $id, int $ablauf, string $sig, string $wer): bool
{
    return hash_equals(signatur('zugang_' . $aktion, $wer === '' ? (string) $id : "{$id}|{$wer}", $ablauf), $sig);
}

/** «sekretariat@ferienwohnungsverein-jungfrau.ch» → «sekretariat@» (Kurzform für Link und Protokoll). */
function empfaenger_kurz(string $adresse): string
{
    return strtolower(strstr(trim($adresse), '@', true) ?: trim($adresse)) . '@';
}

/**
 * Kurzform aus dem Link («sekretariat@») → volle Vereinsadresse, nur für die Postfächer, an die
 * Entscheid-Mails gehen. Links ohne Empfänger (vor 25.11.2026) → Sekretariat. Sonst ''.
 */
function empfaenger_voll(string $kurz): string
{
    if ($kurz === '') {
        return FWVJ_SEKRETARIAT_ADRESSE;
    }
    foreach ([FWVJ_SEKRETARIAT_ADRESSE, FWVJ_IT_ADRESSE, FWVJ_VORSTAND_ADRESSE, FWVJ_FINANZEN_ADRESSE] as $adresse) {
        if (empfaenger_kurz($adresse) === $kurz) {
            return $adresse;
        }
    }
    return '';
}

/**
 * Abgelaufener Knopf (Stefan 14.12.2026): frische Akzeptieren/Ablehnen-Knöpfe an DASSELBE Vereinspostfach,
 * an das die ursprüngliche Mail ging. Wer die alte Mail nicht hat, bekommt so auch keinen neuen Link.
 */
function anfrage_link_erneuern(array $anfrage, string $an): bool
{
    $kurz = empfaenger_kurz($an);
    $ja = anfrage_link('annehmen', (int) $anfrage['id'], $kurz);
    $nein = anfrage_link('ablehnen', (int) $anfrage['id'], $kurz);
    $person = trim($anfrage['vorname'] . ' ' . $anfrage['name']);
    $wann = date('d.m.Y', (int) $anfrage['zeit']);
    $bis = date('d.m.Y', jetzt() + ANFRAGE_GUELTIG_TAGE * 86400);
    $angaben = (string) ($anfrage['angaben'] ?? '');
    $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    $de = "Neue Knöpfe für die Zugangsanfrage von {$person} ({$anfrage['email']}) vom {$wann}" . ($angaben !== '' ? "\n{$angaben}" : '')
        . "\n\nAufnehmen:\n{$ja}&l=de\n\nAblehnen:\n{$nein}&l=de\n\nGültig bis {$bis}. Angefordert über einen abgelaufenen Link.";
    $en = "New buttons for the access request from {$person} ({$anfrage['email']}) of {$wann}" . ($angaben !== '' ? "\n{$angaben}" : '')
        . "\n\nAdmit:\n{$ja}&l=en\n\nDecline:\n{$nein}&l=en\n\nValid until {$bis}. Requested via an expired link.";
    $html = static fn (string $l): string => '<p style="margin:0 0 16px;">' . ($l === 'en' ? 'New buttons for the access request from' : 'Neue Knöpfe für die Zugangsanfrage von')
        . ' <strong>' . $h($person) . '</strong> (' . $h($anfrage['email']) . ') ' . ($l === 'en' ? 'of' : 'vom') . ' ' . $wann . '</p>'
        . ($angaben !== '' ? '<p style="margin:0 0 16px;color:#444;font-size:14px;">' . $h($angaben) . '</p>' : '')
        . '<p style="margin:0 0 16px;">' . mail_knopf($ja . '&l=' . $l, $l === 'en' ? '✓ Admit & activate' : '✓ Aufnehmen & freischalten')
        . mail_knopf($nein . '&l=' . $l, $l === 'en' ? '✕ Decline' : '✕ Ablehnen', false) . '</p>'
        . '<p style="margin:0;color:#666666;font-size:13px;">' . ($l === 'en' ? "Valid until {$bis}. Requested via an expired link." : "Gültig bis {$bis}. Angefordert über einen abgelaufenen Link.") . '</p>';
    return mail_senden_html(
        $an,
        zweisprachig_betreff("Neuer Link: Zugangsanfrage {$person}", "New link: access request {$person}"),
        zweisprachig_text($de, $en),
        mail_html_rahmen(zweisprachig_html($html('de'), $html('en'))),
        (string) $anfrage['email']
    );
}

/** Kommagetrennte Empfängerliste → einzelne Adressen. */
function empfaenger_liste(string $liste): array
{
    return array_values(array_filter(array_map('trim', explode(',', $liste))));
}

function mail_an_it(string $betreff, string $text): void
{
    mail_senden(FWVJ_IT_ADRESSE, '[Mitgliederbereich] ' . $betreff, $text);
}

// ── Signierte Admin-Links (Freigabe anonymer Uploads) ──

// ── Kartenbild + Teilen-Link (Stefan 22.12.2026) ──
// Bilder in /images/beitraege/<name>.webp (Karte, 480×360) und <name>-og.jpg (WhatsApp-Vorschau, 1200×630).
// Nur Bilder mit geklärten Rechten (Pexels-Lizenz, eigene) – nie Fotos aus den News-Quellen. Herkunft: README.
const BEITRAG_BILDER = [
    'interlaken' => ['interlaken-1', 'interlaken-2', 'interlaken-3', 'interlaken-4'],
    'matten' => ['matten-1'],
    'region' => ['region-1', 'region-2', 'region-3', 'region-4', 'region-5'],
    'vorstand' => ['vorstand-1'],
    'community' => ['community-1', 'community-2'],
];

/** Bildname für einen Beitrag: Vorstand/Community nach Art, News nach erster Gemeinde mit eigenem Bild, sonst Region. */
function beitrag_bild(array $b): string
{
    $schluessel = 'region';
    if ($b['art'] === 'vorstand' || $b['art'] === 'community') {
        $schluessel = $b['art'];
    } else {
        foreach (array_filter(explode(',', (string) $b['gemeinden'])) as $g) {
            if (isset(BEITRAG_BILDER[$g])) {
                $schluessel = $g;
                break;
            }
        }
    }
    $liste = BEITRAG_BILDER[$schluessel];
    return $liste[(int) $b['id'] % count($liste)];
}

/** Kurze Signatur für den öffentlichen Teilen-Link – ohne sie liefert teilen.php keinen Titel. */
function teilen_sig(int $id): string
{
    return substr(hash_hmac('sha256', "teilen|{$id}", secret()), 0, 16);
}

function signatur(string $aktion, string $id, int $ablauf): string
{
    return hash_hmac('sha256', "freigabe|{$aktion}|{$id}|{$ablauf}", secret());
}

function freigabe_link(string $aktion, string $id): string
{
    $ablauf = jetzt() + SIGNATUR_GUELTIG_TAGE * 86400;
    return basis_url() . '/php/mitglieder/freigabe.php?' . http_build_query([
        'a' => $aktion, 'id' => $id, 'exp' => $ablauf, 's' => signatur($aktion, $id, $ablauf),
    ]);
}

// ── Dokumente ──

function dokument(string $id): ?array
{
    if (!preg_match('/^[a-f0-9]{16}$/', $id)) {
        return null;
    }
    $st = db()->prepare('SELECT * FROM dokumente WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function datei_pfad(string $speicherId): string
{
    return daten_dir() . '/dateien/' . preg_replace('/[^a-f0-9]/', '', $speicherId);
}

function vorschau_pfad(string $vorschauId): string
{
    return daten_dir() . '/vorschau/' . preg_replace('/[^a-f0-9]/', '', $vorschauId);
}

function dateien_entfernen(array $dok): void
{
    if (!empty($dok['speicher_id'])) {
        @unlink(datei_pfad($dok['speicher_id']));
    }
    if (!empty($dok['vorschau_id'])) {
        @unlink(vorschau_pfad($dok['vorschau_id']));
    }
}

/** Autor für die Anzeige: bei anonymen Uploads nur Admin und Autor selbst sehen den Namen. */
function autor_name(array $m): string
{
    return trim(($m['vorname'] ?? '') . ' ' . ($m['name'] ?? '')) ?: (string) ($m['email'] ?? '');
}

/** Prüft und normalisiert einen Beitrag; wirft fehler() bei ungültigen Angaben. */
function beitrag_pruefen(array $q): array
{
    $art = (string) ($q['art'] ?? '');
    if (!in_array($art, BEITRAG_ARTEN, true)) {
        fehler('Unbekannte Art.', 'Unknown type.');
    }
    $datum = (string) ($q['datum'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) || !checkdate((int) substr($datum, 5, 2), (int) substr($datum, 8, 2), (int) substr($datum, 0, 4))) {
        fehler('Bitte ein gültiges Datum angeben.', 'Please enter a valid date.');
    }
    $gem = $q['gemeinden'] ?? [];
    if (is_string($gem)) {
        $gem = $gem === '' ? [] : explode(',', $gem);
    }
    $gem = array_values(array_unique(array_filter(array_map('strval', (array) $gem), fn($g) => in_array($g, BEITRAG_GEMEINDEN, true))));
    $titelDe = sauber((string) ($q['titel_de'] ?? ''), 200);
    $textDe = text_sauber((string) ($q['text_de'] ?? ''), 20000);
    if ($titelDe === '') {
        fehler('Der Titel (Deutsch) ist Pflicht.', 'The title (German) is required.');
    }
    $link = trim((string) ($q['link'] ?? ''));
    if ($link !== '' && !preg_match('#^https?://#i', $link)) {
        $link = '';
    }
    return [
        'art' => $art,
        'datum' => $datum,
        'titel_de' => $titelDe,
        'titel_en' => sauber((string) ($q['titel_en'] ?? ''), 200),
        'text_de' => $textDe,
        'text_en' => text_sauber((string) ($q['text_en'] ?? ''), 20000),
        'gemeinden' => implode(',', $gem),
        'autor' => sauber((string) ($q['autor'] ?? ''), 120),
        'link' => mb_substr($link, 0, 500),
    ];
}

/** Importiert eine Beitragsliste (gleicher «schluessel» = ersetzen). Gibt die Anzahl zurück; fehler() bei Ungültigem. */
/**
 * $dateien: Dateiname im Upload → temporärer Pfad. Ein Beitrag mit «anhaenge» ([{datei, name}]) bekommt
 * genau diese Anhänge (alte werden ersetzt); ohne «anhaenge» bleiben vorhandene unberührt.
 */
function beitraege_importieren(array $liste, string $von, array $dateien = []): int
{
    $pdo = db();
    $suche = $pdo->prepare('SELECT id FROM beitraege WHERE schluessel = ?');
    $neu = $pdo->prepare('INSERT INTO beitraege (schluessel, art, datum, titel_de, titel_en, text_de, text_en, gemeinden, autor, link, erstellt, geaendert, erstellt_von, sichtbar_seit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $alt = $pdo->prepare('UPDATE beitraege SET art = ?, datum = ?, titel_de = ?, titel_en = ?, text_de = ?, text_en = ?, gemeinden = ?, autor = ?, link = ?, geaendert = ? WHERE id = ?');
    $n = 0;
    $pdo->beginTransaction();
    foreach ($liste as $q) {
        if (!is_array($q)) {
            continue;
        }
        $schluessel = preg_replace('/[^a-z0-9._-]/', '', mb_strtolower((string) ($q['schluessel'] ?? ''))) ?? '';
        if ($schluessel === '') {
            $pdo->rollBack();
            fehler('Jeder Beitrag braucht einen «schluessel».', 'Every post needs a “schluessel” key.');
        }
        $b = beitrag_pruefen($q);
        $suche->execute([$schluessel]);
        $vorhanden = $suche->fetchColumn();
        if ($vorhanden !== false) {
            $alt->execute([$b['art'], $b['datum'], $b['titel_de'], $b['titel_en'], $b['text_de'], $b['text_en'], $b['gemeinden'], $b['autor'], $b['link'], jetzt(), (int) $vorhanden]);
            $beitragId = (int) $vorhanden;
        } else {
            $neu->execute([$schluessel, $b['art'], $b['datum'], $b['titel_de'], $b['titel_en'], $b['text_de'], $b['text_en'], $b['gemeinden'], $b['autor'], $b['link'], jetzt(), jetzt(), $von, jetzt()]);
            $beitragId = (int) $pdo->lastInsertId();
        }
        if (isset($q['anhaenge']) && is_array($q['anhaenge'])) {
            anhaenge_entfernen($beitragId);
            foreach (array_values($q['anhaenge']) as $i => $a) {
                $datei = is_array($a) ? (string) ($a['datei'] ?? '') : (string) $a;
                if (!isset($dateien[$datei])) {
                    $pdo->rollBack();
                    fehler("Anhang fehlt im Upload: {$datei}", "Attachment missing from upload: {$datei}");
                }
                $name = is_array($a) && !empty($a['name']) ? (string) $a['name'] : $datei;
                anhang_speichern($beitragId, $dateien[$datei], $name, $i);
            }
        }
        $n++;
    }
    $pdo->commit();
    return $n;
}

// ── Community-Beiträge: einreichen → freigeben (Stefan 15.12.2026) ──
// Jedes Mitglied kann einen Beitrag einreichen; sichtbar wird er erst, wenn jemand ANDERES aus Vorstand,
// Sekretariat oder Kasse freigibt. Niemand gibt den eigenen Beitrag frei – auch nicht auf dem Umweg über
// ein Vereinspostfach, das die Person führt (mitglieder.postfaecher, gesetzt im Admin-Reiter).

/** Postfächer, die einen neuen Community-Beitrag zur Freigabe bekommen. */
const FWVJ_FREIGABE_POSTFAECHER = [FWVJ_SEKRETARIAT_ADRESSE, FWVJ_VORSTAND_ADRESSE, FWVJ_FINANZEN_ADRESSE];
const BEITRAG_FREIGABE_TAGE = 14;
const LIMIT_EINREICHUNGEN_TAG = 5;
const EINREICHUNG_MAX_ANHAENGE = 5;

function mitglied_nach_email(string $email): ?array
{
    $st = db()->prepare('SELECT * FROM mitglieder WHERE email = ?');
    $st->execute([email_norm($email)]);
    return $st->fetch() ?: null;
}

/** Vereinspostfächer, die diese Adresse führt (persönliche Adresse → z. B. finanzen@). */
function postfaecher_von(string $email): array
{
    $m = mitglied_nach_email($email);
    return $m ? array_values(array_filter(explode(',', (string) ($m['postfaecher'] ?? '')))) : [];
}

/** Darf über Community-Beiträge entscheiden: Admin, Redaktion oder eines der Freigabe-Postfächer. */
function darf_freigeben(array $m): bool
{
    return $m['rolle'] === 'admin' || (int) ($m['redaktion'] ?? 0) === 1 || in_array($m['email'], FWVJ_FREIGABE_POSTFAECHER, true);
}

/** Dieselbe Person? Gleiche Adresse, oder eine der beiden führt das Postfach der anderen. */
function beitrag_ist_eigener(array $b, string $entscheider): bool
{
    $autor = email_norm((string) $b['erstellt_von']);
    $entscheider = email_norm($entscheider);
    return $autor === $entscheider
        || in_array($entscheider, postfaecher_von($autor), true)
        || in_array($autor, postfaecher_von($entscheider), true);
}

function beitrag(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM beitraege WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Signierter Link aus der Freigabe-Mail; gilt für genau diesen Stand und dieses Postfach. */
function beitrag_freigabe_link(array $b, string $an): string
{
    $ablauf = jetzt() + BEITRAG_FREIGABE_TAGE * 86400;
    $w = empfaenger_kurz($an);
    return basis_url() . '/php/mitglieder/beitrag-freigabe.php?' . http_build_query([
        'id' => (int) $b['id'], 'v' => (int) $b['version'], 'exp' => $ablauf, 'w' => $w,
        's' => signatur('beitrag', "{$b['id']}|{$b['version']}|{$w}", $ablauf),
    ]);
}

/** Freigabe-Mail an alle Freigabe-Postfächer ausser dem eigenen; bleibt keines übrig, an it@. Gibt die Empfänger zurück. */
function beitrag_freigabe_anfragen(array $b): array
{
    $an = array_values(array_filter(FWVJ_FREIGABE_POSTFAECHER, static fn (string $p): bool => !beitrag_ist_eigener($b, $p)));
    if (!$an) {
        $an = [FWVJ_IT_ADRESSE];
    }
    $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    $titel = (string) $b['titel_de'];
    $auszug = mb_strlen((string) $b['text_de']) > 600 ? mb_substr((string) $b['text_de'], 0, 600) . ' …' : (string) $b['text_de'];
    $anh = anhaenge_je_beitrag()[(int) $b['id']] ?? [];
    $namen = implode(', ', array_column($anh, 'name'));
    foreach ($an as $adresse) {
        $link = beitrag_freigabe_link($b, $adresse);
        $bau = static function (string $l) use ($b, $titel, $auszug, $namen, $link, $h): array {
            $en = $l === 'en';
            $intro = $en ? "{$b['autor']} has submitted a community post:" : "{$b['autor']} hat einen Community-Beitrag eingereicht:";
            $regel = $en
                ? 'It becomes visible to members once one person approves it. Nobody can approve their own post.'
                : 'Sichtbar wird er, sobald eine Person ihn freigibt. Den eigenen Beitrag kann niemand freigeben.';
            $anhT = $namen === '' ? '' : ($en ? 'Attachments: ' : 'Anhänge: ') . $namen;
            $knopf = $en ? 'View and decide' : 'Ansehen und entscheiden';
            $text = "{$intro}\n\n{$titel}\n\n{$auszug}\n" . ($anhT !== '' ? "\n{$anhT}\n" : '') . "\n{$knopf}:\n{$link}&l={$l}\n\n{$regel}";
            $html = '<p style="margin:0 0 16px;">' . $h($intro) . '</p>'
                . '<div style="margin:0 0 16px;padding:14px 16px;background:#EFF7F2;border-left:4px solid #1F6B4A;"><p style="margin:0 0 8px;font-weight:700;">' . $h($titel) . '</p>'
                . '<p style="margin:0;">' . nl2br($h($auszug)) . '</p>' . ($anhT !== '' ? '<p style="margin:8px 0 0;font-size:13px;color:#444;">📎 ' . $h($anhT) . '</p>' : '') . '</div>'
                . '<p style="margin:0 0 16px;">' . mail_knopf($link . '&l=' . $l, $knopf) . '</p>'
                . '<p style="margin:0;color:#666666;font-size:13px;">' . $h($regel) . '</p>';
            return [$text, $html];
        };
        [$tDe, $hDe] = $bau('de');
        [$tEn, $hEn] = $bau('en');
        mail_senden_html($adresse, zweisprachig_betreff("Beitrag freigeben: {$titel}", 'Approve post'), zweisprachig_text($tDe, $tEn),
            mail_html_rahmen(zweisprachig_html($hDe, $hEn)), (string) $b['erstellt_von']);
    }
    return array_map('empfaenger_kurz', $an);
}

/** Setzt einen Community-Beitrag auf «wartet» (neuer Stand, alte Mail-Links gelten nicht mehr) und fragt die Freigabe an. */
function beitrag_zur_freigabe(int $id, array $ich): void
{
    db()->prepare("UPDATE beitraege SET status = 'wartet', version = version + 1, geaendert = ?, entschieden_von = '', entschieden_am = 0, ablehn_grund = '' WHERE id = ?")
        ->execute([jetzt(), $id]);
    $b = beitrag($id);
    $an = beitrag_freigabe_anfragen($b);
    audit('beitrag_eingereicht', $ich, null, "#{$id} {$b['titel_de']} – Freigabe angefragt bei " . implode(', ', $an));
}

/**
 * Entscheid über einen wartenden Beitrag. $wer = volle Adresse der entscheidenden Person/des Postfachs,
 * $version = der angesehene Stand. Rückgabe: 'ok' | 'eigener' | 'erledigt' | 'veraendert'.
 */
function beitrag_entscheiden(int $id, int $version, bool $frei, string $grund, string $wer, ?array $mitglied): string
{
    $b = beitrag($id);
    if (!$b || $b['status'] !== 'wartet') {
        return 'erledigt';
    }
    if (beitrag_ist_eigener($b, $wer)) {
        audit('beitrag_freigabe_verweigert', $mitglied, null, "#{$id} {$b['titel_de']} – eigener Beitrag ({$wer})", 0, $wer);
        return 'eigener';
    }
    // Bedingung im UPDATE: zwei gleichzeitige Klicks ergeben nur einen Entscheid (und eine Mail).
    // Das Datum wird auf heute gesetzt, damit der Beitrag oben steht; wer schon sichtbar war, behält es.
    $st = db()->prepare("UPDATE beitraege SET status = ?, entschieden_von = ?, entschieden_am = ?, ablehn_grund = ?,
        datum = CASE WHEN ? = 'sichtbar' AND sichtbar_seit = 0 THEN ? ELSE datum END,
        sichtbar_seit = CASE WHEN ? = 'sichtbar' AND sichtbar_seit = 0 THEN ? ELSE sichtbar_seit END
        WHERE id = ? AND status = 'wartet' AND version = CAST(? AS INTEGER)");
    $status = $frei ? 'sichtbar' : 'abgelehnt';
    $st->execute([$status, $wer, jetzt(), $frei ? '' : $grund, $status, date('Y-m-d', jetzt()), $status, jetzt(), $id, $version]);
    if ($st->rowCount() !== 1) {
        return (beitrag($id)['status'] ?? '') === 'wartet' ? 'veraendert' : 'erledigt';
    }
    audit($frei ? 'beitrag_freigegeben' : 'beitrag_abgelehnt', $mitglied, null, "#{$id} {$b['titel_de']} (von {$b['erstellt_von']})" . ($grund !== '' && !$frei ? " – {$grund}" : ''), 0, $wer);
    beitrag_entscheid_mail($b, $frei, $grund);
    return 'ok';
}

/** Mail an die Person, die den Beitrag eingereicht hat. */
function beitrag_entscheid_mail(array $b, bool $frei, string $grund): bool
{
    $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    $m = mitglied_nach_email((string) $b['erstellt_von']);
    if (!$m || $m['status'] !== 'aktiv') {
        return false;
    }
    $bau = static function (string $l) use ($b, $frei, $grund, $m, $h): array {
        $en = $l === 'en';
        $url = basis_url() . ($en ? '/en/members/#infos' : '/mitglieder/#infos');
        $hallo = trim(($en ? 'Hello ' : 'Hallo ') . $m['vorname']);
        $satz = $frei
            ? ($en ? "Your post “{$b['titel_de']}” has been approved and is now visible to all members." : "Dein Beitrag «{$b['titel_de']}» ist freigegeben und jetzt für alle Mitglieder sichtbar.")
            : ($en ? "Your post “{$b['titel_de']}” was not approved." : "Dein Beitrag «{$b['titel_de']}» wurde nicht freigegeben.");
        $mehr = $frei ? '' : ($grund !== '' ? ($en ? 'Reason: ' : 'Grund: ') . $grund
            : ($en ? 'Questions? Simply reply to this email – it goes to our secretariat.' : 'Fragen? Antworte einfach auf diese Mail – sie geht an unser Sekretariat.'));
        $knopf = $en ? 'Go to the members’ area' : 'Zum Mitgliederbereich';
        return ["{$hallo}\n\n{$satz}\n" . ($mehr !== '' ? "\n{$mehr}\n" : '') . "\n{$knopf}: {$url}",
            '<p style="margin:0 0 16px;">' . $h($hallo) . '</p><p style="margin:0 0 16px;">' . $h($satz) . '</p>'
            . ($mehr !== '' ? '<p style="margin:0 0 16px;">' . nl2br($h($mehr)) . '</p>' : '') . '<p style="margin:0;">' . mail_knopf($url, $knopf) . '</p>'];
    };
    [$tDe, $hDe] = $bau('de');
    [$tEn, $hEn] = $bau('en');
    return mail_senden_html((string) $m['email'],
        $frei ? zweisprachig_betreff('Dein Beitrag ist online', 'Your post is online') : zweisprachig_betreff('Dein Beitrag wurde nicht freigegeben', 'Your post was not approved'),
        zweisprachig_text($tDe, $tEn), mail_html_rahmen(zweisprachig_html($hDe, $hEn)), FWVJ_SEKRETARIAT_ADRESSE);
}

/** Signierter, kurz gültiger Link auf einen Anhang für die Freigabe-Seite (ohne Anmeldung). */
function anhang_link(int $anhangId): string
{
    $ablauf = jetzt() + 3600;
    return '/php/mitglieder/beitrag-datei.php?' . http_build_query(['id' => $anhangId, 'exp' => $ablauf, 's' => signatur('beitrag_anhang', (string) $anhangId, $ablauf)]);
}

// ── Anhänge zu Beiträgen ──

const ANHANG_MAX_BYTES = 10 * 1024 * 1024;

/** Prüft (Typ über Inhalt, PDF ohne Skripte, Office ohne Makros), kodiert Bilder neu und legt die Datei ab. */
function anhang_speichern(int $beitragId, string $tmp, string $name, int $reihenfolge): void
{
    if (!is_file($tmp) || filesize($tmp) > ANHANG_MAX_BYTES) {
        fehler('Ein Anhang ist zu gross (max. 10 MB).', 'An attachment is too large (max. 10 MB).');
    }
    $typ = datei_typ_pruefen($tmp);
    $id = zufall_id(16);
    $ziel = datei_pfad($id);
    if (!@copy($tmp, $ziel)) {
        fehler('Der Anhang konnte nicht gespeichert werden.', 'The attachment could not be saved.');
    }
    @chmod($ziel, 0600);
    if (str_starts_with($typ['mime'], 'image/') && function_exists('imagecreatefromjpeg')) {
        bild_neu_kodieren($ziel, $typ['mime']);
        clearstatcache(true, $ziel);
    }
    $name = sauber(basename(str_replace('\\', '/', $name)), 160) ?: ('anhang.' . $typ['ext']);
    db()->prepare('INSERT INTO beitrag_anhaenge (beitrag_id, speicher_id, name, mime, groesse, reihenfolge, erstellt) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$beitragId, $id, $name, $typ['mime'], (int) filesize($ziel), $reihenfolge, jetzt()]);
}

function anhaenge_entfernen(int $beitragId, ?int $nurAnhangId = null): void
{
    $pdo = db();
    $st = $nurAnhangId === null
        ? $pdo->prepare('SELECT * FROM beitrag_anhaenge WHERE beitrag_id = ?')
        : $pdo->prepare('SELECT * FROM beitrag_anhaenge WHERE beitrag_id = ? AND id = ?');
    $st->execute($nurAnhangId === null ? [$beitragId] : [$beitragId, $nurAnhangId]);
    foreach ($st->fetchAll() as $a) {
        @unlink(datei_pfad((string) $a['speicher_id']));
        $pdo->prepare('DELETE FROM beitrag_anhaenge WHERE id = ?')->execute([$a['id']]);
    }
}

/** Anhänge je Beitrag für die Ausgabe (ohne Speicherpfade). */
function anhaenge_je_beitrag(): array
{
    $je = [];
    foreach (db()->query('SELECT id, beitrag_id, name, mime, groesse FROM beitrag_anhaenge ORDER BY beitrag_id, reihenfolge, id')->fetchAll() as $a) {
        $je[(int) $a['beitrag_id']][] = [
            'id' => (int) $a['id'],
            'name' => $a['name'],
            'mime' => $a['mime'],
            'groesse' => (int) $a['groesse'],
            'bild' => str_starts_with((string) $a['mime'], 'image/'),
        ];
    }
    return $je;
}


// ── Wochenmail «Neu im Mitgliederbereich» (Stefan 24.11.2026) ──
// Einmal pro Woche (ausgelöst vom Mac über maschine.php, oder im Admin-Reiter von Hand) eine Mail
// mit allem, was seit der letzten Wochenmail neu ist: Vorstandsinfos, News, Community, Vorlagen.
// Nichts Neues = keine Mail. Solange «wochenmail_aktiv» aus ist, geht sie nur als VORSCHAU an it@.

const FWVJ_NEWS_AUTOR = 'Automatischer News-Lauf';

function wochenmail_abmelde_link(int $mitgliedId): string
{
    return basis_url() . '/php/mitglieder/abmelden.php?' . http_build_query([
        'm' => $mitgliedId, 's' => signatur('wochenmail_ab', (string) $mitgliedId, 0),
    ]);
}

/** Was seit $seit neu ist: ['vorstand' => [...], 'news' => [...], 'community' => [...], 'vorlagen' => [...]]. */
function wochenmail_inhalt(int $seit): array
{
    $pdo = db();
    $st = $pdo->prepare("SELECT art, titel_de, titel_en, automatisch FROM beitraege WHERE status = 'sichtbar' AND sichtbar_seit > ? ORDER BY datum DESC, id DESC");
    $st->execute([$seit]);
    $inhalt = ['vorstand' => [], 'news' => [], 'community' => [], 'vorlagen' => []];
    foreach ($st->fetchAll() as $b) {
        if (isset($inhalt[$b['art']])) {
            $inhalt[$b['art']][] = ['de' => $b['titel_de'], 'en' => $b['titel_en'] !== '' ? $b['titel_en'] : $b['titel_de'], 'auto' => (int) $b['automatisch'] === 1];
        }
    }
    $st = $pdo->prepare("SELECT titel FROM dokumente WHERE status = 'sichtbar' AND erstellt > ? ORDER BY erstellt DESC");
    $st->execute([$seit]);
    foreach ($st->fetchAll() as $d) {
        $inhalt['vorlagen'][] = ['de' => $d['titel'], 'en' => $d['titel'], 'auto' => false];
    }
    return $inhalt;
}

function wochenmail_bauen(array $inhalt, string $vorname, string $abmelden, string $vorschauHinweis = ''): array
{
    $h = static fn (string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    $teile = [
        'vorstand' => ['📣 Vorstandsinfos', '📣 Board updates'],
        'news' => ['📰 News aus der Region', '📰 News from the region'],
        'community' => ['👥 Community', '👥 Community'],
        'vorlagen' => ['📄 Neue Vorlagen', '📄 New templates'],
    ];
    $bau = static function (string $l) use ($inhalt, $vorname, $abmelden, $vorschauHinweis, $teile, $h): array {
        $i = $l === 'en' ? 1 : 0;
        $bereich = basis_url() . ($l === 'en' ? '/en/members/' : '/mitglieder/');
        $auto = $l === 'en' ? 'published automatically' : 'automatisch veröffentlicht';
        $text = ($vorschauHinweis !== '' ? $vorschauHinweis . "\n\n" : '')
            . ($l === 'en' ? "Hello {$vorname}\n\nThis is new in the members’ area this week:\n" : "Hallo {$vorname}\n\nDas ist diese Woche neu im Mitgliederbereich:\n");
        $html = ($vorschauHinweis !== '' ? '<p style="margin:0 0 16px;padding:10px 12px;background:#fff7ed;border:1px solid #fdba74;border-radius:6px;font-size:13px;">' . $h($vorschauHinweis) . '</p>' : '')
            . '<p style="margin:0 0 16px;">' . $h($l === 'en' ? "Hello {$vorname}" : "Hallo {$vorname}") . '</p>'
            . '<p style="margin:0 0 16px;">' . ($l === 'en' ? 'This is new in the members’ area this week:' : 'Das ist diese Woche neu im Mitgliederbereich:') . '</p>';
        foreach ($teile as $art => $titel) {
            if (!$inhalt[$art]) {
                continue;
            }
            $text .= "\n" . $titel[$i] . "\n";
            $html .= '<p style="margin:16px 0 6px;font-weight:700;color:#004D7A;">' . $h($titel[$i]) . '</p><ul style="margin:0 0 8px;padding-left:20px;">';
            foreach (array_slice($inhalt[$art], 0, 12) as $e) {
                $text .= '– ' . $e[$l] . ($e['auto'] ? " ({$auto})" : '') . "\n";
                $html .= '<li style="margin:0 0 4px;">' . $h($e[$l]) . ($e['auto'] ? ' <span style="color:#666;font-size:12px;">(' . $h($auto) . ')</span>' : '') . '</li>';
            }
            if (count($inhalt[$art]) > 12) {
                $mehr = count($inhalt[$art]) - 12;
                $text .= $l === 'en' ? "… and {$mehr} more\n" : "… und {$mehr} weitere\n";
                $html .= '<li style="color:#666;">' . ($l === 'en' ? "… and {$mehr} more" : "… und {$mehr} weitere") . '</li>';
            }
            $html .= '</ul>';
        }
        $text .= "\n" . ($l === 'en' ? 'Go to the members’ area: ' : 'Zum Mitgliederbereich: ') . $bereich . "\n\n"
            . ($l === 'en' ? "Don’t want these weekly emails? Unsubscribe: {$abmelden}&l=en\n" : "Keine Wochenmail mehr? Abmelden: {$abmelden}\n");
        $html .= '<p style="margin:20px 0 16px;">' . mail_knopf($bereich, $l === 'en' ? 'Go to the members’ area' : 'Zum Mitgliederbereich') . '</p>'
            . '<p style="margin:0;color:#666666;font-size:12px;">' . ($l === 'en'
                ? 'You receive this email once a week when there is something new. <a href="' . $h($abmelden . '&l=en') . '" style="color:#666;">Unsubscribe</a> – or switch it off in the members’ area.'
                : 'Diese Mail kommt einmal pro Woche, wenn es Neues gibt. <a href="' . $h($abmelden) . '" style="color:#666;">Abmelden</a> – oder im Mitgliederbereich ausschalten.') . '</p>';
        return [$text, $html];
    };
    [$tDe, $hDe] = $bau('de');
    [$tEn, $hEn] = $bau('en');
    return [zweisprachig_text($tDe, $tEn), zweisprachig_html($hDe, $hEn)];
}

/**
 * Wochenmail senden. Rückgabe: ['status' => 'nichts'|'vorschau'|'gesendet', 'empfaenger' => n, 'beitraege' => n].
 * $nurVorschau erzwingt die Vorschau an it@ (Knopf im Admin-Reiter), ohne den Stand weiterzusetzen.
 */
function wochenmail_senden(bool $nurVorschau = false): array
{
    $pdo = db();
    $seit = (int) einstellung('letzte_wochenmail', '0');
    $inhalt = wochenmail_inhalt($seit);
    $anzahl = array_sum(array_map('count', $inhalt));
    if ($anzahl === 0) {
        audit('wochenmail', null, null, 'nichts Neues – keine Mail');
        return ['status' => 'nichts', 'empfaenger' => 0, 'beitraege' => 0];
    }
    $mitglieder = $pdo->query("SELECT id, email, vorname FROM mitglieder WHERE status = 'aktiv' AND wochenmail = 1 ORDER BY id")->fetchAll();
    $betreff = zweisprachig_betreff('Neu im Mitgliederbereich', 'New in the members’ area');
    if ($nurVorschau || einstellung('wochenmail_aktiv', '0') !== '1') {
        $hinweis = 'VORSCHAU – diese Wochenmail ginge an ' . count($mitglieder) . ' Mitglieder. Versand an die Mitglieder einschalten: Mitgliederbereich → Admin → «Wochenmail an alle Mitglieder senden». / PREVIEW – this would go to ' . count($mitglieder) . ' members.';
        [$text, $html] = wochenmail_bauen($inhalt, 'Stefan', wochenmail_abmelde_link(0), $hinweis);
        mail_senden_html(FWVJ_IT_ADRESSE, '[Vorschau] ' . $betreff, $text, mail_html_rahmen($html), FWVJ_SEKRETARIAT_ADRESSE);
        audit('wochenmail', null, null, "Vorschau an it@ ({$anzahl} Neuigkeiten, " . count($mitglieder) . ' Mitglieder mit Wochenmail)');
        return ['status' => 'vorschau', 'empfaenger' => 1, 'beitraege' => $anzahl];
    }
    $ok = 0;
    foreach ($mitglieder as $m) {
        $vorname = trim((string) $m['vorname']) !== '' ? (string) $m['vorname'] : '';
        [$text, $html] = wochenmail_bauen($inhalt, $vorname, wochenmail_abmelde_link((int) $m['id']));
        if (mail_senden_html((string) $m['email'], $betreff, $text, mail_html_rahmen($html), FWVJ_SEKRETARIAT_ADRESSE)) {
            $ok++;
        }
        usleep(200000); // Mailserver schonen
    }
    einstellung_setzen('letzte_wochenmail', (string) jetzt());
    audit('wochenmail', null, null, "gesendet an {$ok} von " . count($mitglieder) . " Mitgliedern ({$anzahl} Neuigkeiten)");
    return ['status' => 'gesendet', 'empfaenger' => $ok, 'beitraege' => $anzahl];
}

/** Maschinen-Schlüssel prüfen (News-Lauf und Wochenmail-Auslöser vom Mac). */
function maschine_pruefen(string $schluessel): bool
{
    $soll = einstellung('maschinen_schluessel_hash', '');
    return $soll !== '' && strlen($schluessel) >= 32 && hash_equals($soll, hash('sha256', $schluessel));
}

