<?php

declare(strict_types=1);

namespace Freento\Mcp\Test\Unit\Model\EntityTool\Product;

use Freento\Mcp\Model\Config;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean as BooleanSource;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AttributeProviderTest extends TestCase
{
    private const OPTIONS = ['49' => 'Black', '50' => 'Blue', '58' => 'Red', '60' => 'Light Blue'];

    /**
     * @var AttributeProvider
     */
    private AttributeProvider $subject;

    /**
     * @var LoggerInterface|MockObject
     */
    private LoggerInterface|MockObject $loggerMock;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->subject = new AttributeProvider(
            $this->createMock(AttributeCollectionFactory::class),
            $this->createMock(Config::class),
            $this->createMock(BooleanSource::class),
            $this->createMock(ResourceConnection::class),
            $this->loggerMock
        );
    }

    /**
     * Test pattern with wildcards is matched against labels case-insensitively
     */
    public function testFilterOptionsByLabelWithWildcard(): void
    {
        $this->assertSame(
            ['49' => 'Black', '50' => 'Blue'],
            $this->subject->filterOptionsByLabel(self::OPTIONS, 'bl%')
        );
    }

    /**
     * Test pattern without wildcards matches the whole label
     */
    public function testFilterOptionsByLabelExactMatch(): void
    {
        $this->assertSame(['50' => 'Blue'], $this->subject->filterOptionsByLabel(self::OPTIONS, 'blue'));
    }

    /**
     * Test pattern is not matched against option values
     */
    public function testFilterOptionsByLabelIgnoresValues(): void
    {
        $this->assertSame([], $this->subject->filterOptionsByLabel(self::OPTIONS, '%5%'));
    }

    /**
     * Test single character wildcard and regex special characters in pattern
     */
    public function testFilterOptionsByLabelSpecialCharacters(): void
    {
        $options = ['1' => 'Size (S)', '2' => 'Size (M)', '3' => 'Size S'];

        $this->assertSame(
            ['1' => 'Size (S)', '2' => 'Size (M)'],
            $this->subject->filterOptionsByLabel($options, 'Size (_)')
        );
    }

    /**
     * Test failing source model is logged once and the attribute has no options
     *
     * @dataProvider sourceFailureProvider
     * @param \Throwable $failure
     */
    public function testBrokenSourceModelReturnsNoOptions(\Throwable $failure): void
    {
        $attribute = $this->createMock(Attribute::class);
        $attribute->method('usesSource')->willReturn(true);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attribute->method('getSourceModel')->willReturn('Vendor\\Removed\\Source');
        $attribute->method('getAttributeCode')->willReturn('eco_collection');
        $attribute->method('getSource')->willThrowException($failure);

        $this->loggerMock->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('cannot load options of product attribute "eco_collection"'));

        $this->assertSame([], $this->subject->getOptions($attribute));
        $this->assertSame([], $this->subject->getOptions($attribute));
    }

    /**
     * @return array
     */
    public function sourceFailureProvider(): array
    {
        return [
            'missing class' => [new \ReflectionException('Class "Vendor\\Removed\\Source" does not exist')],
            'broken source' => [new \Error('Call to a member function getAllOptions() on string')],
        ];
    }
}
