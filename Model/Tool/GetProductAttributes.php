<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\Tool;

use Freento\Mcp\Model\EntityTool\AbstractTool;
use Freento\Mcp\Model\EntityTool\Field;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Freento\Mcp\Model\EntityTool\Schema;
use Freento\Mcp\Model\EntityTool\SchemaFactory;
use Freento\Mcp\Model\Helper\DateTimeHelper;
use Freento\Mcp\Model\Helper\StringHelper;
use Freento\Mcp\Model\ResourceModel\EntityTool\AbstractResource;
use Freento\Mcp\Model\ResourceModel\EntityTool\Product\ProductAttributeResource;
use Freento\Mcp\Model\ToolResultFactory;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;

class GetProductAttributes extends AbstractTool
{
    private const FIELD_SCOPE = 'scope';
    private const FIELD_OPTIONS = 'options';
    private const SCOPE_LABELS = [
        ScopedAttributeInterface::SCOPE_STORE => 'store view',
        ScopedAttributeInterface::SCOPE_GLOBAL => 'global',
        ScopedAttributeInterface::SCOPE_WEBSITE => 'website',
    ];

    /**
     * @param ProductAttributeResource $productAttributeResource
     * @param SchemaFactory $schemaFactory
     * @param AttributeProvider $attributeProvider
     * @param ToolResultFactory $resultFactory
     * @param StringHelper $stringHelper
     * @param DateTimeHelper $dateTimeHelper
     */
    public function __construct(
        private readonly ProductAttributeResource $productAttributeResource,
        private readonly SchemaFactory $schemaFactory,
        private readonly AttributeProvider $attributeProvider,
        ToolResultFactory $resultFactory,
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
        return $this->productAttributeResource;
    }

    /**
     * @inheritDoc
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    protected function buildSchema(): Schema
    {
        $catalogAlias = ProductAttributeResource::CATALOG_ATTRIBUTE_ALIAS;

        return $this->schemaFactory->create(
            entity: 'product_attribute',
            table: 'eav_attribute',
            fields: [
                new Field(
                    name: 'attribute_id',
                    type: 'integer',
                    description: 'Attribute ID'
                ),
                new Field(
                    name: 'attribute_code',
                    type: 'string',
                    description: 'Attribute code used in get_products filters.attributes and attributes'
                ),
                new Field(
                    name: 'frontend_label',
                    type: 'string',
                    description: 'Attribute label (admin)'
                ),
                new Field(
                    name: 'frontend_input',
                    type: 'string',
                    allowGroupBy: true,
                    description: 'Input type (text, textarea, select, multiselect, boolean, price, date, weight, etc.)'
                ),
                new Field(
                    name: 'backend_type',
                    type: 'string',
                    allowGroupBy: true,
                    description: 'Value type (varchar, int, decimal, text, datetime)'
                ),
                new Field(
                    name: 'is_user_defined',
                    type: 'integer',
                    allowGroupBy: true,
                    description: '1 = custom attribute, 0 = native'
                ),
                new Field(
                    name: 'is_required',
                    type: 'integer',
                    description: '1 = value is required'
                ),
                new Field(
                    name: self::FIELD_SCOPE,
                    type: 'integer',
                    column: "$catalogAlias.is_global",
                    sortable: false,
                    description: 'Value scope: 0 = store view, 1 = global, 2 = website',
                    allowGroupBy: true
                ),
                new Field(
                    name: 'is_filterable',
                    type: 'integer',
                    column: "$catalogAlias.is_filterable",
                    sortable: false,
                    description: 'Use in layered navigation: 0 = no, 1 = filterable with results,'
                        . ' 2 = filterable no results'
                ),
                new Field(
                    name: 'is_searchable',
                    type: 'integer',
                    column: "$catalogAlias.is_searchable",
                    sortable: false,
                    description: '1 = used in storefront search'
                ),
                new Field(
                    name: 'is_visible_on_front',
                    type: 'integer',
                    column: "$catalogAlias.is_visible_on_front",
                    sortable: false,
                    description: '1 = visible on product page on storefront'
                ),
                new Field(
                    name: 'used_in_product_listing',
                    type: 'integer',
                    column: "$catalogAlias.used_in_product_listing",
                    sortable: false,
                    description: '1 = used in product listing'
                ),
                new Field(
                    name: self::FIELD_OPTIONS,
                    type: 'string',
                    column: false,
                    filter: false,
                    sortable: false,
                    description: 'Number of options of select, multiselect and boolean attributes'
                ),
            ],
            defaultLimit: 50,
            maxLimit: 500
        );
    }

    /**
     * @inheritDoc
     */
    protected function transformRows(array $rows): array
    {
        $attributes = [];
        foreach ($rows as $row) {
            $attribute = $this->attributeProvider->getAttribute((string)($row['attribute_code'] ?? ''));
            if ($attribute !== null) {
                $attributes[] = $attribute;
            }
        }
        $optionCounts = $this->attributeProvider->getOptionCounts($attributes);

        foreach ($rows as &$row) {
            if (array_key_exists(self::FIELD_SCOPE, $row)) {
                $row[self::FIELD_SCOPE] = self::SCOPE_LABELS[(int)$row[self::FIELD_SCOPE]] ?? $row[self::FIELD_SCOPE];
            }

            $attributeCode = (string)($row['attribute_code'] ?? '');
            if (isset($optionCounts[$attributeCode])) {
                $row[self::FIELD_OPTIONS] = sprintf(
                    '%d options (use get_product_attribute_options to list them)',
                    $optionCounts[$attributeCode]
                );
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * @inheritDoc
     */
    protected function getDescriptionLines(): array
    {
        return [
            'Find product attribute codes to use in get_products filters.attributes and attributes',
            'See how many options select, multiselect and boolean attributes have'
                . ' (use get_product_attribute_options to list them)',
            'Analyze product attributes by input type, value type, scope or origin (native vs custom)',
        ];
    }

    /**
     * @inheritDoc
     */
    protected function getExamplePrompts(): array
    {
        return [
            'Which product attributes are available?',
            'List custom product attributes',
            'Which product attributes are used in layered navigation?',
        ];
    }
}
