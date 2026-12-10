<?php

namespace BrightleafDigital\Models;

/**
 * An option of an enum or multi-enum custom field.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class EnumOption extends AsanaResource
{
    /**
     * Color of the option.
     */
    public function getColor(): ?string
    {
        return $this->getString('color');
    }

    /**
     * Whether the option can be selected.
     */
    public function isEnabled(): ?bool
    {
        return $this->getBool('enabled');
    }
}
