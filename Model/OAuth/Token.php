<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\OAuth;

use Freento\Mcp\Model\ResourceModel\OAuth\Token as TokenResource;
use Magento\Framework\Model\AbstractModel;

/**
 * Access token of an MCP client; only its hash is stored.
 */
class Token extends AbstractModel
{
    public const ENTITY_ID = 'entity_id';
    public const PROFILE_ID = 'profile_id';
    public const ADMIN_USER_ID = 'admin_user_id';
    public const TOKEN_HASH = 'token_hash';
    public const CREATED_AT = 'created_at';
    public const LAST_USED_AT = 'last_used_at';

    /**
     * @inheritDoc
     */
    protected function _construct(): void
    {
        $this->_init(TokenResource::class);
    }

    /**
     * Get MCP client id
     *
     * @return int|null
     */
    public function getProfileId(): ?int
    {
        $value = $this->getData(self::PROFILE_ID);
        return $value !== null ? (int)$value : null;
    }

    /**
     * Set MCP client id
     *
     * @param int $profileId
     * @return $this
     */
    public function setProfileId(int $profileId): self
    {
        return $this->setData(self::PROFILE_ID, $profileId);
    }

    /**
     * Get admin user the token was issued to
     *
     * @return int|null
     */
    public function getAdminUserId(): ?int
    {
        $value = $this->getData(self::ADMIN_USER_ID);
        return $value !== null ? (int)$value : null;
    }

    /**
     * Set admin user the token was issued to
     *
     * @param int|null $adminUserId
     * @return $this
     */
    public function setAdminUserId(?int $adminUserId): self
    {
        return $this->setData(self::ADMIN_USER_ID, $adminUserId);
    }

    /**
     * Get token hash
     *
     * @return string|null
     */
    public function getTokenHash(): ?string
    {
        return $this->getData(self::TOKEN_HASH);
    }

    /**
     * Set token hash
     *
     * @param string $tokenHash
     * @return $this
     */
    public function setTokenHash(string $tokenHash): self
    {
        return $this->setData(self::TOKEN_HASH, $tokenHash);
    }

    /**
     * Get created at
     *
     * @return string|null
     */
    public function getCreatedAt(): ?string
    {
        return $this->getData(self::CREATED_AT);
    }

    /**
     * Get last used at
     *
     * @return string|null
     */
    public function getLastUsedAt(): ?string
    {
        return $this->getData(self::LAST_USED_AT);
    }

    /**
     * Set last used at
     *
     * @param string $lastUsedAt
     * @return $this
     */
    public function setLastUsedAt(string $lastUsedAt): self
    {
        return $this->setData(self::LAST_USED_AT, $lastUsedAt);
    }
}
