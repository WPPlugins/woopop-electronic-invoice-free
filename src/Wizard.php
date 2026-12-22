<?php
/**
 * Wizard.php
 *
 * @since      1.0.0
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 POP
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

namespace WcElectronInvoice;

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Cache\CacheTransient;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Wizard
 */
class Wizard
{
    /**
     * randomCode
     *
     * @param int $length
     *
     * @return int|string
     */
    public static function randomCode(int $length = 16)
    {
        $string = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789$*#@!';

        try {
            $cod      = '';
            $maxIndex = strlen($string) - 1;

            for ($i = 0; $i < $length; $i++) {
                $cod .= $string[random_int(0, $maxIndex)];
            }
        } catch (\Exception $e) {
            $cod = time();
        }

        return $cod;
    }

    /**
     * Load
     *
     * @return void
     */
    public function load()
    {
        // Include wizard template
        add_action('wc_el_inv-after_settings_form', [$this, 'template']);

        // Native in-plugin wizard (Fase 4): inline OTP + account setup, replacing the
        // external popup for first-time connection. updateConfig() remains in use for
        // refreshing an already-connected account.
        add_action('wp_ajax_pop_native_wizard_request_otp', [$this, 'nativeWizardRequestOtp']);
        add_action('wp_ajax_pop_native_wizard_verify_otp', [$this, 'nativeWizardVerifyOtp']);
        add_action('wp_ajax_pop_native_wizard_get_schema', [$this, 'nativeWizardGetSchema']);
        add_action('wp_ajax_pop_native_wizard_save_step', [$this, 'nativeWizardSaveStep']);
        add_action('wp_ajax_pop_native_wizard_finalize', [$this, 'nativeWizardFinalize']);
    }

    /**
     * Wizard template
     *
     * @return void
     */
    public function template()
    {
        if ('wizard' === \WcElectronInvoice\Admin\AdminRoute::tab()) {
            require_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wizard.php');
        }
    }

    /**
     * Get user Level
     *
     * @return false|mixed|void
     */
    public static function popGetUserLevel($update = false)
    {
        $current_time = time();
        $cachedLevel  = get_option('pop_user_level');
        $expiration   = get_option('pop_user_level_expiration', 0);

        /**
         * @since 6.0.0
         * Having the user id, means the wizard has been completed.
         *
         * Some time in the future we can get rid of the user id and just check for a license_key.
         * This is just a temporary solution to avoid breaking changes, since the license_key was there even before 6.0.0.
         */
        $uid = (int)get_option('pop_account_user_id', false);
        if (! $uid) {
            // If the user id is not set, we can't get the user level, they have to complete the wizard first.
            return $cachedLevel;
        }

        $licenseKey = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key');
        if (! $licenseKey) {
            // If the license key is not set, we can't get the user level, they have to complete the wizard first.
            return $cachedLevel;
        }

        if (! $update && $cachedLevel && $expiration > time()) {
            // we have a cached level and it's not expired, also the refresh is not forced.
            return $cachedLevel;
        }

        // If the expiration date is no older than one month (30 days), the cached level is returned.
        $one_month_ago = $current_time - (30 * DAY_IN_SECONDS);
        if (! $update && $cachedLevel && $expiration >= $one_month_ago) {
            return $cachedLevel;
        }

        // make the remote request
        $userLevelResponse = wp_remote_post(WC_EL_INV_POP_API_URL . 'user-level', [
            'timeout' => 3,
            'body'    => wp_json_encode([
                'plugin_version' => WC_EL_INV_VERSION,
                'license_key'    => $licenseKey,
            ]),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key'    => $licenseKey,
            ],
        ]);

        // handle errors
        if (is_wp_error($userLevelResponse)) {
            $error_message = $userLevelResponse->get_error_message();
            \WcElectronInvoice\Functions\log('/user-level API error: ' . $error_message);

            return $cachedLevel;
        }

        // handle bad response
        $responseCode = wp_remote_retrieve_response_code($userLevelResponse);
        if (404 === $responseCode) {
            return $cachedLevel;
        }

