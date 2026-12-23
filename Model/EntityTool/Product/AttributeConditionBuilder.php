<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\EntityTool\Product;

use Freento\Mcp\Model\EntityTool\ConditionApplier;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;

/**
 * Builds SQL conditions for filters on product EAV attribute values
 *
 * Option attributes (select, multiselect, boolean) accept option labels or option values:
 * the condition is translated to stored option values and built by ConditionApplier.
 * Multiselect values are matched with FIND_IN_SET against the stored comma-separated list.
 */
class AttributeConditionBuilder
{
    private const OPERATOR_EQ = 'eq';
    private const OPERATOR_IN = 'in';
    private const OPERATOR_NIN = 'nin';
    private const OPERATOR_LIKE = 'like';
    private const OPERATOR_FINSET = 'finset';
    private const OPERATOR_NFINSET = 'nfinset';
    private const OPERATOR_NULL = 'null';

    private const VALUE_OPERATORS = ['eq', 'in', 'neq', 'nin', 'not_in'];
    private const PATTERN_OPERATORS = ['like', 'nlike', 'not_like'];
    private const NEGATIVE_OPERATORS = ['neq', 'nin', 'not_in', 'nlike', 'not_like'];
    private const COMPARISON_OPERATORS = ['gt', 'gte', 'lt', 'lte'];
    private const LIST_OPERATORS = ['in', 'nin', 'not_in'];

    private const BACKEND_TYPE_TO_FILTER_TYPE = [
        'datetime' => 'date',
        'decimal' => 'numeric',
        'int' => 'integer',
    ];
    private const NUMERIC_FILTER_TYPES = ['numeric', 'integer'];
    private const FRONTEND_INPUT_DATE = 'date';
    private const FILTER_TYPE_CALENDAR_DATE = 'calendar_date';
    private const MAX_OPTIONS_IN_ERROR = 30;

    /**
     * @param ConditionApplier $conditionApplier
     * @param AttributeProvider $attributeProvider
     */
    public function __construct(
        private readonly ConditionApplier $conditionApplier,
        private readonly AttributeProvider $attributeProvider
    ) {
    }

    /**
     * Build SQL condition for attribute value column
     *
     * @param Attribute $attribute
     * @param string $column SQL expression of the attribute value
     * @param mixed $condition Scalar value, list of values or operator object
     * @param int $storeId Store used to resolve option labels
     * @return string|null
     * @throws \InvalidArgumentException
     */
    public function build(Attribute $attribute, string $column, mixed $condition, int $storeId = 0): ?string
    {
        $condition = $this->decodeCondition($condition);
        if (is_array($condition) && array_is_list($condition)) {
            $condition = [self::OPERATOR_IN => $condition];
        }

        if (!$this->attributeProvider->hasOptions($attribute)) {
            $condition = $this->prepareCondition($attribute, $this->normalizeCondition($condition), false);

            return $this->conditionApplier->buildCondition($column, $condition, $this->getFilterType($attribute));
        }

        $condition = $this->prepareCondition($attribute, $this->normalizeCondition($condition), true);

        return $this->conditionApplier->buildCondition(
            $column,
            $this->translateOptionCondition($attribute, $condition, $storeId)
        );
    }

    /**
     * Validate operators and their values, normalize operator names and list values
     *
     * @param Attribute $attribute
     * @param array $condition Operator => value pairs
     * @param bool $hasOptions
     * @return array Operator => value pairs
     * @throws \InvalidArgumentException
     */
    private function prepareCondition(Attribute $attribute, array $condition, bool $hasOptions): array
    {
        $allowed = array_merge(self::VALUE_OPERATORS, self::PATTERN_OPERATORS, [self::OPERATOR_NULL]);
        if (!$hasOptions) {
            $allowed = array_merge($allowed, self::COMPARISON_OPERATORS);
        }

        $result = [];
        foreach ($condition as $operator => $value) {
            $operator = strtolower((string)$operator);
            if (!in_array($operator, $allowed, true)) {
                throw new \InvalidArgumentException(sprintf(
                    'Operator "%s" is not supported for %s "%s". Use %s.',
                    $operator,
                    $hasOptions ? 'option attribute' : 'attribute',
                    $attribute->getAttributeCode(),
                    $hasOptions
                        ? 'eq, neq, in, nin, like, nlike or null with option labels or IDs'
                        : 'eq, neq, gt, gte, lt, lte, in, nin, like, nlike or null'
                ));
            }

            $result[$operator] = $this->prepareOperatorValue($attribute, $operator, $value);
            if (!$hasOptions) {
                $this->validateNumericValue($attribute, $operator, $result[$operator]);
            }
        }

        return $result;
    }

