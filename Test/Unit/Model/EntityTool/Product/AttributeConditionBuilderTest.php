<?php

declare(strict_types=1);

namespace Freento\Mcp\Test\Unit\Model\EntityTool\Product;

use Freento\Mcp\Model\EntityTool\ConditionApplier;
use Freento\Mcp\Model\EntityTool\Product\AttributeConditionBuilder;
use Freento\Mcp\Model\EntityTool\Product\AttributeProvider;
use Freento\Mcp\Model\Helper\DateTimeHelper;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AttributeConditionBuilderTest extends TestCase
{
    private const COLUMN = 'attr_value';
    private const COLOR_OPTIONS = ['49' => 'Black', '50' => 'Blue', '58' => 'Red'];
    private const COLOR_STORE_OPTIONS = ['49' => 'Noir', '50' => 'Bleu', '58' => 'Rouge'];
    private const NUMERIC_LABEL_STORE_ID = 3;
    private const NUMERIC_LABEL_OPTIONS = ['8' => 'S', '12' => '8'];

    /**
     * @var AttributeConditionBuilder
     */
    private AttributeConditionBuilder $subject;

    /**
     * @var AttributeProvider|MockObject
     */
    private AttributeProvider|MockObject $attributeProviderMock;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $dateTimeHelperMock = $this->createMock(DateTimeHelper::class);
        $dateTimeHelperMock->method('convertLocalToUtc')
            ->willReturnArgument(0);

        $connectionMock = $this->createMock(AdapterInterface::class);
        $connectionMock->method('quoteInto')
            ->willReturnCallback(function (string $text, $value): string {
                if (is_int($value) || is_float($value)) {
                    return str_replace('?', (string)$value, $text);
                }
                return str_replace('?', "'" . $value . "'", $text);
            });
        $connectionMock->method('quote')
            ->willReturnCallback(function ($value): string {
                return "'" . $value . "'";
            });

        $resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $resourceConnectionMock->method('getConnection')
            ->willReturn($connectionMock);

        $this->attributeProviderMock = $this->createMock(AttributeProvider::class);
        $this->attributeProviderMock->method('hasOptions')
            ->willReturnCallback(
                fn (Attribute $attribute) => in_array(
                    $attribute->getFrontendInput(),
                    ['select', 'multiselect', 'boolean'],
                    true
                )
            );
        $this->attributeProviderMock->method('isMultiselect')
            ->willReturnCallback(fn (Attribute $attribute) => $attribute->getFrontendInput() === 'multiselect');
        $this->attributeProviderMock->method('getOptions')
            ->willReturnCallback(
                fn (Attribute $attribute, int $storeId = 0) => match ($storeId) {
                    2 => self::COLOR_STORE_OPTIONS,
                    self::NUMERIC_LABEL_STORE_ID => self::NUMERIC_LABEL_OPTIONS,
                    default => self::COLOR_OPTIONS,
                }
            );

        $this->attributeProviderMock->method('filterOptionsByLabel')
            ->willReturnCallback(function (array $options, string $pattern): array {
                $regex = '/^' . strtr(preg_quote($pattern, '/'), ['%' => '.*', '_' => '.']) . '$/iu';
                return array_filter($options, fn (string $label) => (bool)preg_match($regex, $label));
            });

        $this->subject = new AttributeConditionBuilder(
            new ConditionApplier($dateTimeHelperMock, $resourceConnectionMock),
            $this->attributeProviderMock
        );
    }

    /**
     * Create attribute mock
     *
     * @param string $frontendInput
     * @param string $backendType
     * @return Attribute|MockObject
     */
    private function createAttribute(string $frontendInput, string $backendType = 'int'): Attribute|MockObject
    {
        $attribute = $this->createMock(Attribute::class);
        $attribute->method('getFrontendInput')->willReturn($frontendInput);
        $attribute->method('getBackendType')->willReturn($backendType);
        $attribute->method('getAttributeCode')->willReturn('color');

        return $attribute;
    }

    // =========================================================================
    // Attributes without options
    // =========================================================================

    /**
     * Test string value with wildcard becomes LIKE
     */
    public function testTextValueWithWildcardBuildsLike(): void
    {
        $result = $this->subject->build($this->createAttribute('text', 'varchar'), self::COLUMN, '%jacket%');

        $this->assertSame("attr_value LIKE '%jacket%'", $result);
    }

    /**
     * Test numeric operator on decimal attribute
     */
    public function testDecimalOperator(): void
    {
        $result = $this->subject->build($this->createAttribute('text', 'decimal'), self::COLUMN, ['gt' => 1]);

        $this->assertSame('attr_value > 1', $result);
    }

    /**
     * Test plain list of values becomes IN
     */
    public function testTextListBuildsIn(): void
    {
        $result = $this->subject->build($this->createAttribute('text', 'varchar'), self::COLUMN, ['a', 'b']);

        $this->assertSame("attr_value IN ('a','b')", $result);
    }

    /**
     * Test date-only attribute is compared without timezone conversion
     */
    public function testDateInputAttributeUsesCalendarDate(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('date', 'datetime'),
            self::COLUMN,
            ['gte' => '2024-01-01', 'lte' => '2024-01-31']
        );

        $this->assertSame("attr_value >= '2024-01-01' AND attr_value <= '2024-01-31'", $result);
    }

    /**
     * Test datetime attribute uses date filter type
     */
    public function testDatetimeAttributeUsesDateType(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('text', 'datetime'),
            self::COLUMN,
            ['gte' => '2024-01-01']
        );

        $this->assertSame("attr_value >= '2024-01-01 00:00:00'", $result);
    }

    /**
     * Test unknown operator is rejected for attribute without options
     */
    public function testUnknownOperatorThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operator "contains" is not supported for attribute "color"');

        $this->subject->build($this->createAttribute('text', 'decimal'), self::COLUMN, ['contains' => 'x']);
    }

    /**
     * Test LIKE with a list of patterns is rejected
     */
    public function testLikeWithArrayThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operator "like" of attribute "color" expects a single pattern string');

        $this->subject->build($this->createAttribute('text', 'varchar'), self::COLUMN, ['like' => ['a%', 'b%']]);
    }

    /**
     * Test operator names are case-insensitive and synonyms are accepted
     */
    public function testOperatorSynonymsAccepted(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('text', 'varchar'),
            self::COLUMN,
            ['NOT_IN' => ['a'], 'not_like' => 'b%']
        );

        $this->assertSame("attr_value NOT IN ('a') AND attr_value NOT LIKE 'b%'", $result);
    }

    /**
     * Test single value of IN is wrapped into a list
     */
    public function testInWithSingleValueIsWrapped(): void
    {
        $result = $this->subject->build($this->createAttribute('text', 'decimal'), self::COLUMN, ['in' => '5']);

        $this->assertSame("attr_value IN ('5')", $result);
    }

    /**
     * Test invalid operator values are rejected
     *
     * @dataProvider invalidValueProvider
     * @param array $condition
     * @param string $frontendInput
     * @param string $message
     */
    public function testInvalidValueThrows(array $condition, string $frontendInput, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->subject->build($this->createAttribute($frontendInput, 'decimal'), self::COLUMN, $condition);
    }

    /**
     * @return array
     */
    public function invalidValueProvider(): array
    {
        return [
            'eq null' => [['eq' => null], 'select', 'Operator "eq" of attribute "color" expects a single value'],
            'eq list' => [['eq' => [1, 2]], 'text', 'Operator "eq" of attribute "color" expects a single value'],
            'in empty' => [['in' => []], 'select', 'Operator "in" of attribute "color" expects a non-empty list'],
            'in nested' => [['in' => [['a']]], 'text', 'Operator "in" of attribute "color" expects a non-empty list'],
            'null string' => [['null' => 'yes'], 'text', 'Operator "null" of attribute "color" expects true or false'],
        ];
    }

    // =========================================================================
    // Select attributes
    // =========================================================================

    /**
     * Test option label is resolved to option value
     */
    public function testSelectLabelResolvedToValue(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, ['eq' => 'Red']);

        $this->assertSame("attr_value IN ('58')", $result);
    }

    /**
     * Test plain option value is accepted
     */
    public function testSelectPlainOptionValue(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, '58');

        $this->assertSame("attr_value IN ('58')", $result);
    }

    /**
     * Test labels are matched case-insensitively
     */
    public function testSelectInResolvesLabelsCaseInsensitively(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, ['in' => ['red', 'BLUE']]);

        $this->assertSame("attr_value IN ('58','50')", $result);
    }

    /**
     * Test unknown option is rejected with the list of available options
     */
    public function testSelectUnknownOptionThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Unknown option "true" for attribute "color". Available options: Black, Blue, Red.'
        );

        $this->subject->build($this->createAttribute('select'), self::COLUMN, ['eq' => 'true']);
    }

    /**
     * Test label takes precedence over option value
     */
    public function testSelectLabelTakesPrecedenceOverOptionValue(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('select'),
            self::COLUMN,
            ['eq' => '8'],
            self::NUMERIC_LABEL_STORE_ID
        );

        $this->assertSame("attr_value IN ('12')", $result);
    }

    /**
     * Test LIKE is applied to option labels
     */
    public function testSelectLikeMatchesLabels(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, ['like' => 'bl%']);

        $this->assertSame("attr_value IN ('49','50')", $result);
    }

    /**
     * Test LIKE is not matched against option values
     */
    public function testSelectLikeIgnoresOptionValues(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No option of attribute "color" matches pattern "%5%"');

        $this->subject->build($this->createAttribute('select'), self::COLUMN, ['like' => '%5%']);
    }

    /**
     * Test NOT LIKE without matching options excludes nothing
     */
    public function testSelectNotLikeWithoutMatchesIsSkipped(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, ['not_like' => 'zz%']);

        $this->assertNull($result);
    }

    /**
     * Test excluded values of several operators are combined
     */
    public function testSelectNeqAndNinAreCombined(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('select'),
            self::COLUMN,
            ['neq' => 'Red', 'not_in' => ['Black']]
        );

        $this->assertSame("attr_value NOT IN ('58','49')", $result);
    }

    /**
     * Test included values can come from one operator only
     */
    public function testSelectEqWithLikeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Use only one of eq, in and like for option attribute "color"');

        $this->subject->build($this->createAttribute('select'), self::COLUMN, ['eq' => 'Red', 'like' => 'bl%']);
    }

    /**
     * Test NEQ excludes resolved option value
     */
    public function testSelectNeq(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, ['neq' => 'Red']);

        $this->assertSame("attr_value NOT IN ('58')", $result);
    }

    /**
     * Test null alternative is combined with OR
     */
    public function testSelectNinWithNullAlternative(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('select'),
            self::COLUMN,
            ['nin' => ['Red'], 'null' => true]
        );

        $this->assertSame("((attr_value NOT IN ('58')) OR attr_value IS NULL)", $result);
    }

    /**
     * Test JSON-encoded condition is decoded
     */
    public function testSelectJsonCondition(): void
    {
        $result = $this->subject->build($this->createAttribute('select'), self::COLUMN, '{"eq":"Blue"}');

        $this->assertSame("attr_value IN ('50')", $result);
    }

    /**
     * Test store labels and admin labels are both accepted
     */
    public function testSelectResolvesStoreAndAdminLabels(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('select'),
            self::COLUMN,
            ['in' => ['Rouge', 'Blue']],
            2
        );

        $this->assertSame("attr_value IN ('58','50')", $result);
    }

    /**
     * Test comparison operators are rejected for option attributes
     */
    public function testSelectComparisonOperatorThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operator "gt" is not supported for option attribute "color"');

        $this->subject->build($this->createAttribute('select'), self::COLUMN, ['gt' => 'Red']);
    }

    /**
     * Test boolean values are matched as 1 and 0
     */
    public function testBooleanValuesMatchOptionIds(): void
    {
        $attribute = $this->createAttribute('boolean', 'int');

        $resultFalse = $this->buildWithOptions($attribute, ['1' => 'Yes', '0' => 'No'], false);
        $resultTrue = $this->buildWithOptions($attribute, ['1' => 'Yes', '0' => 'No'], true);

        $this->assertSame("attr_value IN ('0')", $resultFalse);
        $this->assertSame("attr_value IN ('1')", $resultTrue);
    }

    /**
     * Test LIKE with a list of patterns is rejected for option attribute
     */
    public function testSelectLikeWithArrayThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operator "like" of attribute "color" expects a single pattern string');

        $this->subject->build($this->createAttribute('select'), self::COLUMN, ['like' => ['Bl%']]);
    }

    // =========================================================================
    // Multiselect attributes
    // =========================================================================

    /**
     * Test multiselect EQ uses FIND_IN_SET
     */
    public function testMultiselectEq(): void
    {
        $result = $this->subject->build($this->createAttribute('multiselect', 'text'), self::COLUMN, 'Red');

        $this->assertSame("(FIND_IN_SET('58', attr_value))", $result);
    }

    /**
     * Test multiselect NIN negates all FIND_IN_SET matches
     */
    public function testMultiselectNin(): void
    {
        $result = $this->subject->build(
            $this->createAttribute('multiselect', 'text'),
            self::COLUMN,
            ['nin' => ['Red', 'Black']]
        );

        $this->assertSame("NOT (FIND_IN_SET('58', attr_value) OR FIND_IN_SET('49', attr_value))", $result);
    }

    /**
     * Build condition with a builder whose attribute has the given options
     *
     * @param Attribute $attribute
     * @param array $options
     * @param mixed $condition
     * @return string|null
     */
    private function buildWithOptions(Attribute $attribute, array $options, mixed $condition): ?string
    {
        $provider = $this->createMock(AttributeProvider::class);
        $provider->method('hasOptions')->willReturn(true);
        $provider->method('isMultiselect')->willReturn(false);
        $provider->method('getOptions')->willReturn($options);

        $connectionMock = $this->createMock(AdapterInterface::class);
        $connectionMock->method('quote')->willReturnCallback(fn ($value): string => "'" . $value . "'");
        $resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $resourceConnectionMock->method('getConnection')->willReturn($connectionMock);

        $builder = new AttributeConditionBuilder(
            new ConditionApplier($this->createMock(DateTimeHelper::class), $resourceConnectionMock),
            $provider
        );

        return $builder->build($attribute, self::COLUMN, $condition);
    }
}
