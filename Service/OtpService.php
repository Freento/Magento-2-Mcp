<?php

declare(strict_types=1);

namespace Freento\Mcp\Service;

use Freento\Mcp\Model\OAuth\ClientFactory;
use Freento\Mcp\Model\OAuth\Otp;
use Freento\Mcp\Model\OAuth\OtpFactory;
use Freento\Mcp\Model\ResourceModel\OAuth\Client as ClientResource;
use Freento\Mcp\Model\ResourceModel\OAuth\Otp as OtpResource;
use Magento\Framework\Exception\AlreadyExistsException;
use Magento\Framework\Exception\LocalizedException;

/**
 * One-time passwords of MCP clients: several may be active at once, each works a single time.
 */
class OtpService
{
    private const OTP_EXPIRATION_HOURS = 24;

    /**
     * @param OtpFactory $otpFactory
     * @param OtpResource $otpResource
     * @param ClientFactory $clientFactory
     * @param ClientResource $clientResource
     * @param TokenGenerator $tokenGenerator
     */
    public function __construct(
        private OtpFactory $otpFactory,
        private OtpResource $otpResource,
        private ClientFactory $clientFactory,
        private ClientResource $clientResource,
        private TokenGenerator $tokenGenerator
    ) {
    }

    /**
     * Generate a one-time password for an MCP client
     *
     * @param int $clientEntityId
     * @param int $adminUserId Admin user the access obtained with the password is issued to
     * @param int $expirationHours
     * @return string Plain password (shown once)
     * @throws AlreadyExistsException
     * @throws LocalizedException
     */
    public function generateOtp(
        int $clientEntityId,
        int $adminUserId,
        int $expirationHours = self::OTP_EXPIRATION_HOURS
    ): string {
        $plainOtp = $this->tokenGenerator->generate();
        $otp = $this->otpFactory->create()
            ->setClientEntityId($clientEntityId)
            ->setAdminUserId($adminUserId)
            ->setOtpHash($this->tokenGenerator->hash($plainOtp))
            ->setExpiresAt(date('Y-m-d H:i:s', time() + ($expirationHours * 3600)));
        $this->otpResource->save($otp);

        return $plainOtp;
    }

    /**
     * Find a valid one-time password of an active MCP client
     *
     * @param string $otp
     * @param string $clientId Public id of the MCP client the password must belong to
     * @return Otp|null
     */
    public function validateOtp(string $otp, string $clientId): ?Otp
    {
        $otpModel = $this->otpFactory->create();
        $this->otpResource->load($otpModel, $this->tokenGenerator->hash(trim($otp)), Otp::OTP_HASH);
        if (!$otpModel->getId() || $otpModel->isExpired()) {
            return null;
        }

        $client = $this->clientFactory->create();
        $this->clientResource->load($client, $otpModel->getClientEntityId());
        if (!$client->getId() || !$client->isActive() || $client->getClientId() !== $clientId) {
            return null;
        }

        return $otpModel;
    }

    /**
     * Use up a one-time password
     *
     * @param Otp $otp
     * @return bool False when it was already used
     * @throws LocalizedException
     */
    public function consumeOtp(Otp $otp): bool
    {
        return $this->otpResource->deleteIfExists((int)$otp->getId());
    }

    /**
     * Delete expired one-time passwords of all MCP clients
     *
     * @return int Number of deleted passwords
     * @throws LocalizedException
     */
    public function deleteExpired(): int
    {
        return $this->otpResource->deleteExpired();
    }

    /**
     * Count not expired one-time passwords of an MCP client
     *
     * @param int $clientEntityId
     * @return int
     * @throws LocalizedException
     */
    public function countActive(int $clientEntityId): int
    {
        return $this->otpResource->countActive($clientEntityId);
    }
}
