<?php

/**
 *  Copyright (c) 2025 Rhyme Digital, LLC.
 *
 *  @link			https://rhyme.digital
 *  @license		https://www.gnu.org/licenses/lgpl-3.0.txt LGPL
 */

declare(strict_types=1);

namespace Rhymedigital\IsotopeUpsShipping\EventListener\Hooks\ModifyAddressFields;

use Isotope\Model\Address as IsoAddress;
use Isotope\ServiceAnnotation\IsotopeHook;
use Rhymedigital\IsotopeUpsShipping\Validator\UpsAddressValidator;
use Rhymedigital\IsotopeUpsShipping\Validator\UpsCheckoutContext;

/**
 * Adds postal code and phone number validation to the checkout address fields
 * when the customer has selected a UPS U.S.A./Canada shipping method.
 *
 * The validation is attached as a save_callback so a failure is reported on
 * the field itself (the checkout step stays on the address form) instead of
 * sending the customer to the checkout failure step.
 *
 * @IsotopeHook("modifyAddressFields")
 */
class AddUpsAddressValidation
{
    public function __construct(
        private UpsAddressValidator $validator,
        private UpsCheckoutContext $context
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     *
     * @return array<string, array<string, mixed>>
     */
    public function __invoke(array $fields, ?IsoAddress $address, string $step): array
    {
        if (null === ($shipping = $this->context->getApplicableShipping($step))) {
            return $fields;
        }

        if (\is_array($fields['postal']['dca'] ?? null)) {
            $fields['postal']['dca']['save_callback'][] = function ($value) use ($step, $address) {
                $error = $this->validator->getPostalError(
                    (string) $value,
                    $this->context->resolveCountry($step, $address)
                );

                if (null !== $error) {
                    throw new \InvalidArgumentException($error);
                }

                return $value;
            };
        }

        if (\is_array($fields['phone']['dca'] ?? null)) {
            $phoneRequired = $this->validator->isPhoneRequired($shipping);

            $fields['phone']['dca']['save_callback'][] = function ($value) use ($phoneRequired) {
                $error = $this->validator->getPhoneError((string) $value, $phoneRequired);

                if (null !== $error) {
                    throw new \InvalidArgumentException($error);
                }

                return $value;
            };
        }

        return $fields;
    }
}
