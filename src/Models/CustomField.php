<?php

namespace BrightleafDigital\Models;

/**
 * A custom field definition, or a custom field with its value on a task, project or portfolio.
 *
 * See {@see AsanaResource} for the behaviour shared by all models.
 */
class CustomField extends AsanaResource
{
    /**
     * Field type (deprecated by Asana in favour of resource_subtype).
     */
    public function getType(): ?string
    {
        return $this->getString('type');
    }

    /**
     * Description of the field.
     */
    public function getDescription(): ?string
    {
        return $this->getString('description');
    }

    /**
     * Whether the field is enabled on the object.
     */
    public function isEnabled(): ?bool
    {
        return $this->getBool('enabled');
    }

    /**
     * Options of an enum or multi-enum field.
     *
     * @return list<EnumOption>
     */
    public function getEnumOptions(): array
    {
        return $this->relatedList('enum_options', EnumOption::class);
    }

    /**
     * The value formatted as text, whatever the field type.
     */
    public function getDisplayValue(): ?string
    {
        return $this->getString('display_value');
    }

    /**
     * Value of a text field.
     */
    public function getTextValue(): ?string
    {
        return $this->getString('text_value');
    }

    /**
     * Value of a number, percent or currency field.
     */
    public function getNumberValue(): ?float
    {
        return $this->getFloat('number_value');
    }

    /**
     * Selected option of an enum field.
     */
    public function getEnumValue(): ?EnumOption
    {
        return $this->related('enum_value', EnumOption::class);
    }

    /**
     * Selected options of a multi-enum field.
     *
     * @return list<EnumOption>
     */
    public function getMultiEnumValues(): array
    {
        return $this->relatedList('multi_enum_values', EnumOption::class);
    }

    /**
     * Value of a date field: {date, date_time}.
     */
    public function getDateValue(): ?array
    {
        return $this->getArray('date_value');
    }

    /**
     * Value of a people field.
     *
     * @return list<User>
     */
    public function getPeopleValue(): array
    {
        return $this->relatedList('people_value', User::class);
    }

    /**
     * Decimal places of a number field.
     */
    public function getPrecision(): ?int
    {
        return $this->getInt('precision');
    }

    /**
     * Display format: currency, identifier, percentage, custom, duration or none.
     */
    public function getFormat(): ?string
    {
        return $this->getString('format');
    }

    /**
     * ISO 4217 currency code of a currency field.
     */
    public function getCurrencyCode(): ?string
    {
        return $this->getString('currency_code');
    }

    /**
     * Whether the value is computed by a formula.
     */
    public function isFormulaField(): ?bool
    {
        return $this->getBool('is_formula_field');
    }

    /**
     * The field type: resource_subtype, or the deprecated `type` when only that is present.
     * One of text, enum, multi_enum, number, date, people, reference.
     */
    public function getSubtype(): ?string
    {
        return $this->getResourceSubtype() ?? $this->getType();
    }

    /**
     * The value in the natural PHP type for the field type:
     * text: string; number: float; enum: EnumOption; multi_enum: list<EnumOption>;
     * date: string (date_time when set, else date); people: list<User>; reference: list<AsanaResource>.
     * Null when the field has no value. Unknown types fall back to display_value.
     */
    public function getValue(): mixed
    {
        switch ($this->getSubtype()) {
            case 'text':
                return $this->getTextValue();
            case 'number':
                return $this->getNumberValue();
            case 'enum':
                return $this->getEnumValue();
            case 'multi_enum':
                return $this->has('multi_enum_values') ? $this->getMultiEnumValues() : null;
            case 'date':
                $date = $this->getDateValue();
                if ($date === null) {
                    return null;
                }
                $value = $date['date_time'] ?? $date['date'] ?? null;
                return is_string($value) ? $value : null;
            case 'people':
                return $this->has('people_value') ? $this->getPeopleValue() : null;
            case 'reference':
                return $this->has('reference_value') ? $this->relatedList('reference_value') : null;
            default:
                return $this->getDisplayValue();
        }
    }
}
