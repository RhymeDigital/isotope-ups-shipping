<?php

/**
 *  Copyright (c) 2025 Rhyme Digital, LLC.
 *
 *  @link			https://rhyme.digital
 *  @license		https://www.gnu.org/licenses/lgpl-3.0.txt LGPL
 */

declare(strict_types=1);

namespace Rhymedigital\IsotopeUpsShipping\EventListener\Hooks\ParseWidget;

use Contao\CoreBundle\ServiceAnnotation\Hook;
use Contao\Widget;
use Rhymedigital\IsotopeUpsShipping\Validator\UpsAddressValidator;
use Rhymedigital\IsotopeUpsShipping\Validator\UpsCheckoutContext;

/**
 * When a UPS U.S.A./Canada shipping method is selected and the customer is sent
 * back to the address step because of invalid data (no form submission happened,
 * so the save_callback validation did not run), Isotope does not display any
 * widget errors. This shows the message on the offending field.
 *
 * @Hook("parseWidget")
 */
class ShowUpsAddressErrors
{
    private const FIELD_PATTERN = '/^(billingaddress|shippingaddress)_(postal|phone)$/';

    public function __construct(
        private UpsAddressValidator $validator,
        private UpsCheckoutContext $context
    ) {
    }

    public function __invoke(string $buffer, Widget $widget): string
    {
        // Also guards against endless recursion, see below
        if ($widget->hasErrors()
            || 1 !== \preg_match(self::FIELD_PATTERN, (string) $widget->name, $match)
        ) {
            return $buffer;
        }

        [, $step, $field] = $match;
        $value = (string) $widget->value;

        // Empty fields are handled by the regular mandatory check on submit
        if ('' === $value || null === ($shipping = $this->context->getApplicableShipping($step))) {
            return $buffer;
        }

        $error = 'postal' === $field
            ? $this->validator->getPostalError($value, $this->context->resolveCountry($step))
            : $this->validator->getPhoneError($value, $this->validator->isPhoneRequired($shipping));

        if (null === $error) {
            return $buffer;
        }

        $widget->addError($error);

        // Render again so the error and the error CSS class are part of the output
        return $widget->parse();
    }
}
