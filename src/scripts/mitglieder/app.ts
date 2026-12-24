// Mitgliederbereich – Oberfläche (statische Astro-Hülle + PHP-JSON-API).
// Sprache kommt aus data-locale am Wurzelelement (#mb). Filter stehen im URL
// (?kat=…&spr=…&q=…), Reiter im Hash (#hochladen, #admin), ?dok=<id> hebt ein Dokument hervor,
// ?beitrag=<id> öffnet einen Beitrag (geteilter WhatsApp-Link).

import type { Katalog } from './erkennung';
import { vorschlagen } from './erkennung';
import { analysieren, art as dateiArt, MAX_BYTES, type Analyse } from './analyse';

const API = '/php/mitglieder/api.php';
const DATEI = '/php/mitglieder/datei.php';

const wurzel = document.getElementById('mb') as HTMLElement;
const L: 'de' | 'en' = wurzel?.dataset.locale === 'en' ? 'en' : 'de';
const SEK = 'sekretariat@ferienwohnungsverein-jungfrau.ch'; // Kontakt für Mitglieder (nicht it@, Stefan 23.11.2026)

const T = {
  de: {
    laden: 'Wird geladen …',
    loginTitel: 'Anmelden',
    loginText: 'Gib die E-Mail-Adresse ein, die für den Mitgliederbereich freigeschaltet ist. Du bekommst eine Mail mit Anmeldelink und 6-stelligem Code – kein Passwort nötig.',
    email: 'E-Mail-Adresse',
    codeAnfordern: 'Anmeldelink senden',
    code: 'Code aus der E-Mail',
    anmelden: 'Anmelden',
    andereAdresse: 'Andere Adresse / neuen Code anfordern',
    nochNicht: 'Noch nicht freigeschaltet?',
    beantragen: 'Zugang beantragen',
    beantragenTitel: 'Zugang beantragen',
    beantragenText: 'Der Mitgliederbereich ist für Mitglieder des Ferienwohnungsvereins Jungfrau. Gib die Adresse an, mit der du dich anmelden willst. Der Vorstand prüft die Mitgliedschaft und schaltet dich frei – du bekommst dann eine E-Mail.',
    angaben: 'Ort der Ferienwohnung / Bemerkung',
    angabenPh: 'hilft uns beim Prüfen, z. B. «Interlaken, 2 Wohnungen»',
    absenden: 'Anfrage senden',
    zurueckLogin: 'Zurück zur Anmeldung',
    oderMail: 'Fragen? Mail an',
    hallo: 'Hallo',
    abmelden: 'Abmelden',
    reiterVorlagen: 'Vorlagen',
    reiterHochladen: 'Hochladen',
    reiterAdmin: 'Admin',
    reiterUebersicht: 'Übersicht',
    reiterInfos: 'Infos & News',
    willkommen: (n: string) => `Willkommen, ${n}`,
    willkommenText: 'Hier findest du die Mitteilungen des Vorstands, News aus der Region, die Community und Vorlagen für die Vermietung.',
    kVorstand: 'Vorstandsinfos',
    kVorstandText: 'Mitteilungen des Vorstands an die Mitglieder',
    kNews: 'News aus der Region',
    kNewsText: 'Was auf dem Bödeli und in den Medien läuft',
    kCommunity: 'Community',
    kCommunityText: 'Von Mitgliedern für Mitglieder',
    artCommunity: 'Community',
    kVorlagen: 'Vorlagen',
    kVorlagenText: (n: number) => `${n} Vorlagen von Mitgliedern für Mitglieder`,
    kPartner: 'Partnerangebote',
    kPartnerText: 'Spezialkonditionen und kostenlose Beratung bei lokalen Betrieben – exklusiv für Mitglieder.',
    alleAnzeigen: 'Alle anzeigen',
    alleVorlagen: 'Alle Vorlagen',
    vorlageHochladen: 'Vorlage hochladen',
    zuAngeboten: 'Zu den Angeboten',
    nochNichts: 'Noch keine Einträge.',
    art: 'Art',
    artAlle: 'Alles',
    artVorstand: 'Vorstandsinfos',
    artNews: 'News',
    gemeinde: 'Gemeinde',
    gemeindeAlle: 'Alle Gemeinden',
    gemeindeNamen: { interlaken: 'Interlaken', unterseen: 'Unterseen', matten: 'Matten', wilderswil: 'Wilderswil', boenigen: 'Bönigen', region: 'Ganze Region' } as Record<string, string>,
    suchen: 'Suchen',
    eintraege: (n: number) => (n === 1 ? '1 Eintrag' : `${n} Einträge`),
    weiterlesen: 'Weiterlesen',
    linkOeffnen: 'Link öffnen ↗',
    nurDeutsch: '',
    aBeitraege: 'Beiträge (Vorstandsinfos & News)',
    aBeitraegeText: 'Erfassen und bearbeiten – oder mehrere auf einmal als JSON-Datei importieren (gleicher «schluessel» ersetzt den Eintrag, nichts wird doppelt).',
    titelDe: 'Titel Deutsch',
    titelEn: 'Titel Englisch',
    textDe: 'Text Deutsch',
    textEn: 'Text Englisch',
    datumF: 'Datum',
    autorF: 'Autor/in',
    linkF: 'Link (optional)',
    gemeindenF: 'Gemeinden',
    bSpeichern: 'Beitrag speichern',
    bNeu: 'Neu (Formular leeren)',
    bImport: 'Import: JSON-Datei (+ Anhänge) wählen',
    anhaengeF: 'Anhänge hinzufügen (PDF, Bilder, Office)',
    anhangEntfernen: 'entfernen',
    bImportiert: (n: number) => `${n} Beiträge importiert.`,
    bLoeschenFrage: 'Diesen Beitrag wirklich löschen?',
    filter: 'Filter',
    suche: 'Suche',
    suchePh: 'Titel, Stichwort, Text …',
    alle: 'Alle',
    kategorie: 'Kategorie',
    sprache: 'Sprache',
    format: 'Format',
    tag: 'Thema',
    autor: 'Autor',
    nurMeine: 'Nur meine Uploads',
    sortierung: 'Sortierung',
    neu: 'Neueste zuerst',
    alt: 'Älteste zuerst',
    az: 'A–Z',
    zuruecksetzen: 'Filter zurücksetzen',
    treffer: (n: number) => (n === 1 ? '1 Vorlage' : `${n} Vorlagen`),
    keineTreffer: 'Keine Vorlage passt zu diesen Filtern.',
    leer: 'Noch keine Vorlagen – lade die erste hoch!',
    herunterladen: 'Herunterladen',
    bearbeiten: 'Bearbeiten',
    neueVersion: 'Neue Version',
    loeschen: 'Löschen',
    melden: 'Melden',
    gemeldet: 'Gemeldet',
    anonym: 'anonym',
    von: 'von',
    du: 'du',
    status: { wartet: 'Wartet auf Freigabe', versteckt: 'Ausgeblendet – wird geprüft', abgelehnt: 'Abgelehnt', sichtbar: '' } as Record<string, string>,
    version: 'Version',
    // Upload
    hochTitel: 'Vorlage hochladen',
    ersetzenTitel: 'Neue Version hochladen',
    ersetzenAbbrechen: 'Abbrechen',
    hochIntro: 'PDF, Word, Excel, PowerPoint, ODT oder Bild (PNG, JPG, WebP), max. 5 MB. Grosse Fotos werden automatisch verkleinert. Was hochgeladen ist, sehen alle Mitglieder sofort.',
    datei: 'Datei wählen oder hierher ziehen',
    dateiWaehlen: 'Datei wählen',
    analysiere: 'Datei wird gelesen …',
    erkannt: 'Vorschläge aus dem Inhalt erkannt – bitte prüfen und bei Bedarf korrigieren.',
    erkanntName: 'Vorschläge aus dem Dateinamen – bitte prüfen.',
    nichtsErkannt: 'Es liess sich nichts erkennen – bitte Titel, Kategorie und Sprache selbst wählen.',
    verkleinert: 'Das Bild wurde für den Upload verkleinert.',
    titel: 'Titel',
    titelPh: 'z. B. Rauchverbot auf dem Balkon',
    bitteWaehlen: 'Bitte wählen',
    tags: 'Themen (optional)',
    seitenformat: 'Format/Grösse',
    anonymLabel: 'Anonym veröffentlichen',
    anonymText: 'Andere Mitglieder sehen dann «anonym» statt deines Namens. Der Vorstand (IT) sieht den Absender weiterhin. Anonyme Uploads werden erst nach Freigabe durch it@ sichtbar.',
    protokoll: 'Uploads werden mit deinem Konto und deiner IP-Adresse protokolliert (Missbrauchsschutz).',
    datenschutz: 'Mehr dazu in der',
    datenschutzLink: 'Datenschutzerklärung',
    datenschutzHref: '/datenschutz/',
    gespeichertAls: 'Wird gespeichert als',
    hochladen: 'Hochladen',
    hochladenLaeuft: 'Wird hochgeladen …',
    fertigSichtbar: 'Hochgeladen – die Vorlage ist jetzt für alle Mitglieder sichtbar.',
    fertigWartet: 'Hochgeladen – die Vorlage wird nach der Freigabe durch it@ sichtbar.',
    zuGross: 'Die Datei ist grösser als 5 MB. Bitte als kleineres PDF exportieren (z. B. «Datei → Exportieren → PDF» mit reduzierter Grösse) oder die Datei aufteilen.',
    typNein: 'Dieser Dateityp ist nicht erlaubt. Erlaubt: PDF, DOCX, XLSX, PPTX, ODT, PNG, JPG, WebP.',
    pflicht: 'Bitte Titel, Kategorie und Sprache ausfüllen.',
    // Dialoge
    speichern: 'Speichern',
    abbrechen: 'Abbrechen',
    bearbeitenTitel: 'Vorlage bearbeiten',
    meldenTitel: 'Vorlage melden',
    meldenText: 'Was stimmt nicht? Die Meldung geht an den Vorstand (IT). Melden zwei Mitglieder dieselbe Vorlage, wird sie automatisch ausgeblendet, bis der Vorstand entschieden hat.',
    grund: 'Grund',
    meldenSenden: 'Meldung senden',
    gemeldetDanke: 'Danke – die Meldung ist beim Vorstand.',
    loeschenFrage: (t: string) => `«${t}» wirklich löschen? Das lässt sich nicht rückgängig machen.`,
    geloescht: 'Gelöscht.',
    gespeichert: 'Gespeichert.',
    fehler: 'Das hat nicht geklappt. Bitte nochmals versuchen.',
    netz: 'Verbindungsfehler. Bitte nochmals versuchen.',
    // Admin
    aAnfragen: 'Offene Zugangsanfragen',
    akzeptieren: 'Akzeptieren',
    mitMail: 'mit Mail an die Person',
    begruessung: 'Begrüssungsmail senden',
    mailSprache: 'Sprache der Mail',
    aWartend: 'Warten auf Freigabe (anonym)',
    aGemeldet: 'Gemeldet oder ausgeblendet',
    aKeine: 'Nichts offen.',
    freigeben: 'Freigeben',
    ablehnen: 'Ablehnen',
    verstecken: 'Ausblenden',
    einblenden: 'Wieder einblenden',
    erledigt: 'Meldungen erledigt',
    sperrlisteFrage: 'Datei zusätzlich sperren (kann nicht erneut hochgeladen werden)?',
    aMitglieder: 'Mitglieder freischalten',
    aMitgliederText: 'Nach einer Mail an it@ die Mitgliedschaft prüfen und die Adresse hier eintragen. Vorname und Name erscheinen als Autor.',
    vorname: 'Vorname',
    name: 'Name',
    rolle: 'Rolle',
    rolleMitglied: 'Mitglied',
    rolleAdmin: 'Admin',
    freischalten: 'Freischalten / speichern',
    sperren: 'Sperren',
    entsperren: 'Entsperren',
    gesperrt: 'gesperrt',
    sperrenFrage: (e: string) => `Konto ${e} sperren? Alle Sitzungen werden sofort beendet.`,
    uploadsAuchVerstecken: 'Seine/ihre Uploads auch ausblenden?',
    uploadsEinblenden: 'Beim Sperren ausgeblendete Uploads wieder einblenden?',
    letzteAnmeldung: 'Letzte Anmeldung',
    uploads: 'Uploads',
    aIp: 'IP-Sperren',
    aIpText: 'Gesperrte Adressen erhalten keinen Login-Code und können nicht hochladen.',
    ip: 'IP-Adresse',
    umfang: 'Umfang',
    einzeln: 'nur diese Adresse',
    netzUmfang: 'ganzes Netz (IPv4 /24, IPv6 /64)',
    tage: 'Dauer (Tage)',
    ipSperren: 'IP sperren',
    aufheben: 'Aufheben',
    bis: 'bis',
    deineIp: 'Deine aktuelle IP',
    hashSperren: (n: number) => `${n} Datei(en) auf der Sperrliste.`,
    aAudit: 'Protokoll (Audit-Log)',
    aAuditText: 'Uploads mit IP bleiben, solange die Datei online ist, plus 90 Tage; übrige Einträge 90 Tage.',
    auditFilter: 'Filtern (Adresse, IP, Aktion, Titel)',
    zeit: 'Zeit',
    wer: 'Wer',
    aktion: 'Aktion',
    dokument: 'Dokument',
    details: 'Details',
    aEinstellung: 'Benachrichtigung',
    mailVeroeffentlichung: 'Bei jeder Veröffentlichung eine kurze Mail an it@ senden',
  },
  en: {
    laden: 'Loading …',
    loginTitel: 'Log in',
    loginText: 'Enter the email address that has been activated for the members’ area. You will receive an email with a log-in link and a 6-digit code – no password needed.',
    email: 'Email address',
    codeAnfordern: 'Send log-in link',
    code: 'Code from the email',
    anmelden: 'Log in',
    andereAdresse: 'Other address / send a new link',
    nochNicht: 'New here?',
    beantragen: 'Sign up',
    beantragenTitel: 'Sign up for the members’ area',
    beantragenText: 'The members’ area is for members of the Ferienwohnungsverein Jungfrau. Enter the address you want to log in with. The board will check your membership and activate you – you will then receive an email.',
    angaben: 'Location of the holiday apartment / note',
    angabenPh: 'helps us check, e.g. “Interlaken, 2 apartments”',
    absenden: 'Send request',
    zurueckLogin: 'Back to log in',
    oderMail: 'Questions? Email',
    hallo: 'Hello',
    abmelden: 'Log out',
    reiterVorlagen: 'Templates',
    reiterHochladen: 'Upload',
    reiterAdmin: 'Admin',
    reiterUebersicht: 'Overview',
    reiterInfos: 'Info & news',
    willkommen: (n: string) => `Welcome, ${n}`,
    willkommenText: 'Here you will find messages from the board, news from the region, the community and templates for renting.',
    kVorstand: 'Board updates',
    kVorstandText: 'Messages from the board to members',
    kNews: 'News from the region',
    kNewsText: 'What is happening on the Bödeli and in the media',
    kCommunity: 'Community',
    kCommunityText: 'From members, for members',
    artCommunity: 'Community',
    kVorlagen: 'Templates',
    kVorlagenText: (n: number) => `${n} templates by members for members`,
    kPartner: 'Partner offers',
    kPartnerText: 'Special terms and free advice at local businesses – exclusively for members.',
    alleAnzeigen: 'Show all',
    alleVorlagen: 'All templates',
    vorlageHochladen: 'Upload a template',
    zuAngeboten: 'See offers',
    nochNichts: 'Nothing here yet.',
    art: 'Type',
    artAlle: 'Everything',
    artVorstand: 'Board updates',
    artNews: 'News',
    gemeinde: 'Municipality',
    gemeindeAlle: 'All municipalities',
    gemeindeNamen: { interlaken: 'Interlaken', unterseen: 'Unterseen', matten: 'Matten', wilderswil: 'Wilderswil', boenigen: 'Bönigen', region: 'Whole region' } as Record<string, string>,
    suchen: 'Search',
    eintraege: (n: number) => (n === 1 ? '1 entry' : `${n} entries`),
    weiterlesen: 'Read more',
    linkOeffnen: 'Open link ↗',
    nurDeutsch: '(German only)',
    aBeitraege: 'Posts (board updates & news)',
    aBeitraegeText: 'Create and edit – or import several at once as a JSON file (same “schluessel” replaces the entry, nothing is duplicated).',
    titelDe: 'Title German',
    titelEn: 'Title English',
    textDe: 'Text German',
    textEn: 'Text English',
    datumF: 'Date',
    autorF: 'Author',
    linkF: 'Link (optional)',
    gemeindenF: 'Municipalities',
    bSpeichern: 'Save post',
    bNeu: 'New (clear form)',
    bImport: 'Import: choose JSON file (+ attachments)',
    anhaengeF: 'Add attachments (PDF, images, Office)',
    anhangEntfernen: 'remove',
    bImportiert: (n: number) => `${n} posts imported.`,
    bLoeschenFrage: 'Really delete this post?',
    filter: 'Filters',
    suche: 'Search',
    suchePh: 'Title, keyword, text …',
    alle: 'All',
    kategorie: 'Category',
    sprache: 'Language',
    format: 'Format',
    tag: 'Topic',
    autor: 'Author',
    nurMeine: 'Only my uploads',
    sortierung: 'Sort',
    neu: 'Newest first',
    alt: 'Oldest first',
    az: 'A–Z',
    zuruecksetzen: 'Reset filters',
    treffer: (n: number) => (n === 1 ? '1 template' : `${n} templates`),
    keineTreffer: 'No template matches these filters.',
    leer: 'No templates yet – upload the first one!',
    herunterladen: 'Download',
    bearbeiten: 'Edit',
    neueVersion: 'New version',
    loeschen: 'Delete',
    melden: 'Report',
    gemeldet: 'Reported',
    anonym: 'anonymous',
    von: 'by',
    du: 'you',
    status: { wartet: 'Awaiting approval', versteckt: 'Hidden – under review', abgelehnt: 'Rejected', sichtbar: '' } as Record<string, string>,
    version: 'Version',
    hochTitel: 'Upload a template',
    ersetzenTitel: 'Upload a new version',
    ersetzenAbbrechen: 'Cancel',
    hochIntro: 'PDF, Word, Excel, PowerPoint, ODT or image (PNG, JPG, WebP), max. 5 MB. Large photos are reduced automatically. Uploads are visible to all members immediately.',
    datei: 'Choose a file or drop it here',
    dateiWaehlen: 'Choose file',
    analysiere: 'Reading file …',
    erkannt: 'Suggestions detected from the content – please check and correct if needed.',
    erkanntName: 'Suggestions from the file name – please check.',
    nichtsErkannt: 'Nothing could be detected – please choose title, category and language yourself.',
    verkleinert: 'The image was reduced for uploading.',
    titel: 'Title',
    titelPh: 'e.g. No smoking on the balcony',
    bitteWaehlen: 'Please choose',
    tags: 'Topics (optional)',
    seitenformat: 'Format/size',
    anonymLabel: 'Publish anonymously',
    anonymText: 'Other members will see “anonymous” instead of your name. The board (IT) can still see the sender. Anonymous uploads only become visible after approval by it@.',
    protokoll: 'Uploads are logged with your account and your IP address (abuse protection).',
    datenschutz: 'More in the',
    datenschutzLink: 'privacy policy',
    datenschutzHref: '/en/privacy/',
    gespeichertAls: 'Will be saved as',
    hochladen: 'Upload',
    hochladenLaeuft: 'Uploading …',
    fertigSichtbar: 'Uploaded – the template is now visible to all members.',
    fertigWartet: 'Uploaded – the template will become visible after approval by it@.',
    zuGross: 'The file is larger than 5 MB. Please export a smaller PDF (e.g. “File → Export → PDF” with reduced size) or split the file.',
    typNein: 'This file type is not allowed. Allowed: PDF, DOCX, XLSX, PPTX, ODT, PNG, JPG, WebP.',
    pflicht: 'Please fill in title, category and language.',
    speichern: 'Save',
    abbrechen: 'Cancel',
    bearbeitenTitel: 'Edit template',
    meldenTitel: 'Report template',
    meldenText: 'What is wrong? The report goes to the board (IT). If two members report the same template, it is hidden automatically until the board has decided.',
    grund: 'Reason',
    meldenSenden: 'Send report',
    gemeldetDanke: 'Thank you – the board has received your report.',
    loeschenFrage: (t: string) => `Really delete “${t}”? This cannot be undone.`,
    geloescht: 'Deleted.',
    gespeichert: 'Saved.',
    fehler: 'That did not work. Please try again.',
    netz: 'Connection error. Please try again.',
    aAnfragen: 'Open access requests',
    akzeptieren: 'Accept',
    mitMail: 'with email to the person',
    begruessung: 'Send welcome email',
    mailSprache: 'Email language',
    aWartend: 'Awaiting approval (anonymous)',
    aGemeldet: 'Reported or hidden',
    aKeine: 'Nothing pending.',
    freigeben: 'Approve',
    ablehnen: 'Reject',
    verstecken: 'Hide',
    einblenden: 'Show again',
    erledigt: 'Reports resolved',
    sperrlisteFrage: 'Also block the file (cannot be uploaded again)?',
    aMitglieder: 'Activate members',
    aMitgliederText: 'After an email to it@, check the membership and enter the address here. First and last name are shown as author.',
    vorname: 'First name',
    name: 'Last name',
    rolle: 'Role',
    rolleMitglied: 'Member',
    rolleAdmin: 'Admin',
    freischalten: 'Activate / save',
    sperren: 'Block',
    entsperren: 'Unblock',
    gesperrt: 'blocked',
    sperrenFrage: (e: string) => `Block account ${e}? All sessions end immediately.`,
    uploadsAuchVerstecken: 'Also hide their uploads?',
    uploadsEinblenden: 'Show uploads that were hidden when blocking again?',
    letzteAnmeldung: 'Last sign-in',
    uploads: 'Uploads',
    aIp: 'IP blocks',
    aIpText: 'Blocked addresses get no sign-in code and cannot upload.',
    ip: 'IP address',
    umfang: 'Scope',
    einzeln: 'this address only',
    netzUmfang: 'whole network (IPv4 /24, IPv6 /64)',
    tage: 'Duration (days)',
    ipSperren: 'Block IP',
    aufheben: 'Lift',
    bis: 'until',
    deineIp: 'Your current IP',
    hashSperren: (n: number) => `${n} file(s) on the block list.`,
    aAudit: 'Audit log',
    aAuditText: 'Uploads with IP are kept while the file is online plus 90 days; other entries 90 days.',
    auditFilter: 'Filter (address, IP, action, title)',
    zeit: 'Time',
    wer: 'Who',
    aktion: 'Action',
    dokument: 'Document',
    details: 'Details',
    aEinstellung: 'Notification',
    mailVeroeffentlichung: 'Send a short email to it@ on every publication',
  },
}[L];

