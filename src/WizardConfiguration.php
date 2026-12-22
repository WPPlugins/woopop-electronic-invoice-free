<?php
/**
 * The configuration the POP account sends back to the plugin (wizard-config-get and the account-setup of the
 * native wizard) and the options it may write.
 *
 * Nothing the account answers is stored as it arrives: an option is written only when its key is in the allowlist
 * below AND its value passes the check of its type (country code, e-mail, switch, one of a fixed list, text of a
 * limited length). Any other key, and any value that fails, is skipped and never written; only the name of a
 * skipped key is logged, never its value.
 *
 * The allowlist has one place to extend: a new field the account may send is added to rules() (or to the rules of
 * the component that owns it) with its type, so it is a deliberate decision and not the side effect of a new key.
 *
 * @package WcElectronInvoice
 */

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit;
}

class WizardConfiguration
{
    /**
     * Prefix of every option the wizard writes.
     */
    const OPTION_PREFIX = 'wc_el_inv-';

    /**
     * Suffix of the sandbox copy of the options that exist per environment.
     */
    const SANDBOX_SUFFIX = '_sandbox';

    /**
     * The options the wizard may write: key (without the prefix) => rule.
     *
     * A rule is an array with a `type` (country, email, switch, text, enum, pattern) and, per type, `max` (text
     * length), `values` (enum) or `pattern` (pattern). `environments` => true allows the same rule on the key with
     * the sandbox suffix.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function rules(): array
    {
        $text = static function (int $max): array {
            return ['type' => 'text', 'max' => $max];
        };

        $rules = [
            'general_store_country'                => ['type' => 'country'],
            'general_store_sm_country'             => $text(8),
            'general_store_your_name'              => $text(100),
            'general_store_your_surname'           => $text(100),
            'general_store_company_name'           => $text(255),
            'general_store_vat_number'             => $text(40),
            'general_store_tax_regime'             => $text(20),
            'general_store_phone'                  => $text(40),
            'general_store_email'                  => ['type' => 'email'],
            'general_store_vat_number_transmitter' => $text(40),
            'general_store_phone_transmitter'      => $text(40),
            'general_store_email_transmitter'      => ['type' => 'email'],
            'province_business_register_office'    => $text(10),
            'rea_registration_number'              => $text(40),
            'liquidation_status'                   => $text(40),
            'company_technical_email'              => ['type' => 'email'],
            'company_accounting_email'             => ['type' => 'email'],
            'company_operate'                      => ['type' => 'enum', 'values' => ['Production', 'Services', 'Trade', 'Other']],
            'company_employees'                    => ['type' => 'enum', 'values' => ["1\u{2013}10", "11\u{2013}50", "51\u{2013}250", 'More than 250']],
            'company_main_market'                  => ['type' => 'enum', 'values' => ['Local', 'Regional', 'National', 'International']],
            'pop_disclaimer'                       => $text(16),
            'pop_newsletter'                       => $text(16),

            // Peppol, the channel of this plugin: the switch, the identifier registered on the network and the
            // legal entity of the account, per environment.
            'active_peppol_integration'            => ['type' => 'switch', 'environments' => true],
            'peppol_identifier_scheme'             => ['type' => 'pattern', 'pattern' => '/^[A-Za-z0-9:_\-]{1,40}$/', 'environments' => true],
            'peppol_endpoint_identifier_value'     => ['type' => 'pattern', 'pattern' => '/^[A-Za-z0-9:._\-]{1,100}$/', 'environments' => true],
            'peppol_legal_entity_uuid'             => ['type' => 'pattern', 'pattern' => '/^[A-Za-z0-9\-]{1,64}$/', 'environments' => true],
            'peppol_le_address'                    => $text(255) + ['environments' => true],
            'peppol_le_city'                       => $text(100) + ['environments' => true],
            'peppol_le_zipcode'                    => $text(20) + ['environments' => true],
        ];

        // The options of the components a package may leave out, added only where they ship.
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $rules += OtherChannels::wizardConfigurationRules();
        }

        if (\WcElectronInvoice\Functions\packageShips('germany-bundle')) {
            $rules += GermanyBundle::wizardConfigurationRules();
        }

        return $rules;
    }

    /**
     * The rule of a key, or null when the wizard may not write it.
     *
     * @param string $key Key without the prefix, as the account sends it.
     *
     * @return array<string,mixed>|null
     */
    public static function ruleFor(string $key): ?array
    {
        if (! preg_match('/^[a-z0-9_]+$/', $key)) {
            return null;
        }

        $rules = self::rules();
        if (isset($rules[$key]) && is_array($rules[$key])) {
            return $rules[$key];
        }

        // The sandbox copy of an option that exists per environment.
        $suffixLength = strlen(self::SANDBOX_SUFFIX);
        if (strlen($key) > $suffixLength && self::SANDBOX_SUFFIX === substr($key, -$suffixLength)) {
            $base = substr($key, 0, -$suffixLength);
            if (isset($rules[$base]) && is_array($rules[$base]) && ! empty($rules[$base]['environments'])) {
                return $rules[$base];
            }
        }

        return null;
    }

