<?php

class Uptactics_VirtualTerminal_Model_Eav_Attribute_Data_Text extends Mage_Eav_Model_Attribute_Data_Text
{
    public function validateValue($value)
    {
        $errors = parent::validateValue($value);

        // Only relax email validation when the VT flow is active.
        if (!Mage::registry('uptactics_virtualterminal_active')) {
            return $errors;
        }

        $attribute = $this->getAttribute();
        if (!$attribute || $attribute->getAttributeCode() !== 'email') {
            return $errors;
        }

        // If Zend rejected the email but PHP's RFC-compliant filter accepts it,
        // clear the errors — VT staff often enter customer emails with uncommon
        // TLDs that Zend's registry doesn't know about.
        if (is_array($errors) && !empty($errors) && filter_var((string) $value, FILTER_VALIDATE_EMAIL)) {
            return [];
        }

        // If filter_var also rejected, replace Zend's confusing "is not a valid
        // hostname" wording with something staff-friendly.
        if (is_array($errors)) {
            foreach ($errors as $i => $msg) {
                if (strpos((string) $msg, 'valid hostname') !== false) {
                    $errors[$i] = Mage::helper('uptactics_virtualterminal')->__(
                        'Email address "%s" not recognised. Check for typos.',
                        (string) $value
                    );
                }
            }
        }

        return $errors;
    }
}