const FORMAT_LABEL: Record<string, string> = { pdf: 'PDF', docx: 'Word', xlsx: 'Excel', pptx: 'PowerPoint', odt: 'ODT', png: L === 'en' ? 'Image' : 'Bild', jpg: L === 'en' ? 'Image' : 'Bild', webp: L === 'en' ? 'Image' : 'Bild' };
const SEITENFORMAT: Record<string, string> = L === 'en'
  ? { hoch: 'portrait', quer: 'landscape', quadratisch: 'square' }
  : { hoch: 'hoch', quer: 'quer', quadratisch: 'quadratisch' };

// ── Zustand ──

interface Ich { id: number; email: string; vorname: string; name: string; admin: boolean; redaktion?: boolean; freigabe?: boolean; wochenmail?: boolean }
interface Beitrag {
  id: number; art: 'vorstand' | 'news' | 'community'; datum: string; titel_de: string; titel_en: string;
  text_de: string; text_en: string; gemeinden: string[]; autor: string; link: string; automatisch?: boolean;
  bild: string; teilen: string; // Kartenbild (Server wählt nach Art/Gemeinde) und Signatur für den Teilen-Link
  anhaenge: { id: number; name: string; mime: string; groesse: number; bild: boolean }[];
}
interface MeinBeitrag extends Beitrag { status: 'wartet' | 'abgelehnt'; grund: string }
interface Wartend extends Beitrag { version: number; von: string; eigener: boolean }
const ANHANG = '/php/mitglieder/beitrag-datei.php';
let beitraege: Beitrag[] = [];
let meineBeitraege: MeinBeitrag[] = [];
let wartende: Wartend[] = [];
// Community-Beiträge: einreichen → Freigabe durch eine ANDERE Person (Stefan 15.12.2026)
const ET = L === 'en'
  ? {
      knopf: 'Submit a post', titel: 'Submit a post for the community',
      text: 'A tip, an experience, a question or an offer for other members. Your post becomes visible once someone from the board, the secretariat or the treasurer has approved it. Your name is shown with the post.',
      fTitel: 'Title', fText: 'Text', fAnh: 'Attachments (up to 5 files, PDF, images, Office, max. 10 MB each)',
      senden: 'Submit', sendet: 'Sending …', zu: 'Cancel',
      danke: 'Thank you – your post has been submitted. You will receive an email as soon as it has been decided.',
      meine: 'Your submitted posts', wartet: 'Awaiting approval', abgelehnt: 'Not approved', grund: 'Reason',
      zurueck: 'Withdraw', entfernen: 'Remove from list', zurueckFrage: 'Withdraw this post?', zurueckOk: 'Post withdrawn.',
      fTitelAbschnitt: (n: number) => `Awaiting approval (${n})`, keine: 'No posts are awaiting approval.',
      regel: 'One approval is enough. Nobody can approve their own post.',
      von: 'Submitted by', eigener: 'This is your own post – someone else has to approve it.',
      frei: 'Approve and publish', ab: 'Decline', abFrage: 'Decline this post? Reason (optional, the person will see it):',
      freiOk: 'Approved – the post is now visible.', abOk: 'Declined – the person will receive an email.',
      wartetOk: 'Saved. The post becomes visible once someone else has approved it.',
      redHinweis: 'Community posts need approval by another person, including posts entered here.',
      postf: 'Runs mailbox', postfText: 'Prevents someone from approving their own post via a shared mailbox.',
    }
  : {
      knopf: 'Beitrag einreichen', titel: 'Beitrag für die Community einreichen',
      text: 'Ein Tipp, eine Erfahrung, eine Frage oder ein Angebot für andere Mitglieder. Dein Beitrag wird sichtbar, sobald ihn jemand aus Vorstand, Sekretariat oder Kasse freigegeben hat. Dein Name steht beim Beitrag.',
      fTitel: 'Titel', fText: 'Text', fAnh: 'Anhänge (bis 5 Dateien, PDF, Bilder, Office, je max. 10 MB)',
      senden: 'Einreichen', sendet: 'Wird gesendet …', zu: 'Abbrechen',
      danke: 'Danke, dein Beitrag ist eingereicht. Du bekommst eine Mail, sobald darüber entschieden ist.',
      meine: 'Deine eingereichten Beiträge', wartet: 'Wartet auf Freigabe', abgelehnt: 'Nicht freigegeben', grund: 'Grund',
      zurueck: 'Zurückziehen', entfernen: 'Aus der Liste entfernen', zurueckFrage: 'Diesen Beitrag zurückziehen?', zurueckOk: 'Beitrag zurückgezogen.',
      fTitelAbschnitt: (n: number) => `Wartet auf Freigabe (${n})`, keine: 'Kein Beitrag wartet auf Freigabe.',
      regel: 'Eine Freigabe genügt. Den eigenen Beitrag kann niemand freigeben.',
      von: 'Eingereicht von', eigener: 'Das ist dein eigener Beitrag – jemand anderes muss ihn freigeben.',
      frei: 'Freigeben und veröffentlichen', ab: 'Ablehnen', abFrage: 'Beitrag ablehnen? Grund (freiwillig, die Person sieht ihn):',
      freiOk: 'Freigegeben – der Beitrag ist jetzt sichtbar.', abOk: 'Abgelehnt – die Person bekommt eine Mail.',
      wartetOk: 'Gespeichert. Der Beitrag wird sichtbar, sobald ihn jemand anderes freigegeben hat.',
      redHinweis: 'Community-Beiträge brauchen die Freigabe einer anderen Person, auch wenn sie hier erfasst werden.',
      postf: 'Führt Postfach', postfText: 'Verhindert, dass jemand den eigenen Beitrag über ein Vereinspostfach freigibt.',
    };
const POSTFAECHER = ['sekretariat', 'vorstand', 'finanzen'].map((x) => `${x}@ferienwohnungsverein-jungfrau.ch`);
const darfBeitraege = () => !!(ich?.admin || ich?.redaktion || ich?.freigabe);
const infoFilter = { art: '', gem: '', q: '' };
const REITER = ['uebersicht', 'infos', 'vorlagen', 'hochladen', 'beitraege', 'admin'];
// Rollen (24.11.2026): Admin = nur it@ · Redaktion (Vorstand/Sekretariat) = Reiter «Beiträge»
const RT = L === 'en'
  ? { reiter: 'Posts', redaktion: 'Editor (can post)', rolleHinweis: 'Admin is it@ only. “Editor” may create, edit and import posts (tab “Posts”).' }
  : { reiter: 'Beiträge', redaktion: 'Redaktion (darf Beiträge erfassen)', rolleHinweis: 'Admin ist nur it@. «Redaktion» darf Beiträge erfassen, bearbeiten und importieren (Reiter «Beiträge»).' };
const GEMEINDEN = ['interlaken', 'unterseen', 'matten', 'wilderswil', 'boenigen', 'region'];
interface Dok {
  id: string; titel: string; kategorie: string; sprache: string; format: string; tags: string[];
  seitenformat: string; anzeige_name: string; vorschau: boolean; groesse: number; version: number;
  status: string; anonym: boolean; autor: string | null; autor_id: number | null; meins: boolean;
  erstellt: number; geaendert: number; text: string; von_mir_gemeldet: boolean;
  autor_email?: string; meldungen?: { von: string; grund: string; zeit: number; erledigt: boolean }[]; versteckt_grund?: string;
}

let csrf = '';
let ich: Ich | null = null;
let katalog: Katalog | null = null;
let doks: Dok[] = [];
let ersetzeId: string | null = null;
let analyse: Analyse | null = null;

// ── Hilfen ──

const $ = <E extends HTMLElement = HTMLElement>(sel: string, el: ParentNode = wurzel) => el.querySelector(sel) as E;

function esc(s: unknown): string {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]!);
}

function label(teil: 'kategorien' | 'sprachen' | 'tags', key: string): string {
  const e = katalog?.[teil].find((x) => x.key === key);
  return e ? e[L] : key;
}

function datum(ts: number): string {
  return new Date(ts * 1000).toLocaleDateString(L === 'en' ? 'en-GB' : 'de-CH', { day: 'numeric', month: 'short', year: 'numeric' });
}

function zeitpunkt(ts: number): string {
  return new Date(ts * 1000).toLocaleString(L === 'en' ? 'en-GB' : 'de-CH', { dateStyle: 'short', timeStyle: 'short' });
}

function groesse(b: number): string {
  return b > 1024 * 1024 ? `${(b / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`;
}

function seitenformatText(s: string): string {
  if (!s) return '';
  const [papier, lage] = s.split('-');
  if (!lage) return SEITENFORMAT[papier] ?? papier;
  return `${papier.toUpperCase()} ${SEITENFORMAT[lage] ?? lage}`;
}

/** Gleiche Regeln wie anzeige_name() in _lib.php (nur für die Live-Anzeige). */
function anzeigeName(kat: string, titel: string, sprache: string, ext: string): string {
  const slug = (titel.toLowerCase()
    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[̀-ͯ]/g, '')
    .replace(/[^a-z0-9]+/g, '-').slice(0, 60).replace(/^-+|-+$/g, '')) || 'dokument';
  const sp = ({ mehrsprachig: 'multi', neutral: 'xx' } as Record<string, string>)[sprache] ?? sprache;
  const d = new Date();
  return `${kat}_${slug}_${sp}_${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}.${ext}`;
}

function endungFuer(a: Analyse): string {
  const n = a.datei.name.toLowerCase();
  const m = n.match(/\.([a-z0-9]+)$/);
  const e = m ? m[1] : '';
  return e === 'jpeg' ? 'jpg' : e;
}

let meldungTimer = 0;
function meldung(text: string, art: 'ok' | 'fehler' = 'ok'): void {
  const el = $('#mb-meldung');
  el.textContent = text;
  el.className = `mb-meldung mb-meldung--${art}`;
  el.hidden = false;
  window.clearTimeout(meldungTimer);
  meldungTimer = window.setTimeout(() => (el.hidden = true), art === 'ok' ? 4000 : 9000);
}

async function api<R = Record<string, unknown>>(aktion: string, daten?: Record<string, string | Blob | undefined> | FormData, query = ''): Promise<R & { success: boolean; message?: string }> {
  const opt: RequestInit = { credentials: 'same-origin', headers: { 'X-Locale': L } };
  if (daten) {
    let fd: FormData;
    if (daten instanceof FormData) fd = daten;
    else {
      fd = new FormData();
      for (const [k, v] of Object.entries(daten)) if (v !== undefined) fd.append(k, v);
    }
    fd.append('locale', L);
    opt.method = 'POST';
    opt.body = fd;
    (opt.headers as Record<string, string>)['X-CSRF-Token'] = csrf;
  }
  let res: Response;
  try {
    res = await fetch(`${API}?aktion=${aktion}&locale=${L}${query}`, opt);
  } catch {
    return { success: false, message: T.netz } as R & { success: boolean; message?: string };
  }
  const json = await res.json().catch(() => ({ success: false, message: T.fehler }));
  if (res.status === 401 && aktion !== 'ich') zeigeLogin();
  return json;
}

// ── Start ──

