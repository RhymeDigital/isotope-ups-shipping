<?php

/**
 *  Copyright (c) 2025 Rhyme Digital, LLC.
 *
 *  @link			https://rhyme.digital
 *  @license		https://www.gnu.org/licenses/lgpl-3.0.txt LGPL
 */

declare(strict_types=1);

namespace Rhymedigital\IsotopeUpsShipping\Validator;

use Isotope\Model\Address as IsoAddress;
use RahulGodiyal\PhpUpsApiWrapper\Entity\Service;
use Rhymedigital\IsotopeUpsShipping\Interfaces\UPSShipping;

/**
 * Validates and normalizes the address data (postal code, phone) that the UPS
 * APIs are strict about but that Isotope itself does not constrain.
 *
 * Rules are only applied for UPS services that are offered in the U.S.A. and
 * Canada (see US_CANADA_SERVICES). Other shipping methods are never affected.
 */
class UpsAddressValidator
{
    /**
     * UPS service codes available for U.S.A. and Canada origin shipments.
     * Everything else in the service list (Mail Innovations, Access Point
     * Economy, Today services, etc.) is not covered by these rules.
     */
    public const US_CANADA_SERVICES = [
        Service::NEXT_DAY_AIR,
        Service::SECOND_DAY_AIR,
        Service::GROUND,
        Service::EXPRESS,
        Service::EXPEDITED,
        Service::UPS_STANDARD,
        Service::THREE_DAY_SELECT,
        Service::NEXT_DAY_AIR_SAVER,
        Service::UPS_NEXT_DAY_AIR_EARLY,
        Service::EXPRESS_PLUS,
        Service::SECOND_DAY_AIR_A_M,
        Service::UPS_SAVER,
    ];

    /**
     * UPS requires a phone number for these services.
     */
    private const PHONE_REQUIRED_SERVICES = [
        Service::UPS_NEXT_DAY_AIR_EARLY,
    ];

    private const PHONE_MIN_LENGTH = 10;
    private const PHONE_MAX_LENGTH = 15;

    /**
     * Whether the given shipping method is one of our UPS U.S.A./Canada services.
     *
     * @param mixed $shipping Isotope shipping model (or anything else, which is simply not applicable)
     */
    public function appliesTo($shipping): bool
    {
        return $shipping instanceof UPSShipping
            && \in_array((string) ($shipping->rhyme_ups_enabled_service ?? ''), self::US_CANADA_SERVICES, true);
    }

    /**
     * Whether UPS demands a phone number for the given shipping method.
     *
     * @param mixed $shipping
     */
    public function isPhoneRequired($shipping): bool
    {
        return $shipping instanceof UPSShipping
            && \in_array((string) ($shipping->rhyme_ups_enabled_service ?? ''), self::PHONE_REQUIRED_SERVICES, true);
    }

    /**
     * Validate an Isotope address against the UPS requirements.
     *
     * @param mixed $shipping The UPS shipping model the address is going to be rated/shipped with
     *
     * @return array<string, string> Error message per field name ('postal', 'phone'). Empty when valid.
     */
    public function getAddressErrors(IsoAddress $address, $shipping): array
    {
        if (!$this->appliesTo($shipping)) {
            return [];
        }

        $errors = [];

        if (null !== ($error = $this->getPostalError((string) $address->postal, (string) $address->country))) {
            $errors['postal'] = $error;
        }

        if (null !== ($error = $this->getPhoneError((string) $address->phone, $this->isPhoneRequired($shipping)))) {
            $errors['phone'] = $error;
        }

        return $errors;
    }

    /**
     * @return string|null Error message or null if the postal code is acceptable
     */
    public function getPostalError(string $postal, string $country): ?string
    {
        $postal = $this->normalizePostalCode($postal, $country);

        switch (\strtoupper($country)) {
            case 'US':
            case 'PR':
                // 5 or 9 digits
                return 1 === \preg_match('/^\d{5}(\d{4})?$/', $postal) ? null : $this->message('upsPostalUs');

            case 'CA':
                // A1A1A1
                return 1 === \preg_match('/^[A-Z]\d[A-Z]\d[A-Z]\d$/', $postal) ? null : $this->message('upsPostalCa');
        }

        // No known format for other destinations
        return null;
    }

    /**
     * @return string|null Error message or null if the phone number is acceptable
     */
    public function getPhoneError(string $phone, bool $required = false): ?string
    {
        $phone = $this->normalizePhone($phone);

        if ('' === $phone) {
            return $required ? $this->message('upsPhoneRequired') : null;
        }

        return \strlen($phone) >= self::PHONE_MIN_LENGTH ? null : $this->message('upsPhone');
    }

    /**
     * Format a postal code the way the UPS APIs expect it: no separators,
     * digits only for U.S.A., uppercase A1A1A1 for Canada.
     */
    public function normalizePostalCode(string $postal, string $country): string
    {
        switch (\strtoupper($country)) {
            case 'US':
            case 'PR':
                return \substr((string) \preg_replace('/\D/', '', $postal), 0, 9);

            case 'CA':
                return \strtoupper(\substr((string) \preg_replace('/[^0-9A-Za-z]/', '', $postal), 0, 6));
        }

        return \substr(\trim(\html_entity_decode($postal)), 0, 9);
    }

    /**
     * UPS only accepts alphanumeric characters in the phone number (max. 15).
     */
    public function normalizePhone(string $phone): string
    {
        return \substr((string) \preg_replace('/[^0-9A-Za-z]/', '', \html_entity_decode($phone)), 0, self::PHONE_MAX_LENGTH);
    }

    private function message(string $key): string
    {
        return (string) ($GLOBALS['TL_LANG']['ERR'][$key] ?? $key);
    }
}
