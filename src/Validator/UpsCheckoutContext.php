<?php

/**
 *  Copyright (c) 2025 Rhyme Digital, LLC.
 *
 *  @link			https://rhyme.digital
 *  @license		https://www.gnu.org/licenses/lgpl-3.0.txt LGPL
 */

declare(strict_types=1);

namespace Rhymedigital\IsotopeUpsShipping\Validator;

use Contao\Input;
use Isotope\Isotope;
use Isotope\Model\Address as IsoAddress;

/**
 * Answers the questions the checkout address validation needs: is UPS what the
 * customer is going to ship with, and does the given address step feed the UPS ship-to address?
 */
class UpsCheckoutContext
{
    public const STEP_BILLING = 'billingaddress';
    public const STEP_SHIPPING = 'shippingaddress';

    public function __construct(private UpsAddressValidator $validator)
    {
    }

    /**
     * Returns the selected UPS shipping method if the fields of the given
     * address step have to satisfy the UPS requirements, otherwise null.
     *
     * @return object|null
     */
    public function getApplicableShipping(string $step)
    {
        if (!\in_array($step, [self::STEP_BILLING, self::STEP_SHIPPING], true)) {
            return null;
        }

        $cart = Isotope::getCart();
        $shipping = $cart ? $cart->getShippingMethod() : null;

        if (!$this->validator->appliesTo($shipping)) {
            return null;
        }

        // The billing address only matters if it doubles as the shipping address
        if (self::STEP_BILLING === $step && !$this->billingAddressIsShipTo()) {
            return null;
        }

        return $shipping;
    }

    /**
     * The country the customer is entering/has entered for the given address step.
     */
    public function resolveCountry(string $step, ?IsoAddress $fallback = null): string
    {
        $country = Input::post($step . '_country');

        if (!\is_string($country) || '' === $country) {
            $cart = Isotope::getCart();
            $address = $fallback ?? ($cart ? (self::STEP_BILLING === $step ? $cart->getBillingAddress() : $cart->getShippingAddress()) : null);
            $country = (string) ($address->country ?? '');
        }

        return \strtoupper($country);
    }

    private function billingAddressIsShipTo(): bool
    {
        // Both address steps are on the same page, so look at what is being submitted right now
        $choice = Input::post(self::STEP_SHIPPING);

        if (null !== $choice) {
            return '-1' === (string) $choice;
        }

        $cart = Isotope::getCart();

        if (!$cart->requiresShippingAddress()) {
            return true;
        }

        $shipping = $cart->getShippingAddress();
        $billing = $cart->getBillingAddress();

        return null === $shipping || (null !== $billing && (int) $shipping->id === (int) $billing->id);
    }
}