async function start(): Promise<void> {
  const [k, i] = await Promise.all([
    fetch('/php/mitglieder/katalog.json').then((r) => r.json()).catch(() => null),
    api<{ angemeldet: boolean; csrf: string; ich: Ich }>('ich'),
  ]);
  katalog = k;
  $('#mb-laden').hidden = true;
  if (!katalog) {
    $('#mb-laden').hidden = false;
    $('#mb-laden').textContent = T.netz;
    return;
  }
  if (i.success && i.angemeldet) {
    csrf = i.csrf;
    ich = i.ich;
    await zeigeBereich();
  } else {
    zeigeLogin();
  }
}

// ── Login ──
// Drei klare Ansichten (Stefan 23.11.2026): 1 Anmelden (nur E-Mail) → 2 «Schau in dein Postfach»
// (Code als Ausweichweg, erneut senden, andere Adresse) · 3 «Zugang anfragen» als eigene Ansicht
// unter #zugang. Darunter immer «Noch kein Zugang?» mit zwei Wegen: schon Mitglied / Mitglied werden.

const LT = L === 'en'
  ? {
      titel: 'Log in',
      text: 'No password needed – enter your email address and we’ll send you a log-in link.',
      senden: 'Send log-in link',
      postfachTitel: 'Check your inbox',
      postfachText: (m: string) => `If <strong>${m}</strong> is activated, you’ll receive an email within a few minutes. Tap <strong>“Log in now”</strong> in it.`,
      codeText: 'Opened the email on another device? Enter the 6-digit code here:',
      erneut: 'Send again',
      erneutIn: (s: number) => `Send again (${s} s)`,
      erneutOk: 'A new email is on its way.',
      andere: 'Use a different email address',
      keineMail: 'No email? Check your spam folder. If your address isn’t activated yet,',
      keineMailLink: 'request access',
      keinZugang: 'No access yet?',
      mitgliedTitel: 'Already a member of the association',
      mitgliedText: 'Have your email address activated for the members’ area.',
      mitgliedKnopf: 'Request access',
      neuTitel: 'Not a member yet',
      neuText: 'Join the association – access to the members’ area is included.',
      neuKnopf: 'Become a member',
      neuHref: '/en/membership/#signup',
      zugangTitel: 'Request access',
      zugangText: 'For members of the Ferienwohnungsverein Jungfrau who don’t have access yet. The board checks your membership and activates you – you’ll then receive an email.',
      zurueck: '← Back to log in',
      ungueltig: 'Please enter a valid email address.',
      pflicht: 'Please fill in email, first and last name.',
      codeFalsch: 'Please enter the 6-digit code from the email.',
    }
  : {
      titel: 'Anmelden',
      text: 'Kein Passwort nötig – gib deine E-Mail-Adresse ein, wir schicken dir einen Anmeldelink.',
      senden: 'Anmeldelink senden',
      postfachTitel: 'Schau in dein Postfach',
      postfachText: (m: string) => `Falls <strong>${m}</strong> freigeschaltet ist, kommt in wenigen Minuten eine E-Mail. Tippe dort auf <strong>«Jetzt anmelden»</strong>.`,
      codeText: 'Mail auf einem anderen Gerät geöffnet? Dann gib hier den 6-stelligen Code ein:',
      erneut: 'Erneut senden',
      erneutIn: (s: number) => `Erneut senden (${s} s)`,
      erneutOk: 'Eine neue Mail ist unterwegs.',
      andere: 'Andere E-Mail-Adresse verwenden',
      keineMail: 'Keine Mail erhalten? Schau im Spam-Ordner nach. Ist deine Adresse noch nicht freigeschaltet,',
      keineMailLink: 'frag den Zugang an',
      keinZugang: 'Noch kein Zugang?',
      mitgliedTitel: 'Schon Mitglied im Verein',
      mitgliedText: 'Lass deine E-Mail-Adresse für den Mitgliederbereich freischalten.',
      mitgliedKnopf: 'Zugang anfragen',
      neuTitel: 'Noch nicht Mitglied',
      neuText: 'Werde Mitglied – der Zugang zum Mitgliederbereich ist inbegriffen.',
      neuKnopf: 'Mitglied werden',
      neuHref: '/mitgliedschaft/#anmeldung',
      zugangTitel: 'Zugang anfragen',
      zugangText: 'Für Mitglieder des Ferienwohnungsvereins Jungfrau, die noch keinen Zugang haben. Der Vorstand prüft die Mitgliedschaft und schaltet dich frei – du bekommst dann eine E-Mail.',
      zurueck: '← Zurück zur Anmeldung',
      ungueltig: 'Bitte gib eine gültige E-Mail-Adresse ein.',
      pflicht: 'Bitte E-Mail, Vorname und Nachname ausfüllen.',
      codeFalsch: 'Bitte gib den 6-stelligen Code aus der E-Mail ein.',
    };

let loginEmail = '';      // zuletzt eingegebene Adresse (bleibt beim Wechsel der Ansicht erhalten)
let linkPruefung = false; // Anmeldung über den Mail-Link in einem anderen Tab erkennen (einmal einrichten)

function loginFehler(form: HTMLElement, text: string): void {
  let el = form.querySelector('.mb-login-fehler') as HTMLElement | null;
  if (!el) {
    el = document.createElement('p');
    el.className = 'mb-login-fehler';
    el.setAttribute('role', 'alert');
    form.querySelector('button[type=submit]')?.before(el);
  }
  el.textContent = text;
}

function loginWege(): string {
  return `
    <div class="mb-wege">
      <h2 class="mb-wege__titel">${LT.keinZugang}</h2>
      <div class="mb-wege__liste">
        <div class="mb-karte mb-weg">
          <h3>${LT.mitgliedTitel}</h3>
          <p>${LT.mitgliedText}</p>
          <a class="btn btn-outline" href="#zugang">${LT.mitgliedKnopf}</a>
        </div>
        <div class="mb-karte mb-weg">
          <h3>${LT.neuTitel}</h3>
          <p>${LT.neuText}</p>
          <a class="btn btn-outline" href="${LT.neuHref}">${LT.neuKnopf}</a>
        </div>
      </div>
    </div>`;
}

function zeigeLogin(): void {
  ich = null;
  $('#mb-bereich').hidden = true;
  $('#mb-leiste').hidden = true;
  $('#mb-login').hidden = false;
  if (location.hash === '#zugang') return zeigeZugang();
  $('#mb-login').innerHTML = `
    <div class="mb-karte mb-login">
      <h2>${LT.titel}</h2>
      <p>${LT.text}</p>
      <form id="mb-form-email" class="mb-form" novalidate>
        <label class="mb-feld"><span>${T.email}</span>
          <input type="email" name="email" required autocomplete="email" inputmode="email" placeholder="name@beispiel.ch" value="${esc(loginEmail)}"></label>
        <button type="submit" class="btn btn-accent">${LT.senden}</button>
      </form>
    </div>
    ${loginWege()}`;
  const fEmail = $<HTMLFormElement>('#mb-form-email');
  fEmail.addEventListener('submit', async (e) => {
    e.preventDefault();
    const feld = fEmail.email as HTMLInputElement;
    loginEmail = feld.value.trim();
    if (!loginEmail || !feld.checkValidity()) return loginFehler(fEmail, LT.ungueltig);
    const btn = fEmail.querySelector('button')!;
    btn.disabled = true;
    const r = await api('code_anfordern', { email: loginEmail });
    btn.disabled = false;
    if (!r.success) return loginFehler(fEmail, r.message || T.fehler);
    zeigePostfach();
  });
}

function zeigePostfach(): void {
  $('#mb-login').innerHTML = `
    <div class="mb-karte mb-login">
      <p class="mb-login-symbol" aria-hidden="true">✉️</p>
      <h2>${LT.postfachTitel}</h2>
      <p>${LT.postfachText(esc(loginEmail))}</p>
      <form id="mb-form-code" class="mb-form mb-form--code" novalidate>
        <label class="mb-feld"><span>${LT.codeText}</span>
          <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123456"></label>
        <button type="submit" class="btn btn-accent">${T.anmelden}</button>
      </form>
      <p class="mb-login-aktionen">
        <button type="button" class="mb-link" data-aktion="erneut">${LT.erneut}</button>
        <span aria-hidden="true">·</span>
        <button type="button" class="mb-link" data-aktion="andere">${LT.andere}</button>
      </p>
      <p class="mb-klein">${LT.keineMail} <a href="#zugang">${LT.keineMailLink}</a>.</p>
    </div>`;
  const fCode = $<HTMLFormElement>('#mb-form-code');
  fCode.addEventListener('submit', async (e) => {
    e.preventDefault();
    const code = (fCode.code as HTMLInputElement).value.replace(/\s/g, '');
    if (!/^\d{6}$/.test(code)) return loginFehler(fCode, LT.codeFalsch);
    const btn = fCode.querySelector('button[type=submit]') as HTMLButtonElement;
    btn.disabled = true;
    const r = await api('code_pruefen', { email: loginEmail, code });
    btn.disabled = false;
    if (!r.success) return loginFehler(fCode, r.message || T.fehler);
    await angemeldetPruefen();
  });
  $('[data-aktion=andere]').addEventListener('click', () => zeigeLogin());
  const erneut = $<HTMLButtonElement>('[data-aktion=erneut]');
  // Sperre gegen Dauerklicken; der Server begrenzt zusätzlich (3 Codes je 15 Min.).
  const sperren = (sek: number) => {
    erneut.disabled = true;
    const tick = () => {
      if (!erneut.isConnected) return;
      if (sek <= 0) { erneut.disabled = false; erneut.textContent = LT.erneut; return; }
      erneut.textContent = LT.erneutIn(sek--);
      window.setTimeout(tick, 1000);
    };
    tick();
  };
  sperren(60);
  erneut.addEventListener('click', async () => {
    erneut.disabled = true;
    const r = await api('code_anfordern', { email: loginEmail });
    if (!r.success) { loginFehler(fCode, r.message || T.fehler); erneut.disabled = false; return; }
    meldung(LT.erneutOk);
    sperren(60);
  });
  (fCode.code as HTMLInputElement).focus();
  warteAufLink();
}

async function angemeldetPruefen(): Promise<void> {
  const i = await api<{ angemeldet: boolean; csrf: string; ich: Ich }>('ich');
  if (i.angemeldet) {
    csrf = i.csrf;
    ich = i.ich;
    if (location.hash === '#zugang') history.replaceState(null, '', location.pathname);
    await zeigeBereich();
  }
}

// Wurde in diesem Browser über den Mail-Link angemeldet (anderer Tab), hier automatisch weiter.
function warteAufLink(): void {
  if (linkPruefung) return;
  linkPruefung = true;
  const pruefen = () => {
    if (ich || !$('#mb-form-code') || document.visibilityState !== 'visible') return;
    void angemeldetPruefen();
  };
  document.addEventListener('visibilitychange', pruefen);
  window.addEventListener('focus', pruefen);
}

function zeigeZugang(): void {
  $('#mb-login').innerHTML = `
    <div class="mb-karte mb-login">
      <p><a href="#" class="mb-link mb-zurueck">${LT.zurueck}</a></p>
      <h2>${LT.zugangTitel}</h2>
      <p>${LT.zugangText}</p>
      <form id="mb-form-antrag" class="mb-form" novalidate>
        <div class="hp-feld" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <label class="mb-feld"><span>${T.email} *</span><input type="email" name="email" required autocomplete="email" inputmode="email" value="${esc(loginEmail)}"></label>
        <div class="mb-form-zeile">
          <label class="mb-feld"><span>${T.vorname} *</span><input type="text" name="vorname" required maxlength="80" autocomplete="given-name"></label>
          <label class="mb-feld"><span>${L === 'en' ? 'Last name' : 'Nachname'} *</span><input type="text" name="name" required maxlength="80" autocomplete="family-name"></label>
        </div>
        <label class="mb-feld"><span>${T.angaben}</span><input type="text" name="angaben" maxlength="500" placeholder="${T.angabenPh}"></label>
        <button type="submit" class="btn btn-accent">${T.absenden}</button>
      </form>
      <p class="mb-klein">${LT.neuTitel}? <a href="${LT.neuHref}">${LT.neuKnopf}</a> · ${T.oderMail} <a href="mailto:${SEK}">${SEK}</a></p>
    </div>`;
  $('.mb-zurueck').addEventListener('click', (e) => {
    e.preventDefault();
    history.pushState(null, '', location.pathname);
    zeigeLogin();
  });
  const fAntrag = $<HTMLFormElement>('#mb-form-antrag');
  fAntrag.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!fAntrag.checkValidity()) return loginFehler(fAntrag, LT.pflicht);
    const btn = fAntrag.querySelector('button[type=submit]') as HTMLButtonElement;
    btn.disabled = true;
    loginEmail = (fAntrag.email as HTMLInputElement).value.trim();
    const r = await api('zugang_beantragen', Object.fromEntries(new FormData(fAntrag)) as Record<string, string>);
    btn.disabled = false;
    if (!r.success) return loginFehler(fAntrag, r.message || T.fehler);
    fAntrag.outerHTML = `<p class="mb-hinweis">${esc(r.message)}</p>`;
  });
  wurzel.scrollIntoView({ block: 'start' });
  ($<HTMLInputElement>(loginEmail ? '#mb-form-antrag [name=vorname]' : '#mb-form-antrag [name=email]')).focus({ preventScroll: true });
}

// ── Bereich ──

async function zeigeBereich(): Promise<void> {
  if (!ich) return;
  $('#mb-meldung').hidden = true; // alte Fehlermeldung vom Login nicht stehen lassen
  $('#mb-login').hidden = true;
  $('#mb-bereich').hidden = false;
  $('#mb-leiste').hidden = false;
  $('#mb-kopf').innerHTML = `
    <span class="mb-klein">${esc(ich.email)}</span>
    <button type="button" class="mb-link" data-aktion="abmelden">${T.abmelden}</button>`;
  $('#mb-reiter').innerHTML = `
    <button type="button" role="tab" data-reiter="uebersicht">${T.reiterUebersicht}</button>
    <button type="button" role="tab" data-reiter="infos">${T.reiterInfos}</button>
    <button type="button" role="tab" data-reiter="vorlagen">${T.reiterVorlagen}</button>
    <button type="button" role="tab" data-reiter="hochladen">${T.reiterHochladen}</button>
    ${darfBeitraege() ? `<button type="button" role="tab" data-reiter="beitraege">${RT.reiter}</button>` : ''}
    ${ich.admin ? `<button type="button" role="tab" data-reiter="admin">${T.reiterAdmin}</button>` : ''}`;
  filterAufbauen();
  hochladenAufbauen();
  infosAufbauen();
  await Promise.all([listeLaden(), beitraegeLaden()]);
  const dok = new URLSearchParams(location.search).get('dok');
  reiterAus(dok ? 'vorlagen' : location.hash.replace('#', '') || 'uebersicht');
  if (dok) hervorheben(dok);
  else geteiltenBeitragOeffnen();
}

