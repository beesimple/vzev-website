<?php
// Contact form handler for vzev.be: validates the request and sends it by mail.
// Replaces the former third-party form service so no form data leaves our server.

declare(strict_types=1);

const KONTAKT_TO = 'contact@vzev.be';
const KONTAKT_FROM = 'contact@vzev.be';
const KONTAKT_SIZES = ['1–3 Messpunkte', '4–10 Messpunkte', 'mehr als 10 Messpunkte'];
const KONTAKT_MIN_SECONDS = 3;      // faster submissions are bots
const KONTAKT_MAX_PER_HOUR = 5;     // per IP
const KONTAKT_CONFIRM_PER_HOUR = 1; // confirmation mails per recipient address
const KONTAKT_MAX_NAME = 100;
const KONTAKT_MAX_MESSAGE = 5000;
// Enquiries are also handed to the admin portal (admin.vzev.be) as files outside the webroot.
// Both sites run under the same system user; the portal picks the files up and deletes them.
const KONTAKT_LEADS_INBOX = __DIR__ . '/../private/leads/inbox';

function kontaktRedirect(string $query): never
{
    header('Location: /?' . $query . '#kontakt', true, 303);
    exit;
}

function kontaktField(string $name, int $maxLength): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return mb_substr(trim($value), 0, $maxLength);
}

// Single-line fields must not contain line breaks (mail header safety, clean output).
function kontaktSingleLine(string $value): string
{
    return preg_replace('/[\r\n\t]+/', ' ', $value) ?? '';
}