    /**
     * Check that values compared with a numeric attribute are numbers
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param mixed $value Prepared operator value
     * @return void
     * @throws \InvalidArgumentException
     */
    private function validateNumericValue(Attribute $attribute, string $operator, mixed $value): void
    {
        if (!in_array($this->getFilterType($attribute), self::NUMERIC_FILTER_TYPES, true)) {
            return;
        }

        if ($operator === self::OPERATOR_NULL || in_array($operator, self::PATTERN_OPERATORS, true)) {
            return;
        }

        $isList = in_array($operator, self::LIST_OPERATORS, true);
        foreach ($isList ? $value : [$value] as $item) {
            if (!is_numeric($item)) {
                throw $this->createValueException($attribute, $operator, $isList ? 'a list of numbers' : 'a number');
            }
        }
    }

    /**
     * Validate value of a single operator
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param mixed $value
     * @return mixed Value with a single value of list operators wrapped into a list
     * @throws \InvalidArgumentException
     */
    private function prepareOperatorValue(Attribute $attribute, string $operator, mixed $value): mixed
    {
        if ($operator === self::OPERATOR_NULL) {
            return $this->prepareNullValue($attribute, $operator, $value);
        }

        if (in_array($operator, self::LIST_OPERATORS, true)) {
            return $this->prepareListValue($attribute, $operator, $value);
        }

        if (in_array($operator, self::PATTERN_OPERATORS, true)) {
            return $this->preparePatternValue($attribute, $operator, $value);
        }

        if (!is_scalar($value)) {
            throw $this->createValueException($attribute, $operator, 'a single value; use "in" for several values');
        }

        return $value;
    }

    /**
     * Validate value of null operator
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param mixed $value
     * @return bool
     * @throws \InvalidArgumentException
     */
    private function prepareNullValue(Attribute $attribute, string $operator, mixed $value): bool
    {
        if (!is_bool($value) && !in_array($value, [0, 1, '0', '1'], true)) {
            throw $this->createValueException($attribute, $operator, 'true or false');
        }

        return (bool)$value;
    }

    /**
     * Validate value of list operator, wrapping a single value into a list
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param mixed $value
     * @return array
     * @throws \InvalidArgumentException
     */
    private function prepareListValue(Attribute $attribute, string $operator, mixed $value): array
    {
        $values = is_array($value) ? array_values($value) : [$value];
        if (!$values || count(array_filter($values, 'is_scalar')) !== count($values)) {
            throw $this->createValueException($attribute, $operator, 'a non-empty list of values');
        }

        return $values;
    }