function reiterAus(name: string): void {
  if (!REITER.includes(name) || (name === 'admin' && !ich?.admin) || (name === 'beitraege' && !darfBeitraege())) name = 'uebersicht';
  wurzel.querySelectorAll<HTMLButtonElement>('[data-reiter]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.reiter === name)));
  wurzel.querySelectorAll<HTMLElement>('[data-panel]').forEach((p) => (p.hidden = p.dataset.panel !== name));
  const url = new URL(location.href);
  url.hash = name === 'uebersicht' ? '' : name;
  history.replaceState(null, '', url);
  if (name === 'admin') adminLaden();
  if (name === 'beitraege') redaktionLaden();
}

function hervorheben(id: string): void {
  const d = doks.find((x) => x.id === id);
  if (!d) return;
  if (d.status !== 'sichtbar' && ich?.admin) reiterAus('admin');
  const karte = wurzel.querySelector<HTMLElement>(`[data-dok="${CSS.escape(id)}"]:not([hidden])`)
    ?? wurzel.querySelector<HTMLElement>(`[data-dok="${CSS.escape(id)}"]`);
  if (karte) {
    karte.classList.add('mb-doc--hervor');
    karte.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
}

async function listeLaden(): Promise<void> {
  const r = await api<{ dokumente: Dok[] }>('liste');
  if (!r.success) return meldung(r.message || T.fehler, 'fehler');
  doks = r.dokumente;
  filterOptionen();
  listeZeigen();
  if (ich?.admin && !$('[data-panel=admin]').hidden) adminDokumente();
  uebersichtZeigen();
}

// ── Übersicht (Dashboard) + Infos & News ──

async function beitraegeLaden(): Promise<void> {
  const r = await api<{ beitraege: Beitrag[]; meine: MeinBeitrag[]; wartend: Wartend[] }>('beitraege');
  if (!r.success) return;
  beitraege = r.beitraege;
  meineBeitraege = r.meine;
  wartende = r.wartend;
  const reiter = wurzel.querySelector('[data-reiter=beitraege]');
  if (reiter) reiter.textContent = wartende.length ? `${RT.reiter} (${wartende.length})` : RT.reiter;
  meineZeigen();
  wartendeZeigen();
  uebersichtZeigen();
  infosZeigen();
  if ((ich?.admin || ich?.redaktion) && $('#mb-a-beitraege')) adminBeitraegeListe();
}

const artName = (a: string) => (a === 'vorstand' ? T.artVorstand : a === 'community' ? T.artCommunity : T.artNews);
const titelVon = (b: Beitrag) => (L === 'en' && b.titel_en ? b.titel_en : b.titel_de);
const textVon = (b: Beitrag) => (L === 'en' && b.text_en ? b.text_en : b.text_de);
const nurDe = (b: Beitrag) => L === 'en' && !b.text_en;

function datumKurz(iso: string): string {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(L === 'en' ? 'en-GB' : 'de-CH', { day: 'numeric', month: 'short', year: 'numeric' });
}

function gemeindePills(b: Beitrag): string {
  return b.gemeinden.map((g) => `<span class="mb-pill">${esc(T.gemeindeNamen[g] || g)}</span>`).join(' ');
}

/** Escaped Zeile + anklickbare Links + WhatsApp-Fett (**x** oder *x*). */
function zeileHtml(z: string): string {
  return esc(z)
    .replace(/https?:\/\/[^\s<]+[^\s<.,;:!?)»"']/g, (u) => `<a href="${u}" target="_blank" rel="noopener noreferrer">${u}</a>`)
    .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
    .replace(/(^|[\s(])\*([^*\s][^*\n]*?)\*(?=[\s).,!?:;]|$)/g, '$1<strong>$2</strong>');
}

/** Klartext → Absätze/Zeilen; Aufzählungen mit •, - oder * werden zu Listen. Alles escaped. */
function textHtml(t: string): string {
  return t.split(/\n{2,}/).map((block) => {
    const zeilen = block.split('\n');
    if (zeilen.every((z) => /^\s*[•\-*]\s+/.test(z))) {
      return `<ul>${zeilen.map((z) => `<li>${zeileHtml(z.replace(/^\s*[•\-*]\s+/, ''))}</li>`).join('')}</ul>`;
    }
    return `<p>${zeilen.map((z) => zeileHtml(z)).join('<br>')}</p>`;
  }).join('');
}

// Texte für News-Lauf und Wochenmail (24.11.2026)
const WT = L === 'en'
  ? {
      auto: 'automatic',
      autoTitel: 'Found and published automatically by the weekly news search – please check the source.',
      wmLabel: 'Weekly email with news from the members’ area',
      wmText: 'Once a week, only when there is something new. You can switch it off at any time.',
      wmAn: 'Weekly email switched on.', wmAus: 'Weekly email switched off.',
      aTitel: 'Weekly email & news search',
      aAktiv: 'Send the weekly email “New in the members’ area” to all members',
      aAktivText: 'Off = the weekly email only goes to it@ as a preview. Switch on after checking the preview.',
      aVorschau: 'Send preview to it@ now',
      aVorschauOk: (n: number) => `Preview with ${n} new items sent to it@.`,
      aVorschauLeer: 'Nothing new since the last weekly email – no preview sent.',
      aLetzte: 'Last weekly email to members',
      aNie: 'not yet',
      aSchluessel: 'Key for the news search (Mac)',
      aSchluesselDa: 'A key is set.', aSchluesselFehlt: 'No key yet – the news search cannot publish.',
      aSchluesselNeu: 'Create new key',
      aSchluesselWarn: 'Creating a new key invalidates the old one. Continue?',
      aSchluesselZeigen: 'Shown only once. Store it in the Mac keychain with this command (Terminal), then paste the key when asked:',
    }
  : {
      auto: 'automatisch',
      autoTitel: 'Vom wöchentlichen News-Suchlauf gefunden und automatisch veröffentlicht – bitte Quelle prüfen.',
      wmLabel: 'Wochenmail mit Neuigkeiten aus dem Mitgliederbereich',
      wmText: 'Einmal pro Woche, nur wenn es Neues gibt. Jederzeit abschaltbar.',
      wmAn: 'Wochenmail eingeschaltet.', wmAus: 'Wochenmail ausgeschaltet.',
      aTitel: 'Wochenmail & News-Suchlauf',
      aAktiv: 'Wochenmail «Neu im Mitgliederbereich» an alle Mitglieder senden',
      aAktivText: 'Aus = die Wochenmail geht nur als Vorschau an it@. Erst nach Prüfung der Vorschau einschalten.',
      aVorschau: 'Vorschau jetzt an it@ senden',
      aVorschauOk: (n: number) => `Vorschau mit ${n} Neuigkeiten an it@ gesendet.`,
      aVorschauLeer: 'Seit der letzten Wochenmail nichts Neues – keine Vorschau gesendet.',
      aLetzte: 'Letzte Wochenmail an die Mitglieder',
      aNie: 'noch nie',
      aSchluessel: 'Schlüssel für den News-Suchlauf (Mac)',
      aSchluesselDa: 'Ein Schlüssel ist gesetzt.', aSchluesselFehlt: 'Noch kein Schlüssel – der News-Lauf kann nichts veröffentlichen.',
      aSchluesselNeu: 'Neuen Schlüssel erzeugen',
      aSchluesselWarn: 'Ein neuer Schlüssel macht den alten ungültig. Weiter?',
      aSchluesselZeigen: 'Wird nur einmal angezeigt. Im Schlüsselbund des Mac ablegen mit diesem Befehl (Terminal), dann den Schlüssel einfügen, wenn danach gefragt wird:',
    };

function autoMarke(b: Beitrag): string {
  // Variante A (Stefan 24.11.2026): klein in der Datumszeile, ohne Rahmen – konkurriert nicht mit den Ortschaften
  return b.automatisch ? ` · <span class="mb-auto" title="${esc(WT.autoTitel)}">🤖 ${WT.auto}</span>` : '';
}

function kurzeListe(art: Beitrag['art']): string {
  const liste = beitraege.filter((b) => b.art === art).slice(0, 3);
  if (!liste.length) return `<p class="mb-klein">${T.nochNichts}</p>`;
  return `<ul class="mb-dash__liste">${liste.map((b) => `
    <li><button type="button" class="mb-dash__eintrag" data-oeffne="${b.id}">
      <span class="mb-dash__datum">${datumKurz(b.datum)}${autoMarke(b)}</span>
      <span class="mb-dash__titel">${esc(titelVon(b))}${b.anhaenge?.length ? ' 📎' : ''}</span>
      ${b.gemeinden.length ? `<span class="mb-dash__gem">${gemeindePills(b)}</span>` : ''}
    </button></li>`).join('')}</ul>`;
}

function uebersichtZeigen(): void {
  const p = $('[data-panel=uebersicht]');
  if (!p || !ich) return;
  const sichtbar = doks.filter((d) => d.status === 'sichtbar');
  const neueDoks = sichtbar.slice(0, 3);
  p.innerHTML = `
    <div class="mb-dash__gruss">
      <h2>${esc(T.willkommen(ich.vorname || ich.email))}</h2>
      <p>${T.willkommenText}</p>
      <label class="mb-wochenmail"><input type="checkbox" id="mb-wochenmail"${ich.wochenmail !== false ? ' checked' : ''}>
        <span><strong>📬 ${WT.wmLabel}</strong><br><span class="mb-klein">${WT.wmText}</span></span></label>
    </div>
    <div class="mb-dash">
      <section class="mb-karte mb-dash__karte mb-dash__karte--vorstand">
        <div class="mb-dash__kopf"><span class="mb-dash__icon" aria-hidden="true">📣</span><div><h3>${T.kVorstand}</h3><p class="mb-klein">${T.kVorstandText}</p></div></div>
        ${kurzeListe('vorstand')}
        <button type="button" class="btn btn-accent mb-btn-klein" data-geh="infos" data-art="vorstand">${T.alleAnzeigen}</button>
      </section>
      <section class="mb-karte mb-dash__karte mb-dash__karte--news">
        <div class="mb-dash__kopf"><span class="mb-dash__icon" aria-hidden="true">📰</span><div><h3>${T.kNews}</h3><p class="mb-klein">${T.kNewsText}</p></div></div>
        ${kurzeListe('news')}
        <button type="button" class="btn btn-accent mb-btn-klein" data-geh="infos" data-art="news">${T.alleAnzeigen}</button>
      </section>
      <section class="mb-karte mb-dash__karte mb-dash__karte--community">
        <div class="mb-dash__kopf"><span class="mb-dash__icon" aria-hidden="true">👥</span><div><h3>${T.kCommunity}</h3><p class="mb-klein">${T.kCommunityText}</p></div></div>
        ${kurzeListe('community')}
        <div class="mb-dash__knoepfe">
          <button type="button" class="btn btn-accent mb-btn-klein" data-geh="infos" data-art="community">${T.alleAnzeigen}</button>
          <button type="button" class="mb-link" data-geh="infos" data-art="community" data-einreichen>${ET.knopf}</button>
        </div>
      </section>
      <section class="mb-karte mb-dash__karte mb-dash__karte--vorlagen">
        <div class="mb-dash__kopf"><span class="mb-dash__icon" aria-hidden="true">📄</span><div><h3>${T.kVorlagen}</h3><p class="mb-klein">${T.kVorlagenText(sichtbar.length)}</p></div></div>
        ${neueDoks.length ? `<ul class="mb-dash__liste">${neueDoks.map((d) => `<li><button type="button" class="mb-dash__eintrag" data-dok-oeffne="${esc(d.id)}"><span class="mb-dash__datum">${datum(d.erstellt)}</span><span class="mb-dash__titel">${esc(d.titel)}</span></button></li>`).join('')}</ul>` : `<p class="mb-klein">${T.nochNichts}</p>`}
        <div class="mb-dash__knoepfe">
          <button type="button" class="btn btn-accent mb-btn-klein" data-geh="vorlagen">${T.alleVorlagen}</button>
          <button type="button" class="mb-link" data-geh="hochladen">${T.vorlageHochladen}</button>
        </div>
      </section>
      <section class="mb-karte mb-dash__karte mb-dash__karte--partner">
        <div class="mb-dash__kopf"><span class="mb-dash__icon" aria-hidden="true">🤝</span><div><h3>${T.kPartner}</h3><p class="mb-klein">${T.kPartnerText}</p></div></div>
        <a class="btn btn-accent mb-btn-klein" href="${L === 'en' ? '/en/membership/business-offers/' : '/mitgliedschaft/gewerbeangebote/'}">${T.zuAngeboten}</a>
      </section>
    </div>`;
  $<HTMLInputElement>('#mb-wochenmail').addEventListener('change', async (e) => {
    const an = (e.target as HTMLInputElement).checked;
    const r = await api<{ wochenmail: boolean }>('wochenmail_einstellen', { an: an ? '1' : '' });
    if (!r.success) { (e.target as HTMLInputElement).checked = !an; return meldung(r.message || T.fehler, 'fehler'); }
    if (ich) ich.wochenmail = r.wochenmail;
    meldung(r.wochenmail ? WT.wmAn : WT.wmAus);
  });
  p.querySelectorAll<HTMLButtonElement>('[data-geh]').forEach((b) => b.addEventListener('click', () => {
    if (b.dataset.art !== undefined) { infoFilter.art = b.dataset.art; infoFilter.gem = ''; infoFilter.q = ''; infosFilterSetzen(); infosZeigen(); }
    reiterAus(b.dataset.geh!);
    if (b.dataset.einreichen !== undefined) einreichenAuf(true);
    window.scrollTo({ top: wurzel.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' });
  }));
  p.querySelectorAll<HTMLButtonElement>('[data-oeffne]').forEach((b) => b.addEventListener('click', () => {
    infoFilter.art = ''; infoFilter.gem = ''; infoFilter.q = ''; infosFilterSetzen(); infosZeigen();
    reiterAus('infos');
    beitragOeffnen(Number(b.dataset.oeffne));
  }));
  p.querySelectorAll<HTMLButtonElement>('[data-dok-oeffne]').forEach((b) => b.addEventListener('click', () => {
    reiterAus('vorlagen');
    hervorheben(b.dataset.dokOeffne!);
  }));
}

function infosAufbauen(): void {
  const p = $('[data-panel=infos]');
  p.innerHTML = `
    <p class="mb-einreichen-zeile"><button type="button" class="btn btn-accent mb-btn-klein" id="mb-e-auf" aria-expanded="false" aria-controls="mb-e-karte">✎ ${ET.knopf}</button></p>
    <section class="mb-karte mb-einreichen" id="mb-e-karte" hidden>
      <h2>${ET.titel}</h2><p class="mb-klein">${ET.text}</p>
      <form class="mb-form" id="mb-e-form">
        <label class="mb-feld"><span>${ET.fTitel} *</span><input type="text" name="titel" required maxlength="200"></label>
        <label class="mb-feld"><span>${ET.fText} *</span><textarea name="text" rows="7" required maxlength="20000"></textarea></label>
        <fieldset class="mb-feld"><legend>${T.gemeindenF}</legend><div class="mb-gem-wahl">
          ${GEMEINDEN.map((g) => `<label class="mb-check"><input type="checkbox" name="gemeinden" value="${g}"> ${esc(T.gemeindeNamen[g])}</label>`).join('')}</div></fieldset>
        <label class="mb-feld"><span>${T.linkF}</span><input type="text" inputmode="url" name="link" maxlength="500" placeholder="https://"></label>
        <label class="mb-feld"><span>${ET.fAnh}</span><input type="file" name="anhaenge[]" multiple accept=".pdf,.png,.jpg,.jpeg,.webp,.docx,.xlsx,.pptx,.odt"></label>
        <div class="mb-dash__knoepfe"><button type="submit" class="btn btn-accent">${ET.senden}</button>
          <button type="button" class="mb-link" id="mb-e-zu">${ET.zu}</button></div>
      </form>
    </section>
    <div id="mb-e-meine"></div>
    <div class="mb-filter mb-filter--offen">
      <div class="mb-filter__felder">
        <label class="mb-feld"><span>${T.art}</span><select id="mb-i-art">
          <option value="">${T.artAlle}</option><option value="vorstand">${T.artVorstand}</option><option value="news">${T.artNews}</option><option value="community">${T.artCommunity}</option></select></label>
        <label class="mb-feld"><span>${T.gemeinde}</span><select id="mb-i-gem"><option value="">${T.gemeindeAlle}</option>
          ${GEMEINDEN.map((g) => `<option value="${g}">${esc(T.gemeindeNamen[g])}</option>`).join('')}</select></label>
        <label class="mb-feld mb-feld--breit"><span>${T.suchen}</span><input type="search" id="mb-i-q"></label>
      </div>
    </div>
    <p class="mb-treffer" id="mb-i-treffer"></p>
    <div class="mb-infos" id="mb-i-liste"></div>`;
  const neu = () => {
    infoFilter.art = $<HTMLSelectElement>('#mb-i-art').value;
    infoFilter.gem = $<HTMLSelectElement>('#mb-i-gem').value;
    infoFilter.q = $<HTMLInputElement>('#mb-i-q').value.trim().toLowerCase();
    infosZeigen();
  };
  $('#mb-e-auf').addEventListener('click', () => einreichenAuf($('#mb-e-karte').hidden));
  $('#mb-e-zu').addEventListener('click', () => einreichenAuf(false));
  $<HTMLFormElement>('#mb-e-form').addEventListener('submit', einreichenSenden);
  $('#mb-i-art').addEventListener('change', neu);
  $('#mb-i-gem').addEventListener('change', neu);
  $('#mb-i-q').addEventListener('input', neu);
}

function einreichenAuf(auf: boolean): void {
  $('#mb-e-karte').hidden = !auf;
  $('#mb-e-auf').setAttribute('aria-expanded', String(auf));
  if (auf) $<HTMLInputElement>('#mb-e-form [name=titel]').focus({ preventScroll: true });
}

async function einreichenSenden(e: Event): Promise<void> {
  e.preventDefault();
  const f = e.currentTarget as HTMLFormElement;
  const knopf = f.querySelector<HTMLButtonElement>('[type=submit]')!;
  const fd = new FormData(f);
  const gem = fd.getAll('gemeinden').join(',');
  fd.delete('gemeinden');
  fd.append('gemeinden', gem);
  knopf.disabled = true;
  knopf.textContent = ET.sendet;
  const r = await api('beitrag_einreichen', fd);
  knopf.disabled = false;
  knopf.textContent = ET.senden;
  if (!r.success) return meldung(r.message || T.fehler, 'fehler');
  f.reset();
  einreichenAuf(false);
  meldung(ET.danke);
  await beitraegeLaden();
}

/** Eigene Einreichungen mit Stand – nur für die Person selbst sichtbar. */
function meineZeigen(): void {
  const ziel = $('#mb-e-meine');
  if (!ziel) return;
  ziel.innerHTML = meineBeitraege.length ? `<section class="mb-karte mb-meine"><h3>${ET.meine}</h3><ul class="mb-dash__liste">${meineBeitraege.map((b) => `
    <li><span class="mb-status mb-status--${b.status}">${b.status === 'wartet' ? ET.wartet : ET.abgelehnt}</span>
      <span class="mb-dash__titel">${esc(titelVon(b))}</span> <span class="mb-klein">${datumKurz(b.datum)}</span>
      ${b.grund ? `<span class="mb-klein">${ET.grund}: ${esc(b.grund)}</span>` : ''}
      <button type="button" class="mb-link mb-link--rot" data-zurueck="${b.id}">${b.status === 'wartet' ? ET.zurueck : ET.entfernen}</button></li>`).join('')}</ul></section>` : '';
  ziel.querySelectorAll<HTMLButtonElement>('[data-zurueck]').forEach((k) => k.addEventListener('click', async () => {
    const wartet = meineBeitraege.find((b) => b.id === Number(k.dataset.zurueck))?.status === 'wartet';
    if (wartet && !window.confirm(ET.zurueckFrage)) return;
    const r = await api('beitrag_zurueckziehen', { id: k.dataset.zurueck! });
    if (!r.success) meldung(r.message || T.fehler, 'fehler');
    else if (wartet) meldung(ET.zurueckOk);
    beitraegeLaden();
  }));
}

function infosFilterSetzen(): void {
  if (!$('#mb-i-art')) return;
  $<HTMLSelectElement>('#mb-i-art').value = infoFilter.art;
  $<HTMLSelectElement>('#mb-i-gem').value = infoFilter.gem;
  $<HTMLInputElement>('#mb-i-q').value = infoFilter.q;
}

function infosZeigen(): void {
  const ziel = $('#mb-i-liste');
  if (!ziel) return;
  const liste = beitraege.filter((b) =>
    (!infoFilter.art || b.art === infoFilter.art)
    && (!infoFilter.gem || b.gemeinden.includes(infoFilter.gem))
    && (!infoFilter.q || `${b.titel_de} ${b.titel_en} ${b.text_de} ${b.text_en}`.toLowerCase().includes(infoFilter.q)));
  $('#mb-i-treffer').textContent = T.eintraege(liste.length);
  ziel.innerHTML = liste.length ? liste.map((b) => `
    <div class="mb-info-huelle">
    <button type="button" class="mb-teilen" data-teilen="${b.id}" title="${TT.titel}" aria-label="${esc(TT.titel)}: ${esc(titelVon(b))}">${KOPIER_SYMBOL}<span>${TT.knopf}</span></button>
    <details class="mb-karte mb-info mb-info--${b.art}" data-beitrag="${b.id}">
      <summary>
        <img class="mb-info__bild" src="${bildFuer(b)}" alt="" loading="lazy" width="480" height="360">
        <span class="mb-info__kopf">
        <span class="mb-info__meta"><span class="mb-info__art">${artName(b.art)}</span> · ${datumKurz(b.datum)}${b.automatisch ? autoMarke(b) : b.autor ? ` · ${esc(b.autor)}` : ''}</span>
        <span class="mb-info__titel">${esc(titelVon(b))}</span>
        ${b.gemeinden.length ? `<span class="mb-tags">${gemeindePills(b)}</span>` : ''}
        </span>
      </summary>
      <div class="mb-info__text">${nurDe(b) ? `<p class="mb-klein">${T.nurDeutsch}</p>` : ''}${textHtml(textVon(b))}
        ${anhaengeHtml(b)}
        ${b.link ? `<p><a href="${esc(b.link)}" target="_blank" rel="noopener noreferrer">${T.linkOeffnen}</a></p>` : ''}</div>
    </details>
    </div>`).join('') : `<p class="mb-leer">${T.nochNichts}</p>`;
  ziel.querySelectorAll<HTMLButtonElement>('[data-teilen]').forEach((k) => k.addEventListener('click', () => teilenKopieren(k)));
}

// ── Kartenbild (Stefan 22.12.2026): eigenes Foto des Beitrags, sonst das vom Server gewählte Bild nach
// Gemeinde bzw. Art (BEITRAG_BILDER in _lib.php – dieselbe Wahl wie in der WhatsApp-Vorschau, teilen.php).
function bildFuer(b: Beitrag): string {
  const eigenes = b.anhaenge?.find((a) => a.bild);
  if (eigenes) return `${ANHANG}?id=${eigenes.id}`;
  return `/images/beitraege/${b.bild || 'region-1'}.webp`;
}

// ── Teilen für WhatsApp (Stefan 22.12.2026): Titel fett, kurzer Text, Link direkt zum Beitrag ──

const KOPIER_SYMBOL = '<svg aria-hidden="true" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
const TT = L === 'en'
  ? { knopf: 'Copy', titel: 'Copy for WhatsApp', kopiert: 'Copied', ok: 'Copied – now paste it into WhatsApp.', fehler: 'Copying did not work. Please try again.', weg: 'This post is no longer available.' }
  : { knopf: 'Kopieren', titel: 'Für WhatsApp kopieren', kopiert: 'Kopiert', ok: 'Kopiert – jetzt in WhatsApp einfügen.', fehler: 'Kopieren hat nicht geklappt. Bitte nochmals versuchen.', weg: 'Dieser Beitrag ist nicht mehr verfügbar.' };

// Kopiertext immer zweisprachig, unabhängig von der Seitensprache (Stefan 24.12.2026):
// oben Deutsch wie bisher, darunter eine kurze englische Fassung mit Link auf den englischen Beitrag.
const KOPIERTEXT = {
  de: {
    einleitung: { news: 'Neu aus der Region', vorstand: 'Neu vom Vorstand', community: 'Neu aus der Community' },
    bereich: 'jetzt im Mitgliederbereich des Ferienwohnungsvereins Jungfrau', quelle: ', mit Link zur Originalquelle',
    anmelden: 'Schon freigeschaltet? Mit deiner E-Mail-Adresse anmelden, kein Passwort nötig.',
    erstesMal: 'Zum ersten Mal dabei? Freischaltung beim Sekretariat anfragen:',
  },
  en: {
    einleitung: { news: 'New from the region', vorstand: 'New from the board', community: 'New community post' },
    bereich: 'now in the members’ area of the Ferienwohnungsverein Jungfrau', quelle: ', with a link to the original source',
    erstesMal: 'First time? Request access from the secretariat:',
  },
};

function teilenText(b: Beitrag): string {
  // Teilen-Link: WhatsApp zeigt dort Titel + Gemeindebild (Vorschau nimmt den ersten Link = Deutsch),
  // Menschen landen direkt beim Beitrag; mit l=en auf der englischen Seite.
  const link = (en: boolean) => {
    const u = new URL('/php/mitglieder/teilen.php', location.origin);
    u.searchParams.set('b', String(b.id));
    u.searchParams.set('s', b.teilen);
    if (en) u.searchParams.set('l', 'en');
    return u.href;
  };
  const zugang = (en: boolean) => `${location.origin}${en ? '/en/members/' : '/mitglieder/'}#zugang`;
  // WhatsApp: *…* = fett; Sternchen im Titel würden das brechen
  const sauber = (t: string) => t.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
  const de = KOPIERTEXT.de;
  const en = KOPIERTEXT.en;
  return [
    `*${sauber(b.titel_de)}*`,
    '',
    `${de.einleitung[b.art]} – ${de.bereich}${b.link ? de.quelle : ''}:`,
    link(false),
    '',
    de.anmelden,
    de.erstesMal,
    zugang(false),
    '',
    '– – –',
    '',
    `*${sauber(b.titel_en || b.titel_de)}*`,
    `${en.einleitung[b.art]} – ${en.bereich}${b.link ? en.quelle : ''}:`,
    link(true),
    en.erstesMal,
    zugang(true),
  ].join('\n');
}

async function inZwischenablage(text: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    let ok = false;
    try { ok = document.execCommand('copy'); } catch { ok = false; }
    ta.remove();
    return ok;
  }
}

async function teilenKopieren(k: HTMLButtonElement): Promise<void> {
  const b = beitraege.find((x) => x.id === Number(k.dataset.teilen));
  if (!b) return;
  if (!(await inZwischenablage(teilenText(b)))) return meldung(TT.fehler, 'fehler');
  meldung(TT.ok);
  const span = k.querySelector('span');
  if (!span) return;
  span.textContent = `✓ ${TT.kopiert}`;
  k.classList.add('mb-teilen--ok');
  window.setTimeout(() => { span.textContent = TT.knopf; k.classList.remove('mb-teilen--ok'); }, 2500);
}

/** ?beitrag=<id> aus einem geteilten Link: merken (überlebt die Anmeldung per Mail-Link im selben Browser), nach dem Laden öffnen. */
const ZIEL_SCHLUESSEL = 'mb-beitrag-ziel';
(() => {
  const id = Number(new URLSearchParams(location.search).get('beitrag'));
  if (id > 0) {
    try { localStorage.setItem(ZIEL_SCHLUESSEL, `${id}|${Date.now()}`); } catch { /* privat-Modus */ }
  }
})();

function geteiltenBeitragOeffnen(): void {
  // Zuerst der eigene Link (auch der wartende Tab), sonst der gemerkte (Tab aus dem Mail-Link)
  let id = Number(new URLSearchParams(location.search).get('beitrag')) || 0;
  try {
    const [roh, zeit] = (localStorage.getItem(ZIEL_SCHLUESSEL) ?? '').split('|');
    if (!id && Number(zeit) > Date.now() - 24 * 3600 * 1000) id = Number(roh);
    localStorage.removeItem(ZIEL_SCHLUESSEL);
  } catch { /* privat-Modus */ }
  const url = new URL(location.href);
  if (url.searchParams.has('beitrag')) {
    url.searchParams.delete('beitrag');
    history.replaceState(null, '', url);
  }
  if (!(id > 0)) return;
  if (!beitraege.some((b) => b.id === id)) return meldung(TT.weg, 'fehler');
  infoFilter.art = ''; infoFilter.gem = ''; infoFilter.q = ''; infosFilterSetzen(); infosZeigen();
  reiterAus('infos');
  beitragOeffnen(id);
}

function anhaengeHtml(b: Beitrag): string {
  if (!b.anhaenge?.length) return '';
  const bilder = b.anhaenge.filter((a) => a.bild);
  const andere = b.anhaenge.filter((a) => !a.bild);
  return `${bilder.length ? `<div class="mb-anh-bilder">${bilder.map((a) => `<a href="${ANHANG}?id=${a.id}" target="_blank" rel="noopener"><img src="${ANHANG}?id=${a.id}" alt="${esc(a.name)}" loading="lazy"></a>`).join('')}</div>` : ''}
    ${andere.length ? `<ul class="mb-anh-liste">${andere.map((a) => `<li><a href="${ANHANG}?id=${a.id}" target="_blank" rel="noopener">📄 ${esc(a.name)}</a> <span class="mb-klein">${groesse(a.groesse)}</span></li>`).join('')}</ul>` : ''}`;
}

function beitragOeffnen(id: number): void {
  const el = wurzel.querySelector<HTMLDetailsElement>(`[data-beitrag="${id}"]`);
  if (!el) return;
  el.open = true;
  el.classList.add('mb-doc--hervor');
  el.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// ── Filter ──

interface Filter { kat: string; spr: string; fmt: string; tag: string; autor: string; meine: boolean; q: string; sort: string }

function filterLesen(): Filter {
  const p = new URLSearchParams(location.search);
  return {
    kat: p.get('kat') ?? '', spr: p.get('spr') ?? '', fmt: p.get('fmt') ?? '', tag: p.get('tag') ?? '',
    autor: p.get('autor') ?? '', meine: p.get('meine') === '1', q: p.get('q') ?? '', sort: p.get('sort') ?? 'neu',
  };
}

function filterSchreiben(f: Filter): void {
  const url = new URL(location.href);
  for (const k of ['kat', 'spr', 'fmt', 'tag', 'autor', 'q', 'sort', 'meine', 'dok']) url.searchParams.delete(k);
  if (f.kat) url.searchParams.set('kat', f.kat);
  if (f.spr) url.searchParams.set('spr', f.spr);
  if (f.fmt) url.searchParams.set('fmt', f.fmt);
  if (f.tag) url.searchParams.set('tag', f.tag);
  if (f.autor) url.searchParams.set('autor', f.autor);
  if (f.meine) url.searchParams.set('meine', '1');
  if (f.q) url.searchParams.set('q', f.q);
  if (f.sort !== 'neu') url.searchParams.set('sort', f.sort);
  history.replaceState(null, '', url);
}

function filterAufbauen(): void {
  const p = $('[data-panel=vorlagen]');
  p.innerHTML = `
    <details class="mb-filter" id="mb-filter">
      <summary>${T.filter} <span id="mb-filter-zahl" class="mb-pill" hidden></span></summary>
      <form class="mb-filter__felder" id="mb-filter-form" role="search">
        <label class="mb-feld mb-feld--breit"><span>${T.suche}</span><input type="search" name="q" placeholder="${T.suchePh}"></label>
        <label class="mb-feld"><span>${T.kategorie}</span><select name="kat"></select></label>
        <label class="mb-feld"><span>${T.sprache}</span><select name="spr"></select></label>
        <label class="mb-feld"><span>${T.format}</span><select name="fmt"></select></label>
        <label class="mb-feld"><span>${T.tag}</span><select name="tag"></select></label>
        <label class="mb-feld"><span>${T.autor}</span><select name="autor"></select></label>
        <label class="mb-feld"><span>${T.sortierung}</span><select name="sort">
          <option value="neu">${T.neu}</option><option value="alt">${T.alt}</option><option value="az">${T.az}</option></select></label>
        <label class="mb-check"><input type="checkbox" name="meine"> ${T.nurMeine}</label>
        <button type="button" class="mb-link" data-aktion="filter-reset">${T.zuruecksetzen}</button>
      </form>
    </details>
    <p class="mb-treffer" id="mb-treffer" aria-live="polite"></p>
    <div class="mb-grid" id="mb-liste"></div>`;
  if (window.matchMedia('(min-width: 861px)').matches) $<HTMLDetailsElement>('#mb-filter').open = true;
  const form = $<HTMLFormElement>('#mb-filter-form');
  form.addEventListener('input', () => {
    const fd = new FormData(form);
    filterSchreiben({
      kat: String(fd.get('kat') ?? ''), spr: String(fd.get('spr') ?? ''), fmt: String(fd.get('fmt') ?? ''),
      tag: String(fd.get('tag') ?? ''), autor: String(fd.get('autor') ?? ''), meine: fd.get('meine') === 'on',
      q: String(fd.get('q') ?? '').trim(), sort: String(fd.get('sort') ?? 'neu'),
    });
    listeZeigen();
  });
  form.addEventListener('submit', (e) => e.preventDefault());
}

function filterOptionen(): void {
  const form = $<HTMLFormElement>('#mb-filter-form');
  if (!form || !katalog) return;
  const sichtbar = doks.filter((d) => d.status === 'sichtbar' || d.meins);
  const opts = (werte: [string, string][]) => `<option value="">${T.alle}</option>` + werte.map(([v, t]) => `<option value="${esc(v)}">${esc(t)}</option>`).join('');
  const vorhanden = (f: (d: Dok) => string[]) => new Set(sichtbar.flatMap(f));
  const kat = vorhanden((d) => [d.kategorie]);
  const spr = vorhanden((d) => [d.sprache]);
  const tag = vorhanden((d) => d.tags);
  const fmt = [...new Set(sichtbar.map((d) => FORMAT_LABEL[d.format] ?? d.format))].sort();
  const autoren = new Map<string, string>();
  for (const d of sichtbar) autoren.set(d.anonym && !d.autor ? 'anonym' : String(d.autor_id ?? ''), d.autor ?? T.anonym);
  (form.kat as HTMLSelectElement).innerHTML = opts(katalog.kategorien.filter((k) => kat.has(k.key)).map((k) => [k.key, k[L]]));
  (form.spr as HTMLSelectElement).innerHTML = opts(katalog.sprachen.filter((k) => spr.has(k.key)).map((k) => [k.key, k[L]]));
  (form.tag as HTMLSelectElement).innerHTML = opts(katalog.tags.filter((k) => tag.has(k.key)).map((k) => [k.key, k[L]]));
  (form.fmt as HTMLSelectElement).innerHTML = opts(fmt.map((f) => [f, f]));
  (form.autor as HTMLSelectElement).innerHTML = opts([...autoren.entries()].sort((a, b) => a[1].localeCompare(b[1])));
  const f = filterLesen();
  (form.q as HTMLInputElement).value = f.q;
  for (const k of ['kat', 'spr', 'fmt', 'tag', 'autor', 'sort'] as const) {
    const sel = form[k] as HTMLSelectElement;
    sel.value = f[k];
    if (sel.value !== f[k] && f[k]) {
      // Wert aus geteiltem Link, der (noch) nicht vorkommt – trotzdem anbieten
      sel.insertAdjacentHTML('beforeend', `<option value="${esc(f[k])}">${esc(f[k])}</option>`);
      sel.value = f[k];
    }
  }
  (form.meine as HTMLInputElement).checked = f.meine;
}

function passt(d: Dok, f: Filter): boolean {
  if (f.kat && d.kategorie !== f.kat) return false;
  if (f.spr && d.sprache !== f.spr) return false;
  if (f.fmt && (FORMAT_LABEL[d.format] ?? d.format) !== f.fmt) return false;
  if (f.tag && !d.tags.includes(f.tag)) return false;
  if (f.autor && (f.autor === 'anonym' ? !(d.anonym && !d.autor) : String(d.autor_id) !== f.autor)) return false;
  if (f.meine && !d.meins) return false;
  if (f.q) {
    const heu = `${d.titel} ${d.tags.map((t) => label('tags', t)).join(' ')} ${label('kategorien', d.kategorie)} ${d.text} ${d.anzeige_name}`
      .toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const nadeln = f.q.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').split(/\s+/).filter(Boolean);
    if (!nadeln.every((n) => heu.includes(n))) return false;
  }
  return true;
}

function listeZeigen(): void {
  const f = filterLesen();
  // In der Vorlagen-Liste: Sichtbares + eigene (mit Status-Hinweis). Admin-Fälle stehen im Admin-Reiter.
  const basis = doks.filter((d) => d.status === 'sichtbar' || d.meins);
  const liste = basis.filter((d) => passt(d, f));
  liste.sort((a, b) => (f.sort === 'az' ? a.titel.localeCompare(b.titel, L) : f.sort === 'alt' ? a.erstellt - b.erstellt : b.erstellt - a.erstellt));
  const aktiv = ['kat', 'spr', 'fmt', 'tag', 'autor', 'q'].filter((k) => f[k as keyof Filter]).length + (f.meine ? 1 : 0);
  const zahl = $('#mb-filter-zahl');
  zahl.hidden = aktiv === 0;
  zahl.textContent = String(aktiv);
  $('#mb-treffer').textContent = basis.length === 0 ? '' : T.treffer(liste.length);
  $('#mb-liste').innerHTML = basis.length === 0
    ? `<p class="mb-leer">${T.leer}</p>`
    : liste.length === 0 ? `<p class="mb-leer">${T.keineTreffer}</p>` : liste.map((d) => karte(d)).join('');
}

function karte(d: Dok, adminModus = false): string {
  const autor = d.anonym
    ? (d.autor ? `${T.anonym} <span class="mb-klein">(${d.meins ? T.du : esc(d.autor)})</span>` : T.anonym)
    : esc(d.meins ? `${d.autor} (${T.du})` : d.autor);
  const status = T.status[d.status] ?? '';
  const meta = [label('kategorien', d.kategorie), label('sprachen', d.sprache), FORMAT_LABEL[d.format] ?? d.format, seitenformatText(d.seitenformat), groesse(d.groesse)].filter(Boolean);
  const vorschau = d.vorschau
    ? `<img src="${DATEI}?id=${d.id}&vorschau=1&v=${d.version}" alt="" loading="lazy">`
    : `<span class="mb-doc__format">${esc(FORMAT_LABEL[d.format] ?? d.format)}</span>`;
  const knoepfe: string[] = [];
  if (d.status !== 'abgelehnt') knoepfe.push(`<a class="btn btn-accent mb-btn-klein" href="${DATEI}?id=${d.id}" download>${T.herunterladen}</a>`);
  if (d.meins && d.status !== 'abgelehnt') {
    knoepfe.push(`<button type="button" class="mb-link" data-aktion="bearbeiten" data-id="${d.id}">${T.bearbeiten}</button>`);
    knoepfe.push(`<button type="button" class="mb-link" data-aktion="ersetzen" data-id="${d.id}">${T.neueVersion}</button>`);
  }
  if ((d.meins || ich?.admin) && !adminModus) knoepfe.push(`<button type="button" class="mb-link mb-link--rot" data-aktion="loeschen" data-id="${d.id}">${T.loeschen}</button>`);
  if (!d.meins && d.status === 'sichtbar') {
    knoepfe.push(d.von_mir_gemeldet
      ? `<span class="mb-klein">${T.gemeldet}</span>`
      : `<button type="button" class="mb-link" data-aktion="melden" data-id="${d.id}">${T.melden}</button>`);
  }
  const admin: string[] = [];
  if (adminModus && ich?.admin) {
    if (d.status === 'wartet') {
      admin.push(`<button type="button" class="btn btn-accent mb-btn-klein" data-aktion="admin" data-was="freigeben" data-id="${d.id}">${T.freigeben}</button>`);
      admin.push(`<button type="button" class="mb-link mb-link--rot" data-aktion="admin" data-was="ablehnen" data-id="${d.id}">${T.ablehnen}</button>`);
    }
    if (d.status === 'sichtbar') admin.push(`<button type="button" class="mb-link" data-aktion="admin" data-was="verstecken" data-id="${d.id}">${T.verstecken}</button>`);
    if (d.status === 'versteckt') admin.push(`<button type="button" class="btn btn-accent mb-btn-klein" data-aktion="admin" data-was="einblenden" data-id="${d.id}">${T.einblenden}</button>`);
    if (d.meldungen?.some((m) => !m.erledigt) && d.status === 'sichtbar') admin.push(`<button type="button" class="mb-link" data-aktion="admin" data-was="meldungen_erledigt" data-id="${d.id}">${T.erledigt}</button>`);
    admin.push(`<button type="button" class="mb-link mb-link--rot" data-aktion="admin" data-was="loeschen" data-id="${d.id}">${T.loeschen}</button>`);
  }
  const meldungen = adminModus && d.meldungen?.length
    ? `<ul class="mb-meldungen">${d.meldungen.map((m) => `<li${m.erledigt ? ' class="mb-erledigt"' : ''}><strong>${esc(m.von)}</strong>, ${zeitpunkt(m.zeit)}: ${esc(m.grund)}</li>`).join('')}</ul>`
    : '';
  return `
    <article class="mb-doc card" data-dok="${d.id}">
      <div class="mb-doc__bild">${vorschau}</div>
      <div class="mb-doc__inhalt">
        ${status ? `<p class="mb-status mb-status--${d.status}">${esc(status)}</p>` : ''}
        <h3 class="mb-doc__titel">${esc(d.titel)}</h3>
        <p class="mb-doc__meta">${meta.map(esc).join(' · ')}</p>
        ${d.tags.length ? `<p class="mb-tags">${d.tags.map((t) => `<span class="mb-pill">${esc(label('tags', t))}</span>`).join('')}</p>` : ''}
        <p class="mb-doc__autor">${T.von} ${autor} · ${datum(d.erstellt)}${d.version > 1 ? ` · ${T.version} ${d.version}` : ''}</p>
        ${adminModus && d.autor_email ? `<p class="mb-klein">${esc(d.autor_email)}</p>` : ''}
        <p class="mb-doc__name mb-klein">${esc(d.anzeige_name)}</p>
        ${meldungen}
        <div class="mb-doc__knoepfe">${knoepfe.join('')}</div>
        ${admin.length ? `<div class="mb-doc__knoepfe mb-doc__admin">${admin.join('')}</div>` : ''}
      </div>
    </article>`;
}

// ── Hochladen ──

function auswahl(teil: 'kategorien' | 'sprachen', name: string, wert = ''): string {
  return `<select name="${name}" required><option value="">${T.bitteWaehlen}</option>${katalog![teil]
    .map((k) => `<option value="${k.key}"${k.key === wert ? ' selected' : ''}>${esc(k[L])}</option>`).join('')}</select>`;
}

function tagAuswahl(gewaehlt: string[] = []): string {
  return `<div class="mb-chips">${katalog!.tags.map((t) => `<label class="mb-chip"><input type="checkbox" name="tags" value="${t.key}"${gewaehlt.includes(t.key) ? ' checked' : ''}><span>${esc(t[L])}</span></label>`).join('')}</div>`;
}

function hochladenAufbauen(): void {
  const p = $('[data-panel=hochladen]');
  p.innerHTML = `
    <div class="mb-karte mb-upload">
      <h2 id="mb-up-titel">${T.hochTitel}</h2>
      <p id="mb-up-ersetzen" class="mb-hinweis" hidden></p>
      <p>${T.hochIntro}</p>
      <form id="mb-up-form" class="mb-form" novalidate>
        <label class="mb-drop" id="mb-drop">
          <input type="file" name="datei" id="mb-datei" accept=".pdf,.docx,.xlsx,.pptx,.odt,.png,.jpg,.jpeg,.webp,application/pdf,image/png,image/jpeg,image/webp">
          <span class="mb-drop__text">${T.datei}</span>
          <span class="btn btn-accent mb-btn-klein" aria-hidden="true">${T.dateiWaehlen}</span>
          <span class="mb-drop__name" id="mb-drop-name"></span>
        </label>
        <div id="mb-up-felder" hidden>
          <p id="mb-up-erkannt" class="mb-hinweis"></p>
          <div class="mb-up-raster">
            <div class="mb-up-vorschau" id="mb-up-vorschau"></div>
            <div class="mb-up-felder">
              <label class="mb-feld"><span>${T.titel} *</span><input type="text" name="titel" required minlength="3" maxlength="120" placeholder="${T.titelPh}"></label>
              <label class="mb-feld"><span>${T.kategorie} *</span>${auswahl('kategorien', 'kategorie')}</label>
              <label class="mb-feld"><span>${T.sprache} *</span>${auswahl('sprachen', 'sprache')}</label>
              <p class="mb-klein" id="mb-up-format"></p>
            </div>
          </div>
          <fieldset class="mb-feld"><legend>${T.tags}</legend>${tagAuswahl()}</fieldset>
          <div class="mb-anonym" id="mb-anonym-block">
            <label class="mb-check"><input type="checkbox" name="anonym"> <strong>${T.anonymLabel}</strong></label>
            <p class="mb-klein">${T.anonymText}</p>
          </div>
          <p class="mb-name">${T.gespeichertAls}: <code id="mb-up-name"></code></p>
          <p class="mb-klein mb-protokoll">${T.protokoll} ${T.datenschutz} <a href="${T.datenschutzHref}">${T.datenschutzLink}</a>.</p>
          <div class="mb-fortschritt" id="mb-fortschritt" hidden><span></span></div>
          <div class="mb-up-knoepfe">
            <button type="submit" class="btn btn-accent" id="mb-up-senden">${T.hochladen}</button>
            <button type="button" class="mb-link" data-aktion="ersetzen-abbrechen" id="mb-up-abbrechen" hidden>${T.ersetzenAbbrechen}</button>
          </div>
        </div>
      </form>
    </div>`;
  const form = $<HTMLFormElement>('#mb-up-form');
  const input = $<HTMLInputElement>('#mb-datei');
  const drop = $('#mb-drop');
  input.addEventListener('change', () => input.files?.[0] && dateiGewaehlt(input.files[0]));
  drop.addEventListener('dragover', (e) => { e.preventDefault(); drop.classList.add('mb-drop--aktiv'); });
  drop.addEventListener('dragleave', () => drop.classList.remove('mb-drop--aktiv'));
  drop.addEventListener('drop', (e) => {
    e.preventDefault();
    drop.classList.remove('mb-drop--aktiv');
    const f = e.dataTransfer?.files?.[0];
    if (f) dateiGewaehlt(f);
  });
  form.addEventListener('input', nameAktualisieren);
  form.addEventListener('submit', (e) => { e.preventDefault(); hochladenSenden(); });
}

function nameAktualisieren(): void {
  const form = $<HTMLFormElement>('#mb-up-form');
  if (!analyse) return;
  const kat = (form.kategorie as HTMLSelectElement).value || 'kategorie';
  const sp = (form.sprache as HTMLSelectElement).value || 'sprache';
  $('#mb-up-name').textContent = anzeigeName(kat, (form.titel as HTMLInputElement).value, sp, endungFuer(analyse));
}

async function dateiGewaehlt(f: File): Promise<void> {
  const form = $<HTMLFormElement>('#mb-up-form');
  const a = dateiArt(f);
  if (a === 'unbekannt') {
    meldung(/\.svg$/i.test(f.name) ? (L === 'en' ? 'SVG files are not allowed (they can contain scripts). Please export as PNG or PDF.' : 'SVG-Dateien sind nicht erlaubt (können Skripte enthalten). Bitte als PNG oder PDF exportieren.') : T.typNein, 'fehler');
    return;
  }
  if (a !== 'bild' && f.size > MAX_BYTES) {
    meldung(T.zuGross, 'fehler');
    return;
  }
  $('#mb-drop-name').textContent = `${f.name} · ${groesse(f.size)}`;
  $('#mb-up-felder').hidden = false;
  $('#mb-up-erkannt').textContent = T.analysiere;
  $('#mb-up-vorschau').innerHTML = '<span class="mb-lader" aria-hidden="true"></span>';
  if (analyse?.vorschauUrl) URL.revokeObjectURL(analyse.vorschauUrl);
  analyse = await analysieren(f);
  if (analyse.datei.size > MAX_BYTES) {
    meldung(T.zuGross, 'fehler');
  }
  const v = vorschlagen(katalog!, { dateiname: f.name, text: analyse.text, seiten: analyse.seiten, seitenformat: analyse.seitenformat });
  // Beim Ersetzen bleiben die bisherigen Angaben, sofern ausgefüllt
  const titel = form.titel as HTMLInputElement;
  if (!ersetzeId || !titel.value) titel.value = v.titel;
  const kat = form.kategorie as HTMLSelectElement;
  if (!ersetzeId || !kat.value) kat.value = v.kategorie;
  const spr = form.sprache as HTMLSelectElement;
  if (!ersetzeId || !spr.value) spr.value = analyse.art === 'bild' && !analyse.text ? spr.value : v.sprache;
  if (!ersetzeId) form.querySelectorAll<HTMLInputElement>('input[name=tags]').forEach((c) => (c.checked = v.tags.includes(c.value)));
  $('#mb-up-erkannt').textContent = [
    v.grundlage === 'text' ? T.erkannt : v.grundlage === 'dateiname' ? T.erkanntName : T.nichtsErkannt,
    analyse.verkleinert ? T.verkleinert : '',
  ].filter(Boolean).join(' ');
  $('#mb-up-vorschau').innerHTML = analyse.vorschauUrl ? `<img src="${analyse.vorschauUrl}" alt="">` : `<span class="mb-doc__format">${esc(endungFuer(analyse).toUpperCase())}</span>`;
  $('#mb-up-format').textContent = [FORMAT_LABEL[endungFuer(analyse)] ?? '', seitenformatText(analyse.seitenformat), groesse(analyse.datei.size), analyse.seiten > 1 ? `${analyse.seiten} ${L === 'en' ? 'pages' : 'Seiten'}` : ''].filter(Boolean).join(' · ');
  nameAktualisieren();
  titel.focus();
}

function hochladenSenden(): void {
  const form = $<HTMLFormElement>('#mb-up-form');
  if (!analyse) return meldung(T.datei, 'fehler');
  const titel = (form.titel as HTMLInputElement).value.trim();
  const kat = (form.kategorie as HTMLSelectElement).value;
  const spr = (form.sprache as HTMLSelectElement).value;
  if (titel.length < 3 || !kat || !spr) return meldung(T.pflicht, 'fehler');
  if (analyse.datei.size > MAX_BYTES) return meldung(T.zuGross, 'fehler');
  const fd = new FormData();
  fd.append('datei', analyse.datei, analyse.datei.name);
  if (analyse.vorschau) fd.append('vorschau', analyse.vorschau, 'vorschau');
  fd.append('titel', titel);
  fd.append('kategorie', kat);
  fd.append('sprache', spr);
  fd.append('tags', [...form.querySelectorAll<HTMLInputElement>('input[name=tags]:checked')].map((c) => c.value).join(','));
  fd.append('seitenformat', analyse.seitenformat);
  fd.append('erkannter_text', analyse.text.slice(0, 20000));
  if ((form.anonym as HTMLInputElement).checked) fd.append('anonym', '1');
  if (ersetzeId) fd.append('ersetzt', ersetzeId);
  fd.append('locale', L);

  const btn = $<HTMLButtonElement>('#mb-up-senden');
  const balken = $('#mb-fortschritt');
  btn.disabled = true;
  btn.textContent = T.hochladenLaeuft;
  balken.hidden = false;
  const xhr = new XMLHttpRequest();
  xhr.open('POST', `${API}?aktion=hochladen&locale=${L}`);
  xhr.setRequestHeader('X-CSRF-Token', csrf);
  xhr.upload.onprogress = (e) => {
    if (e.lengthComputable) (balken.firstElementChild as HTMLElement).style.width = `${Math.round((e.loaded / e.total) * 100)}%`;
  };
  const ende = () => {
    btn.disabled = false;
    btn.textContent = T.hochladen;
    balken.hidden = true;
    (balken.firstElementChild as HTMLElement).style.width = '0';
  };
  xhr.onerror = () => { ende(); meldung(T.netz, 'fehler'); };
  xhr.onload = async () => {
    ende();
    let r: { success: boolean; message?: string; status?: string; id?: string };
    try { r = JSON.parse(xhr.responseText); } catch { r = { success: false, message: T.fehler }; }
    if (!r.success) return meldung(r.message || T.fehler, 'fehler');
    meldung(r.status === 'wartet' ? T.fertigWartet : T.fertigSichtbar);
    uploadZuruecksetzen();
    await listeLaden();
    reiterAus('vorlagen');
    if (r.id) hervorheben(r.id);
  };
  xhr.send(fd);
}

function uploadZuruecksetzen(): void {
  ersetzeId = null;
  if (analyse?.vorschauUrl) URL.revokeObjectURL(analyse.vorschauUrl);
  analyse = null;
  hochladenAufbauen();
}

function ersetzenStarten(d: Dok): void {
  uploadZuruecksetzen();
  ersetzeId = d.id;
  const form = $<HTMLFormElement>('#mb-up-form');
  $('#mb-up-titel').textContent = T.ersetzenTitel;
  const hinweis = $('#mb-up-ersetzen');
  hinweis.hidden = false;
  hinweis.textContent = `«${d.titel}» (${T.version} ${d.version})`;
  $('#mb-up-abbrechen').hidden = false;
  (form.titel as HTMLInputElement).value = d.titel;
  (form.kategorie as HTMLSelectElement).value = d.kategorie;
  (form.sprache as HTMLSelectElement).value = d.sprache;
  form.querySelectorAll<HTMLInputElement>('input[name=tags]').forEach((c) => (c.checked = d.tags.includes(c.value)));
  $('#mb-anonym-block').hidden = true; // Anonym-Status bleibt beim Ersetzen erhalten
  reiterAus('hochladen');
  $('#mb-datei').focus();
}

// ── Dialoge ──

function dialog(inhalt: string): HTMLDialogElement {
  const dlg = $<HTMLDialogElement>('#mb-dialog');
  dlg.innerHTML = inhalt;
  dlg.showModal();
  dlg.querySelector<HTMLElement>('[data-aktion=dialog-zu]')?.addEventListener('click', () => dlg.close());
  return dlg;
}

function bearbeitenDialog(d: Dok): void {
  const dlg = dialog(`
    <form method="dialog" class="mb-form" id="mb-dlg-form">
      <h2>${T.bearbeitenTitel}</h2>
      <label class="mb-feld"><span>${T.titel} *</span><input type="text" name="titel" required minlength="3" maxlength="120" value="${esc(d.titel)}"></label>
      <label class="mb-feld"><span>${T.kategorie} *</span>${auswahl('kategorien', 'kategorie', d.kategorie)}</label>
      <label class="mb-feld"><span>${T.sprache} *</span>${auswahl('sprachen', 'sprache', d.sprache)}</label>
      <fieldset class="mb-feld"><legend>${T.tags}</legend>${tagAuswahl(d.tags)}</fieldset>
      <div class="mb-up-knoepfe">
        <button type="submit" class="btn btn-accent">${T.speichern}</button>
        <button type="button" class="mb-link" data-aktion="dialog-zu">${T.abbrechen}</button>
      </div>
    </form>`);
  const form = dlg.querySelector('form') as HTMLFormElement;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const r = await api('aendern', {
      id: d.id,
      titel: (form.titel as HTMLInputElement).value,
      kategorie: (form.kategorie as HTMLSelectElement).value,
      sprache: (form.sprache as HTMLSelectElement).value,
      tags: [...form.querySelectorAll<HTMLInputElement>('input[name=tags]:checked')].map((c) => c.value).join(','),
    });
    if (!r.success) return meldung(r.message || T.fehler, 'fehler');
    dlg.close();
    meldung(T.gespeichert);
    await listeLaden();
  });
}

function meldenDialog(d: Dok): void {
  const dlg = dialog(`
    <form method="dialog" class="mb-form">
      <h2>${T.meldenTitel}</h2>
      <p><strong>${esc(d.titel)}</strong></p>
      <p class="mb-klein">${T.meldenText}</p>
      <label class="mb-feld"><span>${T.grund} *</span><textarea name="grund" rows="3" required minlength="3" maxlength="500"></textarea></label>
      <div class="mb-up-knoepfe">
        <button type="submit" class="btn btn-accent">${T.meldenSenden}</button>
        <button type="button" class="mb-link" data-aktion="dialog-zu">${T.abbrechen}</button>
      </div>
    </form>`);
  const form = dlg.querySelector('form') as HTMLFormElement;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const r = await api('melden', { id: d.id, grund: (form.grund as HTMLTextAreaElement).value });
    if (!r.success) return meldung(r.message || T.fehler, 'fehler');
    dlg.close();
    meldung(T.gemeldetDanke);
    await listeLaden();
  });
}

// ── Admin ──

// ── Reiter «Beiträge» (Admin + Redaktion, 24.11.2026) ──

function redaktionLaden(): void {
  const p = $('[data-panel=beitraege]');
  if (p.dataset.aufgebaut) { wartendeZeigen(); adminBeitraegeListe(); return; }
  p.dataset.aufgebaut = '1';
  const freigabe = '<section class="mb-admin-teil" id="mb-f"></section>';
  if (!ich?.admin && !ich?.redaktion) { // z. B. finanzen@: nur freigeben, nicht erfassen
    p.innerHTML = freigabe;
    wartendeZeigen();
    return;
  }
  p.innerHTML = `${freigabe}
      <section class="mb-admin-teil mb-karte">
        <h2>${T.aBeitraege}</h2><p class="mb-klein">${T.aBeitraegeText} ${ET.redHinweis}</p>
        <form class="mb-form" id="mb-a-beitrag">
          <input type="hidden" name="id" value="">
          <div class="mb-form--reihe mb-beitrag-reihe">
            <label class="mb-feld"><span>${T.art} *</span><select name="art"><option value="vorstand">${T.artVorstand}</option><option value="news">${T.artNews}</option><option value="community">${T.artCommunity}</option></select></label>
            <label class="mb-feld"><span>${T.datumF} *</span><input type="date" name="datum" required></label>
            <label class="mb-feld"><span>${T.autorF}</span><input type="text" name="autor" maxlength="120"></label>
          </div>
          <fieldset class="mb-feld"><legend>${T.gemeindenF}</legend><div class="mb-gem-wahl">
            ${GEMEINDEN.map((g) => `<label class="mb-check"><input type="checkbox" name="gemeinden" value="${g}"> ${esc(T.gemeindeNamen[g])}</label>`).join('')}</div></fieldset>
          <label class="mb-feld"><span>${T.titelDe} *</span><input type="text" name="titel_de" required maxlength="200"></label>
          <label class="mb-feld"><span>${T.textDe}</span><textarea name="text_de" rows="6"></textarea></label>
          <label class="mb-feld"><span>${T.titelEn}</span><input type="text" name="titel_en" maxlength="200"></label>
          <label class="mb-feld"><span>${T.textEn}</span><textarea name="text_en" rows="6"></textarea></label>
          <label class="mb-feld"><span>${T.linkF}</span><input type="url" name="link" maxlength="500" placeholder="https://"></label>
          <label class="mb-feld"><span>${T.anhaengeF}</span><input type="file" name="anhaenge[]" multiple accept=".pdf,.png,.jpg,.jpeg,.webp,.docx,.xlsx,.pptx,.odt"></label>
          <ul class="mb-anh-liste" id="mb-a-anh"></ul>
          <div class="mb-dash__knoepfe">
            <button type="submit" class="btn btn-accent">${T.bSpeichern}</button>
            <button type="button" class="mb-link" id="mb-a-beitrag-neu">${T.bNeu}</button>
            <label class="mb-link">${T.bImport}<input type="file" multiple id="mb-a-import" hidden></label>
          </div>
        </form>
        <div class="mb-tabelle-wrap"><table class="mb-tabelle" id="mb-a-beitraege"></table></div>
      </section>`;
    const fB = $<HTMLFormElement>('#mb-a-beitrag');
    fB.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(fB);
      const gem = fd.getAll('gemeinden').join(',');
      fd.delete('gemeinden');
      fd.append('gemeinden', gem);
      const r = await api<{ wartet: boolean }>('admin_beitrag_speichern', fd);
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      fB.reset();
      (fB.elements.namedItem('id') as HTMLInputElement).value = '';
      $('#mb-a-anh').innerHTML = '';
      meldung(r.wartet ? ET.wartetOk : T.gespeichert);
      beitraegeLaden();
    });
    $('#mb-a-beitrag-neu').addEventListener('click', () => { fB.reset(); (fB.elements.namedItem('id') as HTMLInputElement).value = ''; $('#mb-a-anh').innerHTML = ''; });
    $<HTMLInputElement>('#mb-a-import').addEventListener('change', async (e) => {
      const inp = e.target as HTMLInputElement;
      const alle = Array.from(inp.files || []);
      const json = alle.find((f) => f.name.toLowerCase().endsWith('.json'));
      if (!json) { inp.value = ''; return meldung(T.fehler, 'fehler'); }
      const fd = new FormData();
      fd.append('datei', json);
      alle.filter((f) => f !== json).forEach((f) => fd.append('anhaenge[]', f, f.name));
      const r = await api<{ anzahl: number }>('admin_beitraege_import', fd);
      inp.value = '';
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      meldung(T.bImportiert(r.anzahl));
      beitraegeLaden();
    });
  wartendeZeigen();
  adminBeitraegeListe();
}

