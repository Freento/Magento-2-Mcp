<?php

declare(strict_types=1);

namespace Freento\Mcp\Service\OAuth;

use Freento\Mcp\Model\OAuth\Client;
use Freento\Mcp\Model\OAuth\ClientFactory;
use Freento\Mcp\Model\OAuth\Token;
use Freento\Mcp\Model\OAuth\TokenFactory;
use Freento\Mcp\Model\ResourceModel\OAuth\Client as ClientResource;
use Freento\Mcp\Model\ResourceModel\OAuth\Token as TokenResource;
use Freento\Mcp\Service\TokenGenerator;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Issues, verifies and revokes access tokens of MCP clients.
 */
class TokenService
{
    /**
     * @param TokenFactory $tokenFactory
     * @param TokenResource $tokenResource
     * @param TokenGenerator $tokenGenerator
     * @param ClientFactory $clientFactory
     * @param ClientResource $clientResource
     */
    public function __construct(
        private TokenFactory $tokenFactory,
        private TokenResource $tokenResource,
        private TokenGenerator $tokenGenerator,
        private ClientFactory $clientFactory,
        private ClientResource $clientResource
    ) {
    }

    /**
     * Issue a new access token for an MCP client; the existing tokens keep working
     *
     * @param int $profileId
     * @param int|null $adminId Admin user the token is issued to
     * @return string Plain access token (shown once)
     * @throws AlreadyExistsException
     */
    public function issue(int $profileId, ?int $adminId): string
    {
        $accessToken = $this->tokenGenerator->generate();
        $token = $this->tokenFactory->create()
            ->setProfileId($profileId)
            ->setAdminUserId($adminId)
            ->setTokenHash($this->tokenGenerator->hash($accessToken));
        $this->tokenResource->save($token);

        return $accessToken;
    }

    /**
     * Get the active MCP client an access token belongs to and record the use of the token
     *
     * @param string $accessToken
     * @return Client|null
     * @throws LocalizedException
     */
    public function getClientByToken(string $accessToken): ?Client
    {
        $token = $this->tokenFactory->create();
        $this->tokenResource->load($token, $this->tokenGenerator->hash($accessToken), Token::TOKEN_HASH);
        if (!$token->getId()) {
            return null;
        }

        $client = $this->clientFactory->create();
        $this->clientResource->load($client, $token->getProfileId());
        if (!$client->getId() || !$client->isActive()) {
            return null;
        }

        $this->tokenResource->updateLastUsedAt((int)$token->getId());

        return $client;
    }

    /**
     * Revoke a token of an MCP client
     *
     * @param int $tokenId
     * @param int $profileId
     * @return bool Whether the token was found and revoked
     * @throws \Exception
     */
    public function revokeProfileToken(int $tokenId, int $profileId): bool
    {
        $token = $this->tokenFactory->create();
        $this->tokenResource->load($token, $tokenId);
        if (!$token->getId() || $token->getProfileId() !== $profileId) {
            return false;
        }

        $this->tokenResource->delete($token);

        return true;
    }

    /**
     * Revoke all tokens of an MCP client
     *
     * @param int $profileId
     * @return int Number of revoked tokens
     * @throws LocalizedException
     */
    public function revokeProfileTokens(int $profileId): int
    {
        return $this->tokenResource->deleteProfileTokens($profileId);
    }
}
