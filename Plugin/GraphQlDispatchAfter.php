<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Plugin;

use GhostUnicorns\WebapiLogs\Model\Config;
use GhostUnicorns\WebapiLogs\Model\LogHandle;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Throwable;

/**
 * Registered on Magento\GraphQl\Controller\GraphQl in etc/graphql/di.xml, see GraphQlDispatchBefore.
 */
class GraphQlDispatchAfter
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var DateTime
     */
    private $date;

    /**
     * @var LogHandle
     */
    private $logHandle;

    /**
     * @param Config $config
     * @param DateTime $date
     * @param LogHandle $logHandle
     */
    public function __construct(
        Config $config,
        DateTime $date,
        LogHandle $logHandle
    ) {
        $this->config = $config;
        $this->date = $date;
        $this->logHandle = $logHandle;
    }

    /**
     * @param FrontControllerInterface $subject
     * @param mixed $result
     * @param RequestInterface $request
     * @return mixed
     */
    public function afterDispatch(FrontControllerInterface $subject, $result, RequestInterface $request)
    {
        try {
            if ($this->config->isEnabled()
                && $this->config->isGraphQlEnabled()
                && (
                    !$request->isXmlHttpRequest()
                    || !$this->config->isAjaxCallsDisabled()
                )
            ) {
                // GraphQL reports most errors in the body with status 200.
                $responseCode = method_exists($result, 'getStatusCode') ? (string)$result->getStatusCode() : '';
                $responseBody = method_exists($result, 'getContent') ? (string)$result->getContent() : '';
                $this->logHandle->after($responseCode, $responseBody, $this->date->gmtDate());
            }
        } catch (Throwable $exception) {
            // Logging must never change the API response.
            unset($exception);
        }
        return $result;
    }
}