/** Wartende Community-Beiträge: ganzer Inhalt sichtbar, dann entscheiden. Der Server prüft «nicht der eigene». */
function wartendeZeigen(): void {
  const ziel = $('#mb-f');
  if (!ziel) return;
  const redaktion = !!(ich?.admin || ich?.redaktion);
  ziel.innerHTML = `<h2>${ET.fTitelAbschnitt(wartende.length)}</h2><p class="mb-klein mb-freigabe-regel">${ET.regel}</p>
    ${wartende.length ? `<div class="mb-infos">${wartende.map((b) => `
      <article class="mb-karte mb-info mb-info--community">
        <p class="mb-info__meta">${ET.von} <strong>${esc(b.autor)}</strong> (${esc(b.von)}) · ${datumKurz(b.datum)}</p>
        <h3 class="mb-info__titel">${esc(titelVon(b))}</h3>
        ${b.gemeinden.length ? `<span class="mb-tags">${gemeindePills(b)}</span>` : ''}
        <div class="mb-info__text">${textHtml(textVon(b))}${anhaengeHtml(b)}
          ${b.link ? `<p><a href="${esc(b.link)}" target="_blank" rel="noopener noreferrer">${esc(b.link)}</a></p>` : ''}</div>
        ${b.eigener ? `<p class="mb-hinweis">${ET.eigener}</p>` : ''}
        <div class="mb-dash__knoepfe">
          ${b.eigener ? '' : `<button type="button" class="btn btn-accent mb-btn-klein" data-f="freigeben" data-id="${b.id}">✓ ${ET.frei}</button>
          <button type="button" class="mb-link mb-link--rot" data-f="ablehnen" data-id="${b.id}">✕ ${ET.ab}</button>`}
          ${redaktion ? `<button type="button" class="mb-link" data-f="bearbeiten" data-id="${b.id}">${T.bearbeiten}</button>` : ''}
        </div>
      </article>`).join('')}</div>` : `<p class="mb-leer">${ET.keine}</p>`}`;
  ziel.querySelectorAll<HTMLButtonElement>('[data-f]').forEach((k) => k.addEventListener('click', async () => {
    const b = wartende.find((x) => x.id === Number(k.dataset.id));
    if (!b) return;
    if (k.dataset.f === 'bearbeiten') return beitragBearbeiten(b);
    let grund = '';
    if (k.dataset.f === 'ablehnen') {
      const g = window.prompt(ET.abFrage, '');
      if (g === null) return;
      grund = g;
    }
    k.disabled = true;
    const r = await api('beitrag_entscheiden', { id: String(b.id), version: String(b.version), was: k.dataset.f, grund });
    if (!r.success) meldung(r.message || T.fehler, 'fehler');
    else meldung(k.dataset.f === 'freigeben' ? ET.freiOk : ET.abOk);
    beitraegeLaden();
  }));
}

