<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_studentemail;

/**
 * One-time activation (unlock) of Student Email Manager for this site.
 *
 * A Moodle Marketplace purchase includes the activation: LMS Labs matches the site
 * address given at checkout to this site and charges nothing. Without one, the
 * activation costs the LMS Labs credit price read live from lms-labs.com.
 *
 * Nothing is ever bought on a page load. Checking access is free. Credits are only
 * spent when a site administrator confirms the price on the Activation page, and the
 * price is read again just before the request: if it changed, nothing is sent.
 *
 * Requests (all from PHP; the API key is never logged, stored with the state or sent
 * to the browser):
 *   POST https://lms-labs.com/api/plugin-unlock/verify  free access check
 *   GET  https://lms-labs.com/api/plugins/versions      live price
 *   POST https://lms-labs.com/api/plugin-unlock         activation, after confirmation
 *
 * @package    local_studentemail
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unlock_verifier {
    /** @var string Plugin id at LMS Labs. */
    const PLUGIN_ID = 'studentemail';
    /** @var string Frankenstyle component. */
    const COMPONENT = 'local_studentemail';
    /** @var string LMS Labs host. */
    const BASE = 'https://lms-labs.com';
    /** @var string Free access check. */
    const VERIFY = '/api/plugin-unlock/verify';
    /** @var string Activation (may spend credits). */
    const UNLOCK = '/api/plugin-unlock';
    /** @var string Release catalogue with the live price. */
    const CATALOGUE = '/api/plugins/versions';
    /** @var string Config flag set once the site is unlocked. */
    const PERM_KEY = 'unlocked_permanently';
    /** @var int Seconds between automatic free checks while locked. */
    const RECHECK = 3600;

    /** @var callable|null Test seam: fn(string $method, string $url, ?array $body): array [status, body]. */
    public static $transport = null;

    /**
     * Whether the plugin is activated on this site. Makes no request.
     *
     * @return bool
     */
    public static function is_unlocked(): bool {
        return get_config(self::COMPONENT, self::PERM_KEY) === '1';
    }

    /**
     * Whether the plugin may be used now: activated, or LMS Labs could not be reached.
     *
     * While locked, a free access check runs at most once an hour (it never spends
     * credits). If LMS Labs cannot be reached the plugin stays usable, so an outage
     * never stops a site that has paid; nothing is stored as unlocked in that case.
     *
     * @return bool
     */
    public static function can_use(): bool {
        if (self::is_unlocked()) {
            return true;
        }
        $state = self::state();
        if (empty($state['checkedat']) || $state['checkedat'] < time() - self::RECHECK) {
            $state = self::check_access();
        }
        return $state['status'] === 'unlocked' || $state['status'] === 'unknown';
    }

    /**
     * Last stored access state.
     *
     * @return array status (notchecked, locked, unlocked, unknown), credits, unlimited, checkedat, error
     */
    public static function state(): array {
        $state = json_decode((string)get_config(self::COMPONENT, 'unlockstate'), true);
        return is_array($state) && !empty($state['status']) ? $state : ['status' => 'notchecked'];
    }

    /**
     * Free access check. Never spends credits.
     *
     * @return array the new state
     */
    public static function check_access(): array {
        $creds = self::get_credentials();
        if (!$creds) {
            return self::save(['status' => 'locked', 'error' => 'nocredentials']);
        }
        [$status, $data] = self::request('POST', self::VERIFY, [
            'pluginId' => self::PLUGIN_ID,
            'pluginComponent' => self::COMPONENT,
            'siteId' => $creds['siteid'],
            'apiKey' => $creds['apikey'],
        ]);
        if ($status === 0 || $status === 408 || $status >= 500) {
            // LMS Labs could not be reached: keep the plugin usable, store nothing as unlocked.
            return self::save(['status' => 'unknown', 'error' => $status ? 'http' . $status : 'network']);
        }
        if ($status !== 200 || !is_array($data)) {
            // Refused (for example invalid credentials): locked.
            return self::save(['status' => 'locked', 'error' => 'http' . $status]);
        }
        $state = ['status' => !empty($data['unlocked']) ? 'unlocked' : 'locked'] + self::balance($data);
        if ($state['status'] === 'unlocked') {
            set_config(self::PERM_KEY, '1', self::COMPONENT);
        }
        return self::save($state);
    }

    /**
     * The live activation price, read from the LMS Labs release catalogue.
     *
     * @return int|null credits, or null when LMS Labs did not confirm a price
     */
    public static function live_price(): ?int {
        [$status, $data] = self::request('GET', self::CATALOGUE, null);
        if ($status !== 200 || !is_array($data)) {
            return null;
        }
        $entries = isset($data['plugins']) && is_array($data['plugins']) ? $data['plugins'] : $data;
        foreach ($entries as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $component = $entry['component'] ?? $entry['frankenstyle'] ?? (is_string($key) ? $key : '');
            if ($component !== self::COMPONENT) {
                continue;
            }
            $credits = $entry['creditsRequired'] ?? $entry['credits'] ?? null;
            return is_numeric($credits) && (int)$credits >= 0 ? (int)$credits : null;
        }
        return null;
    }

    /**
     * Activates the plugin after an administrator confirmed the price.
     *
     * The price is read again first; if it differs from the confirmed price, nothing is
     * sent. A recognised Moodle Marketplace purchase is activated without a charge.
     *
     * @param int $confirmedcredits The price the administrator saw and confirmed.
     * @return array outcome (unlocked, purchase, already, insufficient, changed, ambiguous, refused, unknown,
     *               nocredentials), credits, message
     */
    public static function unlock(int $confirmedcredits): array {
        $creds = self::get_credentials();
        if (!$creds) {
            return ['outcome' => 'nocredentials'];
        }
        $price = self::live_price();
        if ($price === null || $price !== $confirmedcredits) {
            return ['outcome' => 'changed', 'credits' => $price];
        }
        [$status, $data] = self::request('POST', self::UNLOCK, [
            'pluginId' => self::PLUGIN_ID,
            'pluginComponent' => self::COMPONENT,
            'siteId' => $creds['siteid'],
            'apiKey' => $creds['apikey'],
            'expectedCredits' => $confirmedcredits,
        ]);
        $data = is_array($data) ? $data : [];
        $message = clean_param(strip_tags((string)($data['message'] ?? $data['error'] ?? '')), PARAM_TEXT);
        $code = clean_param((string)($data['code'] ?? $data['errorCode'] ?? ''), PARAM_ALPHANUMEXT);

        if ($status === 200 && !empty($data['success'])) {
            set_config(self::PERM_KEY, '1', self::COMPONENT);
            self::save(['status' => 'unlocked'] + self::balance($data));
            $consumed = isset($data['creditsConsumed']) ? (int)$data['creditsConsumed'] : null;
            $source = strtolower((string)($data['entitlementSource'] ?? ''));
            if (!empty($data['alreadyUnlocked'])) {
                return ['outcome' => 'already'];
            }
            if ($consumed === 0 && in_array($source, ['marketplace', 'purchase'], true)) {
                return ['outcome' => 'purchase'];
            }
            return ['outcome' => 'unlocked', 'credits' => $consumed];
        }
        if ($status === 0 || $status >= 500 || $status === 408) {
            return ['outcome' => 'unknown', 'message' => $status ? 'HTTP ' . $status : ''];
        }
        if ($status === 402 || $code === 'insufficient_credits') {
            return ['outcome' => 'insufficient', 'message' => $message];
        }
        if ($code === 'stale_credit_price') {
            return ['outcome' => 'changed', 'credits' => isset($data['creditsRequired']) ? (int)$data['creditsRequired'] : null];
        }
        if ($code === 'marketplace_entitlement_ambiguous') {
            return ['outcome' => 'ambiguous', 'message' => $message];
        }
        return ['outcome' => 'refused', 'message' => trim($code . ' ' . $message)];
    }

    /**
     * Reads the credit balance of a reply.
     *
     * @param array $data
     * @return array credits (int or null), unlimited (bool)
     */
    protected static function balance(array $data): array {
        $credits = null;
        foreach (['remainingCredits', 'currentCredits', 'credits'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '') {
                $credits = $data[$field];
                break;
            }
        }
        $unlimited = (is_string($credits) && strtolower($credits) === 'unlimited')
            || (is_numeric($credits) && (int)$credits === -1);
        return ['credits' => (!$unlimited && is_numeric($credits)) ? (int)$credits : null, 'unlimited' => $unlimited];
    }

    /**
     * Saves the access state.
     *
     * @param array $state
     * @return array
     */
    protected static function save(array $state): array {
        $state += ['credits' => null, 'unlimited' => false, 'error' => ''];
        $state['checkedat'] = time();
        set_config('unlockstate', json_encode($state), self::COMPONENT);
        return $state;
    }

    /**
     * Sends a request to LMS Labs. Redirects are not followed.
     *
     * @param string $method GET or POST
     * @param string $path
     * @param array|null $body JSON body (may hold the API key: never logged)
     * @return array [HTTP status (0 = no response), decoded JSON or null]
     */
    protected static function request(string $method, string $path, ?array $body): array {
        global $CFG;
        $url = self::BASE . $path;
        if (self::$transport) {
            [$status, $raw] = (self::$transport)($method, $url, $body);
        } else {
            require_once($CFG->libdir . '/filelib.php');
            $curl = new \curl(['ignoresecurity' => false]);
            $options = ['CURLOPT_TIMEOUT' => 15, 'CURLOPT_CONNECTTIMEOUT' => 5, 'CURLOPT_FOLLOWLOCATION' => false];
            $curl->setHeader(['Accept: application/json']);
            if ($method === 'POST') {
                $curl->setHeader(['Content-Type: application/json']);
                $raw = $curl->post($url, json_encode($body), $options);
            } else {
                $raw = $curl->get($url, [], $options);
            }
            $status = $curl->get_errno() ? 0 : (int)($curl->get_info()['http_code'] ?? 0);
        }
        $data = json_decode((string)$raw, true);
        return [(int)$status, is_array($data) ? $data : null];
    }

    /**
     * Whether a Site ID and API key are set (here or in LMS Labs Central Config).
     *
     * @return bool
     */
    public static function has_credentials(): bool {
        return self::get_credentials() !== null;
    }

    /**
     * The credential pair: LMS Labs Central Config first, else this plugin's settings.
     *
     * @return array|null siteid, apikey
     */
    protected static function get_credentials(): ?array {
        $siteid = '';
        $apikey = '';
        if (class_exists('\\local_aiconfig\\config')) {
            $siteid = (string)\local_aiconfig\config::get_site_id();
            $apikey = (string)\local_aiconfig\config::get_api_key();
        }
        if ($siteid === '' || $apikey === '') {
            $siteid = (string)get_config(self::COMPONENT, 'siteid');
            $apikey = (string)get_config(self::COMPONENT, 'apikey');
        }
        return ($siteid !== '' && $apikey !== '') ? ['siteid' => $siteid, 'apikey' => $apikey] : null;
    }

    /**
     * Shows the "not activated" notice with a link to the Activation page.
     */
    public static function show_unlock_notice(): void {
        $url = (new \moodle_url('/local/studentemail/unlock.php'))->out(false);
        \core\notification::warning(get_string('unlock_required', 'local_studentemail', $url));
    }

    /**
     * Whether the plugin may be used; shows the notice when it may not.
     *
     * @return bool
     */
    public static function check_and_notify(): bool {
        // Demo mode never reaches a real mail server, so it needs no activation
        // and makes no calls to lms-labs.com.
        if (\local_studentemail\local\demo_server::is_enabled()) {
            return true;
        }
        if (self::can_use()) {
            return true;
        }
        self::show_unlock_notice();
        return false;
    }
}
