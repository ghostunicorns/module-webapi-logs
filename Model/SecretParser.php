<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Model;

/**
 * Masks credentials and other sensitive values before a log row is stored.
 *
 * A key is sensitive when its normalized form (lowercase, letters and digits only) contains one of the
 * normalized secret words, so "password" also covers "newPassword", "current_password" and "PASSWORD".
 * The baseline words are always applied, whatever the configuration; the words configured in the admin
 * are added on top of them when secret mode is enabled.
 */
class SecretParser
{
    public const MASK = '********';

    /**
     * Stored instead of the value when masking cannot be completed: nothing unmasked is ever stored.
     */
    public const MASKING_FAILED = '[not stored: the value could not be masked]';

    /**
     * Bodies up to this size are parsed as JSON; larger ones are cut first and masked as text.
     */
    private const JSON_PARSE_LIMIT = 2097152;

    /**
     * Sensitive in every installation: credentials, bearer tokens, payment data.
     */
    private const BASELINE_WORDS = [
        'password',
        'passwd',
        'token',
        'secret',
        'authorization',
        'cookie',
        'apikey',
        'privatekey',
        'confirmationkey',
        'otp',
        'nonce',
        'publichash',
        'ccnumber',
        'cccid',
        'cardnumber',
        'cvv',
        'cvc',
        'securitycode',
        'additionaldata',
    ];

    /**
     * Path segments that carry a bearer value: guest cart ids and password reset tokens.
     */
    private const SENSITIVE_PATH_PATTERN = '#(/(?:guest-carts|resetLinkToken)/)[^/?\#]++#i';

    /**
     * @var Config
     */
    private $config;

    /**
     * @var string[]|null
     */
    private $words;

    /**
     * @param Config $config
     */
    public function __construct(
        Config $config
    ) {
        $this->config = $config;
    }

    /**
     * @return string
     */
    public function parseIp(): string
    {
        return '***.***.***.***';
    }

    /**
     * Kept for backward compatibility.
     *
     * @param string $header
     * @return string
     */
    public function parseHeades(string $header): string
    {
        return $this->maskHeaders($header);
    }

    /**
     * Kept for backward compatibility.
     *
     * @param string $body
     * @return string
     */
    public function parseBody(string $body): string
    {
        return $this->maskBody($body, 0);
    }

    /**
     * @param string $headers Raw header block, one "Name: value" per line
     * @return string
     */
    public function maskHeaders(string $headers): string
    {
        $lines = preg_split('/\r\n|\n|\r/', $headers);
        if ($lines === false) {
            return self::MASKING_FAILED;
        }

        foreach ($lines as $index => $line) {
            $colon = strpos($line, ':');
            if ($colon === false) {
                continue;
            }
            $name = substr($line, 0, $colon);
            if ($this->isSensitiveKey($name)) {
                $lines[$index] = $name . ': ' . self::MASK;
            }
        }

        return implode("\r\n", $lines);
    }

    /**
     * @param string $url
     * @return string
     */
    public function maskUrl(string $url): string
    {
        $masked = preg_replace(self::SENSITIVE_PATH_PATTERN, '$1' . self::MASK, $url);
        if ($masked === null) {
            return self::MASKING_FAILED;
        }

        $queryStart = strpos($masked, '?');
        if ($queryStart === false) {
            return $masked;
        }

        $query = $this->maskQueryPairs(substr($masked, $queryStart));
        if ($query === null) {
            return self::MASKING_FAILED;
        }

        return substr($masked, 0, $queryStart) . $query;
    }

    /**
     * Masks a request or response body and cuts it to the given number of bytes.
     *
     * A body that is a bare JSON string (the response of the token endpoints, a guest cart id) is masked whole.
     *
     * @param string $body
     * @param int $maxLength Zero or less keeps the whole body
     * @return string
     */
    public function maskBody(string $body, int $maxLength): string
    {
        if ($body === '') {
            return '';
        }

        $length = strlen($body);
        if ($length <= self::JSON_PARSE_LIMIT || $maxLength <= 0) {
            $json = $this->maskJson($body);
            if ($json !== null) {
                return $this->cut($json, $maxLength, strlen($json));
            }
            $text = $this->maskText($body);
            return $text === null ? self::MASKING_FAILED : $this->cut($text, $maxLength, strlen($text));
        }

        // Too large to parse: cut first, then mask what is kept, including a pair left open by the cut.
        $text = $this->maskText(substr($body, 0, $maxLength));
        return $text === null ? self::MASKING_FAILED : $this->cut($text, $maxLength, $length);
    }

    /**
     * @param string $value
     * @param int $maxLength
     * @param int $originalLength
     * @return string
     */
    private function cut(string $value, int $maxLength, int $originalLength): string
    {
        if ($maxLength <= 0 || (strlen($value) <= $maxLength && $originalLength <= $maxLength)) {
            return $value;
        }

        return substr($value, 0, $maxLength) . sprintf("\n[truncated: %d bytes in total]", $originalLength);
    }

