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
 * Registered on Magento\GraphQl\Controller\GraphQl in etc/graphql/di.xml. The subject is typed by its interface
 * so that this class does not depend on Magento_GraphQl, which an installation may have removed.
 */
class GraphQlDispatchBefore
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
     * @param RequestInterface $request
     * @return array
     */
    public function beforeDispatch(FrontControllerInterface $subject, RequestInterface $request)
    {
        try {
            if ($this->config->isEnabled()
                && $this->config->isGraphQlEnabled()
                && (
                    !$request->isXmlHttpRequest()
                    || !$this->config->isAjaxCallsDisabled()
                )
            ) {
                $this->logHandle->before(
                    (string)$request->getMethod(),
                    (string)$request->getClientIp(),
                    (string)$request->getUriString(),
                    (string)$request->getHeaders()->toString(),
                    (string)$request->getContent(),
                    $this->date->gmtDate(),
                    true
                );
            }
        } catch (Throwable $exception) {
            // Logging must never change the API response.
            unset($exception);
        }
        return [$request];
    }
}
