<?php
declare(strict_types=1);

// Mitgliederbereich – öffentlicher Teilen-Link für WhatsApp & Co. (Stefan 22.12.2026).
// Vorschau-Dienste (WhatsApp, Facebook, Telegram, iMessage …) bekommen Titel + Gemeindebild als og-Tags,
// Menschen werden sofort zum Beitrag im Mitgliederbereich weitergeleitet (dort Anmeldung).
// Ohne gültige Signatur (teilen_sig) gibt es nichts preis – sonst liessen sich Titel durch Hochzählen abrufen.
// Gezeigt wird nur, was im Kopiertext ohnehin steht: Titel, Art, Bild. Kein Text, keine Anhänge.

define('FWVJ_MITGLIEDER', true);
require __DIR__ . '/_lib.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$id = (int) ($_GET['b'] ?? 0);
$sig = (string) ($_GET['s'] ?? '');
$en = ($_GET['l'] ?? '') === 'en';
$bereich = basis_url() . ($en ? '/en/members/' : '/mitglieder/');

$b = null;
if ($id > 0 && strlen($sig) === 16 && hash_equals(teilen_sig($id), $sig)) {
    $st = db()->prepare("SELECT * FROM beitraege WHERE id = ? AND status = 'sichtbar'");
    $st->execute([$id]);
    $b = $st->fetch() ?: null;
}
$ziel = $b ? $bereich . '?beitrag=' . $id : $bereich;

$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
$vorschauDienst = (bool) preg_match('/whatsapp|facebookexternalhit|facebot|twitterbot|telegrambot|slackbot|linkedinbot|discordbot|skypeuripreview|applebot|pinterest|redditbot|embedly|vkshare|mastodon|signal|threema|viber|line\//i', $ua);

if (!$b || !$vorschauDienst) {
    header('Cache-Control: no-store');
    header('Location: ' . $ziel, true, 302);
    exit;
}

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$titel = $en && $b['titel_en'] !== '' ? $b['titel_en'] : $b['titel_de'];
$beschreibung = $en
    ? ['news' => 'New from the region', 'vorstand' => 'New from the board', 'community' => 'New community post'][$b['art']] . ' – members’ area of the Ferienwohnungsverein Jungfrau'
    : ['news' => 'Neu aus der Region', 'vorstand' => 'Neu vom Vorstand', 'community' => 'Neu aus der Community'][$b['art']] . ' – Mitgliederbereich des Ferienwohnungsvereins Jungfrau';
$bild = basis_url() . '/images/beitraege/' . beitrag_bild($b) . '-og.jpg';
$selbst = basis_url() . '/php/mitglieder/teilen.php?b=' . $id . '&s=' . $sig . ($en ? '&l=en' : '');

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=3600');
?><!doctype html>
<html lang="<?= $en ? 'en' : 'de' ?>">
<head>
<meta charset="utf-8">
<title><?= $h($titel) ?></title>
<meta name="robots" content="noindex, nofollow">
<meta name="description" content="<?= $h($beschreibung) ?>">
<meta property="og:type" content="article">
<meta property="og:site_name" content="Ferienwohnungsverein Jungfrau">
<meta property="og:title" content="<?= $h($titel) ?>">
<meta property="og:description" content="<?= $h($beschreibung) ?>">
<meta property="og:url" content="<?= $h($selbst) ?>">
<meta property="og:image" content="<?= $h($bild) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:locale" content="<?= $en ? 'en_GB' : 'de_CH' ?>">
<meta name="twitter:card" content="summary_large_image">
</head>
<body><p><a href="<?= $h($ziel) ?>"><?= $h($titel) ?></a></p></body>
</html>
