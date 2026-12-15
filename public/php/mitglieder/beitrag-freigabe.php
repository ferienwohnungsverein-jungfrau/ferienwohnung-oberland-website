<?php
declare(strict_types=1);

// Mitgliederbereich – Community-Beitrag ansehen und freigeben/ablehnen, aus der Mail an sekretariat@,
// vorstand@ und finanzen@ (Stefan 15.12.2026). GET zeigt den ganzen Beitrag samt Anhängen; erst der Klick
// (POST) entscheidet – Link-Prüfer von Mailprogrammen lösen nichts aus. Der Link gilt nur für das Postfach,
// an das er ging, und nur für den verschickten Stand des Beitrags.

define('FWVJ_MITGLIEDER', true);
require __DIR__ . '/_lib.php';
require_once dirname(__DIR__) . '/_seite.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$q = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$id = (int) ($q['id'] ?? 0);
$version = (int) ($q['v'] ?? 0);
$exp = (int) ($q['exp'] ?? 0);
$wer = (string) ($q['w'] ?? '');
$sig = (string) ($q['s'] ?? '');

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function seite2(string $titelDe, string $inhaltDe, string $titelEn, string $inhaltEn, bool $fehler = false, string $breite = '520px'): never
{
    fwvj_seite(['titel' => $titelDe, 'inhalt' => $inhaltDe], ['titel' => $titelEn, 'inhalt' => $inhaltEn], fwvj_seiten_sprache('de'), $fehler, $breite);
}

$reiter = ['de' => '<a href="/mitglieder/#beitraege">Mitgliederbereich, Reiter «Beiträge»</a>', 'en' => '<a href="/en/members/#beitraege">members’ area, tab “Posts”</a>'];
$adresse = $wer === '' ? '' : empfaenger_voll($wer);
$echt = $adresse !== '' && hash_equals(signatur('beitrag', "{$id}|{$version}|{$wer}", $exp), $sig);
$b = $echt ? beitrag($id) : null;
if (!$echt || ($exp < jetzt() && $b && $b['status'] === 'wartet')) {
    seite2(
        'Link nicht mehr gültig', '<p>Der Link ist ungültig oder älter als ' . BEITRAG_FREIGABE_TAGE . ' Tage. Entscheiden geht weiterhin im ' . $reiter['de'] . '.</p>',
        'Link no longer valid', '<p>The link is invalid or more than ' . BEITRAG_FREIGABE_TAGE . ' days old. You can still decide in the ' . $reiter['en'] . '.</p>',
        true
    );
}
if (!$b) {
    seite2('Nicht mehr vorhanden', '<p>Der Beitrag wurde zurückgezogen oder gelöscht.</p>', 'No longer available', '<p>The post has been withdrawn or deleted.</p>');
}
$titel = e((string) $b['titel_de']);
$erledigt = static function () use ($id, $titel): never {
    $b = beitrag($id);
    $frei = ($b['status'] ?? '') === 'sichtbar';
    $von = e(empfaenger_kurz((string) ($b['entschieden_von'] ?? '')));
    $am = !empty($b['entschieden_am']) ? date('d.m.Y, H:i', (int) $b['entschieden_am']) : '';
    seite2(
        'Schon erledigt', "<p>«{$titel}» wurde " . ($frei ? 'freigegeben' : 'abgelehnt') . ($am !== '' ? " ({$von}, {$am})" : '') . '. Es ist nichts mehr zu tun.</p>',
        'Already done', "<p>“{$titel}” was " . ($frei ? 'approved' : 'declined') . ($am !== '' ? " ({$von}, {$am})" : '') . '. Nothing more to do.</p>'
    );
};
$veraendert = static fn (): never => seite2(
    'Beitrag wurde geändert', "<p>«{$titel}» wurde seit dieser Mail geändert. Bitte die neuere Mail öffnen oder im {$reiter['de']} entscheiden.</p>",
    'Post has been changed', "<p>“{$titel}” has been changed since this email. Please open the newer email or decide in the {$reiter['en']}.</p>",
    true
);
if ($b['status'] !== 'wartet') {
    $erledigt();
}
if ((int) $b['version'] !== $version) {
    $veraendert();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $was = (string) ($_POST['was'] ?? '');
    if (!in_array($was, ['freigeben', 'ablehnen'], true)) {
        $was = '';
    }
    if ($was !== '') {
        $r = beitrag_entscheiden($id, $version, $was === 'freigeben', text_sauber((string) ($_POST['grund'] ?? ''), 500), $adresse, null);
        if ($r === 'ok') {
            $was === 'freigeben'
                ? seite2('Freigegeben', "<p>«{$titel}» ist jetzt für alle Mitglieder sichtbar. " . e((string) $b['autor']) . ' bekommt eine Mail.</p>', 'Approved', "<p>“{$titel}” is now visible to all members. " . e((string) $b['autor']) . ' will receive an email.</p>')
                : seite2('Abgelehnt', "<p>«{$titel}» bleibt unsichtbar. " . e((string) $b['autor']) . ' bekommt eine Mail.</p>', 'Declined', "<p>“{$titel}” stays hidden. " . e((string) $b['autor']) . ' will receive an email.</p>');
        }
        if ($r === 'eigener') {
            seite2(
                'Eigener Beitrag', '<p>Dieser Beitrag stammt von der Person, die <strong>' . e($adresse) . '</strong> führt. Bitte lass ihn von jemand anderem freigeben.</p>',
                'Own post', '<p>This post was submitted by the person who runs <strong>' . e($adresse) . '</strong>. Please have someone else approve it.</p>',
                true
            );
        }
        $r === 'veraendert' ? $veraendert() : $erledigt();
    }
}

