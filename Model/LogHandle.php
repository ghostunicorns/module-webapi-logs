<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Model;

use Throwable;
use Psr\Log\LoggerInterface as Logger;
use GhostUnicorns\WebapiLogs\Model\ResourceModel\LogResourceModel;

class LogHandle
{
    private $lastLog;

    /**
     * @var LogFactory
     */
    private $logFactory;

    /**
     * @var LogResourceModel
     */
    private $logResourceModel;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var SecretParser
     */
    private $secretParser;

    /**
     * @param LogFactory $logFactory
     * @param LogResourceModel $logResourceModel
     * @param SecretParser $secretParser
     * @param Config $config
     * @param Logger $logger
     */
    public function __construct(
        LogFactory $logFactory,
        LogResourceModel $logResourceModel,
        SecretParser $secretParser,
        Config $config,
        Logger $logger
    ) {
        $this->logFactory = $logFactory;
        $this->logResourceModel = $logResourceModel;
        $this->config = $config;
        $this->logger = $logger;
        $this->secretParser = $secretParser;
    }

    /**
     * @param string $requestMethod
     * @param string $requestorIp
     * @param string $requestPath
     * @param string $requestHeaders
     * @param string $requestBody
     * @param string $requestDateTime
     * @param bool $graphQl The request went to the GraphQL endpoint
     */
    public function before(
        string $requestMethod,
        string $requestorIp,
        string $requestPath,
        string $requestHeaders,
        string $requestBody,
        string $requestDateTime,
        bool $graphQl = false
    ) {
        $this->lastLog = null;

        try {
            $filter = $this->config->getFilterRequestPaths();

            // Only log this request if the path is not filtered.
            if ($this->filterRequestPath($requestPath, $filter)) {
                return;
            }

            if ($this->config->isSecretMode()) {
                $requestorIp = $this->secretParser->parseIp();
            }

            // Credentials, tokens and payment data are masked whatever the configuration.
            $maxFieldSize = $this->config->getMaxFieldSize();
            $requestPath = $this->secretParser->maskBody(
                $graphQl ? $this->secretParser->maskGraphQlUrl($requestPath) : $this->secretParser->maskUrl($requestPath),
                $maxFieldSize
            );
            $requestHeaders = $this->secretParser->maskBody(
                $this->secretParser->maskHeaders($requestHeaders),
                $maxFieldSize
            );
            $requestBody = $graphQl
                ? $this->secretParser->maskGraphQlBody($requestBody, $maxFieldSize)
                : $this->secretParser->maskBody($requestBody, $maxFieldSize);

            $log = $this->logFactory->create();
            $log->setData([
                'request_method' => substr($requestMethod, 0, 255),
                'requestor_ip' => substr($requestorIp, 0, 255),
                'request_url' => $requestPath,
                'request_headers' => $requestHeaders,
                'request_body' => $requestBody,
                'request_datetime' => $requestDateTime
            ]);
            $this->lastLog = $log;
        } catch (Throwable $exception) {
            $this->logger->error(__('Cant prepare webapi log because of error: %1', $exception->getMessage()));
        }
    }

    /**
     * @param string $responseCode
     * @param string $resposeBody
     * @param string $responseDateTime
     */
    public function after(
        string $responseCode,
        string $resposeBody,
        string $responseDateTime
    ) {
        if (!$this->lastLog) {
            return;
        }

        $log = $this->lastLog;
        $this->lastLog = null;

        try {
            $resposeBody = $this->secretParser->maskBody($resposeBody, $this->config->getMaxFieldSize());

            $log->setResponseBody($resposeBody);
            $log->setResponseCode(substr($responseCode, 0, 255));
            $log->setResponseDatetime($responseDateTime);
            $this->logResourceModel->insertRow($log->getData());
        } catch (Throwable $exception) {
            $this->logger->error(__('Cant complete webapi log save because of error: %1', $exception->getMessage()));
        }
    }

    /**
     * Check if request path is among the filters.
     *
     * @param string $requestPath
     * @param array  $filters
     *
     * @return bool
     */
    private function filterRequestPath(
        string $requestPath,
        array $filters
    ): bool {
        foreach ($filters as $filter) {
            if ($filter != '') {
                if (stripos($requestPath, $filter) !== false) {
                    return true;
                }
            }
        }
        return false;
    }
}