async function adminLaden(): Promise<void> {
  const p = $('[data-panel=admin]');
  if (!p.dataset.aufgebaut) {
    p.dataset.aufgebaut = '1';
    p.innerHTML = `
      <section class="mb-admin-teil"><h2>${T.aAnfragen}</h2><div id="mb-a-anfragen"></div></section>
      <section class="mb-admin-teil"><h2>${T.aWartend}</h2><div class="mb-grid" id="mb-a-wartend"></div></section>
      <section class="mb-admin-teil"><h2>${T.aGemeldet}</h2><div class="mb-grid" id="mb-a-gemeldet"></div></section>
      <section class="mb-admin-teil mb-karte">
        <h2>${T.aMitglieder}</h2><p class="mb-klein">${T.aMitgliederText} ${RT.rolleHinweis}</p>
        <form class="mb-form mb-form--reihe" id="mb-a-mitglied">
          <label class="mb-feld"><span>${T.email} *</span><input type="email" name="email" required></label>
          <label class="mb-feld"><span>${T.vorname} *</span><input type="text" name="vorname" required maxlength="80"></label>
          <label class="mb-feld"><span>${T.name} *</span><input type="text" name="name" required maxlength="80"></label>
          <label class="mb-feld"><span>${T.rolle}</span><select name="rolle"><option value="mitglied">${T.rolleMitglied}</option><option value="redaktion">${RT.redaktion}</option></select></label>
          <label class="mb-feld"><span>${T.mailSprache}</span><select name="mail_sprache"><option value="de">Deutsch</option><option value="en">English</option></select></label>
          <label class="mb-check"><input type="checkbox" name="begruessung" value="1" checked> ${T.begruessung}</label>
          <fieldset class="mb-feld mb-feld--breit"><legend>${ET.postf}</legend><div class="mb-gem-wahl">
            ${POSTFAECHER.map((x) => `<label class="mb-check"><input type="checkbox" name="postfaecher[]" value="${x}"> ${x.split('@')[0]}@</label>`).join('')}</div>
            <p class="mb-klein">${ET.postfText}</p></fieldset>
          <button type="submit" class="btn btn-accent">${T.freischalten}</button>
        </form>
        <div class="mb-tabelle-wrap"><table class="mb-tabelle" id="mb-a-mitglieder"></table></div>
      </section>
      <section class="mb-admin-teil mb-karte">
        <h2>${T.aIp}</h2><p class="mb-klein">${T.aIpText} <span id="mb-a-meine-ip"></span></p>
        <form class="mb-form mb-form--reihe" id="mb-a-ip">
          <label class="mb-feld"><span>${T.ip} *</span><input type="text" name="ip" required></label>
          <label class="mb-feld"><span>${T.umfang}</span><select name="umfang"><option value="einzeln">${T.einzeln}</option><option value="netz">${T.netzUmfang}</option></select></label>
          <label class="mb-feld"><span>${T.tage}</span><input type="number" name="tage" value="30" min="1" max="3650"></label>
          <label class="mb-feld"><span>${T.grund}</span><input type="text" name="grund" maxlength="300"></label>
          <button type="submit" class="btn btn-accent">${T.ipSperren}</button>
        </form>
        <div class="mb-tabelle-wrap"><table class="mb-tabelle" id="mb-a-sperren"></table></div>
        <p class="mb-klein" id="mb-a-hash"></p>
      </section>
      <section class="mb-admin-teil mb-karte">
        <h2>${T.aEinstellung}</h2>
        <label class="mb-check"><input type="checkbox" id="mb-a-mail"> ${T.mailVeroeffentlichung}</label>
      </section>
      <section class="mb-admin-teil mb-karte">
        <h2>${WT.aTitel}</h2>
        <label class="mb-check"><input type="checkbox" id="mb-a-wochenmail"> ${WT.aAktiv}</label>
        <p class="mb-klein">${WT.aAktivText}</p>
        <p class="mb-klein">${WT.aLetzte}: <span id="mb-a-wm-letzte">–</span></p>
        <button type="button" class="btn btn-accent mb-btn-klein" id="mb-a-wm-vorschau">${WT.aVorschau}</button>
        <h3 class="mb-admin-unter">${WT.aSchluessel}</h3>
        <p class="mb-klein" id="mb-a-schluessel-stand">–</p>
        <button type="button" class="mb-link" id="mb-a-schluessel-neu">${WT.aSchluesselNeu}</button>
        <div id="mb-a-schluessel-zeigen" hidden></div>
      </section>
      <section class="mb-admin-teil mb-karte">
        <h2>${T.aAudit}</h2><p class="mb-klein">${T.aAuditText}</p>
        <label class="mb-feld"><span>${T.auditFilter}</span><input type="search" id="mb-a-audit-filter"></label>
        <div class="mb-tabelle-wrap"><table class="mb-tabelle mb-tabelle--klein" id="mb-a-audit"></table></div>
      </section>`;
    $<HTMLFormElement>('#mb-a-mitglied').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.currentTarget as HTMLFormElement;
      const r = await api('admin_mitglied_speichern', new FormData(f));
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      f.reset();
      meldung(T.gespeichert);
      adminMitglieder();
    });
    $<HTMLFormElement>('#mb-a-ip').addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = e.currentTarget as HTMLFormElement;
      const r = await api('admin_ip_sperre_setzen', Object.fromEntries(new FormData(f)) as Record<string, string>);
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      f.reset();
      meldung(T.gespeichert);
      adminSperren();
    });
    $<HTMLInputElement>('#mb-a-wochenmail').addEventListener('change', async (e) => {
      const r = await api('admin_einstellung', { wochenmail_aktiv: (e.target as HTMLInputElement).checked ? '1' : '' });
      meldung(r.success ? T.gespeichert : r.message || T.fehler, r.success ? 'ok' : 'fehler');
    });
    $<HTMLButtonElement>('#mb-a-wm-vorschau').addEventListener('click', async (e) => {
      const btn = e.currentTarget as HTMLButtonElement;
      btn.disabled = true;
      const r = await api<{ status: string; beitraege: number }>('admin_wochenmail', {});
      btn.disabled = false;
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      meldung(r.status === 'nichts' ? WT.aVorschauLeer : WT.aVorschauOk(r.beitraege));
    });
    $<HTMLButtonElement>('#mb-a-schluessel-neu').addEventListener('click', async () => {
      if (!window.confirm(WT.aSchluesselWarn)) return;
      const r = await api<{ schluessel: string }>('admin_maschinenschluessel', {});
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      const ziel = $('#mb-a-schluessel-zeigen');
      ziel.hidden = false;
      ziel.innerHTML = `<p class="mb-hinweis">${WT.aSchluesselZeigen}</p>
        <pre class="mb-code">security add-generic-password -U -s fwvj_maschine -a it@ferienwohnungsverein-jungfrau.ch -w</pre>
        <pre class="mb-code mb-code--schluessel">${esc(r.schluessel)}</pre>`;
      $('#mb-a-schluessel-stand').textContent = WT.aSchluesselDa;
    });
    $<HTMLInputElement>('#mb-a-mail').addEventListener('change', async (e) => {
      const r = await api('admin_einstellung', { mail_bei_veroeffentlichung: (e.target as HTMLInputElement).checked ? '1' : '' });
      meldung(r.success ? T.gespeichert : r.message || T.fehler, r.success ? 'ok' : 'fehler');
    });
    let t = 0;
    $<HTMLInputElement>('#mb-a-audit-filter').addEventListener('input', () => {
      window.clearTimeout(t);
      t = window.setTimeout(adminAudit, 300);
    });
  }
  adminDokumente();
  adminBeitraegeListe();
  await Promise.all([adminAnfragen(), adminMitglieder(), adminSperren(), adminAudit()]);
}