    /**
     * The value to store for a key, or null when the key is not allowed or the value does not pass its check.
     * An empty value is a valid answer (the account has nothing for that field) and is stored as an empty string.
     *
     * @param string $key   Key without the prefix.
     * @param mixed  $value Value as the account sent it.
     *
     * @return string|null
     */
    public static function normalize(string $key, $value): ?string
    {
        $rule = self::ruleFor($key);
        if (null === $rule || (null !== $value && ! is_scalar($value))) {
            return null;
        }

        // An option the account has nothing for (null) is cleared, like an empty answer.
        if (null === $value) {
            return '';
        }

        $value = is_bool($value) ? ($value ? '1' : '') : trim((string)$value);
        if ('' === $value) {
            return '';
        }

        switch ($rule['type'] ?? '') {
            case 'country':
                return preg_match('/^[A-Za-z]{2}$/', $value) ? strtoupper($value) : null;

            case 'email':
                $email = sanitize_email($value);

                return '' !== $email && is_email($email) ? $email : null;

            case 'switch':
                return 'active' === $value ? 'active' : null;

            case 'enum':
                return in_array($value, (array)($rule['values'] ?? []), true) ? $value : null;

            case 'pattern':
                return isset($rule['pattern']) && 1 === preg_match((string)$rule['pattern'], $value) ? $value : null;

            case 'text':
                $clean  = sanitize_text_field($value);
                $max    = (int)($rule['max'] ?? 255);
                $length = function_exists('mb_strlen') ? mb_strlen($clean) : strlen($clean);

                return '' !== $clean && $length <= $max ? $clean : null;
        }

        return null;
    }

    /**
     * Write the options of a configuration the account sent: only the allowed keys with a valid value.
     *
     * @param array $configurations Key (without the prefix) => value, as the account sent it.
     *
     * @return array{stored:string[],skipped:string[]} The keys written and the keys skipped (names only).
     */
    public static function store(array $configurations): array
    {
        $stored  = [];
        $skipped = [];

        foreach ($configurations as $key => $value) {
            $key        = is_string($key) ? $key : '';
            $normalized = self::normalize($key, $value);

            if (null === $normalized) {
                $skipped[] = preg_replace('/[^a-z0-9_]/i', '', $key) ?: '(invalid)';
                continue;
            }

            update_option(self::OPTION_PREFIX . $key, $normalized);
            $stored[] = $key;
        }

        if ($skipped) {
            \WcElectronInvoice\Functions\log(sprintf(
                'WizardConfiguration: %d configuration(s) not stored (key not allowed or value not valid): %s',
                count($skipped),
                implode(', ', $skipped)
            ));
        }

        return ['stored' => $stored, 'skipped' => $skipped];
    }
}
