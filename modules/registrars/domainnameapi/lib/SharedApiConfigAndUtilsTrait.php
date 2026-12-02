<?php

namespace DomainNameApi;

use Exception;

trait SharedApiConfigAndUtilsTrait
{
    /**
     * Version of the library
     */
    public static $VERSION = '4.0.8'; // Must be identical in both classes; update here if changed

    public static $RESULT_OK      = 'OK';
    public static $RESULT_ERROR   = 'ERROR';
    public static $RESULT_SUCCESS = 'SUCCESS';

    public static $DEFAULT_NAMESERVERS = [
        'ns1.domainnameapi.com',
        'ns2.domainnameapi.com',
    ];


    public static $DEFAULT_ERRORS = [
        'DOMAIN_DETAILS'          => [
            'code'        => 'DOMAIN_DETAILS',
            'message'     => 'Invalid domain details! Details format is not valid',
            'description' => 'The provided domain details are not in the expected format'
        ],
        'CREDENTIALS'             => [
            'code'        => 'CREDENTIALS',
            'message'     => 'Invalid reseller ID or API key',
            'description' => 'The provided API credentials are invalid'
        ],
        'DOMAIN_LIST'             => [
            'code'        => 'DOMAIN_LIST',
            'message'     => 'The domain list is invalid or contains multiple entries!',
            'description' => 'The domain list response format is incorrect or unexpected'
        ],
        'TLD_LIST'                => [
            'code'        => 'TLD_LIST',
            'message'     => 'TLD info is not a valid array or more than one TLD info has returned!',
            'description' => 'The TLD list response is not in the expected format'
        ],
        'RESPONSE'                => [
            'code'        => 'RESPONSE',
            'message'     => 'Invalid response received from server! Response is empty.',
            'description' => 'The API response is empty or null'
        ],
        'RESPONSE_FORMAT'         => [
            'code'        => 'RESPONSE_FORMAT',
            'message'     => 'Invalid response received from server! Response format is not valid.',
            'description' => 'The API response format is not in the expected structure'
        ],
        'RESPONSE_COUNT'          => [
            'code'        => 'RESPONSE_COUNT',
            'message'     => 'Invalid parameters passed to function! Response data contains more than one result!',
            'description' => 'The API response contains multiple results when only one was expected'
        ],
        'RESPONSE_CODE'           => [
            'code'        => 'RESPONSE_CODE',
            'message'     => 'Invalid parameters passed to function! Operation result or Error code not received from server',
            'description' => 'The API response is missing required operation result or error code fields'
        ],
        'RESPONSE_REST'           => [
            'code'        => 'RESPONSE_REST',
            'message'     => 'Invalid parameters passed to function! REST return is not a valid array!',
            'description' => 'The REST response is not in a valid array format'
        ],
        'CONTACT_INFO'            => [
            'code'        => 'CONTACT_INFO',
            'message'     => 'Invalid response received from server! Contact info is not a valid array or more than one contact info has returned!',
            'description' => 'The contact information response is not in the expected format'
        ],
        'CONTACT_SAVE'            => [
            'code'        => 'CONTACT_SAVE',
            'message'     => 'Invalid response received from server! Contact info could not be saved!',
            'description' => 'The contact information could not be saved on the server'
        ],
        'DOMAIN_TRANSFER_REQUEST' => [
            'code'        => 'DOMAIN_TRANSFER_REQUEST',
            'message'     => 'Invalid response received from server! Domain transfer request could not be completed!',
            'description' => 'The domain transfer request failed to complete'
        ],
        'DOMAIN_RENEW'            => [
            'code'        => 'DOMAIN_RENEW',
            'message'     => 'Invalid response received from server! Domain renew request could not be completed!',
            'description' => 'The domain renewal request failed to complete'
        ],
        'DOMAIN_REGISTER'         => [
            'code'        => 'DOMAIN_REGISTER',
            'message'     => 'Invalid response received from server! Domain register request could not be completed!',
            'description' => 'The domain registration request failed to complete'
        ],
        'DOMAIN_SYNC'             => [
            'code'        => 'DOMAIN_SYNC',
            'message'     => 'Invalid response received from server! Domain sync request could not be completed!',
            'description' => 'The domain synchronization request failed to complete'
        ]
    ];

    public static $DEFAULT_CACHE_TTL = 512;
    public static $DEFAULT_TIMEOUT   = 30;
    public static $DEFAULT_CONNECT_TIMEOUT = 10;
    public static $DEFAULT_REASON    = 'Owner request';


    private static $CURRENCIES = [
        'TRY' => [
            'id'   => 1,
            'code' => 'TRY',
            'name' => 'Turkish Lira'
        ],
        'USD' => [
            'id'   => 2,
            'code' => 'USD',
            'name' => 'US Dollar'
        ]
    ];

    /**
     * Normalize a nameserver/host name coming from module UIs before it is
     * sent to the gateway: trim whitespace, drop the FQDN trailing dot,
     * lowercase. Registries treat "NS1.EXAMPLE.COM." and "ns1.example.com"
     * as the same host, but raw user input with a trailing dot or stray
     * spaces reaches the gateway as-is and fails there (BUG-10124).
     */
    private function normalizeHostName($hostName): string
    {
        return strtolower(rtrim(trim((string) $hostName), '.'));
    }

    /**
     * Normalize a nameserver list: normalize each entry, drop empties and
     * duplicates, reindex. Order is preserved. Returns [] for non-arrays so
     * callers can apply their own default-NS fallback.
     */
    private function normalizeHostNameList($hostNames): array
    {
        if (!is_array($hostNames)) {
            return [];
        }
        $normalized = [];
        foreach ($hostNames as $hostName) {
            if (!is_string($hostName)) {
                continue;
            }
            $hostName = $this->normalizeHostName($hostName);
            if ($hostName !== '' && !in_array($hostName, $normalized, true)) {
                $normalized[] = $hostName;
            }
        }
        return $normalized;
    }

    private function setError($code, $message = '', $details = ''): array
    {
        $result = [];
        if (isset(self::$DEFAULT_ERRORS[$code])) {
            $error = self::$DEFAULT_ERRORS[$code];
            $result["Code"] = $error['code'];
            // Prefer the caller-supplied message/details (the real server error)
            // and fall back to the predefined generic text only when none was
            // given. Otherwise a recognised code (e.g. CREDENTIALS, or the
            // DOMAIN_DETAILS/DOMAIN_LIST catch-block fallbacks) would overwrite
            // the actual API explanation with a generic description, leaving the
            // host module (and the reseller) with no idea why the call failed.
            $result["Message"] = (trim((string)$message) !== '') ? $message : $error['message'];
            $result["Details"] = (trim((string)$details) !== '') ? $details : $error['description'];
        } else {
            $result["Code"] = $code;
            $result["Message"] = $message;
            $result["Details"] = $details;
        }
        // Keep the gateway's own error code next to the API_<status> code, so
        // callers can tell e.g. "domain not found" from "TLD not supported".
        if (is_string($result["Code"]) && preg_match('/^API_\d+$/', $result["Code"])
            && property_exists($this, 'lastGatewayCode') && $this->lastGatewayCode !== '') {
            $result["GatewayCode"] = $this->lastGatewayCode;
        }
        return $result;
    }

} 