$anhaenge = anhaenge_je_beitrag()[$id] ?? [];
$inhalt = static function (string $l) use ($b, $titel, $anhaenge, $id, $version, $exp, $wer, $sig): string {
    $en = $l === 'en';
    $f = '';
    foreach (['id' => (string) $id, 'v' => (string) $version, 'exp' => (string) $exp, 'w' => $wer, 's' => $sig, 'l' => $l] as $k => $v) {
        $f .= '<input type="hidden" name="' . $k . '" value="' . e($v) . '">';
    }
    $anh = '';
    foreach ($anhaenge as $a) {
        $url = e(anhang_link((int) $a['id']));
        $anh .= $a['bild']
            ? '<p><a href="' . $url . '" target="_blank" rel="noopener"><img src="' . $url . '" alt="' . e($a['name']) . '" style="max-width:100%;max-height:320px;border-radius:6px;"></a></p>'
            : '<p>📎 <a href="' . $url . '" target="_blank" rel="noopener">' . e($a['name']) . '</a></p>';
    }
    $link = (string) $b['link'];
    return '<p class="klein">' . ($en ? 'Submitted by ' : 'Eingereicht von ') . '<strong>' . e((string) $b['autor']) . '</strong> (' . e((string) $b['erstellt_von']) . ')</p>'
        . '<div style="background:#EFF7F2;border-left:4px solid #1F6B4A;padding:14px 18px;margin:16px 0;overflow-wrap:anywhere;"><p style="margin-top:0;font-weight:700;">' . $titel . '</p><p>' . nl2br(e((string) $b['text_de'])) . '</p>'
        . ($link !== '' ? '<p><a href="' . e($link) . '" target="_blank" rel="noopener noreferrer">' . e($link) . '</a></p>' : '') . $anh . '</div>'
        . '<form method="post">' . $f . '<button type="submit" name="was" value="freigeben">✓ ' . ($en ? 'Approve and publish' : 'Freigeben und veröffentlichen') . '</button></form>'
        . '<form method="post" style="margin-top:28px;border-top:1px solid #D1D5DB;padding-top:16px;">' . $f
        . '<label>' . ($en ? 'Reason for declining (optional, the person will see it)' : 'Grund für die Ablehnung (freiwillig, die Person sieht ihn)')
        . '<textarea name="grund" rows="2" maxlength="500" style="display:block;width:100%;box-sizing:border-box;margin:6px 0 12px;padding:10px;font:inherit;border:1px solid #D1D5DB;border-radius:4px;"></textarea></label>'
        . '<button type="submit" name="was" value="ablehnen" style="background:#fff;color:#b91c1c;border:2px solid #fecaca;">✕ ' . ($en ? 'Decline' : 'Ablehnen') . '</button></form>';
};
seite2('Community-Beitrag freigeben?', $inhalt('de'), 'Approve community post?', $inhalt('en'), false, '640px');