// Returns false if this key (IP or mail address, stored as hash only) had too many hits in the last hour.
// Fails open when the temp directory is not writable, so a hosting quirk never blocks real requests.
function kontaktRateLimitOk(string $key, int $maxPerHour): bool
{
    $file = sys_get_temp_dir() . '/vzev-kontakt-' . hash('sha256', 'vzev-kontakt|' . $key) . '.json';
    $now = time();
    $hits = [];
    if (is_readable($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        if (is_array($decoded)) {
            $hits = array_filter($decoded, fn($t) => is_int($t) && $t > $now - 3600);
        }
    }
    if (count($hits) >= $maxPerHour) {
        return false;
    }
    $hits[] = $now;
    @file_put_contents($file, json_encode(array_values($hits)), LOCK_EX);
    return true;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /#kontakt', true, 303);
    exit;
}

// Honeypot: invisible for people, bots fill it. Pretend success so bots learn nothing.
if (kontaktField('website', 200) !== '') {
    kontaktRedirect('danke=1');
}

// Time trap: the page sets the load time via JavaScript; without JavaScript the field stays empty.
$loadedAt = (int) ($_POST['t'] ?? 0);
if ($loadedAt > 0 && (int) floor(microtime(true) * 1000) - $loadedAt < KONTAKT_MIN_SECONDS * 1000) {
    kontaktRedirect('danke=1');
}

$vorname = kontaktSingleLine(kontaktField('vorname', KONTAKT_MAX_NAME));
$nachname = kontaktSingleLine(kontaktField('nachname', KONTAKT_MAX_NAME));
$email = kontaktField('email', 254);
$telefon = kontaktSingleLine(kontaktField('telefon', 40));
$groesse = kontaktField('groesse', 50);
$nachricht = kontaktField('nachricht', KONTAKT_MAX_MESSAGE);

$telefonOk = $telefon === '' || preg_match('/^[0-9+()\/ .-]{6,30}$/', $telefon) === 1;
if ($vorname === '' || $nachname === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || !$telefonOk) {
    kontaktRedirect('fehler=eingabe');
}
if (!in_array($groesse, KONTAKT_SIZES, true)) {
    $groesse = 'keine Angabe';
}

if (!kontaktRateLimitOk($_SERVER['REMOTE_ADDR'] ?? 'unknown', KONTAKT_MAX_PER_HOUR)) {
    kontaktRedirect('fehler=limit');
}

$body = "Neue Anfrage über das Kontaktformular auf vzev.be\n\n"
    . "Name:       {$vorname} {$nachname}\n"
    . "E-Mail:     {$email}\n"
    . "Telefon:    " . ($telefon !== '' ? $telefon : '(keine Angabe)') . "\n"
    . "ZEV-Grösse: {$groesse}\n\n"
    . "Nachricht:\n" . ($nachricht !== '' ? $nachricht : '(keine)') . "\n";

$subject = mb_encode_mimeheader('Neue Anfrage von vzev.be: ' . $vorname . ' ' . $nachname, 'UTF-8');
$headers = [
    'From' => 'vZEV Portal Website <' . KONTAKT_FROM . '>',
    'Reply-To' => $email,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    'Content-Transfer-Encoding' => '8bit',
];

if (getenv('KONTAKT_DRY_RUN') === '1') {
    // Local testing only: log instead of sending.
    error_log("KONTAKT_DRY_RUN\nSubject: {$subject}\n{$body}");
    $sent = true;
} else {
    $sent = mail(KONTAKT_TO, $subject, $body, $headers, '-f' . KONTAKT_FROM);
}

/**
 * Hand the enquiry to the admin portal. Never fails the request: the mail is the primary channel.
 * The file name has a timestamp and random part; the portal only accepts this pattern.
 */
function kontaktStoreLead(array $lead): void
{
    $dir = KONTAKT_LEADS_INBOX;
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
        error_log('kontakt.php: leads inbox not writable');
        return;
    }
    $file = $dir . '/' . date('Ymd-His') . '_' . bin2hex(random_bytes(8)) . '.json';
    $json = json_encode($lead, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $old = umask(0077);
    $ok = $json !== false && @file_put_contents($file, $json, LOCK_EX) !== false;
    umask($old);
    if (!$ok) error_log('kontakt.php: could not store lead');
}

/**
 * Confirm the enquiry to the sender. Never fails the request.
 * The address is unverified, so the text contains nothing the sender typed (not even the name):
 * otherwise the form could be used to send foreign text or links to third parties.
 */
function kontaktConfirm(string $email): void
{
    if (!kontaktRateLimitOk('mail|' . mb_strtolower($email), KONTAKT_CONFIRM_PER_HOUR)) {
        return;
    }
    $subject = mb_encode_mimeheader('Deine Anfrage beim vZEV Portal', 'UTF-8');
    $body = "Guten Tag\n\n"
        . "Danke für deine Anfrage. Sie ist bei uns eingegangen.\n"
        . "Wir melden uns innerhalb von 2 Arbeitstagen bei dir.\n\n"
        . "Möchtest du etwas ergänzen? Antworte einfach auf diese E-Mail.\n\n"
        . "Falls du uns nicht geschrieben hast, kannst du diese E-Mail ignorieren.\n\n"
        . "Freundliche Grüsse\n"
        . "vZEV Portal\n\n"
        . "beesimple GmbH\n"
        . "Beethovenstrasse 19, 3073 Gümligen\n"
        . "https://vzev.be\n";
    $headers = [
        'From' => 'vZEV Portal <' . KONTAKT_FROM . '>',
        'Reply-To' => KONTAKT_TO,
        'Auto-Submitted' => 'auto-replied',
        'X-Auto-Response-Suppress' => 'All',
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => '8bit',
    ];
    if (getenv('KONTAKT_DRY_RUN') === '1') {
        error_log("KONTAKT_DRY_RUN confirmation to {$email}\nSubject: {$subject}\n{$body}");
        return;
    }
    if (!mail($email, $subject, $body, $headers, '-f' . KONTAKT_FROM)) {
        error_log('kontakt.php: could not send confirmation');
    }
}

if ($sent) {
    kontaktConfirm($email);
    kontaktStoreLead([
        'vorname' => $vorname,
        'nachname' => $nachname,
        'email' => $email,
        'telefon' => $telefon,
        'groesse' => $groesse,
        'nachricht' => $nachricht,
        'received_at' => date('c'),
    ]);
}

kontaktRedirect($sent ? 'danke=1' : 'fehler=versand');
