<?php

declare(strict_types=1);

namespace NowPost\ClickCollect\Helper;

use libphonenumber\PhoneNumberUtil;
use libphonenumber\PhoneNumberFormat;
use Psr\Log\LoggerInterface;

class PhoneNormalizer
{
    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * Constructor.
     *
     * @param LoggerInterface $logger
     */
    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
    }

    /**
     * Normalizes a phone number to E.164 format.
     *
     * @param string $input  The phone number to format.
     * @param string $region The ISO 3166-1 alpha-2 region code (e.g. 'NG').
     * @return string|null E.164 formatted string or null if invalid/parsing failed.
     */
    public function toE164(string $input, string $region = 'NG'): ?string
    {
        $this->logger->debug("PhoneNormalizer: Attempting to normalize phone '{$input}' for region '{$region}'.");
        try {
            $util = PhoneNumberUtil::getInstance();
            $this->logger->debug("PhoneNormalizer: PhoneNumberUtil instance obtained.");

            try {
                $number = $util->parse($input, $region);
                $this->logger->debug("PhoneNormalizer: Parsed number. Raw input: '{$input}', Region: '{$region}'");
            } catch (\libphonenumber\NumberParseException $e) {
                $this->logger->debug("PhoneNormalizer Error: NumberParseException during parsing for '{$input}', region '{$region}': " . $e->getMessage());
                return null;
            }

            // If libphonenumber parsed it and deems it valid
            if ($number && $util->isValidNumber($number)) {
                $this->logger->debug("PhoneNormalizer: Parsed and validated number. Raw input: '{$input}', Region: '{$region}'");
                return $util->format($number, PhoneNumberFormat::E164);
            }

            // If libphonenumber validation failed, but the original input string started with '+'
            // We will leniently return the cleaned input, assuming the user intended E.164.
            // This is for cases where libphonenumber might be overly strict for certain valid-looking numbers.
            if (str_starts_with($input, '+')) {
                // Clean the input to ensure it's purely '+<digits>'
                $cleaned_e164_input = '+' . preg_replace('/[^0-9]/', '', substr($input, 1));
                // Perform a basic E.164 length check (min 3, max 15 digits after '+')
                if (preg_match('/^\+\d{3,15}$/', $cleaned_e164_input)) {
                    $this->logger->debug("PhoneNormalizer: Input '{$input}' failed libphonenumber validation, but starts with '+' and matches E.164 pattern. Returning cleaned input: '{$cleaned_e164_input}'");
                    return $cleaned_e164_input;
                }
            }

            // Fallback for numbers not starting with '+' or that didn't pass lenient E.164 check.
            // In these cases, libphonenumber couldn't validate, so return null.
            $this->logger->debug("PhoneNormalizer: All normalization attempts failed for '{$input}', region '{$region}'. Returning null.");
            return null;
        } catch (\Throwable $e) {
            $this->logger->debug("PhoneNormalizer Fatal Error: An unexpected error occurred while normalizing phone '{$input}' for region '{$region}': " . $e->getMessage());
            return null;
        }
    }
}
