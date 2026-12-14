<?php
declare(strict_types=1);

// Mitgliederbereich – Knöpfe «Akzeptieren» / «Ablehnen» aus der Mail an sekretariat@ + it@ (Zugangsanfrage).
// GET zeigt eine Bestätigungsseite (Namen prüfen, Mail an die Person ja/nein); erst der
// Klick (POST) führt aus. So lösen Link-Prüfer von Mailprogrammen nichts aus.

define('FWVJ_MITGLIEDER', true);
require __DIR__ . '/_lib.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

$q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$aktion = in_array($q['a'] ?? '', ['annehmen', 'ablehnen'], true) ? (string) $q['a'] : '';
$id = (int) ($q['id'] ?? 0);
$exp = (int) ($q['exp'] ?? 0);
$sig = (string) ($q['s'] ?? '');
$wer = (string) ($q['w'] ?? '');
if ($wer !== '' && !preg_match('/^[a-z0-9._-]{1,40}@$/', $wer)) {
    $wer = '!';   // ungültig → Signaturprüfung schlägt fehl
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

require_once dirname(__DIR__) . '/_seite.php';

/** Zweisprachige Seite mit Umschalter (Stefan 23.11.2026); Start = Sprache des geklickten Mail-Knopfs (?l=). */
function seite2(string $titelDe, string $inhaltDe, string $titelEn, string $inhaltEn, bool $fehler = false): never
{
    fwvj_seite(['titel' => $titelDe, 'inhalt' => $inhaltDe], ['titel' => $titelEn, 'inhalt' => $inhaltEn], fwvj_seiten_sprache('de'), $fehler);
}

$st = db()->prepare('SELECT * FROM zugangsanfragen WHERE id = ?');
$st->execute([$id]);
$a = $st->fetch();
$admin = ['de' => '<a href="/mitglieder/#admin">Admin-Reiter</a>', 'en' => '<a href="/en/members/#admin">Admin tab</a>'];
$echt = $aktion !== '' && anfrage_link_pruefen($aktion, $id, $exp, $sig, $wer);
$hilfe = ['de' => 'Bitte melde dich bei <a href="mailto:' . FWVJ_IT_ADRESSE . '">' . FWVJ_IT_ADRESSE . '</a>.', 'en' => 'Please contact <a href="mailto:' . FWVJ_IT_ADRESSE . '">' . FWVJ_IT_ADRESSE . '</a>.'];
// Schon erledigt? Dann zählt das, auch wenn der Link inzwischen abgelaufen ist.
if ($echt && $a && $a['status'] !== 'offen') {
    $exp = max($exp, jetzt());
}
// Abgelaufen, Anfrage noch offen → neuen Link ans selbe Vereinspostfach anbieten (Stefan 14.12.2026).
$erneuernAn = ($echt && $a && $a['status'] === 'offen' && $exp < jetzt()) ? empfaenger_voll($wer) : '';
if ($erneuernAn !== '') {
    $person = e(trim($a['vorname'] . ' ' . $a['name'])) . ' (' . e($a['email']) . ')';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['erneuern'])) {
        // Höchstens ein neuer Link je Anfrage und Postfach in 10 Minuten (Doppelklick, Neuladen).
        $st = db()->prepare("SELECT COUNT(*) FROM audit WHERE aktion = 'link_erneuert' AND zeit > ? AND details = ?");
        $detail = "Anfrage #{$id} an " . empfaenger_kurz($erneuernAn);
        $st->execute([jetzt() - 600, $detail]);
        $schon = (int) $st->fetchColumn() > 0;
        $ok = $schon || anfrage_link_erneuern($a, $erneuernAn);
        if (!$schon) {
            audit('link_erneuert', null, null, $detail . ($ok ? '' : ' FEHLGESCHLAGEN'), 0, (string) $a['email']);
        }
        if ($ok) {
            seite2(
                'Neuer Link unterwegs', '<p>Für ' . $person . ' ist eine Mail mit neuen Knöpfen an <strong>' . e($erneuernAn) . '</strong> unterwegs (gültig ' . ANFRAGE_GUELTIG_TAGE . ' Tage). Bitte dort öffnen.</p>',
                'New link on its way', '<p>An email with new buttons for ' . $person . ' is on its way to <strong>' . e($erneuernAn) . '</strong> (valid ' . ANFRAGE_GUELTIG_TAGE . ' days). Please open it there.</p>'
            );
        }
        seite2(
            'Senden fehlgeschlagen', '<p>Die Mail konnte nicht verschickt werden. ' . $hilfe['de'] . '</p>',
            'Sending failed', '<p>The email could not be sent. ' . $hilfe['en'] . '</p>',
            true
        );
    }
    audit('link_ungueltig', null, null, "Anfrage #{$id}, {$aktion}, abgelaufen, Mail an {$wer}, neuer Link angeboten");
    $knopf = static function (string $l, string $text) use ($aktion, $id, $exp, $sig, $wer): string {
        $f = '';
        foreach (['a' => $aktion, 'id' => (string) $id, 'exp' => (string) $exp, 's' => $sig, 'w' => $wer, 'l' => $l, 'erneuern' => '1'] as $k => $v) {
            $f .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
        }
        return '<form method="post">' . $f . '<button type="submit">' . $text . '</button></form>';
    };
    seite2(
        'Link abgelaufen',
        '<p>Der Knopf für die Anfrage von <strong>' . $person . '</strong> ist abgelaufen (gültig ' . ANFRAGE_GUELTIG_TAGE . ' Tage). Die Anfrage ist noch offen.</p>'
            . '<p>Neue Knöpfe gehen an dasselbe Postfach wie die ursprüngliche Mail: <strong>' . e($erneuernAn) . '</strong>.</p>'
            . $knopf('de', 'Neuen Link senden'),
        'Link expired',
        '<p>The button for the request from <strong>' . $person . '</strong> has expired (valid ' . ANFRAGE_GUELTIG_TAGE . ' days). The request is still open.</p>'
            . '<p>New buttons go to the same mailbox as the original email: <strong>' . e($erneuernAn) . '</strong>.</p>'
            . $knopf('en', 'Send new link')
    );
}
if (!$echt || $exp < jetzt() || !$a) {
    // Grund protokollieren (Diagnose, Stefan 09.12.2026)
    $grund = !$echt ? 'Signatur ungültig' : ($exp < jetzt() ? 'abgelaufen' : 'Anfrage nicht gefunden');
    audit('link_ungueltig', null, null, "Anfrage #{$id}, {$aktion}, {$grund}" . ($wer !== '' ? ", Mail an {$wer}" : ''));
    if ($echt && $exp < jetzt()) {
        seite2(
            'Link abgelaufen', '<p>Der Link ist abgelaufen (gültig ' . ANFRAGE_GUELTIG_TAGE . ' Tage). ' . $hilfe['de'] . '</p>',
            'Link expired', '<p>The link has expired (valid ' . ANFRAGE_GUELTIG_TAGE . ' days). ' . $hilfe['en'] . '</p>',
            true
        );
    }
    if ($echt) {
        seite2(
            'Anfrage nicht gefunden', '<p>Diese Anfrage (Nr. ' . $id . ') ist nicht mehr gespeichert. ' . $hilfe['de'] . '</p>',
            'Request not found', '<p>This request (no. ' . $id . ') is no longer stored. ' . $hilfe['en'] . '</p>',
            true
        );
    }
    seite2(
        'Link ungültig', '<p>Der Link ist unvollständig oder wurde verändert. Bitte direkt aus der Mail öffnen. ' . $hilfe['de'] . '</p>',
        'Invalid link', '<p>The link is incomplete or has been altered. Please open it directly from the email. ' . $hilfe['en'] . '</p>',
        true
    );
}
if ($a['status'] !== 'offen') {
    $wann = e($a['erledigt_von']) . ', ' . date('d.m.Y H:i', (int) $a['erledigt_am']);
    $ja = $a['status'] === 'angenommen';
    seite2(
        'Schon erledigt', '<p>Die Anfrage von <strong>' . e($a['email']) . '</strong> wurde bereits ' . ($ja ? 'angenommen' : 'abgelehnt') . " ({$wann}).</p><p>" . $admin['de'] . '</p>',
        'Already handled', '<p>The request from <strong>' . e($a['email']) . '</strong> has already been ' . ($ja ? 'accepted' : 'declined') . " ({$wann}).</p><p>" . $admin['en'] . '</p>'
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $vorname = sauber((string) ($_POST['vorname'] ?? ''), 80) ?: $a['vorname'];
    $name = sauber((string) ($_POST['name'] ?? ''), 80) ?: $a['name'];
    $mail = !empty($_POST['mail']);
    $ergebnis = anfrage_entscheiden($a, $aktion === 'annehmen', $vorname, $name, $mail, null, $wer);
    $wer = e("{$vorname} {$name}") . ' (' . e($a['email']) . ')';
    if ($ergebnis === 'gesperrt') {
        seite2(
            'Adresse gesperrt', '<p>' . e($a['email']) . ' ist im Mitgliederbereich gesperrt. Bitte zuerst im ' . $admin['de'] . ' entsperren.</p>',
            'Address blocked', '<p>' . e($a['email']) . ' is blocked in the members’ area. Please unblock it in the ' . $admin['en'] . ' first.</p>',
            true
        );
    }
    if ($ergebnis === 'angenommen') {
        seite2(
            'Aufgenommen & freigeschaltet', "<p><strong>{$wer}</strong> kann sich jetzt im Mitgliederbereich anmelden.</p><p>"
                . ($mail ? (anfrage_ist_neues_mitglied($a) ? 'Die Willkommensmail ist unterwegs.' : 'Die Begrüssungsmail mit dem Link ist unterwegs.') : 'Es wurde keine Mail verschickt – bitte selbst Bescheid geben.') . '</p>',
            'Admitted & activated', "<p><strong>{$wer}</strong> can now log in to the members’ area.</p><p>"
                . ($mail ? (anfrage_ist_neues_mitglied($a) ? 'The welcome email is on its way.' : 'The welcome email with the link is on its way.') : 'No email was sent – please let the person know yourself.') . '</p>'
        );
    }
    seite2(
        'Abgelehnt', '<p>Die Anfrage von ' . e($a['email']) . ' ist abgelehnt.' . ($mail ? ' Die Person hat eine kurze Absage per Mail erhalten.' : ' Es wurde keine Mail verschickt.') . '</p>',
        'Declined', '<p>The request from ' . e($a['email']) . ' has been declined.' . ($mail ? ' The person received a short rejection email.' : ' No email was sent.') . '</p>'
    );
}

$felder = static function (string $l) use ($aktion, $id, $exp, $sig, $wer): string {
    $f = '';
    foreach (['a' => $aktion, 'id' => (string) $id, 'exp' => (string) $exp, 's' => $sig, 'w' => $wer, 'l' => $l] as $k => $v) {
        $f .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
    }
    return $f;
};
$daten = static fn (string $l): string => '<div class="daten"><strong>' . e($a['vorname'] . ' ' . $a['name']) . '</strong><br>' . e($a['email'])
    . ($a['angaben'] !== '' ? '<br><span class="klein">' . e($a['angaben']) . '</span>' : '')
    . '<br><span class="klein">' . ($l === 'en' ? 'Request of ' : 'Anfrage vom ') . date('d.m.Y H:i', (int) $a['zeit']) . '</span></div>';

if ($aktion === 'annehmen') {
    $namen = static fn (string $vn, string $nn): string =>
        '<label class="feld"><span>' . $vn . '</span><input type="text" name="vorname" maxlength="80" value="' . e($a['vorname']) . '"></label>'
        . '<label class="feld"><span>' . $nn . '</span><input type="text" name="name" maxlength="80" value="' . e($a['name']) . '"></label>';
    seite2(
        'Aufnehmen & freischalten?',
        $daten('de') . '<form method="post">' . $felder('de') . $namen('Vorname', 'Nachname')
            . '<p class="klein">Vorname und Nachname erscheinen im Mitgliederbereich als Autor.</p>'
            . '<label class="check"><input type="checkbox" name="mail" value="1" checked> ' . (anfrage_ist_neues_mitglied($a) ? 'Willkommensmail an das neue Mitglied senden (Mitgliedschaft, Beitrag gratis bis nach der GV, Zugang)' : 'Begrüssungsmail mit Link an die Person senden') . '</label>'
            . '<button type="submit">✓ Ja, aufnehmen & freischalten</button></form>',
        'Admit & activate?',
        $daten('en') . '<form method="post">' . $felder('en') . $namen('First name', 'Last name')
            . '<p class="klein">First and last name are shown as author in the members’ area.</p>'
            . '<label class="check"><input type="checkbox" name="mail" value="1" checked> ' . (anfrage_ist_neues_mitglied($a) ? 'Send the welcome email to the new member (membership, fee free until after the General Assembly, access)' : 'Send a welcome email with the link to the person') . '</label>'
            . '<button type="submit">✓ Yes, admit & activate</button></form>'
    );
}
seite2(
    'Anfrage ablehnen?',
    $daten('de') . '<form method="post">' . $felder('de')
        . '<label class="check"><input type="checkbox" name="mail" value="1" checked> Kurze, neutrale Absage per Mail senden («keine Mitgliedschaft bestätigt, bei Irrtum antworten»)</label>'
        . '<button type="submit" class="nein">✕ Ja, ablehnen</button></form>',
    'Decline request?',
    $daten('en') . '<form method="post">' . $felder('en')
        . '<label class="check"><input type="checkbox" name="mail" value="1" checked> Send a short, neutral rejection email (“no membership confirmed, reply if this is a mistake”)</label>'
        . '<button type="submit" class="nein">✕ Yes, decline</button></form>'
);
