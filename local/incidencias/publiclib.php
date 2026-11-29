<?php
/**
 * Comunica+ local Moodle plugin component.
 *
 * @package    local_incidencias
 * @copyright  2026 Comunica+
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
defined('MOODLE_INTERNAL') || die();

/**
 * Return a non-reversible source key for public abuse controls.
 *
 * Moodle's configured remote-address helper is used so trusted proxy settings,
 * when present, are handled centrally. Raw addresses are never cached.
 *
 * @return string
 */
function local_incidencias_public_source_key(): string {
    global $CFG;

    $remote = function_exists('getremoteaddr')
        ? getremoteaddr('0.0.0.0')
        : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $salt = $CFG->passwordsaltmain ?? ($CFG->siteidentifier ?? $CFG->wwwroot);

    return hash('sha256', $salt . '|local_incidencias|' . $remote);
}

/**
 * Read a bounded integer setting from the environment.
 *
 * @param string $name Environment variable name.
 * @param int $default Default value.
 * @param int $minimum Minimum accepted value.
 * @param int $maximum Maximum accepted value.
 * @return int
 */
function local_incidencias_public_env_int(string $name, int $default, int $minimum, int $maximum): int {
    $value = getenv($name);
    if ($value === false || !preg_match('/\A\d+\z/', $value)) {
        return $default;
    }

    return min($maximum, max($minimum, (int)$value));
}

/**
 * Apply a fixed-window per-source and global rate limit.
 *
 * @param string $endpoint Public endpoint identifier.
 * @param int $persourcelimit Maximum requests from one source in the window.
 * @param int $globallimit Maximum requests across all sources in the window.
 * @param int $window Window length in seconds.
 * @return bool True when the request is allowed.
 */
function local_incidencias_public_rate_limit(
    string $endpoint,
    int $persourcelimit,
    int $globallimit,
    int $window
): bool {
    $cache = cache::make('local_incidencias', 'public_rate_limit');
    $bucket = (int)floor(time() / max(1, $window));
    $sourcekey = 's_' . $endpoint . '_' . local_incidencias_public_source_key() . '_' . $bucket;
    $globalkey = 'g_' . $endpoint . '_' . $bucket;
    $sourcecount = (int)$cache->get($sourcekey);
    $globalcount = (int)$cache->get($globalkey);

    if ($sourcecount >= $persourcelimit || $globalcount >= $globallimit) {
        return false;
    }

    $cache->set($sourcekey, $sourcecount + 1);
    $cache->set($globalkey, $globalcount + 1);
    return true;
}

/**
 * Return whether an equivalent public submission was seen recently.
 *
 * @param string $endpoint Public endpoint identifier.
 * @param array $payload Normalised request values.
 * @return bool
 */
function local_incidencias_public_is_replay(string $endpoint, array $payload): bool {
    $cache = cache::make('local_incidencias', 'public_replay_guard');
    $fingerprint = hash('sha256', local_incidencias_public_source_key() . '|' . $endpoint . '|' . json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ));
    $key = 'r_' . $endpoint . '_' . $fingerprint;

    if ($cache->has($key)) {
        return true;
    }

    $cache->set($key, true);
    return false;
}

/**
 * Return the configured legacy speech service URL.
 *
 * The active public dictation flow uses browser SpeechRecognition and does not
 * call this helper. It remains for the legacy speech.php endpoint only.
 *
 * @return string Empty when speech-to-text is disabled or not configured.
 * @deprecated Since 2026112814. Retained for legacy speech.php compatibility.
 */
function local_incidencias_speech_service_url(): string {
    $enabled = (bool)get_config('local_incidencias', 'speechenabled');
    $url = trim((string)get_config('local_incidencias', 'speechserviceurl'));
    if (!$enabled || $url === '') {
        return '';
    }

    $parsed = filter_var($url, FILTER_VALIDATE_URL);
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if ($parsed === false || !in_array($scheme, ['http', 'https'], true)) {
        return '';
    }

    return rtrim($url, '/');
}
