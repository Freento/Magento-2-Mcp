<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\OAuth\Token;

use Freento\Mcp\Model\OAuth\Token;
use Freento\Mcp\Model\ResourceModel\OAuth\Token as TokenResource;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;

class Collection extends AbstractCollection
{
    /**
     * @var string
     */
    protected $_idFieldName = 'entity_id';

    /**
     * @inheritdoc
     */
    protected function _construct(): void
    {
        $this->_init(Token::class, TokenResource::class);
    }

    /**
     * Join Admin Data
     *
     * @return Collection
     */
    public function joinAdminData()
    {
        $adminUser = $this->getTable('admin_user');
        $this->getSelect()->joinLeft(
            ['admin_user' => $adminUser],
            'admin_user.user_id = main_table.admin_user_id',
            ['admin_email' => 'email', 'admin_username' => 'username']
        );

        return $this;
    }
}
