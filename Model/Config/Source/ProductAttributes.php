<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\Config\Source;

use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Product attributes that can be excluded from MCP tools
 */
class ProductAttributes implements OptionSourceInterface
{
    /**
     * @param AttributeProvider $attributeProvider
     */
    public function __construct(
        private readonly AttributeProvider $attributeProvider
    ) {
    }

    /**
     * @inheritDoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->attributeProvider->getAvailableAttributes() as $attributeCode => $attribute) {
            $label = (string)$attribute->getFrontendLabel();
            $options[] = [
                'value' => $attributeCode,
                'label' => $label !== '' ? sprintf('%s (%s)', $label, $attributeCode) : $attributeCode,
            ];
        }

        usort($options, fn (array $a, array $b) => strcasecmp($a['label'], $b['label']));

        return $options;
    }
}