        // fetch the body
        $body = wp_remote_retrieve_body($userLevelResponse);
        $data = json_decode($body, true);

        // handle wrong or empty data
        if (empty($data['user_level'])) {
            return $cachedLevel;
        }

        // update the options
        update_option('pop_user_level', $data['user_level'], false);
        update_option('pop_user_level_expiration', time() + DAY_IN_SECONDS, false);

        return $data['user_level'];
    }

    /**
     * isUserLevelGte
     *
     * @param $level
     * @param $compare
     *
     * @return bool
     */
    public static function isUserLevelGte($level, $compare)
    {
        $levels = ['free', 'basic', 'growth', 'pro', 'enterprise'];

        $levelIndex   = array_search($level, $levels);
        $compareIndex = array_search($compare, $levels);

        return $levelIndex >= $compareIndex;
    }

    /**
     * setLicense
     *
     * @param $license_key
     *
     * @return void
     */
    public function setLicense($license_key)
    {
        // Store license
        $options['wc_el_inv-settings-license_key'] = $license_key;
        $options['wc_el_inv-settings-key']         = $license_key;
        update_option('wc_el_inv_options', $options);

        // Store secret api key
        $secretApiKey = base64_encode(md5($license_key . site_url()));
        $secretApiKey = str_replace('=', '0', $secretApiKey);
        update_option('wc_el_inv-secret-api-key', $secretApiKey);
    }

    /**
     * updateConfig
     *
     * @param $licenseKey
     *
     * @return object
     */
    public function updateConfig($licenseKey = null): object
    {
        if (! $licenseKey) {
            $licenseKey = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key');
        }
        $response = wp_remote_post(WC_EL_INV_API_DOMAIN . '/wp-json/wp-pop/v1/wizard-config-get', [
            'timeout' => 15,
            'body'    => wp_json_encode([
                'license_key' => $licenseKey,
                'pv'          => esc_attr(WC_EL_INV_VERSION),
            ]),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key'    => $licenseKey,
            ],
        ]);

        $update     = false;
        $licenseKeyFromConfig = null;

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            \WcElectronInvoice\Functions\log('method updateConfig: configurations API error: ' . $error_message);
        } else {
            $responseCode = wp_remote_retrieve_response_code($response);
            $body         = wp_remote_retrieve_body($response);
            $data         = json_decode($body, true);

            if (200 === (int)$responseCode) {
                if (! empty($data['user_data']) && true === $data['user_data']['success']) {
                    if (! empty($data['user_data']['configurations'])) {
                        // Only the outcome: the answer holds the license key and the integration settings.
                        $configKeys = is_array($data['user_data']['configurations']) ? array_keys($data['user_data']['configurations']) : [];
                        \WcElectronInvoice\Functions\log(sprintf(
                            'method updateConfig: config update, %d configuration(s): %s',
                            count($configKeys),
                            implode(', ', array_map('strval', $configKeys))
                        ));
                        $licenseKeyFromConfig = $data['user_data']['license_key'];
                        // Only the options the wizard may write, with a valid value (see WizardConfiguration), and only
                        // for a user who may change the plugin's settings: the answer is never stored as it arrives.
                        if (is_array($data['user_data']['configurations']) && current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                            \WcElectronInvoice\WizardConfiguration::store($data['user_data']['configurations']);
                            $update = true;
                        }

                        // Activate the integration inside the plugin the first time after the
                        // wizard only if it has been activated in the account. See the
                        // matching comment in config() above for why this syncs the value
                        // directly instead of gating on get_option(...) === false.
                        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                            \WcElectronInvoice\OtherChannels::activateAfterWizard(false);
                        }
                    }

                    // Fetch and store user level
                    \WcElectronInvoice\Wizard::popGetUserLevel(true);
                    // Update allowed addon
                    Plugin::allowedAddon(true);

                    // Delete cached files
                    do_action('wc_el_inv-delete_cached_legal_file');
                }
            } else {
                \WcElectronInvoice\Functions\log('method updateConfig: response error code ' . $responseCode);
            }
        }

        return (object)array(
            'response'    => $response,
            'license_key' => $licenseKeyFromConfig,
            'update'      => $update,
        );
    }

    /**
     * Send the JSON error of a native wizard AJAX request that failed its nonce or capability check.
     *
     * Each handler checks the nonce itself (check_ajax_referer) and the capability, then calls this.
     *
     * @param int $status 401 for a missing or invalid nonce, 403 for a missing capability.
     *
     * @return void
     */
    private function nativeWizardDeny(int $status): void
    {
        wp_send_json_error([
            'message' => 401 === $status
                ? esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)
                : esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN),
        ], $status);
    }

    /**
     * Proxy an onboarding/v1 request to pop-api.
     *
     * @param string      $path   Relative path under WC_EL_INV_ONBOARDING_API_URL.
     * @param array       $body   Request body (POST) or query args (GET).
     * @param string      $method 'POST' or 'GET'.
     * @param string|null $token  Onboarding bearer token, sent as X-Onboarding-Token.
     *
     * @return array{code: int, data: array}
     */
    private function callOnboardingApi(string $path, array $body = [], string $method = 'POST', ?string $token = null): array
    {
        $url = WC_EL_INV_ONBOARDING_API_URL . ltrim($path, '/');

        $headers = ['Content-Type' => 'application/json'];
        if ($token) {
            $headers['X-Onboarding-Token'] = $token;
        }

        $args = [
            'timeout' => 15,
            'method'  => $method,
            'headers' => $headers,
        ];

        if ('GET' === $method) {
            if (! empty($body)) {
                $url = add_query_arg($body, $url);
            }
        } else {
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            \WcElectronInvoice\Functions\log('Native wizard onboarding API error (' . $path . '): ' . $response->get_error_message());

            return [
                'code' => 0,
                'data' => ['success' => false, 'message' => $response->get_error_message()],
            ];
        }

        $code = (int)wp_remote_retrieve_response_code($response);
        $data = json_decode((string)wp_remote_retrieve_body($response), true);

        return [
            'code' => $code,
            'data' => is_array($data) ? $data : ['success' => false, 'message' => 'invalid_response'],
        ];
    }

    /**
     * AJAX: request an OTP code for the given email.
     *
     * @return void
     */
    public function nativeWizardRequestOtp(): void
    {
        if (! check_ajax_referer('pop_native_wizard_nonce', 'security', false)) {
            $this->nativeWizardDeny(401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            $this->nativeWizardDeny(403);

            return;
        }

        $email = isset( $_POST['email'] ) && is_scalar( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $lang  = ( isset( $_POST['lang'] ) && is_scalar( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '' ) ?: null;

        if (! is_email($email)) {
            wp_send_json_error(['message' => esc_html__('Please enter a valid email address.', WC_EL_INV_TEXTDOMAIN)], 400);

            return;
        }

        $result = $this->callOnboardingApi('request-otp', array_filter([
            'email'       => $email,
            'lang'        => $lang,
            // Which POP plugin the account is created from, so accounts can be told apart per product.
            'plugin_slug' => defined('WC_EL_INV_PLUGIN_SLUG') ? (string)WC_EL_INV_PLUGIN_SLUG : '',
        ]));

        if ($result['code'] < 200 || $result['code'] >= 300) {
            wp_send_json_error([
                'message' => $result['data']['message'] ?? esc_html__('Could not send the verification code. Please try again.', WC_EL_INV_TEXTDOMAIN),
            ], $result['code'] ?: 502);

            return;
        }

        wp_send_json_success($result['data']['data'] ?? []);
    }

    /**
     * AJAX: verify the OTP code and obtain a short-lived onboarding token.
     *
     * @return void
     */
    public function nativeWizardVerifyOtp(): void
    {
        if (! check_ajax_referer('pop_native_wizard_nonce', 'security', false)) {
            $this->nativeWizardDeny(401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            $this->nativeWizardDeny(403);

            return;
        }

        $email = isset( $_POST['email'] ) && is_scalar( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $otp   = isset( $_POST['otp'] ) && is_scalar( $_POST['otp'] ) ? sanitize_text_field( wp_unslash( $_POST['otp'] ) ) : '';

        if (! is_email($email) || '' === $otp) {
            wp_send_json_error(['message' => esc_html__('Please enter the verification code.', WC_EL_INV_TEXTDOMAIN)], 400);

            return;
        }

        $result = $this->callOnboardingApi('verify-otp', [
            'email'    => $email,
            'otp'      => $otp,
            'platform' => 'wordpress',
            'site_id'  => site_url(),
        ]);

        if ($result['code'] < 200 || $result['code'] >= 300) {
            wp_send_json_error([
                'message' => $result['data']['message'] ?? esc_html__('Invalid or expired code. Please try again.', WC_EL_INV_TEXTDOMAIN),
            ], $result['code'] ?: 401);

            return;
        }

        // Keep, on this site, the account the code was verified for, bound to the onboarding token it came
        // with: the finalize step saves the account data only when the credentials belong to that same
        // account (#497). verify-otp is a POST, so its answer is never one served from a cache.
        $verified = is_array($result['data']['data'] ?? null) ? $result['data']['data'] : [];
        $this->rememberVerifiedAccount($verified['onboarding_token'] ?? '', $verified['user_id'] ?? 0);

        wp_send_json_success($result['data']['data'] ?? []);
    }

    /**
     * Name of the cached account id verified with the OTP code for an onboarding token.
     *
     * The token itself is never stored: only its hash, together with the WordPress user that runs the wizard.
     *
     * @param string $token The onboarding token.
     *
     * @return string
     */
    private function verifiedAccountCacheName(string $token): string
    {
        return 'native_wizard_otp_user_' . get_current_user_id() . '_' . hash('sha256', $token);
    }

    /**
     * Remember the POP account id that verify-otp returned for an onboarding token.
     *
     * @param mixed $token  The onboarding token from the verify-otp answer.
     * @param mixed $userId The account id from the verify-otp answer.
     *
     * @return void
     */
    private function rememberVerifiedAccount($token, $userId): void
    {
        $token  = is_scalar($token) ? (string)$token : '';
        $userId = is_numeric($userId) ? (int)$userId : 0;

        if ('' === $token || $userId <= 0) {
            return;
        }

        // Longer than the 30-minute life of the onboarding token: the finalize step cannot outlive it.
        (new CacheTransient())->set($userId, $this->verifiedAccountCacheName($token), HOUR_IN_SECONDS);
    }

    /**
     * The POP account id verified with the OTP code for an onboarding token, 0 when there is none.
     *
     * @param string $token The onboarding token.
     *
     * @return int
     */
    private function verifiedAccount(string $token): int
    {
        $userId = (new CacheTransient())->get($this->verifiedAccountCacheName($token));

        return is_numeric($userId) ? (int)$userId : 0;
    }

    /**
     * Forget the account id verified for an onboarding token.
     *
     * @param string $token The onboarding token.
     *
     * @return void
     */
    private function forgetVerifiedAccount(string $token): void
    {
        (new CacheTransient())->delete($this->verifiedAccountCacheName($token));
    }

    /**
     * Stop the finalize step because the account cannot be confirmed as the one verified with the OTP code.
     *
     * Nothing is saved: the site owner verifies the email again.
     *
     * @param string $token The onboarding token.
     *
     * @return void
     */
    private function nativeWizardAccountMismatch(string $token): void
    {
        $this->forgetVerifiedAccount($token);

        \WcElectronInvoice\Functions\log('Native wizard finalize stopped: the account could not be matched to the one verified with the code.');

        wp_send_json_error([
            'message' => esc_html__('We could not confirm that this POP account is the one you verified. Nothing has been saved: please reload the page and verify your email again.', WC_EL_INV_TEXTDOMAIN),
        ], 409);
    }

    /**
     * AJAX: fetch the dynamic account-setup schema (required fields, lookups) for the
     * current onboarding token.
     *
     * @return void
     */
    public function nativeWizardGetSchema(): void
    {
        if (! check_ajax_referer('pop_native_wizard_nonce', 'security', false)) {
            $this->nativeWizardDeny(401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            $this->nativeWizardDeny(403);

            return;
        }

        $token = isset( $_POST['onboarding_token'] ) && is_scalar( $_POST['onboarding_token'] ) ? sanitize_text_field( wp_unslash( $_POST['onboarding_token'] ) ) : '';
        if ('' === $token) {
            wp_send_json_error(['message' => esc_html__('Your session has expired. Please start over.', WC_EL_INV_TEXTDOMAIN)], 401);

            return;
        }

        $result = $this->callOnboardingApi('account-setup', [], 'GET', $token);

        if ($result['code'] < 200 || $result['code'] >= 300) {
            wp_send_json_error([
                'message' => $result['data']['message'] ?? esc_html__('Could not load the setup form. Please try again.', WC_EL_INV_TEXTDOMAIN),
            ], $result['code'] ?: 401);

            return;
        }

        $schema = $result['data']['data'] ?? [];

        // Pre-fill from fiscal data the user may have already entered locally (Fase 1/2:
        // generation works before an account is connected). Only fills gaps -- an account
        // that already has server-side configurations (e.g. re-running the wizard) keeps
        // those values untouched.
        $schema['configurations'] = $this->localConfigurationDefaults() + (is_array($schema['configurations'] ?? null) ? $schema['configurations'] : []);

        wp_send_json_success($schema);
    }

    /**
     * Locally-known fiscal field values, keyed the same way as the onboarding schema's
     * `configurations`/`required_fields` (same wc_el_inv-{key} option naming already used
     * everywhere else in the plugin). Used to pre-fill the native wizard's company-details
     * step instead of asking the user to retype data already entered in the General tab.
     *
     * @return array<string, mixed>
     */
    private function localConfigurationDefaults(): array
    {
        $keys = [
            'general_store_country',
            'general_store_your_name',
            'general_store_your_surname',
            'general_store_company_name',
            'general_store_vat_number',
            'general_store_tax_regime',
            'general_store_phone',
            'province_business_register_office',
            'rea_registration_number',
            'liquidation_status',
            'general_store_vat_number_transmitter',
            'general_store_phone_transmitter',
            'general_store_email_transmitter',
        ];

        $defaults = [];
        foreach ($keys as $key) {
            $value = get_option("wc_el_inv-{$key}", '');
            if ('' !== $value && false !== $value) {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }

    /**
     * AJAX: save one batch of account-setup fields for the current onboarding token.
     *
     * @return void
     */
    public function nativeWizardSaveStep(): void
    {
        if (! check_ajax_referer('pop_native_wizard_nonce', 'security', false)) {
            $this->nativeWizardDeny(401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            $this->nativeWizardDeny(403);

            return;
        }

        $token = isset( $_POST['onboarding_token'] ) && is_scalar( $_POST['onboarding_token'] ) ? sanitize_text_field( wp_unslash( $_POST['onboarding_token'] ) ) : '';
        if ('' === $token) {
            wp_send_json_error(['message' => esc_html__('Your session has expired. Please start over.', WC_EL_INV_TEXTDOMAIN)], 401);

            return;
        }

        $fields = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) : [];
        $fields = is_array($fields) ? $fields : [];

        // A channel-vertical build (e.g. the Belgium/PEPPOL package) locks the shop
        // country in the General tab via registerTargetCountryLock(), but that filter
        // only protects the local wc_el_inv-general_store_country option - it never
        // touches what this endpoint forwards to the remote account-setup API. Without
        // this, a client that changes the wizard's own (unrestricted) country field
        // before saving would register the POP account itself under a different
        // country, silently bypassing the lock where it matters most.
        $lockedCountry = \WcElectronInvoice\Functions\targetLockedCountry();
        if ('' !== $lockedCountry) {
            $fields['general_store_country'] = $lockedCountry;
        }

        $environment = ( isset( $_POST['environment'] ) && is_scalar( $_POST['environment'] ) ? sanitize_key( wp_unslash( $_POST['environment'] ) ) : '' ) ?: 'live';

        $result = $this->callOnboardingApi('account-setup', $fields + ['environment' => $environment], 'POST', $token);

        if ($result['code'] < 200 || $result['code'] >= 300) {
            wp_send_json_error([
                'message' => $result['data']['message'] ?? esc_html__('Could not save this step. Please check the fields and try again.', WC_EL_INV_TEXTDOMAIN),
                'errors'  => $result['data']['errors'] ?? null,
            ], $result['code'] ?: 422);

            return;
        }

        // The account-setup POST response nests the state snapshot one level deeper than
        // the GET variant (nativeWizardGetSchema()) does: {message, state, ..., data: {...}}
        // instead of {...} directly. Flatten it here so JS always gets the same shape
        // (wizard_completed/required_fields/lookup/... at the top level) from either call.
        $saveResponse = $result['data']['data'] ?? [];
        $schema        = is_array($saveResponse['data'] ?? null) ? $saveResponse['data'] : $saveResponse;

        wp_send_json_success($schema + [
            'message' => $saveResponse['message'] ?? '',
        ]);
    }

    /**
     * Mirror onboarding/v1's per-environment activation state of the native channels into the
     * local wc_el_inv-* options the rest of the plugin already reads (Integrations.php and the
     * per-channel API clients). See the call site in
     * nativeWizardFinalize() for why this cannot be derived from account-setup's flat
     * `configurations` object.
     *
     * @param array<string,mixed> $integrationState
     *
     * @return void
     */
    private function syncIntegrationStateOptions(array $integrationState): void
    {
        $environments = is_array($integrationState['environments'] ?? null) ? $integrationState['environments'] : [];

        // The channels this package does not target (SdI, KSeF) mirror their own state.
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            \WcElectronInvoice\OtherChannels::syncIntegrationState($environments, $integrationState);
        }

        foreach (['live' => '', 'sandbox' => '_sandbox'] as $environment => $suffix) {
            $peppol = is_array($environments[$environment]['peppol'] ?? null) ? $environments[$environment]['peppol'] : [];
            update_option("wc_el_inv-active_peppol_integration{$suffix}", ! empty($peppol['enabled']) ? 'active' : '');
        }
    }

    /**
     * AJAX: once the wizard is complete, retrieve the account's license_key and store the
     * connection locally -- same fields/pattern as updateConfig() above.
     *
     * @return void
     */
    public function nativeWizardFinalize(): void
    {
        if (! check_ajax_referer('pop_native_wizard_nonce', 'security', false)) {
            $this->nativeWizardDeny(401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            $this->nativeWizardDeny(403);

            return;
        }

        $token = isset( $_POST['onboarding_token'] ) && is_scalar( $_POST['onboarding_token'] ) ? sanitize_text_field( wp_unslash( $_POST['onboarding_token'] ) ) : '';
        if ('' === $token) {
            wp_send_json_error(['message' => esc_html__('Your session has expired. Please start over.', WC_EL_INV_TEXTDOMAIN)], 401);

            return;
        }

        // The account verified with the OTP code for this token (#497): without it nothing is read or saved.
        $verifiedUserId = $this->verifiedAccount($token);
        if ($verifiedUserId <= 0) {
            $this->nativeWizardAccountMismatch($token);

            return;
        }

        // Fetch the authoritative final state from the server rather than trusting a
        // client-submitted payload: both the details and the (optional) channels step
        // already saved incrementally via nativeWizardSaveStep(), so this is just reading
        // back what is already persisted account-side, not a new write.
        $schemaResult   = $this->callOnboardingApi('account-setup', [], 'GET', $token);
        $configurations = is_array($schemaResult['data']['data']['configurations'] ?? null)
            ? $schemaResult['data']['data']['configurations']
            : [];
        $integrationState = is_array($schemaResult['data']['data']['integration_state'] ?? null)
            ? $schemaResult['data']['data']['integration_state']
            : [];

        $credentialsResult = $this->callOnboardingApi('credentials', [], 'GET', $token);

        if ($credentialsResult['code'] < 200 || $credentialsResult['code'] >= 300) {
            wp_send_json_error([
                'message' => $credentialsResult['data']['message'] ?? esc_html__('Could not finish connecting your account. Please try again.', WC_EL_INV_TEXTDOMAIN),
            ], $credentialsResult['code'] ?: 500);

            return;
        }

        $userId     = (int)($credentialsResult['data']['data']['user_id'] ?? 0);
        $licenseKey = (string)($credentialsResult['data']['data']['license_key'] ?? '');

        // Before anything is written: the credentials (and the account details read above with the same
        // token) must belong to the account verified with the OTP code. A GET answer served from a cache
        // of the hosting could carry the data of another account (getpopapi/pop-cloud-api#214).
        if ($userId <= 0 || $userId !== $verifiedUserId) {
            $this->nativeWizardAccountMismatch($token);

            return;
        }

        if ('' === $licenseKey) {
            wp_send_json_error(['message' => esc_html__('Could not finish connecting your account. Please try again.', WC_EL_INV_TEXTDOMAIN)], 500);

            return;
        }

        // Only the options the wizard may write, with a valid value (see WizardConfiguration).
        \WcElectronInvoice\WizardConfiguration::store($configurations);

        // account-setup represents San Marino directly as general_store_country = 'SM',
        // not via the legacy general_store_sm_country flag the rest of the plugin (e.g.
        // sanMarinoSupport()) may still read directly. Keep that legacy option in sync so
        // it isn't silently left unset for merchants onboarded through this flow.
        if ('SM' === (string)($configurations['general_store_country'] ?? '')) {
            update_option('wc_el_inv-general_store_sm_country', 'yes');
        }

        // account-setup's flat `configurations` only ever reflects the "live" SDI/PEPPOL
        // state (OnboardingWizardSchemaService::getConfiguration() hardcodes 'live' when
        // reading those fields back), so a channel activated with environment: sandbox
        // never appears there at all and the loop above silently skips it. `integration_state`
        // is correctly split by environment, so use it as the source of truth for these
        // local option pairs instead.
        $this->syncIntegrationStateOptions($integrationState);

        // Activate the integration inside the plugin the first time after the wizard,
        // only if it has been activated account-side -- same pattern as
        // updateConfig() above. Without this, the Integrations tab keeps
        // showing the channel as inactive even though the account side is already
        // active, because Integrations::getChannelsStatus() requires both this local
        // addon flag and the account-side flag written by the loop above. Syncs the
        // value directly rather than gating on get_option(...) === false: that check
        // only detects a missing option, not a falsy one, so it silently stops
        // re-activating this flag for any account that had already been disconnected
        // once (disconnect explicitly sets it to "0", it does not delete it).
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            \WcElectronInvoice\OtherChannels::activateAfterWizard(true);
        }
        if (\WcElectronInvoice\Integrations::isPeppolIntegrationActive()) {
            update_option('wc_el_inv-addon-peppol-via-pop', 1);
        }

        update_option('pop_account_user_id', $userId);
        $this->setLicense($licenseKey);
        $this->forgetVerifiedAccount($token);

        self::popGetUserLevel(true);
        Plugin::allowedAddon(true);

        do_action('wc_el_inv-delete_cached_legal_file');

        // Optional, unchecked by default: the site owner's own choice on the wizard's last step.
        if (class_exists(UsageConsent::class)) {
            $usageConsent = isset( $_POST['usage_consent'] ) && is_scalar( $_POST['usage_consent'] ) ? sanitize_text_field( wp_unslash( $_POST['usage_consent'] ) ) : '';
            if ('1' === $usageConsent || '0' === $usageConsent) {
                UsageConsent::set('1' === $usageConsent);
            }
        }

        wp_send_json_success([
            'message'      => esc_html__('Account connected successfully.', WC_EL_INV_TEXTDOMAIN),
            'redirect_url' => \WcElectronInvoice\Admin\AdminRoute::url('general'),
        ]);
    }
}