/** Lädt einen Beitrag ins Formular der Redaktion. */
function beitragBearbeiten(b: Beitrag): void {
  const f = $<HTMLFormElement>('#mb-a-beitrag');
  const feld = (n: string) => f.elements.namedItem(n) as HTMLInputElement;
  feld('id').value = String(b.id);
  feld('art').value = b.art;
  feld('datum').value = b.datum;
  feld('autor').value = b.autor;
  feld('titel_de').value = b.titel_de;
  feld('titel_en').value = b.titel_en;
  (f.elements.namedItem('text_de') as HTMLTextAreaElement).value = b.text_de;
  (f.elements.namedItem('text_en') as HTMLTextAreaElement).value = b.text_en;
  feld('link').value = b.link;
  f.querySelectorAll<HTMLInputElement>('input[name=gemeinden]').forEach((c) => (c.checked = b.gemeinden.includes(c.value)));
  const liste = $('#mb-a-anh');
  liste.innerHTML = (b.anhaenge || []).map((a) => `<li>📎 ${esc(a.name)} <button type="button" class="mb-link mb-link--rot" data-anh="${a.id}">${T.anhangEntfernen}</button></li>`).join('');
  liste.querySelectorAll<HTMLButtonElement>('[data-anh]').forEach((x) => x.addEventListener('click', async () => {
    const r = await api('admin_anhang_loeschen', { beitrag_id: String(b.id), id: x.dataset.anh! });
    if (!r.success) return meldung(r.message || T.fehler, 'fehler');
    x.parentElement?.remove();
    beitraegeLaden();
  }));
  f.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function adminBeitraegeListe(): void {
  const t = $('#mb-a-beitraege');
  if (!t) return;
  t.innerHTML = beitraege.length
    ? `<tr><th>${T.datumF}</th><th>${T.art}</th><th>${T.titelDe}</th><th>EN</th><th></th></tr>` + beitraege.map((b) => `
      <tr><td class="mb-nowrap">${esc(b.datum)}</td><td>${artName(b.art)}</td><td>${esc(b.titel_de)}${b.anhaenge?.length ? ` 📎${b.anhaenge.length}` : ''}</td><td>${b.text_en ? '✓' : '–'}</td>
      <td class="mb-nowrap"><button type="button" class="mb-link" data-b-edit="${b.id}">${T.bearbeiten}</button> <button type="button" class="mb-link mb-link--rot" data-b-del="${b.id}">${T.loeschen}</button></td></tr>`).join('')
    : `<tr><td>${T.nochNichts}</td></tr>`;
  t.querySelectorAll<HTMLButtonElement>('[data-b-edit]').forEach((btn) => btn.addEventListener('click', () => {
    const b = beitraege.find((x) => x.id === Number(btn.dataset.bEdit));
    if (b) beitragBearbeiten(b);
  }));
  t.querySelectorAll<HTMLButtonElement>('[data-b-del]').forEach((btn) => btn.addEventListener('click', async () => {
    if (!window.confirm(T.bLoeschenFrage)) return;
    const r = await api('admin_beitrag_loeschen', { id: btn.dataset.bDel! });
    if (!r.success) return meldung(r.message || T.fehler, 'fehler');
    beitraegeLaden();
  }));
}

async function adminAnfragen(): Promise<void> {
  const r = await api<{ anfragen: Record<string, string | number>[] }>('admin_anfragen');
  if (!r.success) return;
  $('#mb-a-anfragen').innerHTML = r.anfragen.length
    ? r.anfragen.map((a) => `
      <div class="mb-karte mb-anfrage">
        <p><strong>${esc(`${a.vorname} ${a.name}`)}</strong> · ${esc(a.email)} <span class="mb-klein">· ${zeitpunkt(Number(a.zeit))}</span></p>
        ${a.angaben ? `<p class="mb-klein">${esc(a.angaben)}</p>` : ''}
        <div class="mb-doc__knoepfe">
          <button type="button" class="btn btn-accent mb-btn-klein" data-aktion="anfrage" data-was="annehmen" data-id="${a.id}">✓ ${T.akzeptieren}</button>
          <button type="button" class="mb-link mb-link--rot" data-aktion="anfrage" data-was="ablehnen" data-id="${a.id}">✕ ${T.ablehnen}</button>
          <label class="mb-check"><input type="checkbox" data-mail-fuer="${a.id}" checked> ${T.mitMail}</label>
        </div>
      </div>`).join('')
    : `<p class="mb-leer">${T.aKeine}</p>`;
}

function adminDokumente(): void {
  const wartend = doks.filter((d) => d.status === 'wartet');
  const gemeldet = doks.filter((d) => d.status === 'versteckt' || (d.status === 'sichtbar' && d.meldungen?.some((m) => !m.erledigt)));
  $('#mb-a-wartend').innerHTML = wartend.length ? wartend.map((d) => karte(d, true)).join('') : `<p class="mb-leer">${T.aKeine}</p>`;
  $('#mb-a-gemeldet').innerHTML = gemeldet.length ? gemeldet.map((d) => karte(d, true)).join('') : `<p class="mb-leer">${T.aKeine}</p>`;
}

async function adminMitglieder(): Promise<void> {
  const r = await api<{ mitglieder: Record<string, string | number | null>[]; mail_bei_veroeffentlichung: boolean;
    wochenmail_aktiv: boolean; maschinen_schluessel: boolean; letzte_wochenmail: number }>('admin_mitglieder');
  if (!r.success) return;
  $<HTMLInputElement>('#mb-a-mail').checked = r.mail_bei_veroeffentlichung;
  $<HTMLInputElement>('#mb-a-wochenmail').checked = r.wochenmail_aktiv;
  $('#mb-a-schluessel-stand').textContent = r.maschinen_schluessel ? WT.aSchluesselDa : WT.aSchluesselFehlt;
  $('#mb-a-wm-letzte').textContent = r.wochenmail_aktiv && r.letzte_wochenmail ? zeitpunkt(r.letzte_wochenmail) : WT.aNie;
  $('#mb-a-mitglieder').innerHTML = `<thead><tr><th>${T.name}</th><th>${T.email}</th><th>${T.rolle}</th><th>${T.uploads}</th><th>${T.letzteAnmeldung}</th><th></th></tr></thead><tbody>${r.mitglieder.map((m) => `
    <tr${m.status === 'gesperrt' ? ' class="mb-gesperrt"' : ''}>
      <td>${esc(`${m.vorname} ${m.name}`)}${m.status === 'gesperrt' ? ` <span class="mb-status mb-status--versteckt">${T.gesperrt}</span>` : ''}</td>
      <td>${esc(m.email)}</td>
      <td>${m.rolle === 'admin' ? T.rolleAdmin : Number(m.redaktion) === 1 ? RT.reiter : T.rolleMitglied}${m.postfaecher ? `<br><span class="mb-klein">${ET.postf}: ${esc(String(m.postfaecher).split(',').map((x) => `${x.split('@')[0]}@`).join(', '))}</span>` : ''}</td>
      <td>${esc(m.uploads)}</td>
      <td>${m.letzte_anmeldung ? zeitpunkt(Number(m.letzte_anmeldung)) : '–'}</td>
      <td class="mb-nowrap">
        <button type="button" class="mb-link" data-aktion="mitglied-bearbeiten" data-email="${esc(m.email)}" data-vorname="${esc(m.vorname)}" data-name="${esc(m.name)}" data-rolle="${Number(m.redaktion) === 1 ? 'redaktion' : 'mitglied'}" data-postfaecher="${esc(m.postfaecher)}">${T.bearbeiten}</button>
        ${Number(m.id) === ich?.id ? '' : `<button type="button" class="mb-link ${m.status === 'gesperrt' ? '' : 'mb-link--rot'}" data-aktion="mitglied-status" data-id="${m.id}" data-email="${esc(m.email)}" data-status="${m.status === 'gesperrt' ? 'aktiv' : 'gesperrt'}">${m.status === 'gesperrt' ? T.entsperren : T.sperren}</button>`}
      </td>
    </tr>`).join('')}</tbody>`;
}

async function adminSperren(): Promise<void> {
  const r = await api<{ sperren: Record<string, string | number>[]; hash_sperren: number; deine_ip: string }>('admin_ip_sperren');
  if (!r.success) return;
  $('#mb-a-meine-ip').textContent = `${T.deineIp}: ${r.deine_ip}`;
  $('#mb-a-hash').textContent = T.hashSperren(r.hash_sperren);
  $('#mb-a-sperren').innerHTML = r.sperren.length
    ? `<tbody>${r.sperren.map((s) => `<tr><td><code>${esc(s.netz)}</code></td><td>${T.bis} ${zeitpunkt(Number(s.bis))}</td><td>${esc(s.grund)}</td><td><button type="button" class="mb-link" data-aktion="ip-aufheben" data-id="${s.id}">${T.aufheben}</button></td></tr>`).join('')}</tbody>`
    : '';
}

async function adminAudit(): Promise<void> {
  const filter = $<HTMLInputElement>('#mb-a-audit-filter')?.value ?? '';
  const r = await api<{ eintraege: Record<string, string | number | null>[] }>('admin_audit', undefined, `&filter=${encodeURIComponent(filter)}`);
  if (!r.success) return;
  $('#mb-a-audit').innerHTML = `<thead><tr><th>${T.zeit}</th><th>${T.wer}</th><th>${T.aktion}</th><th>${T.dokument}</th><th>IP</th><th>${T.details}</th></tr></thead><tbody>${r.eintraege.map((a) => `
    <tr>
      <td class="mb-nowrap">${zeitpunkt(Number(a.zeit))}</td>
      <td>${esc(a.email)}</td>
      <td>${esc(a.aktion)}</td>
      <td>${esc(a.dokument_titel ?? (a.dokument_id ? '…' : ''))}</td>
      <td><button type="button" class="mb-link" data-aktion="ip-uebernehmen" data-ip="${esc(a.ip)}" title="${esc(a.user_agent)}">${esc(a.ip)}</button></td>
      <td>${esc(a.details)}</td>
    </tr>`).join('')}</tbody>`;
}

// ── Klicks (Ereignis-Delegation) ──

wurzel?.addEventListener('click', async (e) => {
  const el = (e.target as HTMLElement).closest<HTMLElement>('[data-aktion], [data-reiter]');
  if (!el) return;
  if (el.dataset.reiter) return reiterAus(el.dataset.reiter);
  const d = doks.find((x) => x.id === el.dataset.id);
  switch (el.dataset.aktion) {
    case 'abmelden':
      await api('abmelden', {});
      csrf = '';
      zeigeLogin();
      break;
    case 'filter-reset':
      filterSchreiben({ kat: '', spr: '', fmt: '', tag: '', autor: '', meine: false, q: '', sort: 'neu' });
      filterOptionen();
      listeZeigen();
      break;
    case 'bearbeiten':
      if (d) bearbeitenDialog(d);
      break;
    case 'ersetzen':
      if (d) ersetzenStarten(d);
      break;
    case 'ersetzen-abbrechen':
      uploadZuruecksetzen();
      reiterAus('vorlagen');
      break;
    case 'melden':
      if (d) meldenDialog(d);
      break;
    case 'loeschen':
      if (d && confirm(T.loeschenFrage(d.titel))) {
        const r = await api('loeschen', { id: d.id });
        if (!r.success) return meldung(r.message || T.fehler, 'fehler');
        meldung(T.geloescht);
        await listeLaden();
      }
      break;
    case 'admin': {
      if (!d) return;
      const was = el.dataset.was!;
      let sperrliste = '';
      if (was === 'loeschen' || was === 'ablehnen') {
        if (!confirm(T.loeschenFrage(d.titel))) return;
        sperrliste = confirm(T.sperrlisteFrage) ? '1' : '';
      }
      const r = await api('admin_dokument', { id: d.id, was, sperrliste });
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      meldung(T.gespeichert);
      await listeLaden();
      break;
    }
    case 'mitglied-bearbeiten': {
      const f = $<HTMLFormElement>('#mb-a-mitglied');
      (f.email as HTMLInputElement).value = el.dataset.email ?? '';
      (f.vorname as HTMLInputElement).value = el.dataset.vorname ?? '';
      (f.elements.namedItem('name') as HTMLInputElement).value = el.dataset.name ?? '';
      (f.rolle as HTMLSelectElement).value = el.dataset.rolle ?? 'mitglied';
      f.querySelectorAll<HTMLInputElement>('input[name="postfaecher[]"]').forEach((c) => (c.checked = (el.dataset.postfaecher ?? '').split(',').includes(c.value)));
      f.scrollIntoView({ behavior: 'smooth', block: 'center' });
      break;
    }
    case 'mitglied-status': {
      const sperren = el.dataset.status === 'gesperrt';
      if (sperren && !confirm(T.sperrenFrage(el.dataset.email ?? ''))) return;
      const zusatz = sperren ? confirm(T.uploadsAuchVerstecken) : confirm(T.uploadsEinblenden);
      const r = await api('admin_mitglied_status', {
        id: el.dataset.id, status: el.dataset.status,
        uploads_verstecken: sperren && zusatz ? '1' : '', uploads_einblenden: !sperren && zusatz ? '1' : '',
      });
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      meldung(T.gespeichert);
      await Promise.all([adminMitglieder(), listeLaden()]);
      break;
    }
    case 'ip-uebernehmen': {
      const f = $<HTMLFormElement>('#mb-a-ip');
      (f.ip as HTMLInputElement).value = el.dataset.ip ?? '';
      f.scrollIntoView({ behavior: 'smooth', block: 'center' });
      (f.grund as HTMLInputElement).focus();
      break;
    }
    case 'anfrage': {
      const mail = (wurzel.querySelector(`[data-mail-fuer="${el.dataset.id}"]`) as HTMLInputElement | null)?.checked ? '1' : '';
      const r = await api('admin_anfrage', { id: el.dataset.id, was: el.dataset.was, mail });
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      meldung(T.gespeichert);
      await Promise.all([adminAnfragen(), adminMitglieder()]);
      break;
    }
    case 'ip-aufheben': {
      const r = await api('admin_ip_sperre_aufheben', { id: el.dataset.id });
      if (!r.success) return meldung(r.message || T.fehler, 'fehler');
      adminSperren();
      break;
    }
  }
});

window.addEventListener('hashchange', () => {
  if (ich) reiterAus(location.hash.replace('#', ''));
  else if (!$('#mb-login').hidden) zeigeLogin(); // #zugang ↔ Anmeldung (auch Zurück-Taste)
});

if (wurzel) start();
