<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\Tool;

use Freento\Mcp\Api\ToolInterface;
use Freento\Mcp\Api\ToolResultInterface;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Freento\Mcp\Model\ToolResultFactory;

/**
 * Get product attribute options tool
 *
 * Returns option IDs and labels of one select, multiselect or boolean product attribute with pagination.
 */
class GetProductAttributeOptions implements ToolInterface
{
    private const ARGUMENT_ATTRIBUTE_CODE = 'attribute_code';
    private const ARGUMENT_LABEL = 'label';
    private const ARGUMENT_STORE_ID = 'store_id';
    private const ARGUMENT_LIMIT = 'limit';
    private const ARGUMENT_OFFSET = 'offset';
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 500;

    /**
     * @param AttributeProvider $attributeProvider
     * @param ToolResultFactory $resultFactory
     */
    public function __construct(
        private readonly AttributeProvider $attributeProvider,
        private readonly ToolResultFactory $resultFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return 'get_product_attribute_options';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Get option IDs and labels of a product attribute (select, multiselect or boolean).

Use this tool when you need to:
- Find which values an attribute such as color, size or material can have
- Look up option labels and IDs to use in get_products filters.attributes
- Check whether an option with a specific label exists

Requires attribute_code (see get_product_attributes). Returns options with pagination.
Default limit is ' . self::DEFAULT_LIMIT . ' options, maximum is ' . self::MAX_LIMIT . '.

Example prompts:
- "What colors are available for products?"
- "Which sizes exist?"
- "Is there a material option containing cotton?"';
    }

    /**
     * @inheritDoc
     */
    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                self::ARGUMENT_ATTRIBUTE_CODE => [
                    'type' => 'string',
                    'description' => 'Product attribute code, e.g. "color"',
                ],
                self::ARGUMENT_LABEL => [
                    'type' => 'string',
                    'description' => 'Filter options by label, SQL LIKE pattern (use % as wildcard), case-insensitive',
                ],
                self::ARGUMENT_STORE_ID => [
                    'type' => 'integer',
                    'description' => 'Store view ID for option labels.'
                        . ' Without this parameter, admin labels are returned.',
                ],
                self::ARGUMENT_LIMIT => [
                    'type' => 'integer',
                    'description' => 'Maximum options to return (default: ' . self::DEFAULT_LIMIT
                        . ', max: ' . self::MAX_LIMIT . ')',
                    'default' => self::DEFAULT_LIMIT,
                    'maximum' => self::MAX_LIMIT,
                ],
                self::ARGUMENT_OFFSET => [
                    'type' => 'integer',
                    'description' => 'Number of options to skip for pagination',
                    'default' => 0,
                ],
            ],
            'required' => [self::ARGUMENT_ATTRIBUTE_CODE],
        ];
    }

    /**
     * @inheritDoc
     */
    public function execute(array $arguments): ToolResultInterface
    {
        try {
            [$attributeCode, $label, $storeId, $limit, $offset] = $this->parseArguments($arguments);
            $attribute = $this->attributeProvider->getAttributeOrFail($attributeCode);
        } catch (\InvalidArgumentException $e) {
            return $this->resultFactory->createError($e->getMessage());
        }

        if (!$this->attributeProvider->hasOptions($attribute)) {
            return $this->resultFactory->createError(sprintf(
                'Attribute "%s" has no options: its values are entered as %s.',
                $attributeCode,
                $attribute->getFrontendInput() ?: $attribute->getBackendType()
            ));
        }

        $options = $this->attributeProvider->getOptions($attribute, $storeId);
        if ($label !== '') {
            $options = $this->attributeProvider->filterOptionsByLabel($options, $label);
        }

        return $this->resultFactory->createText(
            $this->formatOutput($attributeCode, (string)$attribute->getFrontendLabel(), $options, $limit, $offset)
        );
    }

    /**
     * Parse and validate tool arguments
     *
     * @param array $arguments
     * @return array [attribute code, label pattern, store ID, limit, offset]
     * @throws \InvalidArgumentException
     */
    private function parseArguments(array $arguments): array
    {
        $attributeCode = $this->getStringArgument($arguments, self::ARGUMENT_ATTRIBUTE_CODE);
        if ($attributeCode === '') {
            throw new \InvalidArgumentException('attribute_code is required.');
        }

        $limit = $this->getIntArgument($arguments, self::ARGUMENT_LIMIT, self::DEFAULT_LIMIT);

        return [
            $attributeCode,
            $this->getStringArgument($arguments, self::ARGUMENT_LABEL),
            max(0, $this->getIntArgument($arguments, self::ARGUMENT_STORE_ID, 0)),
            $limit < 1 ? self::DEFAULT_LIMIT : min($limit, self::MAX_LIMIT),
            max(0, $this->getIntArgument($arguments, self::ARGUMENT_OFFSET, 0)),
        ];
    }

    /**
     * Get string argument; a missing argument is an empty string
     *
     * @param array $arguments
     * @param string $name
     * @return string
     * @throws \InvalidArgumentException
     */
    private function getStringArgument(array $arguments, string $name): string
    {
        $value = $arguments[$name] ?? '';
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \InvalidArgumentException(sprintf('%s must be a single string value.', $name));
        }

        return trim((string)$value);
    }

    /**
     * Get integer argument
     *
     * @param array $arguments
     * @param string $name
     * @param int $default
     * @return int
     * @throws \InvalidArgumentException
     */
    private function getIntArgument(array $arguments, string $name, int $default): int
    {
        $value = $arguments[$name] ?? $default;
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
            throw new \InvalidArgumentException(sprintf('%s must be an integer.', $name));
        }

        return (int)$value;
    }

    /**
     * Format one page of options
     *
     * @param string $attributeCode
     * @param string $attributeLabel
     * @param array $options Option labels keyed by option value
     * @param int $limit
     * @param int $offset
     * @return string
     */
    private function formatOutput(
        string $attributeCode,
        string $attributeLabel,
        array $options,
        int $limit,
        int $offset
    ): string {
        $total = count($options);
        $page = array_slice($options, $offset, $limit, true);
        $title = $attributeLabel !== '' ? "$attributeCode ($attributeLabel)" : $attributeCode;

        if (!$page) {
            return sprintf('No options found for attribute %s (total: %d, offset: %d).', $title, $total, $offset);
        }

        $lines = [sprintf(
            'Options of attribute %s: %d-%d of %d',
            $title,
            $offset + 1,
            $offset + count($page),
            $total
        ), ''];
        foreach ($page as $value => $label) {
            $lines[] = "  $value: $label";
        }

        if ($offset + count($page) < $total) {
            $lines[] = '';
            $lines[] = sprintf('More options available, use offset %d.', $offset + count($page));
        }

        return implode("\n", $lines);
    }
}