    /**
     * Validate value of pattern operator
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param mixed $value
     * @return string
     * @throws \InvalidArgumentException
     */
    private function preparePatternValue(Attribute $attribute, string $operator, mixed $value): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            throw $this->createValueException(
                $attribute,
                $operator,
                'a single pattern string; use "in" for several values'
            );
        }

        return (string)$value;
    }

    /**
     * Create error for an operator value of wrong shape
     *
     * @param Attribute $attribute
     * @param string $operator
     * @param string $expected
     * @return \InvalidArgumentException
     */
    private function createValueException(
        Attribute $attribute,
        string $operator,
        string $expected
    ): \InvalidArgumentException {
        return new \InvalidArgumentException(sprintf(
            'Operator "%s" of attribute "%s" expects %s.',
            $operator,
            $attribute->getAttributeCode(),
            $expected
        ));
    }

    /**
     * Get filter type used by ConditionApplier for attribute values
     *
     * @param Attribute $attribute
     * @return string
     */
    public function getFilterType(Attribute $attribute): string
    {
        // Date-only values are stored as midnight of the store date, without timezone conversion
        if ($attribute->getFrontendInput() === self::FRONTEND_INPUT_DATE) {
            return self::FILTER_TYPE_CALENDAR_DATE;
        }

        return self::BACKEND_TYPE_TO_FILTER_TYPE[$attribute->getBackendType()] ?? 'string';
    }

    /**
     * Translate condition on option labels or values to condition on stored option values
     *
     * Values are translated to in/nin (finset/nfinset for multiselect). Values and patterns are matched
     * against option labels, so the stored option IDs are never compared with the requested text.
     *
     * @param Attribute $attribute
     * @param array $condition Operator => value pairs, validated by prepareCondition()
     * @param int $storeId
     * @return array Operator => value pairs for ConditionApplier
     * @throws \InvalidArgumentException
     */
    private function translateOptionCondition(Attribute $attribute, array $condition, int $storeId): array
    {
        $isMultiselect = $this->attributeProvider->isMultiselect($attribute);
        $result = [];

        foreach ($condition as $operator => $value) {
            $operator = strtolower((string)$operator);
            if ($operator === self::OPERATOR_NULL) {
                $result[self::OPERATOR_NULL] = $value;
                continue;
            }

            $isNegative = in_array($operator, self::NEGATIVE_OPERATORS, true);
            if (in_array($operator, self::PATTERN_OPERATORS, true)) {
                $values = $this->resolvePattern($attribute, (string)$value, $storeId, $isNegative);
                if (!$values) {
                    continue;
                }
            } else {
                $values = $this->resolveOptionValues($attribute, (array)$value, $storeId);
            }

            $result = $this->addOptionValues($result, $attribute, $values, $isNegative, $isMultiselect);
        }

        return $result;
    }

    /**
     * Add option values to translated condition
     *
     * Excluded values of several operators are combined; included values can come from one operator only,
     * because combining them would change AND into OR.
     *
     * @param array $result
     * @param Attribute $attribute
     * @param string[] $values
     * @param bool $isNegative
     * @param bool $isMultiselect
     * @return array
     * @throws \InvalidArgumentException
     */
    private function addOptionValues(
        array $result,
        Attribute $attribute,
        array $values,
        bool $isNegative,
        bool $isMultiselect
    ): array {
        if ($isNegative) {
            $operator = $isMultiselect ? self::OPERATOR_NFINSET : self::OPERATOR_NIN;
            $result[$operator] = array_values(array_unique(array_merge($result[$operator] ?? [], $values)));

            return $result;
        }

        $operator = $isMultiselect ? self::OPERATOR_FINSET : self::OPERATOR_IN;
        if (isset($result[$operator])) {
            throw new \InvalidArgumentException(sprintf(
                'Use only one of eq, in and like for option attribute "%s".',
                $attribute->getAttributeCode()
            ));
        }

        $result[$operator] = $values;

        return $result;
    }

    /**
     * Resolve requested values to stored option values
     *
     * A value is looked up among option labels first (all options with that label), then among option values.
     *
     * @param Attribute $attribute
     * @param array $requested
     * @param int $storeId
     * @return string[]
     * @throws \InvalidArgumentException When a value matches no option
     */
    private function resolveOptionValues(Attribute $attribute, array $requested, int $storeId): array
    {
        $optionSets = $this->getOptionSets($attribute, $storeId);
        $resolvedItems = [];

        foreach ($requested as $item) {
            $item = is_bool($item) ? ($item ? '1' : '0') : trim((string)$item);
            $resolved = $this->findOptionValuesByLabel($optionSets, $item)
                ?: $this->findOptionValuesByValue($optionSets, $item);
            if (!$resolved) {
                throw new \InvalidArgumentException(sprintf(
                    'Unknown option "%s" for attribute "%s". %s',
                    $item,
                    $attribute->getAttributeCode(),
                    $this->getAvailableOptionsHint($attribute, $storeId)
                ));
            }

            $resolvedItems[] = $resolved;
        }

        return array_values(array_unique(array_merge([], ...$resolvedItems)));
    }

    /**
     * Find option values whose label equals the requested value (case-insensitive)
     *
     * @param array $optionSets Option maps: value => label
     * @param string $label
     * @return string[]
     */
    private function findOptionValuesByLabel(array $optionSets, string $label): array
    {
        $result = [];
        foreach ($optionSets as $options) {
            foreach ($options as $optionValue => $optionLabel) {
                if (mb_strtolower($optionLabel) === mb_strtolower($label)) {
                    $result[] = (string)$optionValue;
                }
            }
        }

        return $result;
    }

    /**
     * Find the option with the requested value
     *
     * @param array $optionSets Option maps: value => label
     * @param string $value
     * @return string[]
     */
    private function findOptionValuesByValue(array $optionSets, string $value): array
    {
        foreach ($optionSets as $options) {
            if (array_key_exists($value, $options)) {
                return [$value];
            }
        }

        return [];
    }

    /**
     * Resolve LIKE pattern to option values
     *
     * A pattern that matches no option label is an error for LIKE and excludes nothing for NOT LIKE.
     *
     * @param Attribute $attribute
     * @param string $pattern
     * @param int $storeId
     * @param bool $isNegative
     * @return string[]
     * @throws \InvalidArgumentException
     */
    private function resolvePattern(Attribute $attribute, string $pattern, int $storeId, bool $isNegative): array
    {
        $values = $this->matchOptionValues($attribute, $pattern, $storeId);
        if (!$values && !$isNegative) {
            throw new \InvalidArgumentException(sprintf(
                'No option of attribute "%s" matches pattern "%s". %s',
                $attribute->getAttributeCode(),
                $pattern,
                $this->getAvailableOptionsHint($attribute, $storeId)
            ));
        }

        return $values;
    }

    /**
     * Build list of available option labels for error messages
     *
     * @param Attribute $attribute
     * @param int $storeId
     * @return string
     */
    private function getAvailableOptionsHint(Attribute $attribute, int $storeId): string
    {
        $labels = array_values(array_unique($this->attributeProvider->getOptions($attribute, $storeId)));
        if (!$labels) {
            return 'Options of this attribute are not available.';
        }

        $hint = 'Available options: ' . implode(', ', array_slice($labels, 0, self::MAX_OPTIONS_IN_ERROR));
        if (count($labels) > self::MAX_OPTIONS_IN_ERROR) {
            $hint .= sprintf(
                ' and %d more (use get_product_attribute_options to list all)',
                count($labels) - self::MAX_OPTIONS_IN_ERROR
            );
        }

        return $hint . '.';
    }

    /**
     * Find option values whose label matches SQL LIKE pattern
     *
     * @param Attribute $attribute
     * @param string $pattern
     * @param int $storeId
     * @return string[]
     */
    private function matchOptionValues(Attribute $attribute, string $pattern, int $storeId): array
    {
        $result = [];
        foreach ($this->getOptionSets($attribute, $storeId) as $options) {
            foreach (array_keys($this->attributeProvider->filterOptionsByLabel($options, $pattern)) as $optionValue) {
                $result[] = (string)$optionValue;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * Get option maps used to resolve labels: requested store first, then admin labels
     *
     * @param Attribute $attribute
     * @param int $storeId
     * @return array<int, array<string, string>>
     */
    private function getOptionSets(Attribute $attribute, int $storeId): array
    {
        $sets = [$this->attributeProvider->getOptions($attribute, $storeId)];
        if ($storeId !== 0) {
            $sets[] = $this->attributeProvider->getOptions($attribute);
        }

        return $sets;
    }

    /**
     * Normalize option condition to operator => value pairs
     *
     * @param mixed $condition
     * @return array
     */
    private function normalizeCondition(mixed $condition): array
    {
        if (is_array($condition)) {
            return $condition;
        }

        if (is_string($condition) && str_contains($condition, '%')) {
            return [self::OPERATOR_LIKE => $condition];
        }

        return [self::OPERATOR_EQ => $condition];
    }

    /**
     * Decode condition passed as JSON string
     *
     * @param mixed $condition
     * @return mixed
     */
    private function decodeCondition(mixed $condition): mixed
    {
        if (is_string($condition) && (str_starts_with($condition, '{') || str_starts_with($condition, '['))) {
            $decoded = json_decode($condition, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $condition;
    }
}
