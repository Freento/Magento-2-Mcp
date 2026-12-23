<?php

declare(strict_types=1);

namespace Freento\Mcp\Controller\Adminhtml\OAuthClient;

use Freento\Mcp\Service\OAuth\TokenService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;

/**
 * Revokes one access token of an MCP client, or all of them.
 */
class RevokeToken extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Freento_Mcp::oauth_clients';

    /**
     * @param Context $context
     * @param JsonFactory $jsonFactory
     * @param TokenService $tokenService
     */
    public function __construct(
        Context $context,
        private JsonFactory $jsonFactory,
        private TokenService $tokenService
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $result = $this->jsonFactory->create();

        $entityId = (int)$this->getRequest()->getParam('entity_id');
        $tokenId = (int)$this->getRequest()->getParam('token_id');
        $revokeAll = (bool)$this->getRequest()->getParam('all');
        if (!$entityId || (!$tokenId && !$revokeAll)) {
            return $result->setData([
                'success' => false,
                'message' => __('Client ID and token ID are required.')
            ]);
        }

        try {
            if ($revokeAll) {
                $message = __('%1 token(s) revoked.', $this->tokenService->revokeProfileTokens($entityId));
            } else {
                $message = $this->tokenService->revokeProfileToken($tokenId, $entityId)
                    ? __('Token revoked.')
                    : __('Token not found.');
            }

            return $result->setData([
                'success' => true,
                'message' => $message
            ]);
        } catch (LocalizedException $e) {
            return $result->setData([
                'success' => false,
                'message' => __('Failed to revoke token: %1', $e->getMessage())
            ]);
        }
    }
}
