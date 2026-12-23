<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\Tool;

use Freento\Mcp\Api\ToolResultInterface;
use Freento\Mcp\Model\EntityTool\AbstractTool;
use Freento\Mcp\Model\EntityTool\Field;
use Freento\Mcp\Model\EntityTool\ListResult;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Freento\Mcp\Model\EntityTool\Schema;
use Freento\Mcp\Model\Helper\DateTimeHelper;
use Freento\Mcp\Model\Helper\StringHelper;
use Freento\Mcp\Model\ResourceModel\EntityTool\AbstractResource;
use Freento\Mcp\Model\ResourceModel\EntityTool\Product\ProductResource;
use Freento\Mcp\Model\ResourceModel\EntityTool\Product\ProductResourceProxy;
use Freento\Mcp\Model\ToolResultFactory;
use Freento\Mcp\Model\EntityTool\SchemaFactory;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class GetProducts extends AbstractTool
{
    private const ARGUMENT_ATTRIBUTES = 'attributes';
    private const ARGUMENT_TRUNCATE_TEXT = 'truncate_text';
    private const TEXT_LENGTH_LIMIT = 200;
    private const TEXT_FRONTEND_INPUTS = ['text', 'textarea'];

    /** @var string[] Additional attribute codes requested for output */
    private array $outputAttributes = [];

    /** @var bool Whether long text attribute values are truncated in the current request */
    private bool $truncateText = true;

    /**
     * @param ProductResourceProxy $productResource
     * @param SchemaFactory $schemaFactory
     * @param AttributeProvider $attributeProvider
     * @param ToolResultFactory $resultFactory
     * @param StringHelper $stringHelper
     * @param DateTimeHelper $dateTimeHelper
     */
    public function __construct(
        private readonly ProductResourceProxy $productResource,
        private readonly SchemaFactory $schemaFactory,
        private readonly AttributeProvider $attributeProvider,
        private readonly ToolResultFactory $resultFactory,
        StringHelper $stringHelper,
        DateTimeHelper $dateTimeHelper
    ) {
        parent::__construct($resultFactory, $stringHelper, $dateTimeHelper);
    }

    /**
     * @inheritDoc
     */
    protected function getResource(): AbstractResource
    {
        return $this->productResource;
    }

    /**
     * @inheritDoc
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    protected function buildSchema(): Schema
    {
        return $this->schemaFactory->create(
            entity: 'product',
            table: 'catalog_product_entity',
            fields: $this->removeExcludedFields([
                new Field(
                    name: 'entity_id',
                    type: 'integer',
                    description: 'Product entity ID'
                ),
                new Field(
                    name: 'sku',
                    type: 'string',
                    description: 'Filter by SKU. Supports wildcards:'
                                . ' "ABC%" (starts with), "%ABC" (ends with), "%ABC%" (contains)'
                ),
                new Field(
                    name: 'type_id',
                    type: 'string',
                    allowGroupBy: true,
                    description: 'Filter by product type (simple, configurable, grouped, bundle, virtual, downloadable)'
                ),
                new Field(
                    name: 'attribute_set_id',
                    type: 'integer',
                    sortable: false,
                    allowGroupBy: true,
                    description: 'Filter by attribute set ID'
                ),
                new Field(
                    name: 'created_at',
                    type: 'date',
                    allowGroupBy: true,
                    groupByOptions: ['month', 'day'],
                    description: 'Filter products created on or after/before this date (YYYY-MM-DD)'
                ),
                new Field(
                    name: 'updated_at',
                    type: 'date',
                    description: 'Filter products updated on or after/before this date (YYYY-MM-DD)'
                ),
                new Field(
                    name: 'visibility',
                    type: 'int',
                    column: false,
                    filter: true,
                    sortable: false,
                    description: 'Filter by visibility (1 = not visible, 2 = catalog, 3 = search, 4 = catalog+search)'
                ),
                new Field(
                    name: 'status',
                    type: 'int',
                    column: false,
                    filter: true,
                    sortable: false,
                    description: 'Filter by status (1 = enabled, 2 = disabled)'
                ),
                new Field(
                    name: 'name',
                    type: 'string',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'price',
                    type: 'currency',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'cost',
                    type: 'currency',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'special_price',
                    type: 'currency',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'special_from_date',
                    type: 'calendar_date',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'special_to_date',
                    type: 'calendar_date',
                    column: false,
                    filter: true,
                    sortable: false
                ),
                new Field(
                    name: 'category_id',
                    type: 'integer',
                    column: false,
                    filter: true,
                    sortable: false,
                    allowGroupBy: true,
                    description: 'Filter by category ID. In the listing the field returns a'
                        . ' comma-separated list of all categories the product belongs to.'
                        . ' When grouping by category_id, each row corresponds to a single category.'
                ),
            ]),
            defaultLimit: 20,
            maxLimit: 100
        );
    }

    /**
     * Remove fields of product attributes excluded in configuration
     *
     * @param Field[] $fields
     * @return Field[]
     */
    private function removeExcludedFields(array $fields): array
    {
        $result = [];
        foreach ($fields as $field) {
            if (!$this->attributeProvider->isExcluded($field->getName())) {
                $result[] = $field;
            }
        }

        return $result;
    }

    /**
     * @inheritDoc
     */
    protected function getExtraSchemaProperties(): array
    {
        return [
            'store_id' => [
                'type' => 'integer',
                'description' => 'Store view ID. Filters products by the website of this store'
                    . ' and returns store-specific attribute values (name, price, status, etc.).'
                    . ' Without this parameter, global (default) values are returned.',
            ],
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInputSchema(): array
    {
        $inputSchema = parent::getInputSchema();
        $inputSchema['properties']['filters']['properties'][ProductResource::FILTER_ATTRIBUTES_KEY] = [
            'type' => 'object',
            'description' => 'Filter by any product attribute, keyed by attribute code'
                . ' (see get_product_attributes). Each value is an operator object'
                . ' (eq, neq, gt, gte, lt, lte, in, nin, like, nlike, null) or a plain value.'
                . ' Select, multiselect and boolean attributes accept option labels or option IDs'
                . ' (see get_product_attribute_options) with eq, neq, in, nin, like, nlike, null.'
                . ' Example: {"color": {"eq": "Red"}, "material": {"in": ["Cotton", "Wool"]}, "weight": {"gt": 1}}',
            'additionalProperties' => true,
        ];

        $inputSchema['properties'][self::ARGUMENT_ATTRIBUTES] = [
            'type' => 'array',
            'items' => ['type' => 'string'],
            'description' => 'Additional product attribute codes to include in each product'
                . ' (see get_product_attributes). Option values are returned as labels.'
                . ' Example: ["color", "manufacturer"]',
        ];

        $inputSchema['properties'][self::ARGUMENT_TRUNCATE_TEXT] = [
            'type' => 'boolean',
            'description' => 'Truncate values of text attributes requested in attributes (e.g. description)'
                . ' to ' . self::TEXT_LENGTH_LIMIT . ' characters. Set to false to get full text.',
            'default' => true,
        ];

        return $inputSchema;
    }

    /**
     * @inheritDoc
     */
    public function execute(array $arguments): ToolResultInterface
    {
        try {
            $this->outputAttributes = $this->parseOutputAttributes($arguments);
            $this->truncateText = (bool)($arguments[self::ARGUMENT_TRUNCATE_TEXT] ?? true);

            return parent::execute($arguments);
        } catch (\InvalidArgumentException $e) {
            return $this->resultFactory->createError($e->getMessage());
        } finally {
            $this->outputAttributes = [];
            $this->truncateText = true;
        }
    }

    /**
     * Get requested output attribute codes
     *
     * @param array $arguments
     * @return string[]
     * @throws \InvalidArgumentException
     */
    private function parseOutputAttributes(array $arguments): array
    {
        $codes = $arguments[self::ARGUMENT_ATTRIBUTES] ?? [];
        $codes = is_array($codes) ? $codes : [$codes];
        foreach ($codes as $code) {
            if (!is_string($code) || $code === '') {
                throw new \InvalidArgumentException(
                    'attributes must be a list of attribute codes, e.g. ["color", "material"].'
                );
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @inheritDoc
     */
    protected function fetchList(
        array $filters,
        int $limit,
        int $offset,
        string $sortBy,
        string $sortDir,
        array $aggregations,
        array $groupBy
    ): ListResult {
        return $this->productResource->getList(
            $this->getSchema(),
            $filters,
            $limit,
            $offset,
            $sortBy,
            $sortDir,
            $aggregations,
            $groupBy,
            $this->outputAttributes
        );
    }

    /**
     * @inheritDoc
     */
    protected function transformRows(array $rows): array
    {
        $textAttributeCodes = $this->truncateText ? $this->getTextOutputAttributeCodes() : [];
        if (!$textAttributeCodes) {
            return $rows;
        }

        foreach ($rows as &$row) {
            foreach ($textAttributeCodes as $attributeCode) {
                $value = $row[$attributeCode] ?? null;
                if (is_string($value) && mb_strlen($value) > self::TEXT_LENGTH_LIMIT) {
                    $row[$attributeCode] = mb_substr($value, 0, self::TEXT_LENGTH_LIMIT)
                        . sprintf('... (truncated, %d chars)', mb_strlen($value));
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Get requested output attributes entered as text or textarea
     *
     * @return string[]
     */
    private function getTextOutputAttributeCodes(): array
    {
        $codes = [];
        foreach ($this->outputAttributes as $attributeCode) {
            $attribute = $this->attributeProvider->getAttribute($attributeCode);
            if ($attribute !== null && in_array($attribute->getFrontendInput(), self::TEXT_FRONTEND_INPUTS, true)) {
                $codes[] = $attributeCode;
            }
        }

        return $codes;
    }

    /**
     * @inheritDoc
     */
    protected function getOutputFields(): array
    {
        $outputFields = parent::getOutputFields();

        return array_merge($outputFields, array_diff($this->outputAttributes, $outputFields));
    }

    /**
     * @inheritDoc
     */
    protected function getDescriptionLines(): array
    {
        return [
            'Search for products by SKU, ID, or dates',
            'Filter products by any attribute (e.g., color, size, manufacturer) via filters.attributes;'
                . ' use get_product_attributes to find attribute codes'
                . ' and get_product_attribute_options to find option labels',
            'Return additional attribute values via the attributes parameter',
            'Filter by category to find products assigned to a specific category',
            'Analyze product catalog data',
            'Filter by store view to get store-specific attribute values and website-scoped products',
        ];
    }

    /**
     * @inheritDoc
     */
    protected function getExamplePrompts(): array
    {
        return [
            'Show me recent products',
            'Get products with SKU containing ABC',
            'Find products updated in the last week',
            'List products where color is red',
            'Show color and manufacturer of products in category 5',
            'Get products in category 5',
            'Get products for store view 1',
        ];
    }
}
