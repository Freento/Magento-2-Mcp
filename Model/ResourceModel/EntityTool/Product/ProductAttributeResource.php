<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\EntityTool\Product;

use Freento\Mcp\Model\EntityTool\ConditionApplier;
use Freento\Mcp\Model\EntityTool\ListResultFactory;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Freento\Mcp\Model\EntityTool\Schema;
use Freento\Mcp\Model\Helper\DateTimeHelper;
use Freento\Mcp\Model\ResourceModel\EntityTool\AbstractResource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/**
 * Product EAV attribute definitions supported by get_products
 */
class ProductAttributeResource extends AbstractResource
{
    public const CATALOG_ATTRIBUTE_ALIAS = 'cea';
    private const CATALOG_ATTRIBUTE_TABLE = 'catalog_eav_attribute';

    /**
     * @param ResourceConnection $resourceConnection
     * @param ConditionApplier $conditionApplier
     * @param ListResultFactory $listResultFactory
     * @param DateTimeHelper $dateTimeHelper
     * @param AttributeProvider $attributeProvider
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ConditionApplier $conditionApplier,
        ListResultFactory $listResultFactory,
        DateTimeHelper $dateTimeHelper,
        private readonly AttributeProvider $attributeProvider
    ) {
        parent::__construct($resourceConnection, $conditionApplier, $listResultFactory, $dateTimeHelper);
    }

    /**
     * @inheritDoc
     */
    protected function createSelect(Schema $schema): Select
    {
        $select = parent::createSelect($schema);
        $tableAlias = $schema->getTableAlias();
        $alias = self::CATALOG_ATTRIBUTE_ALIAS;

        $select->join(
            [$alias => $this->resourceConnection->getTableName(self::CATALOG_ATTRIBUTE_TABLE)],
            "$alias.attribute_id = $tableAlias.attribute_id",
            []
        );

        $attributeIds = array_map(
            static fn ($attribute) => (int)$attribute->getAttributeId(),
            array_values($this->attributeProvider->getAttributes())
        );
        if ($attributeIds) {
            $select->where("$tableAlias.attribute_id IN (?)", $attributeIds);
        } else {
            $select->where('1 = 0');
        }

        return $select;
    }
}