    /**
     * @param string $body
     * @return string|null Null when the body is not JSON
     */
    private function maskJson(string $body): ?string
    {
        $trimmed = ltrim($body);
        if ($trimmed === '' || strpos('{["', $trimmed[0]) === false) {
            return null;
        }

        $data = json_decode($body, false, 512, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        if (is_string($data)) {
            return self::MASK;
        }

        $encoded = json_encode(
            $this->maskValue($data),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );

        return $encoded === false ? self::MASKING_FAILED : $encoded;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function maskValue($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->maskValue($item);
            }
            return $value;
        }

        if (is_object($value)) {
            foreach (get_object_vars($value) as $key => $item) {
                $value->{$key} = $this->isSensitiveKey((string)$key) ? self::MASK : $this->maskValue($item);
            }
        }

        return $value;
    }

    /**
     * Best-effort masking for bodies that are not valid JSON: XML, truncated JSON, query strings.
     *
     * @param string $text
     * @return string|null Null when a regular expression fails
     */
    private function maskText(string $text): ?string
    {
        $isSensitive = function (string $key): bool {
            return $this->isSensitiveKey(stripcslashes($key));
        };

        // "key": "value" and "key": value
        $text = preg_replace_callback(
            '/"((?:[^"\\\\]++|\\\\.)*+)"(\s*+:\s*+)("(?:[^"\\\\]++|\\\\.)*+"|[^,}\]\s]++)/',
            static function (array $match) use ($isSensitive): string {
                return $isSensitive($match[1]) ? '"' . $match[1] . '"' . $match[2] . '"' . self::MASK . '"' : $match[0];
            },
            $text
        );
        if ($text === null) {
            return null;
        }

        // "key": "value left open by a cut at the end of the text
        $text = preg_replace_callback(
            '/"((?:[^"\\\\]++|\\\\.)*+)"(\s*+:\s*+)"(?:[^"\\\\]++|\\\\.)*+\\\\?$/',
            static function (array $match) use ($isSensitive): string {
                return $isSensitive($match[1]) ? '"' . $match[1] . '"' . $match[2] . '"' . self::MASK . '"' : $match[0];
            },
            $text
        );
        if ($text === null) {
            return null;
        }

        $text = $this->maskXml($text);
        if ($text === null) {
            return null;
        }

        return $this->maskQueryPairs($text);
    }

    /**
     * @param string $text
     * @param int $depth
     * @return string|null
     */
    private function maskXml(string $text, int $depth = 0): ?string
    {
        if ($depth > 32 || strpos($text, '<') === false) {
            return $text;
        }

        $text = preg_replace_callback(
            '/<([A-Za-z_][\w:.\-]*+)(\s[^>]*+)?>(.*?)<\/\1\s*+>/s',
            function (array $match) use ($depth): string {
                $open = '<' . $match[1] . ($match[2] ?? '') . '>';
                $close = '</' . $match[1] . '>';
                if ($this->isSensitiveKey($this->localName($match[1]))) {
                    return $open . self::MASK . $close;
                }
                $inner = $this->maskXml($match[3], $depth + 1);
                return $open . ($inner ?? self::MASKING_FAILED) . $close;
            },
            $text
        );
        if ($text === null) {
            return null;
        }

        // <key>value left open by a cut at the end of the text
        return preg_replace_callback(
            '/<([A-Za-z_][\w:.\-]*+)(\s[^>]*+)?>([^<]*+)$/',
            function (array $match): string {
                if ($match[3] === '' || !$this->isSensitiveKey($this->localName($match[1]))) {
                    return $match[0];
                }
                return '<' . $match[1] . ($match[2] ?? '') . '>' . self::MASK;
            },
            $text
        );
    }

    /**
     * @param string $text
     * @return string|null
     */
    private function maskQueryPairs(string $text): ?string
    {
        return preg_replace_callback(
            '/(^|[?&;\s])([^=&;\s?#]++)=([^&;\s#]*+)/',
            function (array $match): string {
                if ($match[3] === '' || !$this->isSensitiveKey(rawurldecode($match[2]))) {
                    return $match[0];
                }
                return $match[1] . $match[2] . '=' . self::MASK;
            },
            $text
        );
    }

    /**
     * @param string $name
     * @return string
     */
    private function localName(string $name): string
    {
        $colon = strrpos($name, ':');
        return $colon === false ? $name : substr($name, $colon + 1);
    }

    /**
     * @param string $key
     * @return bool
     */
    private function isSensitiveKey(string $key): bool
    {
        $normalized = $this->normalize($key);
        if ($normalized === '') {
            return false;
        }

        foreach ($this->getWords() as $word) {
            if (strpos($normalized, $word) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[]
     */
    private function getWords(): array
    {
        if ($this->words === null) {
            $words = self::BASELINE_WORDS;
            if ($this->config->isSecretMode()) {
                foreach ($this->config->getSecrets() as $secret) {
                    $words[] = $this->normalize($secret);
                }
            }
            $this->words = array_values(array_unique(array_filter($words, 'strlen')));
        }

        return $this->words;
    }

    /**
     * @param string $value
     * @return string
     */
    private function normalize(string $value): string
    {
        return (string)preg_replace('/[^a-z0-9]++/', '', strtolower($value));
    }
}
