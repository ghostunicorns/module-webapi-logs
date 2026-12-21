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
        'cartid',
        'createemptycart',
        'createguestcart',
    ];

    /**
     * Key of a payment method object: REST "paymentMethod", GraphQL "payment_method".
     *
     * Its scalar members (code, method, purchase order number) are kept; the objects nested in it carry the
     * method's own data, such as nonces and card details, and are masked whole.
     */
    private const PAYMENT_METHOD_KEY = 'paymentmethod';

    /**
     * How a GraphQL variable is masked, from the place the document uses it: as a sensitive value, as a
     * payment method object, or as a member of a payment method object (masked when it is an object).
     */
    private const GRAPHQL_VARIABLE_SENSITIVE = 'sensitive';
    private const GRAPHQL_VARIABLE_PAYMENT_METHOD = 'payment_method';
    private const GRAPHQL_VARIABLE_PAYMENT_MEMBER = 'payment_member';

    /**
     * One token of a GraphQL document, matched at the current offset. A string left open by a cut is still a
     * string, so that its value is masked.
     */
    private const GRAPHQL_TOKEN_PATTERN = '/\G(?:'
        . '(?<skip>[\s,]++|\#[^\n\r]*+)'
        . '|(?<block>"""(?:\\\\"""|(?!""")[\s\S])*+(?:"""|\z))'
        . '|(?<string>"(?:[^"\\\\\n\r]++|\\\\.)*+(?:"|\z|(?=[\n\r])))'
        . '|(?<number>-?\d++(?:\.\d++)?(?:[eE][+-]?\d++)?)'
        . '|(?<name>[_A-Za-z][_0-9A-Za-z]*+)'
        . '|(?<punct>\.\.\.|[!$&():=@\[\]{|}])'
        . '|(?<other>[\s\S])'
        . ')/';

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
                if ($this->isSensitiveKey((string)$key)) {
                    $value->{$key} = self::MASK;
                } elseif (is_object($item) && $this->normalize((string)$key) === self::PAYMENT_METHOD_KEY) {
                    $value->{$key} = $this->maskPaymentMethod($item);
                } else {
                    $value->{$key} = $this->maskValue($item);
                }
            }
        }

        return $value;
    }

    /**
     * @param object $paymentMethod
     * @return object
     */
    private function maskPaymentMethod($paymentMethod)
    {
        foreach (get_object_vars($paymentMethod) as $key => $item) {
            if (is_object($item) || is_array($item) || $this->isSensitiveKey((string)$key)) {
                $paymentMethod->{$key} = self::MASK;
            }
        }

        return $paymentMethod;
    }

    /**
     * Masks the body of a GraphQL request: the literal values its document passes to sensitive arguments,
     * its variables, and anything else by key, like maskBody().
     *
     * @param string $body
     * @param int $maxLength Zero or less keeps the whole body
     * @return string
     */
    public function maskGraphQlBody(string $body, int $maxLength): string
    {
        if ($body === '') {
            return '';
        }

        // The document can only be told apart from the rest of the body once the JSON is decoded.
        if (strlen($body) > self::JSON_PARSE_LIMIT) {
            return self::MASKING_FAILED;
        }

        $data = json_decode($body, false, 512, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // A bare document, as sent with Content-Type: application/graphql.
            $document = $this->maskGraphQlDocument($body);
            $text = $document === null ? null : $this->maskText($document);
            return $text === null ? self::MASKING_FAILED : $this->cut($text, $maxLength, strlen($text));
        }

        $masked = $this->maskGraphQlRequest($data);
        $encoded = $masked === null ? false : json_encode(
            $masked,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );

        return $encoded === false ? self::MASKING_FAILED : $this->cut($encoded, $maxLength, strlen($encoded));
    }

    /**
     * Masks a GraphQL url, whose query string carries the document and the variables of a GET request.
     *
     * @param string $url
     * @return string
     */
    public function maskGraphQlUrl(string $url): string
    {
        $queryStart = strpos($url, '?');
        if ($queryStart === false) {
            return $this->maskUrl($url);
        }

        $pairs = explode('&', substr($url, $queryStart + 1));
        $variables = [];
        // The document goes first, because it tells which variables are sensitive.
        foreach (['query', 'variables'] as $parameter) {
            foreach ($pairs as $index => $pair) {
                $equals = strpos($pair, '=');
                if ($equals === false || urldecode(substr($pair, 0, $equals)) !== $parameter) {
                    continue;
                }
                $value = urldecode(substr($pair, $equals + 1));
                $masked = $parameter === 'query'
                    ? $this->maskGraphQlDocument($value, $variables)
                    : $this->maskGraphQlVariables($value, $variables);
                if (!is_string($masked)) {
                    return self::MASKING_FAILED;
                }
                $pairs[$index] = substr($pair, 0, $equals + 1) . rawurlencode($masked);
            }
        }

        return $this->maskUrl(substr($url, 0, $queryStart + 1) . implode('&', $pairs));
    }

    /**
     * @param mixed $data Decoded JSON body
     * @return mixed Null when the document cannot be masked
     */
    private function maskGraphQlRequest($data)
    {
        if (is_string($data)) {
            return $this->maskGraphQlDocument($data);
        }

        if (is_array($data)) {
            foreach ($data as $index => $operation) {
                $data[$index] = $this->maskGraphQlRequest($operation);
                if ($data[$index] === null) {
                    return null;
                }
            }
            return $data;
        }

        if (!is_object($data)) {
            return $data;
        }

        $variables = [];
        if (isset($data->query) && is_string($data->query)) {
            $data->query = $this->maskGraphQlDocument($data->query, $variables);
            if ($data->query === null) {
                return null;
            }
        }
        if (isset($data->variables)) {
            $data->variables = $this->maskGraphQlVariables($data->variables, $variables);
            if ($data->variables === null) {
                return null;
            }
        }

        return $this->maskValue($data);
    }

    /**
     * Masks the variables of a GraphQL request: by their own name, like any JSON key, and by the argument
     * the document passes them to, since currentPassword: $p leaves nothing sensitive in the name "p".
     *
     * @param mixed $variables Decoded object, or the JSON string some clients send
     * @param array $sensitive Variable name => GRAPHQL_VARIABLE_* kind, from maskGraphQlDocument()
     * @return mixed Null when the variables cannot be masked
     */
    private function maskGraphQlVariables($variables, array $sensitive)
    {
        if (is_string($variables)) {
            $decoded = json_decode($variables, false, 512, JSON_BIGINT_AS_STRING);
            if (json_last_error() !== JSON_ERROR_NONE || !is_object($decoded)) {
                return $this->maskJson($variables) ?? $this->maskText($variables);
            }
            $encoded = json_encode(
                $this->maskGraphQlVariables($decoded, $sensitive),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
            );
            return $encoded === false ? null : $encoded;
        }

        if (!is_object($variables)) {
            return $this->maskValue($variables);
        }

        foreach ($sensitive as $name => $kind) {
            if (!property_exists($variables, (string)$name)) {
                continue;
            }
            $value = $variables->{$name};
            if ($kind === self::GRAPHQL_VARIABLE_PAYMENT_METHOD && is_object($value)) {
                $variables->{$name} = $this->maskPaymentMethod($value);
            } elseif ($kind !== self::GRAPHQL_VARIABLE_PAYMENT_MEMBER || is_object($value) || is_array($value)) {
                $variables->{$name} = self::MASK;
            }
        }

        return $this->maskValue($variables);
    }

    /**
     * Masks the literal values a GraphQL document passes to sensitive arguments and input fields, as in
     * generateCustomerToken(email: "a@b.c", password: "..."). Variables are masked as JSON, not here.
     *
     * @param string $document
     * @param array $variables Filled with variable name => GRAPHQL_VARIABLE_* kind, for maskGraphQlVariables()
     * @return string|null Null when a regular expression fails
     */
    private function maskGraphQlDocument(string $document, array &$variables = []): ?string
    {
        $length = strlen($document);
        $offset = 0;
        $output = '';
        // Open braces, brackets and parentheses: the key a value object or list belongs to, and its masking:
        // 0 by key, 1 a payment method object (its scalars are kept), 2 everything inside is masked, as for
        // an object passed to a sensitive key or nested in a payment method.
        $stack = [];
        $lastName = null;
        $pendingKey = null;
        // Set by "$": the key and masking of the place where the variable named next is used.
        $variableUse = null;

        while ($offset < $length) {
            if (!preg_match(self::GRAPHQL_TOKEN_PATTERN, $document, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                return null;
            }
            $token = $match[0];
            $offset += strlen($token);
            $top = $stack === [] ? null : $stack[count($stack) - 1];

            if ($match['skip'] !== null) {
                $output .= $token;
                continue;
            }

            if ($match['block'] !== null || $match['string'] !== null || $match['number'] !== null) {
                $variableUse = null;
                $key = $pendingKey ?? ($top !== null && $top['kind'] === 'list' ? $top['key'] : null);
                $mask = ($top !== null && $top['masking'] === 2)
                    || ($key !== null && $this->isSensitiveKey($key));
                $output .= $mask ? '"' . self::MASK . '"' : $token;
                $lastName = null;
                $pendingKey = null;
                continue;
            }

            $output .= $token;

            if ($match['name'] !== null) {
                if ($variableUse !== null) {
                    $this->classifyGraphQlVariable($token, $variableUse['key'], $variableUse['masking'], $variables);
                    $variableUse = null;
                    $lastName = null;
                } else {
                    $lastName = $token;
                }
                $pendingKey = null;
                continue;
            }

            $variableUse = null;
            if ($token === '$') {
                $variableUse = [
                    'key' => $pendingKey ?? ($top !== null && $top['kind'] === 'list' ? $top['key'] : null),
                    'masking' => $top['masking'] ?? 0,
                ];
                $lastName = null;
                $pendingKey = null;
                continue;
            }

            if ($token === ':') {
                $pendingKey = $lastName;
                $lastName = null;
                continue;
            }

            if ($token === '{' || $token === '[') {
                $key = $pendingKey ?? ($top !== null && $top['kind'] === 'list' ? $top['key'] : null);
                $isValue = $pendingKey !== null || ($top !== null && $top['kind'] === 'list');
                if (!$isValue) {
                    $masking = 0;
                } elseif (($top['masking'] ?? 0) > 0 || ($key !== null && $this->isSensitiveKey($key))) {
                    $masking = 2;
                } elseif ($token === '{' && $key !== null && $this->normalize($key) === self::PAYMENT_METHOD_KEY) {
                    $masking = 1;
                } else {
                    $masking = 0;
                }
                $stack[] = [
                    'kind' => $token === '[' ? ($isValue ? 'list' : 'type') : ($isValue ? 'object' : 'selection'),
                    'key' => $isValue ? $key : null,
                    'masking' => $masking,
                ];
            } elseif ($token === '(') {
                $stack[] = ['kind' => 'arguments', 'key' => null, 'masking' => 0];
            } elseif ($token === '}' || $token === ']' || $token === ')') {
                array_pop($stack);
            }
            $lastName = null;
            $pendingKey = null;
        }

        return $output;
    }

    /**
     * @param string $name
     * @param string|null $key Argument or input field the variable is passed to, null in a definition
     * @param int $masking Masking of the place of use, see maskGraphQlDocument()
     * @param array $variables
     * @return void
     */
    private function classifyGraphQlVariable(string $name, ?string $key, int $masking, array &$variables): void
    {
        if ($masking === 2 || ($key !== null && $this->isSensitiveKey($key))) {
            $kind = self::GRAPHQL_VARIABLE_SENSITIVE;
        } elseif ($masking === 1) {
            $kind = self::GRAPHQL_VARIABLE_PAYMENT_MEMBER;
        } elseif ($key !== null && $this->normalize($key) === self::PAYMENT_METHOD_KEY) {
            $kind = self::GRAPHQL_VARIABLE_PAYMENT_METHOD;
        } else {
            return;
        }

        // A variable used in several places takes the strictest kind.
        if (($variables[$name] ?? null) !== self::GRAPHQL_VARIABLE_SENSITIVE) {
            $variables[$name] = $kind;
        }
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
