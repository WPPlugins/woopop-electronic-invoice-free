<?php

namespace WcElectronInvoice\Admin;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Resolve the disabled/tooltip state of an integration card in
 * inc/integrations.php from an ordered list of blocking reasons.
 *
 * Each card has several possible reasons to be unavailable (country not
 * eligible, channel conflict, wizard not completed, dependency on a parent
 * integration...). Before this class, disabled state and tooltip text were
 * computed separately per card, in the same boolean expression duplicated
 * across ~9 near-identical card blocks — the two could silently drift apart
 * (a reason shown in the tooltip without actually disabling the card, or
 * vice versa), which is exactly the bug this class exists to make
 * structurally impossible: one ordered list, one first-match wins, disabled
 * and tooltip always agree because they come from the same result.
 */
final class IntegrationCardState
{
    public bool $disabled;
    public ?string $tooltipHtml;

    private function __construct(bool $disabled, ?string $tooltipHtml)
    {
        $this->disabled    = $disabled;
        $this->tooltipHtml = $tooltipHtml;
    }

    /**
     * @param array<int, array{0: bool, 1: string}> $reasons Ordered
     *        [isBlocked, message] pairs, most permanent/important reason
     *        first (e.g. country ineligibility, which no amount of wizard
     *        completion fixes) down to the most transient (e.g. "activate
     *        this in your POP account first", which only makes sense once
     *        every earlier reason is already cleared). The first entry
     *        whose condition is true wins.
     *
     * @return self
     */
    public static function resolve(array $reasons): self
    {
        foreach ($reasons as [$isBlocked, $message]) {
            if ($isBlocked) {
                return new self(true, $message);
            }
        }

        return new self(false, null);
    }
}
