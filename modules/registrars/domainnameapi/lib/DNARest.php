<?php
/**
 * Created by PhpStorm.
 * User: bunyaminakcay
 * Project name whmcs-dna
 * 20.11.2022 00:13
 * Bünyamin AKÇAY <bunyamin@bunyam.in>
 */

namespace DomainNameApi;

use Exception;

class DNARest
{
    /**
     * Version of the library
     */
    public static $VERSION = '4.0.13';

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
     * ASCII lower case. PHP's own function follows the server locale before
     * 8.2: under a Turkish locale it changes "I" and the bytes of UTF-8 letters.
     */
    private static function lower($value)
    {
        return strtr((string) $value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    /** ASCII upper case, see lower(). */
    private static function upper($value)
    {
        return strtr((string) $value, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }

    /**
     * Normalize a nameserver/host name coming from module UIs before it is
     * sent to the gateway: trim whitespace, drop the FQDN trailing dot,
     * lowercase. Registries treat "NS1.EXAMPLE.COM." and "ns1.example.com"
     * as the same host, but raw user input with a trailing dot or stray
     * spaces reaches the gateway as-is and fails there (BUG-10124).
     */
    private function normalizeHostName($hostName)
    {
        return self::lower(rtrim(trim((string) $hostName), '.'));
    }

    /**
     * Normalize a nameserver list: normalize each entry, drop empties and
     * duplicates, reindex. Order is preserved. Returns [] for non-arrays so
     * callers can apply their own default-NS fallback.
     */
    private function normalizeHostNameList($hostNames)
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

    private function setError($code, $message = '', $details = '')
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

    /**
     * Verify the gateway's TLS certificate. Leave on; switch off with
     * setSslVerification(false) only on a host whose CA bundle is too old to
     * validate the certificate.
     */
    private $sslVerify = true;

    /**
     * Api Service REST URL
     * @var string $serviceUrl
     */
    const URL_PROD = "https://api.domainresellerapi.com/api/v1";
    const URL_OTE  = "https://ote.domainresellerapi.com/api/v1";

    /**
     * Gateway DomainStatus enum (byte) → textual label.
     *
     * The domain listing endpoint returns the numeric enum in `status` and the
     * textual label in `statusCode`; some responses may still deliver the
     * numeric value only. This map lets us recover the textual label that
     * callers compare against (e.g. "Active"). Source: gateway DomainStatus enum.
     */
    const DOMAIN_STATUS_MAP = [
        0  => 'Active',
        1  => 'WaitingForRegistration',
        2  => 'WaitingForDocument',
        3  => 'WaitingForIncomingTransfer',
        4  => 'TransferredOut',
        5  => 'TransferRejected',
        7  => 'PendingDelete',
        8  => 'Deleted',
        9  => 'ConfirmationEmailSend',
        11 => 'WaitingForOutgoingTransfer',
        12 => 'PendingHold',
        15 => 'ModificationPending',
        18 => 'InCase',
        19 => 'PendingRestore',
    ];

    /**
     * Gateway DomainRenewalMode enum (byte) → textual label.
     */
    const DOMAIN_RENEWAL_MODE_MAP = [
        1 => 'AutoRenew',
        2 => 'AutoExpire',
        3 => 'AutoDelete',
    ];

    private $serviceUrl          = self::URL_PROD;
    /** @var string sent as X-App: the integration that uses the library (lowercase) */
    private $clientApp           = 'php';
    /** @var string sent as X-Version: the integration's version, digits and dots only */
    private $clientVersion       = '';
    public $lastRequest         = [];
    public $lastResponse        = [];
    public $lastResponseHeaders = [];
    public $lastParsedResponse  = [];
    public $lastFunction        = '';

    private $token;
    private $tokenExpire;
    private $authenticated = false;
    private $resellerId;
    /** @var bool the last request failed in transport (curl), not with an HTTP status */
    private $transportFailed = false;
    /** @var string the gateway's own error code from the last failed request */
    private $lastGatewayCode = '';
    /**
     * Send API requests over IPv4 only. Set once a request rejected by the IP
     * whitelist from an IPv6 address went through over IPv4, so the rest of the
     * requests in this PHP process do not pay for a second attempt.
     * @var bool
     */
    private static $forceIpv4 = false;
    /**
     * The IPv4 retry was rejected by the whitelist as well. Stop retrying for
     * the rest of this PHP process instead of doubling every failing request.
     * @var bool
     */
    private static $ipv4AlsoRejected = false;

    /**
     * DNARest constructor.
     * Token-based authentication mode:
     * - ($resellerIdUUID, $token) -> use provided API key directly
     *
     * @param string $resellerId
     * @param string $token
     * @throws Exception
     */
    public function __construct($resellerId, $token,$testmode=false)
    {
        if($testmode){
            $this->serviceUrl = self::URL_OTE;
        }

        $this->resellerId = $resellerId;
        $this->token      = $token;
    }


    /**
     * Identify the integration that uses the library. Every API request then
     * carries the headers X-App (the application, lowercase, e.g. "wisecp")
     * and X-Version (its version, digits and dots only, e.g. "2.0.20").
     * Without this call the library sends X-App: php and its own version.
     *
     * @param string $app     Application name, e.g. "whmcs" or "WiseCP"
     * @param string $version Application version, e.g. "V2.0.20" (sent as 2.0.20)
     * @return DNARest
     */
    public function setClientInfo($app, $version = '')
    {
        $app = preg_replace('/[^a-z0-9._-]/', '', self::lower(trim((string) $app)));
        $this->clientApp     = $app !== '' ? $app : 'php';
        $this->clientVersion = self::normalizeClientVersion($version);
        return $this;
    }

    /**
     * The X-App and X-Version values sent with every request.
     *
     * @return array{app: string, version: string}
     */
    public function getClientInfo()
    {
        return [
            'app'     => $this->clientApp,
            'version' => $this->clientVersion !== '' ? $this->clientVersion : self::normalizeClientVersion(self::$VERSION),
        ];
    }

    /** Keep only digits and dots: "V2.0.20-beta" becomes "2.0.20". */
    private static function normalizeClientVersion($version)
    {
        return trim(preg_replace('/[^0-9.]/', '', (string) $version), '.');
    }

    /**
     * Turn TLS certificate verification for gateway calls on or off (on by
     * default). Only switch it off on a host that cannot validate the
     * certificate because its CA bundle is outdated.
     */
    public function setSslVerification($enabled)
    {
        $this->sslVerify = (bool) $enabled;
    }

    /**
     * Get last request sent to API
     *
     * @return array Request data
     */
    public function getRequestData()
    {
        return $this->lastRequest;
    }

    /**
     * Get last response from API
     *
     * @return array Response data
     */
    public function getResponseData()
    {
        return $this->lastResponse;
    }

    /**
     * Set last request sent to API
     *
     * @param array $request Request data to set
     * @return DNARest
     */
    public function setRequestData($request)
    {
        $this->lastRequest = $request;
        return $this;
    }

    /**
     * Set last response from API
     *
     * @param array $response Response data to set
     * @return DNARest
     */
    public function setResponseData($response)
    {
        $this->lastResponse = $response;
        return $this;
    }

    /**
     * Get last response headers from API
     *
     * @return ?array Response headers
     */
    public function getResponseHeaders()
    {
        return $this->lastResponseHeaders;
    }

    /**
     * Set last response headers from API
     *
     * @param ?array $headers Response headers to set
     * @return DNARest
     */
    public function setResponseHeaders($headers)
    {
        $this->lastResponseHeaders = $headers;
        return $this;
    }

    /**
     * Get last parsed response from API
     *
     * @return ?array Parsed response data
     */
    public function getParsedResponseData()
    {
        return $this->lastParsedResponse;
    }

    /**
     * Set last parsed response from API
     *
     * @param ?array $response Parsed response data to set
     * @return DNARest
     */
    public function setParsedResponseData($response)
    {
        $this->lastParsedResponse = $response;
        return $this;
    }

    /**
     * Get last function called
     *
     * @return string Function name
     */
    public function getLastFunction()
    {
        return $this->lastFunction;
    }

    /**
     * Set last function called
     *
     * @param string $function Function name to set
     * @return DNARest
     */
    public function setLastFunction($function)
    {
        $this->lastFunction = $function;
        return $this;
    }

    /**
     * Get API service URL
     *
     * @return string Service URL
     */
    public function getServiceUrl()
    {
        return $this->serviceUrl;
    }

    /**
     * Set API service URL
     *
     * @param string $url New service URL
     */
    public function setServiceUrl($url)
    {
        $this->serviceUrl = $url;
    }


    /**
     * Format HTTP error codes as API_{code}_ERROR (the shape modules match on)
     */
    private function formatErrorCode($code)
    {
        if (is_numeric($code)) {
            // A transport failure carries the curl errno, not an HTTP status.
            return ($this->transportFailed ? 'CURL_' : 'API_') . $code;
        }
        return (string)$code;
    }

    /**
     * Standard reason phrase for an HTTP status code. Used to build a legible
     * fallback message when the gateway returns an error status with an empty
     * body (e.g. 429 -> "Too Many Requests" instead of a generic "empty
     * response"). Falls back to a class-based label for unknown codes.
     */
    private function httpStatusReason($status)
    {
        $reasons = [
            400 => 'Bad Request',
            401 => 'Unauthorized',
            402 => 'Payment Required',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            408 => 'Request Timeout',
            409 => 'Conflict',
            422 => 'Unprocessable Entity',
            429 => 'Too Many Requests',
            500 => 'Internal Server Error',
            502 => 'Bad Gateway',
            503 => 'Service Unavailable',
            504 => 'Gateway Timeout',
        ];
        $status = (int) $status;
        if (isset($reasons[$status])) {
            return $reasons[$status];
        }
        if ($status >= 500) return 'Server Error';
        if ($status >= 400) return 'Client Error';
        return 'Unexpected Response';
    }

    /**
     * Format an API-supplied date to 'Y-m-d\TH:i:s', returning '' when the
     * value is missing OR unparseable. Without the strtotime() !== false
     * guard, an unexpected/MinValue date from the (.NET) gateway makes
     * strtotime() return false, which date() then coerces to epoch and emits
     * a bogus "1970-01-01T00:00:00" — silently corrupting domain expiry/next-due
     * dates in the host billing system.
     */
    private function formatApiDate($value)
    {
        if ($value === null || $value === '') {
            return '';
        }
        $ts = strtotime((string) $value);
        return $ts === false ? '' : date('Y-m-d\TH:i:s', $ts);
    }

    /**
     * Remaining days until an API-supplied date, floored at 0. Returns 0 when
     * the date is missing or unparseable (see formatApiDate() for why the
     * strtotime() guard matters).
     */
    private function remainingDaysFromDate($value)
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $ts = strtotime((string) $value);
        if ($ts === false) {
            return 0;
        }
        return max(0, (int) ceil(($ts - time()) / 86400));
    }

    private function get($url, array $params = [])
    {
        return $this->request('GET', $url, $params);
    }

    private function post($url, array $params = [])
    {
        return $this->request('POST', $url, $params);
    }

    private function put($url, array $params = [])
    {
        return $this->request('PUT', $url, $params);
    }

    private function delete($url, array $params = [])
    {
        return $this->request('DELETE', $url, $params);
    }


    /**
     * Build a curl handle for one API request.
     * @param string      $method
     * @param string      $url     full URL, query string included
     * @param array       $headers
     * @param string|null $body    JSON body, or null for GET/DELETE
     * @param bool        $ipv4    resolve the API host to IPv4 only
     * @return resource|\CurlHandle
     */
    private function sendCurl($method, $url, array $headers, $body, $ipv4)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::$DEFAULT_TIMEOUT);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::$DEFAULT_CONNECT_TIMEOUT);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->sslVerify);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->sslVerify ? 2 : 0);
        if ($ipv4 && defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        }
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        return $ch;
    }

    /**
     * Whether the gateway refused the request because the caller's IP is not
     * on the reseller's API IP whitelist. The gateway answers 401, or
     * sometimes 400 or 403, with a message such as "IP address is not
     * whitelisted. Your request came from <ip>".
     */
    private function isWhitelistRejection($status, $body)
    {
        if (!in_array((int) $status, [400, 401, 403], true) || !is_string($body)) {
            return false;
        }
        return stripos($body, 'whitelist') !== false;
    }

    /**
     * Whether the request was refused by the IP whitelist and the gateway
     * saw it coming from an IPv6 address.
     */
    private function isIpv6WhitelistRejection($status, $body)
    {
        if (!$this->isWhitelistRejection($status, $body)) {
            return false;
        }
        if (!preg_match('/came from\s+\[?([0-9a-f:.]+)/i', $body, $m)) {
            return false;
        }
        return filter_var(rtrim($m[1], '.'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    /**
     * Whether a response body is an HTML or XML page rather than API output.
     */
    private function isMarkup($body)
    {
        // IIS sends its offline page with a UTF-8 byte order mark.
        $body = ltrim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $body));
        return (bool) preg_match('/^<(?:\?xml|!doctype|!--|html|head|body)\b|^<!--/i', $body);
    }

    /**
     * Make API request
     * @param string $method
     * @param string $endpoint
     * @param array $data
     * @return array
     * @throws Exception
     */
    private function request($method, $endpoint, $data = [])
    {
        $this->paceZoneRequest($endpoint);

        $this->transportFailed = false;
        $this->lastGatewayCode = '';

        $parsedResponse     = [];
        // Query strings (e.g. ?domainName=…) stay out of the operation name.
        $this->lastFunction = __FUNCTION__ . ':' . $method . ' ' . strtok((string) $endpoint, '?');

        $url = $this->serviceUrl . '/' . ltrim($endpoint, '/');

        $payloadForLog     = $data;
        $this->lastRequest = ['url' => $url, 'method' => $method, 'payload' => $payloadForLog];

        $clientInfo = $this->getClientInfo();
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-KEY: ' . $this->token,  // Swagger uses X-API-KEY
            '__reseller: ' . $this->resellerId,  // Zorunlu header
            'X-App: ' . $clientInfo['app'],
            'X-Version: ' . $clientInfo['version'],
        ];

        $body = null;
        if (in_array($method, ['GET', 'DELETE'])) {
            if (!empty($data)) {
                $url .= '?' . http_build_query($data);
            }
        } else {
            $body = json_encode($data);
        }

        $ch = $this->sendCurl($method, $url, $headers, $body, self::$forceIpv4);
        $response_body   = curl_exec($ch);
        $response_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        // The API only accepts whitelisted server IPs. A server with both IPv4
        // and IPv6 often reaches the API over IPv6 while the reseller only
        // whitelisted the IPv4 address. When the gateway rejects an IPv6
        // address, try the same request once more over IPv4. The rejected
        // request was never processed, so sending it again is safe.
        if (!self::$forceIpv4 && !self::$ipv4AlsoRejected && !curl_errno($ch)
            && $this->isIpv6WhitelistRejection($response_status, $response_body)) {
            $retry       = $this->sendCurl($method, $url, $headers, $body, true);
            $retryBody   = curl_exec($retry);
            $retryStatus = curl_getinfo($retry, CURLINFO_HTTP_CODE);
            if (!curl_errno($retry) && !$this->isWhitelistRejection($retryStatus, $retryBody)) {
                self::$forceIpv4 = true;
                curl_close($ch);
                $ch              = $retry;
                $response_body   = $retryBody;
                $response_status = $retryStatus;
            } else {
                // IPv4 was rejected too (or is not reachable): keep the first
                // answer, which names the IPv6 address the reseller has to
                // whitelist, and do not retry again in this process.
                self::$ipv4AlsoRejected = true;
                curl_close($retry);
            }
        }

        $this->lastResponseHeaders = curl_getinfo($ch);
        $decodedBody               = json_decode($response_body, true);
        $this->lastResponse        = is_array($decodedBody) ? $decodedBody : ['raw_response' => $response_body];


        // Debug output removed to avoid breaking consumers

        if (curl_errno($ch)) {
            // Transport failure (timeout, "Could not resolve host", TLS,
            // reset). Throw: an empty body is not a success, and every public
            // method catches this and returns RESULT_ERROR. Returning [] here
            // made write calls (nameservers, lock, contacts…) report success
            // while nothing reached the registry.
            $curlErrno    = curl_errno($ch);
            $this->transportFailed = true;
            $errorMessage = 'Curl error during request: ' . curl_error($ch);
            if ($curlErrno === 28) {
                $errorMessage = 'Could not reach the DomainNameAPI service: the connection timed out. (' . curl_error($ch) . ')';
            }
            curl_close($ch);

            $this->lastParsedResponse = $this->setError('CURL_' . $curlErrno, $errorMessage, $errorMessage);
            $error = new Exception($errorMessage, $curlErrno);
            throw $error;
        }
        else {
            curl_close($ch);


            if ($response_status >= 200 && $response_status <= 299) {
                $parsedResponse           = json_decode($response_body, true);
                $this->lastParsedResponse = $parsedResponse;
                $isSuccess                = true;
            } else {
                $parsedResponse           = json_decode($response_body, true);

                // 302 redirect usually indicates an auth error
                if ($response_status == 302 || $response_status == 301) {
                    $parsedResponse = ['message' => 'Invalid API credentials', 'code' => 'CREDENTIALS', 'details' => 'Authentication failed. Check your API key and reseller ID.'];
                }

                $errorMessage             = isset($parsedResponse['message']) ? $parsedResponse['message'] : (isset($parsedResponse['error']['message']) ? $parsedResponse['error']['message'] : $response_body);
                $errorCode                = isset($parsedResponse['code']) ? $parsedResponse['code'] : (isset($parsedResponse['error']['code']) ? $parsedResponse['error']['code'] : 'HTTP_' . $response_status);
                $apiDetails               = isset($parsedResponse['details']) ? $parsedResponse['details'] : (isset($parsedResponse['error']['details']) ? $parsedResponse['error']['details'] : null);
                $errorDetails             = isset($apiDetails) ? $apiDetails : $response_body;
                // The gateway's own code (e.g. Dna.DomainService:Domain:10007)
                // is kept as GatewayCode next to the API_<status> code.
                if (is_string($errorCode) && $errorCode !== '' && strpos($errorCode, 'HTTP_') !== 0
                    && $errorCode !== 'CREDENTIALS') {
                    $this->lastGatewayCode = $errorCode;
                }

                // During a deployment or an outage the web server in front of
                // the API answers with an HTML page instead of JSON. The page
                // is not an error text: modules print the message in the panel,
                // where the markup would be shown or rendered. Drop it here and
                // let the status message below take over. The raw body stays
                // available through getResponseData() for the logs.
                if (!is_array($parsedResponse) && $this->isMarkup($response_body)) {
                    $errorMessage = '';
                    $errorDetails = '';
                }

                // Empty body on an error status (429/502/503/504 from the
                // gateway, connection reset) leaves $errorMessage == '' — the
                // module then shows a blank error. Synthesise a stable, human-readable message from the
                // HTTP status (e.g. "HTTP 429 - Too Many Requests") so the
                // failure is legible end to end.
                if (trim((string) $errorMessage) === '') {
                    $errorMessage = 'HTTP ' . $response_status . ' - ' . $this->httpStatusReason($response_status);
                    if (trim((string) $errorDetails) === '') {
                        $errorDetails = $errorMessage;
                    }
                }

                // The gateway sometimes surfaces raw backend internals as the
                // message: ABP boilerplate ("Exception of type
                // 'Volo.Abp.BusinessException' was thrown.") or the bare error
                // code echoed back ("Dna.DomainService:Dns:10024"). Neither
                // tells the reseller anything. Prefer the details field when it
                // carries real information (e.g. "Host is linked but not marked
                // as linked in entity"), otherwise synthesise a stable message
                // around the error code. (BUG-10124)
                $isBoilerplate = (bool) preg_match("/Exception of type '[^']*' was thrown/i", (string) $errorMessage);
                if ($isBoilerplate || (string) $errorMessage === (string) $errorCode) {
                    // Only the gateway's details field may replace the message;
                    // the raw response body (JSON) is never user-facing text.
                    $detailsClean = trim(preg_replace('/^Dna\s+/', '', (string) $apiDetails));
                    if ($detailsClean !== ''
                        && $detailsClean !== (string) $errorMessage
                        && $detailsClean !== (string) $errorCode
                        && !preg_match("/Exception of type '[^']*' was thrown/i", $detailsClean)) {
                        $errorMessage = $detailsClean;
                    } else {
                        $errorMessage = 'The operation could not be completed by the registry (error: ' . $errorCode . '). Please try again or contact support.';
                    }
                }

                // The REST gateway returns per-field validation errors under
                // error.validationErrors[] as { members: ["$.path.field"], message }.
                // Surface them to the end user instead of the generic "Validation
                // failed. Please check the provided information." Otherwise the
                // reseller never learns WHICH field is wrong.
                $validationErrors = isset($parsedResponse['error']['validationErrors']) ? $parsedResponse['error']['validationErrors'] : (isset($parsedResponse['validationErrors']) ? $parsedResponse['validationErrors'] : null);
                if (is_array($validationErrors) && !empty($validationErrors)) {
                    $flattened = $this->flattenValidationErrors($validationErrors);
                    if ($flattened !== '') {
                        $errorDetails = $flattened;
                    }
                }

                $this->lastParsedResponse = $this->setError($errorCode, $errorMessage, $errorDetails);
                $error                    = new Exception($errorMessage, $response_status);
                $isSuccess                = false;
            }

            if (!$isSuccess) {
                throw $error;
            }
        }

        return $parsedResponse;
    }

    /**
     * Get Current account details with balance
     * @return array
     */
    public function getResellerDetails()
    {
        try {
            $response = $this->request('GET', 'deposit/accounts/me');

            // Same result envelope the modules expect
            $resp = [];

            if (isset($response['resellerId'])) {
                $resp['result'] = self::$RESULT_OK;
                $resp['id']     = $response['resellerId'];
                $resp['active'] = true; // API returns no status; default to true
                $resp['name']   = isset($response['resellerName']) ? $response['resellerName'] : '';

                // Primary currency USD, secondary TRY
                $resp['balance']  = number_format((float)(isset($response['usdBalance']) ? $response['usdBalance'] : 0), 2, '.', '');
                $resp['currency'] = 'USD';
                $resp['symbol']   = '$';

                // Balances array'i
                $balances         = [
                    [
                        'balance'  => number_format((float)(isset($response['usdBalance']) ? $response['usdBalance'] : 0), 2, '.', ''),
                        'currency' => 'USD',
                        'symbol'   => '$'
                    ],
                    [
                        'balance'  => number_format((float)(isset($response['tryBalance']) ? $response['tryBalance'] : 0), 2, '.', ''),
                        'currency' => 'TL',
                        'symbol'   => 'TL'
                    ]
                ];
                $resp['balances'] = $balances;
            } else {
                $resp['result'] = self::$RESULT_ERROR;
                $resp['error']  = $this->setError('CREDENTIALS', 'Invalid response format',
                    'Response does not contain required fields');
            }

            return $resp;
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'RESELLER_DETAILS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Get Current primary Balance for your account
     * @param string $currencyId
     * @return array
     */
    public function getCurrentBalance($currencyId = 'USD')
    {
        $currencyName = self::upper($currencyId);

        // Legacy contract: TRY -> TL, map currency IDs
        $currencyMap = [
            'USD' => ['id' => 2, 'name' => 'USD', 'symbol' => '$'],
            'TRY' => ['id' => 1, 'name' => 'TL',  'symbol' => 'TL'],
            'EUR' => ['id' => 3, 'name' => 'EUR', 'symbol' => '€'],
            'GBP' => ['id' => 4, 'name' => 'GBP', 'symbol' => '£'],
        ];
        $mapped = isset($currencyMap[$currencyName]) ? $currencyMap[$currencyName] : ['id' => 0, 'name' => $currencyName, 'symbol' => ''];

        try {
            $response = $this->request('GET', 'deposit/accounts/me', ['currency' => $currencyName]);

            $balanceKey = self::lower($currencyId) . 'Balance';
            if (!is_array($response) || !array_key_exists($balanceKey, $response)) {
                // The account only reports USD and TRY balances. Answering
                // "0.00" for anything else looked like an empty account.
                return [
                    'ErrorCode'        => 'BALANCE',
                    'OperationMessage' => sprintf('No %s balance is reported for this account. Available: USD, TRY.', $currencyName),
                    'OperationResult'  => 'FAILED',
                    'Balance'          => '0.00',
                    'CurrencyId'       => $mapped['id'],
                    'CurrencyInfo'     => null,
                    'CurrencyName'     => $mapped['name'],
                    'CurrencySymbol'   => $mapped['symbol']
                ];
            }

            if (!is_array($response) || !array_key_exists($balanceKey, $response)) {
                throw new Exception(isset($this->lastParsedResponse['Message']) ? $this->lastParsedResponse['Message'] : 'Empty or invalid response from API');
            }

            return [
                'ErrorCode'        => 0,
                'OperationMessage' => 'Command completed succesfully.',
                'OperationResult'  => 'SUCCESS',
                'Balance'          => number_format((float)(isset($response[$balanceKey]) ? $response[$balanceKey] : 0), 2, '.', ''),
                'CurrencyId'       => $mapped['id'],
                'CurrencyInfo'     => null,
                'CurrencyName'     => $mapped['name'],
                'CurrencySymbol'   => $mapped['symbol']
            ];
        } catch (Exception $e) {
            // Keep the same envelope shape as the success path so callers can
            // rely on a single schema (ErrorCode/OperationResult signal failure).
            return [
                'ErrorCode'        => $this->formatErrorCode($e->getCode()) ?: 'BALANCE',
                'OperationMessage' => $e->getMessage(),
                'OperationResult'  => 'FAILED',
                'Balance'          => '0.00',
                'CurrencyId'       => $mapped['id'],
                'CurrencyInfo'     => null,
                'CurrencyName'     => $mapped['name'],
                'CurrencySymbol'   => $mapped['symbol']
            ];
        }
    }

    /**
     * Checks availability of domain names with given extensions
     * @param array $domains
     * @param array $extensions
     * @param int $period
     * @param string $Command
     * @return array
     */
    public function checkAvailability($domains, $extensions, $period, $command = 'create')
    {
        try {
            $queries = [];
            foreach ($domains as $domain) {
                foreach ($extensions as $tld) {
                    $queries[] = ['domainName' => $domain . '.' . ltrim($tld, '.')];
                }
            }

            if (empty($queries)) {
                return [
                    'result' => self::$RESULT_ERROR,
                    'error'  => $this->setError('AVAILABILITY', 'Domain names not found.', 'No domain names provided for availability check')
                ];
            }

            $response = $this->request('POST', 'domains/bulk-search', $queries);

            $availabilityData = [];
            $items = isset($response['infos']) ? $response['infos'] : $response;
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (!is_array($item)) continue;
                    $tld       = self::lower(isset($item['tld']) ? $item['tld'] : substr(strrchr(isset($item['domainName']) ? $item['domainName'] : '', "."), 1));
                    $domainRaw = isset($item['domainName']) ? $item['domainName'] : '';
                    // Strip only the trailing ".tld": str_replace removed every
                    // occurrence ("my.company.com" became "mypany").
                    $lower      = self::lower($domainRaw);
                    $suffix     = '.' . $tld;
                    $domainName = ($tld !== '' && substr($lower, -strlen($suffix)) === $suffix)
                        ? substr($lower, 0, -strlen($suffix))
                        : $lower;
                    $status     = self::lower(isset($item['status']) ? $item['status'] : '');
                    $isAvailable = in_array($status, ['available', '1', 'true']);

                    $availabilityData[] = [
                        "TLD"        => $tld,
                        "DomainName" => $domainName,
                        "Status"     => $isAvailable ? 'available' : 'notavailable',
                        "Command"    => $command,
                        "Period"     => isset($item['period']) ? $item['period'] : $period,
                        "IsFee"      => isset($item['isPremium']) ? $item['isPremium'] : false,
                        "Price"      => isset($item['price']) ? number_format((float)$item['price'], 4, '.', '') : null,
                        "Currency"   => isset($item['currency']) ? $item['currency'] : null,
                        "Reason"     => isset($item['reason']) ? $item['reason'] : null,
                    ];
                }
            }

            return $availabilityData;
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'AVAILABILITY', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Get list of domains in your account
     * @param array $extra_parameters
     * @return array
     */
    public function getList($extra_parameters = [])
    {
        try {
            // Callers page with PageNumber (0-based)
            // + PageSize and sort with OrderColumn/OrderDirection (dna-extended
            // does exactly this). The REST endpoint only knows SkipCount /
            // MaxResultCount / Sorting — translate here, otherwise the legacy
            // keys are ignored and every "page" returns the same first batch.
            if (isset($extra_parameters['PageSize'])) {
                $extra_parameters['MaxResultCount'] = (int) $extra_parameters['PageSize'];
            }
            if (isset($extra_parameters['PageNumber'])) {
                $pageSize = (int) (isset($extra_parameters['PageSize']) ? $extra_parameters['PageSize'] : 200);
                $extra_parameters['SkipCount'] = (int) $extra_parameters['PageNumber'] * $pageSize;
            }
            if (isset($extra_parameters['OrderColumn'])) {
                $direction = self::upper((string) (isset($extra_parameters['OrderDirection']) ? $extra_parameters['OrderDirection'] : 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
                $extra_parameters['Sorting'] = $extra_parameters['OrderColumn'] . ' ' . $direction;
            }
            unset($extra_parameters['PageNumber'], $extra_parameters['PageSize'],
                $extra_parameters['OrderColumn'], $extra_parameters['OrderDirection']);

            $defaults = ['MaxResultCount' => 200, 'SkipCount' => 0];
            $params   = array_merge($defaults, $extra_parameters);
            $response = $this->request('GET', 'domains', $params);

            return [
                'data'   => [
                    'Domains'    => isset($response['items']) ? array_map(function ($item) {
                        return [
                            'ID'                      => (int)(isset($item['id']) ? $item['id'] : 0),
                            // The listing endpoint puts the textual label in
                            // `statusCode` and the numeric enum in `status`
                            // (the reverse of domains/info). Prefer the label,
                            // then legacy `statusText`, then resolve the enum.
                            'Status'                  => (isset($item['statusCode']) && $item['statusCode'] !== '' && !is_numeric($item['statusCode']))
                                ? (string)$item['statusCode']
                                : (isset($item['statusText']) && $item['statusText'] !== '' && !is_numeric($item['statusText'])
                                    ? (string)$item['statusText']
                                    : $this->normalizeDomainStatus(isset($item['status']) ? $item['status'] : '')),
                            'DomainName'              => isset($item['domainName']) ? $item['domainName'] : '',
                            'AuthCode'                => isset($item['authCode']) ? $item['authCode'] : '',
                            'LockStatus'              => !empty($item['lockStatus']) ? 'true' : 'false',
                            'PrivacyProtectionStatus' => !empty($item['privacyProtectionStatus']) ? 'true' : 'false',
                            'IsChildNameServer'       => !empty($item['hosts']) ? 'true' : 'false',
                            'Contacts'          => [
                                'Billing'        => ['ID' => ''],
                                'Technical'      => ['ID' => ''],
                                'Administrative' => ['ID' => ''],
                                'Registrant'     => ['ID' => '']
                            ],
                            'Dates'             => [
                                'Start'         => $this->formatApiDate(isset($item['startDate']) ? $item['startDate'] : null),
                                'Expiration'    => $this->formatApiDate(isset($item['expirationDate']) ? $item['expirationDate'] : null),
                                'RemainingDays' => (int)(isset($item['remainingDay']) ? $item['remainingDay'] : 0),
                            ],
                            'NameServers'       => isset($item['nameServers']) ? $item['nameServers'] : [],
                            'Additional'        => [],
                            'ChildNameServers'  => []
                        ];
                    }, $response['items']) : [],
                ],
                'result'     => self::$RESULT_OK,
                'TotalCount' => (int)(isset($response['totalCount']) ? $response['totalCount'] : 0),
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DOMAIN_LIST', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Get TLD list and pricing matrix
     * @param int $count
     * @return array
     */
    public function getTldList($count = 20)
    {
        try {
            $response = $this->get('products/tlds', ['MaxResultCount' => $count, 'SkipCount' => 0]);

            $tldData   = [];
            $idCounter = 1;
            if (isset($response['items']) && is_array($response['items'])) {
                foreach ($response['items'] as $tld) {
                    $pricing    = [];
                    $currencies = [];

                    // Prices
                    if (isset($tld['prices'][0]) && is_array($tld['prices'][0])) {
                        $priceTypes = [
                            'register'  => 'registration',
                            'renew'     => 'renew',
                            'transfer'  => 'transfer',
                            'restore'   => 'restore',
                            'refund'    => 'refund',
                            'backorder' => 'backorder',
                            'trustee'   => 'trustee'
                        ];
                        // An empty trustee list means "no trustee price". Drop it,
                        // or it would be read as a price of 0.
                        if (empty($tld['prices'][0]['trustee'])) {
                            unset($priceTypes['trustee']);
                        }
                        foreach ($priceTypes as $apiType => $outType) {
                            if (isset($tld['prices'][0][$apiType])) {
                                $apiValue = $tld['prices'][0][$apiType];
                                if (is_array($apiValue) && isset($apiValue[0])) {
                                    // If it's an array
                                    foreach ($apiValue as $priceInfo) {
                                        if (is_array($priceInfo)) {
                                            $period = (int)(isset($priceInfo['period']) ? $priceInfo['period'] : 1);
                                            if ($period < 1) $period = 1; // period 0 -> 1
                                            $price                      = isset($priceInfo['price']) ? number_format((float)$priceInfo['price'],
                                                4, '.', '') : '0.0000';
                                            $pricing[$outType][$period] = $price;
                                            $currencies[$outType]       = isset($priceInfo['currency']) ? $priceInfo['currency'] : '';
                                        }
                                    }
                                } elseif (is_array($apiValue)) {
                                    // If it's an object
                                    $period = (int)(isset($apiValue['period']) ? $apiValue['period'] : 1);
                                    if ($period < 1) $period = 1; // period 0 -> 1
                                    $price                      = isset($apiValue['price']) ? number_format((float)$apiValue['price'],
                                        4, '.', '') : '0.0000';
                                    $pricing[$outType][$period] = $price;
                                    $currencies[$outType]       = isset($apiValue['currency']) ? $apiValue['currency'] : '';
                                }
                            }
                        }
                    }

                    // Sort pricing arrays by key (period) - 1-based ascending order
                    foreach ($pricing as $type => $periods) {
                        ksort($pricing[$type], SORT_NUMERIC);
                    }

                    $tldData[] = [
                        'id'         => $idCounter++,
                        'status'     => isset($tld['status']) ? $tld['status'] : 'Active',
                        'maxchar'    => isset($tld['constraints']['maxLenght']) ? $tld['constraints']['maxLenght'] : 63,
                        'maxperiod'  => isset($tld['maxRegistrationPeriod']) ? $tld['maxRegistrationPeriod'] : 10,
                        'minchar'    => isset($tld['constraints']['minLength']) ? $tld['constraints']['minLength'] : 1,
                        'minperiod'  => isset($tld['minRegistrationPeriod']) ? $tld['minRegistrationPeriod'] : 1,
                        'tld'        => $tld['name'],
                        'pricing'    => $pricing,
                        'currencies' => $currencies,
                        // pricing.trustee is charged on top of the domain price
                        // when the domain uses the trustee service.
                        'trusteesupported' => (bool) (isset($tld['isSupportTrustee']) ? $tld['isSupportTrustee'] : false),
                        'trusteerequired'  => (bool) (isset($tld['isTrusteeRequired']) ? $tld['isTrusteeRequired'] : false),
                    ];
                }
            }

            return [
                'data'   => $tldData,
                'result' => self::$RESULT_OK
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'TLD_LIST', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Get detailed information for a domain
     * @param string $domainName
     * @return array
     */
    public function getDetails($domainName)
    {
        try {
            $response = $this->request('GET', 'domains/info', ['DomainName' => $domainName]);

            return $this->parseDomainInfo($response);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DOMAIN_DETAILS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Modify nameservers for a domain
     * @param string $domainName
     * @param array $nameServers
     * @return array
     */
    public function modifyNameServer($domainName, $nameServers)
    {
        try {
            $payload  = ['domainName' => $domainName, 'nameServers' => $this->normalizeHostNameList($nameServers)];
            $response = $this->request('PUT', 'domains/dns/name-server', $payload);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    // The gateway rarely echoes the list; report the normalised
                    // list that was actually sent, not the raw input.
                    'NameServers' => isset($response['nameServers']) ? $response['nameServers'] : $payload['nameServers']
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'MODIFY_NS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Enable Theft Protection Lock for a domain
     * @param string $domainName
     * @return array
     */
    public function enableTheftProtectionLock($domainName)
    {
        try {
            // Locking and unlocking are separate endpoints; the body carries the
            // domain only (DomainLockInput). A `lockStatus` field is not part of
            // the schema and is ignored, so the endpoint IS the instruction.
            $this->request('POST', 'domains/lock', ['domainName' => $domainName]);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'LockStatus' => true
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'ENABLE_LOCK', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Disable Theft Protection Lock for a domain
     * @param string $domainName
     * @return array
     */
    public function disableTheftProtectionLock($domainName)
    {
        try {
            // POST domains/unlock — NOT domains/lock with lockStatus=false. That
            // field is not in the schema, so the gateway ignored it and the call
            // simply locked the domain again: the customer could never turn the
            // registrar lock off, and every attempt reinforced it.
            $this->request('POST', 'domains/unlock', ['domainName' => $domainName]);
            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'LockStatus' => false
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DISABLE_LOCK', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Add child nameserver for a domain
     * @param string $domainName
     * @param string $nameServer (hostname of child nameserver, e.g., ns1child.example.com)
     * @param string $ipAddress (IP of child nameserver)
     * @return array
     */
    public function addChildNameServer($domainName, $nameServer, $ipAddress)
    {
        try {
            $payload = [
                'domainName'  => $domainName,
                'hostName'    => $this->normalizeHostName($nameServer),
                'ipAddresses' => [
                    [
                        'ipAddress' => $ipAddress,
                        'ipVersion' => filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 'v4' : 'v6'
                    ]
                ]
            ];
            $response = $this->request('POST', 'domains/dns/host', $payload);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'NameServer' => $nameServer,
                    'IPAdresses' => [$ipAddress]
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'ADD_CHILD_NS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Delete child nameserver from a domain
     * @param string $domainName
     * @param string $nameServer (hostname of child nameserver to delete)
     * @return array
     */
    public function deleteChildNameServer($domainName, $nameServer)
    {
        try {
            $payload = [
                'domainName' => $domainName,
                'hostName'   => $this->normalizeHostName($nameServer)
            ];
            $response = $this->request('DELETE', 'domains/dns/host' ,$payload);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'NameServer' => $nameServer
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DELETE_CHILD_NS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Modify IP address of child nameserver
     * @param string $domainName
     * @param string $nameServer (hostname of child nameserver)
     * @param string $ipAddress (new IP address)
     * @return array
     */
    public function modifyChildNameServer($domainName, $nameServer, $ipAddress)
    {
        try {
            $nameServer = $this->normalizeHostName($nameServer);
            $payload = [
                'domainName'  => $domainName,
                'hostName'    => $nameServer,
                'newHostName' => $nameServer,
                'ipAddresses' => [
                    [
                        'ipAddress' => $ipAddress,
                        'ipVersion' => filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 'v4' : 'v6'
                    ]
                ]
            ];
            $response = $this->request('PUT', 'domains/dns/host', $payload);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'NameServer' => isset($response['hostName']) ? $response['hostName'] : $nameServer,
                    'IPAdresses' => isset($response['ipAddresses']) ? $response['ipAddresses'] : [$ipAddress]
                ]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'MODIFY_CHILD_NS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * When the last /domains/zones call went out, as a float timestamp.
     * @var float
     */
    private $lastZoneRequestAt = 0.0;

    /**
     * Minimum gap between two zone calls, in seconds.
     */
    const ZONE_MIN_INTERVAL = 1.0;

    /**
     * Keep consecutive zone calls at least a second apart.
     *
     * One user action on a DNS screen is several calls — read the zone, write a
     * set, apply — and the gateway answers HTTP 429 to a burst of roughly four
     * or five. Waiting only when the previous zone call was less than a second
     * ago costs nothing for naturally spaced traffic, and everything outside
     * /domains/zones is left at full speed.
     *
     * @param string $endpoint
     * @return void
     */
    private function paceZoneRequest($endpoint)
    {
        if (strpos(ltrim((string) $endpoint, '/'), 'domains/zones') !== 0) {
            return;
        }

        if ($this->lastZoneRequestAt > 0.0) {
            $wait = self::ZONE_MIN_INTERVAL - (microtime(true) - $this->lastZoneRequestAt);
            if ($wait > 0) {
                usleep((int) ($wait * 1000000));
            }
        }

        $this->lastZoneRequestAt = microtime(true);
    }

    /**
     * Zone record types the gateway actually accepts.
     *
     * Not derivable from the swagger — it types `ZoneCreateDto.type` as a free
     * string. This list was established by probing every candidate type against
     * the live gateway (2026-08-09): the ones below were stored and read back,
     * while NS ("An invalid IP address was specified" — NS is owned by the
     * nameserver endpoints, not the zone) and SPF/DNAME/SSHFP/URI/HINFO/LOC
     * (gateway-side "internal error") were rejected. Validating here turns an
     * opaque 500 into an actionable message.
     */
    const ZONE_RECORD_TYPES = [
        'A', 'AAAA', 'ALIAS', 'CAA', 'CNAME', 'DS', 'MX', 'NAPTR', 'PTR', 'SRV', 'TLSA', 'TXT',
    ];

    /**
     * Redirect types accepted by /domains/forwards.
     * Established the same way — the gateway answers "Invalid redirect type"
     * for anything else (301/302/Masked/Cloaking/... all rejected).
     * Standard = plain redirect, Frame = masked/framed redirect.
     */
    const FORWARD_TYPES = ['Standard', 'Frame'];

    /**
     * Reduce a record name to the RELATIVE label the gateway expects.
     *
     * Callers hand us whatever their panel had on screen: "@" (rejected by the
     * gateway with "contains unsupported characters"), the zone apex itself, or
     * a full "www.example.com" — which the gateway would happily store as
     * "www.example.com.example.com." because it appends the zone name itself.
     * Everything ends up as the bare label, and the apex as an empty string.
     *
     * @param string $name
     * @param string $domainName
     * @return string
     */
    private function relativizeRecordName($name, $domainName)
    {
        $name   = trim((string) $name);
        $domain = rtrim(self::lower(trim((string) $domainName)), '.');

        if ($name === '' || $name === '@') {
            return '';
        }

        $bare = rtrim($name, '.');
        if (strcasecmp($bare, $domain) === 0) {
            return '';
        }

        $suffix = '.' . $domain;
        if (strlen($bare) > strlen($suffix) && strcasecmp(substr($bare, -strlen($suffix)), $suffix) === 0) {
            return substr($bare, 0, -strlen($suffix));
        }

        return $bare;
    }

    /**
     * Reject a record type the gateway cannot store, before spending a call on it.
     *
     * @param string $type
     * @return string|null Error message, or null when the type is supported
     */
    private function unsupportedZoneType($type)
    {
        $type = self::upper(trim((string) $type));
        if ($type === '') {
            return 'Record type is required.';
        }
        if (!in_array($type, self::ZONE_RECORD_TYPES, true)) {
            return sprintf(
                'Record type "%s" is not supported by the DNS zone API. Supported types: %s.',
                $type,
                implode(', ', self::ZONE_RECORD_TYPES)
            );
        }
        return null;
    }

    /**
     * List the DNS zone resource records for a domain.
     *
     * GET /domains/zones?domainName=... returns an array of resource-record
     * SETS ({ name, ttl, type, records:[{content,disabled}] }). We flatten it
     * to one row per content value so callers get a simple record list.
     *
     * @param string $domainName
     * @return array
     */
    public function getResourceRecords($domainName)
    {
        try {
            $response = $this->request('GET', 'domains/zones', ['domainName' => $domainName]);

            $records = [];
            foreach ((array) $response as $set) {
                if (!is_array($set)) {
                    continue;
                }
                $name = isset($set['name']) ? $set['name'] : '';
                $type = isset($set['type']) ? $set['type'] : '';
                $ttl  = (int) (isset($set['ttl']) ? $set['ttl'] : 0);
                $rows = isset($set['records']) ? $set['records'] : [];
                if (!is_array($rows) || !$rows) {
                    // A set with no records still describes a name/type pair.
                    $records[] = ['Name' => $name, 'Type' => $type, 'TTL' => $ttl, 'Content' => '', 'Disabled' => false];
                    continue;
                }
                foreach ($rows as $rec) {
                    $records[] = [
                        'Name'     => $name,
                        'Type'     => $type,
                        'TTL'      => $ttl,
                        'Content'  => isset($rec['content']) ? $rec['content'] : '',
                        'Disabled' => !empty($rec['disabled']),
                    ];
                }
            }

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['records' => $records],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'GET_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Add a DNS zone resource record.
     *
     * POST /domains/zones?domainName=... with a ZoneCreateInput body. The
     * domainName is a QUERY parameter while the record lives in the JSON body,
     * so the query string is baked into the endpoint (request() only appends
     * query params for GET/DELETE). Staged changes must be committed with
     * applyResourceRecords().
     *
     * @param string $domainName
     * @param string $name    Record label (e.g. "www", "@")
     * @param string $type    Record type (A, AAAA, CNAME, MX, TXT, ...)
     * @param string|array $content One value or a list of values for the record set
     * @param int    $ttl     1..86400 seconds
     * @param bool   $apply   Commit immediately (default true)
     * @return array
     */
    public function addResourceRecord($domainName, $name, $type, $content, $ttl = 3600, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('ADD_ZONE', $why, $why)];
            }

            $name     = $this->relativizeRecordName($name, $domainName);
            $body     = ['zoneStruct' => $this->buildZoneStruct($name, $type, $content, $ttl)];
            $endpoint = 'domains/zones?' . http_build_query(['domainName' => $domainName]);
            $this->request('POST', $endpoint, $body);

            if ($apply) {
                // A failed apply leaves the change staged but not live, so the
                // caller must see the apply error instead of a false OK.
                $applied = $this->applyResourceRecords($domainName);
                if ((isset($applied['result']) ? $applied['result'] : '') !== self::$RESULT_OK) {
                    return $applied;
                }
            }

            return [
                'result' => self::$RESULT_OK,
                // Report what was sent: the upper-cased type and the clamped TTL.
                'data'   => ['Name' => $name, 'Type' => $body['zoneStruct']['type'], 'TTL' => $body['zoneStruct']['ttl'], 'Content' => $content],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'ADD_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Edit an existing DNS zone resource record.
     *
     * PUT /domains/zones?domainName=...&recordName=... with a ZoneCreateInput
     * body describing the new state of the record identified by $recordName.
     *
     * @param string $domainName
     * @param string $recordName Current record label being edited
     * @param string $name    New record label (usually same as $recordName)
     * @param string $type    Record type
     * @param string|array $content New value(s)
     * @param int    $ttl
     * @param bool   $apply
     * @return array
     */
    public function editResourceRecord($domainName, $recordName, $name, $type, $content, $ttl = 3600, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('EDIT_ZONE', $why, $why)];
            }

            $name     = $this->relativizeRecordName($name, $domainName);
            $body     = ['zoneStruct' => $this->buildZoneStruct($name, $type, $content, $ttl)];
            $endpoint = 'domains/zones?' . http_build_query(['domainName' => $domainName, 'recordName' => $recordName]);
            $this->request('PUT', $endpoint, $body);

            if ($apply) {
                // A failed apply leaves the change staged but not live, so the
                // caller must see the apply error instead of a false OK.
                $applied = $this->applyResourceRecords($domainName);
                if ((isset($applied['result']) ? $applied['result'] : '') !== self::$RESULT_OK) {
                    return $applied;
                }
            }

            return [
                'result' => self::$RESULT_OK,
                // Report what was sent: the upper-cased type and the clamped TTL.
                'data'   => ['Name' => $name, 'Type' => $body['zoneStruct']['type'], 'TTL' => $body['zoneStruct']['ttl'], 'Content' => $content],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'EDIT_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Delete a DNS zone resource record.
     *
     * DELETE /domains/zones takes everything as QUERY parameters. Note the
     * mixed casing dictated by the gateway: domainName is camelCase while
     * Name/Record/RecordType are PascalCase — they are matched literally.
     *
     * @param string $domainName
     * @param string $name       Record label
     * @param string $record     The record content/value being removed
     * @param string $recordType Record type (A, MX, ...)
     * @param bool   $apply
     * @return array
     */
    public function deleteResourceRecord($domainName, $name, $record, $recordType, $apply = true)
    {
        try {
            $this->request('DELETE', 'domains/zones', [
                'domainName' => $domainName,
                'Name'       => $name,
                'Record'     => $record,
                'RecordType' => $recordType,
            ]);

            if ($apply) {
                // A failed apply leaves the change staged but not live, so the
                // caller must see the apply error instead of a false OK.
                $applied = $this->applyResourceRecords($domainName);
                if ((isset($applied['result']) ? $applied['result'] : '') !== self::$RESULT_OK) {
                    return $applied;
                }
            }

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['Name' => $name, 'Type' => $recordType, 'Content' => $record],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DELETE_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Commit staged DNS zone changes for a domain.
     * POST /domains/zones/apply?domainName=...
     *
     * @param string $domainName
     * @return array
     */
    public function applyResourceRecords($domainName)
    {
        try {
            $endpoint = 'domains/zones/apply?' . http_build_query(['domainName' => $domainName]);
            $this->request('POST', $endpoint, []);

            return ['result' => self::$RESULT_OK, 'data' => ['DomainName' => $domainName]];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'APPLY_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Replace an entire resource-record SET (name + type) with the given values.
     *
     * How the gateway's zone endpoints behave (since 2026-09-24):
     *
     *  - POST adds its values to the set and keeps the ones already there. A
     *    value the set already holds is rejected (Dna.DomainService:Zone:10001);
     *  - PUT replaces every value of an existing set, and answers
     *    ZoneClient:10006 / 10007 when the zone / the set does not exist;
     *  - DELETE removes the one value it names, not the whole set.
     *
     * So the set is written with PUT, and with POST only when there is nothing
     * to replace yet. Pass the full list of values; pass an empty list to
     * remove the set entirely.
     *
     * @param string $domainName
     * @param string $name     Relative label ('' for the zone apex; '@' is rejected by the gateway)
     * @param string $type     One of self::ZONE_RECORD_TYPES
     * @param array  $contents Every value the set should hold after the call
     * @param int    $ttl      1..86400 seconds
     * @param bool   $apply    Commit immediately (default true)
     * @return array
     */
    public function setResourceRecordSet($domainName, $name, $type, array $contents, $ttl = 3600, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('SET_ZONE', $why, $why)];
            }

            $name     = $this->relativizeRecordName($name, $domainName);
            $contents = array_values(array_filter(array_map('strval', $contents), function ($v) {
                return trim($v) !== '';
            }));

            // No values left means "remove this set".
            if (empty($contents)) {
                return $this->deleteResourceRecordSet($domainName, $name, $type, $apply);
            }

            $body = ['zoneStruct' => $this->buildZoneStruct($name, $type, $contents, $ttl)];
            try {
                $endpoint = 'domains/zones?' . http_build_query([
                    'domainName' => $domainName,
                    'recordName' => $this->qualifyRecordName($name, $domainName),
                ]);
                $this->request('PUT', $endpoint, $body);
            } catch (Exception $e) {
                if (!$this->isZoneRecordMissing()) {
                    throw $e;
                }
                // Nothing to replace: POST creates the set (and the zone).
                $endpoint = 'domains/zones?' . http_build_query(['domainName' => $domainName]);
                $this->request('POST', $endpoint, $body);
            }

            if ($apply) {
                // A failed apply leaves the change staged but not live, so the
                // caller must see the apply error instead of a false OK.
                $applied = $this->applyResourceRecords($domainName);
                if ((isset($applied['result']) ? $applied['result'] : '') !== self::$RESULT_OK) {
                    return $applied;
                }
            }

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['Name' => $name, 'Type' => $body['zoneStruct']['type'], 'TTL' => $body['zoneStruct']['ttl'], 'Contents' => $contents],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'SET_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Remove a whole resource-record set (every value under name + type).
     *
     * The gateway's DELETE removes only the value it names, so the set is read
     * first and its values are deleted one by one.
     *
     * @param string $domainName
     * @param string $name      Relative label or the FQDN form returned by GET
     * @param string $type
     * @param bool   $apply
     * @param string $knownValue Unused, kept for existing callers: one value is
     *                           not enough to remove a set
     * @return array
     */
    public function deleteResourceRecordSet($domainName, $name, $type, $apply = true, $knownValue = '')
    {
        try {
            $type = self::upper(trim((string) $type));
            $set  = $this->readResourceRecordSet($domainName, $name, $type);
            if (isset($set['result'])) {
                return $set; // error envelope from the read
            }
            if (empty($set['contents'])) {
                // Nothing to remove — treat as success so callers stay idempotent.
                return ['result' => self::$RESULT_OK, 'data' => ['Name' => $name, 'Type' => $type, 'Removed' => false]];
            }

            $fqdn = $this->qualifyRecordName($name, $domainName);
            foreach ($set['contents'] as $value) {
                $deleted = $this->deleteResourceRecord($domainName, $fqdn, $value, $type, false);
                // A value that is already gone is what we want; go on with the rest.
                if ((isset($deleted['result']) ? $deleted['result'] : '') !== self::$RESULT_OK && !$this->isZoneRecordMissing()) {
                    return $deleted;
                }
            }

            if ($apply) {
                $applied = $this->applyResourceRecords($domainName);
                if ((isset($applied['result']) ? $applied['result'] : '') !== self::$RESULT_OK) {
                    return $applied;
                }
            }

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['Name' => $fqdn, 'Type' => $type, 'Contents' => $set['contents'], 'Removed' => true],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DELETE_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Did the last zone call fail because the zone (ZoneClient:10006) or the
     * record (ZoneClient:10007) does not exist?
     *
     * @return bool
     */
    private function isZoneRecordMissing()
    {
        return in_array($this->lastGatewayCode, ['ZoneClient:10006', 'ZoneClient:10007'], true);
    }

    /**
     * Add ONE value to a resource-record set, keeping the values already there.
     *
     * Panels (WHMCS, WISECP, …) expose DNS as a list of individual records. A
     * bare POST would fail when the value is already in the set and would reset
     * the set's TTL, so the set is read first and written back with the value.
     * Adding a value the set already holds is a no-op, so retries are safe.
     *
     * @param string $domainName
     * @param string $name  Relative label ('' or '@' for the apex)
     * @param string $type
     * @param string $value
     * @param int|null $ttl Keep the set's current TTL when null
     * @param bool $apply
     * @return array
     */
    public function addResourceRecordValue($domainName, $name, $type, $value, $ttl = null, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('ADD_ZONE', $why, $why)];
            }

            $name = $this->relativizeRecordName($name, $domainName);
            $set  = $this->readResourceRecordSet($domainName, $name, $type);
            if (isset($set['result'])) {
                return $set; // error envelope from the read
            }

            foreach ($set['contents'] as $existing) {
                if ($this->sameRecordValue($type, $existing, $value)) {
                    // Already present — report success without touching the zone.
                    return [
                        'result' => self::$RESULT_OK,
                        'data'   => ['Name' => $name, 'Type' => self::upper($type), 'Contents' => $set['contents'], 'Changed' => false],
                    ];
                }
            }

            $contents   = $set['contents'];
            $contents[] = (string) $value;

            return $this->setResourceRecordSet($domainName, $name, $type, $contents,
                $ttl !== null ? $ttl : ($set['ttl'] ?: 3600), $apply);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'ADD_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Remove ONE value from a resource-record set, leaving the rest in place.
     *
     * The set is rewritten without the value, and deleted when that value was
     * the last one. Removing something already gone is a no-op.
     *
     * @param string $domainName
     * @param string $name
     * @param string $type
     * @param string $value
     * @param bool $apply
     * @return array
     */
    public function removeResourceRecordValue($domainName, $name, $type, $value, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('DELETE_ZONE', $why, $why)];
            }

            $name = $this->relativizeRecordName($name, $domainName);
            $set  = $this->readResourceRecordSet($domainName, $name, $type);
            if (isset($set['result'])) {
                return $set;
            }

            $remaining = [];
            $found     = false;
            $stored    = '';
            foreach ($set['contents'] as $existing) {
                if (!$found && $this->sameRecordValue($type, $existing, $value)) {
                    $found  = true;
                    $stored = $existing;
                    continue;
                }
                $remaining[] = $existing;
            }

            if (!$found) {
                return [
                    'result' => self::$RESULT_OK,
                    'data'   => ['Name' => $name, 'Type' => self::upper($type), 'Contents' => $set['contents'], 'Changed' => false],
                ];
            }

            if (empty($remaining)) {
                return $this->deleteResourceRecord($domainName, $this->qualifyRecordName($name, $domainName),
                    $stored, self::upper(trim((string) $type)), $apply);
            }

            return $this->setResourceRecordSet($domainName, $name, $type, $remaining, $set['ttl'] ?: 3600, $apply);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DELETE_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Swap ONE value of a resource-record set for another, keeping the others.
     *
     * This is the "edit this row" a panel offers. Editing through a plain PUT
     * would replace the whole set with the single edited value and drop its
     * siblings, so the set is rewritten with just that one value substituted.
     *
     * @param string $domainName
     * @param string $name
     * @param string $type
     * @param string $oldValue Value currently stored (as the listing showed it)
     * @param string $newValue
     * @param int|null $ttl Keep the set's current TTL when null
     * @param bool $apply
     * @return array
     */
    public function replaceResourceRecordValue($domainName, $name, $type, $oldValue, $newValue, $ttl = null, $apply = true)
    {
        try {
            if ($why = $this->unsupportedZoneType($type)) {
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('EDIT_ZONE', $why, $why)];
            }

            $name = $this->relativizeRecordName($name, $domainName);
            $set  = $this->readResourceRecordSet($domainName, $name, $type);
            if (isset($set['result'])) {
                return $set;
            }

            $contents = [];
            $found    = false;
            foreach ($set['contents'] as $existing) {
                if (!$found && $this->sameRecordValue($type, $existing, $oldValue)) {
                    $found      = true;
                    $contents[] = (string) $newValue;
                    continue;
                }
                $contents[] = $existing;
            }

            if (!$found) {
                $why = sprintf('No %s record "%s" with value "%s" to edit.', self::upper($type), $name, $oldValue);
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('EDIT_ZONE', $why, $why)];
            }

            return $this->setResourceRecordSet($domainName, $name, $type, $contents,
                $ttl !== null ? $ttl : ($set['ttl'] ?: 3600), $apply);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'EDIT_ZONE', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Read one resource-record set. Returns ['ttl' => int, 'contents' => array]
     * — an absent set is an empty one — or the read's error envelope, which the
     * caller recognizes by its 'result' key.
     *
     * @param string $domainName
     * @param string $name
     * @param string $type
     * @return array
     */
    private function readResourceRecordSet($domainName, $name, $type)
    {
        $current = $this->getResourceRecords($domainName);
        if ((isset($current['result']) ? $current['result'] : '') !== self::$RESULT_OK) {
            return $current;
        }

        $fqdn     = $this->qualifyRecordName($name, $domainName);
        $type     = self::upper(trim((string) $type));
        $contents = [];
        $ttl      = 0;

        foreach ($current['data']['records'] as $rec) {
            if (strcasecmp($rec['Name'], $fqdn) !== 0 || strcasecmp($rec['Type'], $type) !== 0) {
                continue;
            }
            if ((string) $rec['Content'] !== '') {
                $contents[] = (string) $rec['Content'];
            }
            $ttl = (int) $rec['TTL'];
        }

        return ['ttl' => $ttl, 'contents' => $contents];
    }

    /**
     * Do two record values mean the same thing? The gateway hands back TXT
     * quoted and host targets with a trailing dot, while panels submit them
     * bare, so a plain string compare would miss the match and duplicate the
     * record.
     *
     * @param string $type
     * @param string $a
     * @param string $b
     * @return bool
     */
    private function sameRecordValue($type, $a, $b)
    {
        $normalize = function ($v) use ($type) {
            $v = trim((string) $v);
            if (self::upper($type) === 'TXT') {
                if (strlen($v) > 1 && $v[0] === '"' && substr($v, -1) === '"') {
                    $v = substr($v, 1, -1);
                }
                return $v;
            }
            return self::lower(rtrim($v, '.'));
        };

        return $normalize($a) === $normalize($b);
    }

    /**
     * Turn a relative label into the FQDN form the zone listing returns
     * ("www" => "www.example.com."). Already-qualified names pass through, so
     * callers can hand back whatever GET gave them.
     *
     * @param string $name
     * @param string $domainName
     * @return string
     */
    private function qualifyRecordName($name, $domainName)
    {
        $name   = trim((string) $name);
        $domain = rtrim(self::lower(trim((string) $domainName)), '.');
        $apex   = $domain . '.';

        if ($name === '' || $name === '@') {
            return $apex;
        }
        $bare = rtrim($name, '.');
        if (strcasecmp($bare, $domain) === 0 || substr(self::lower($bare), -strlen('.' . $domain)) === '.' . $domain) {
            return $bare . '.';
        }
        return $bare . '.' . $apex;
    }

    /**
     * Read the domain's URL forwarding configuration.
     *
     * GET /domains/forwards answers "Redirect information not found" (an error,
     * not an empty body) when nothing is configured, so that case is normalized
     * into an OK envelope with Enabled=false.
     *
     * @param string $domainName
     * @return array
     */
    public function getForwarding($domainName)
    {
        try {
            $response = $this->request('GET', 'domains/forwards', ['domainName' => $domainName]);

            return [
                'result' => self::$RESULT_OK,
                'data'   => [
                    'Enabled'         => !empty($response['redirectAlias']),
                    'RedirectAddress' => (string) (isset($response['redirectAlias']) ? $response['redirectAlias'] : ''),
                    'ForwardType'     => (string) (isset($response['redirectType']) ? $response['redirectType'] : ''),
                ],
            ];
        } catch (Exception $e) {
            $raw = isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage();
            // Only the gateway's "no forwarding configured" answer means
            // disabled. Any other "not found" (e.g. the domain itself does not
            // exist) is a real error.
            if ($this->isForwardNotSet($e)) {
                return [
                    'result' => self::$RESULT_OK,
                    'data'   => ['Enabled' => false, 'RedirectAddress' => '', 'ForwardType' => ''],
                ];
            }

            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'GET_FORWARD', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : $raw)
            ];
        }
    }

    /**
     * Point the domain at a URL.
     *
     * @param string $domainName
     * @param string $redirectAddress Target URL
     * @param string $forwardType     'Standard' (plain redirect) or 'Frame' (masked)
     * @return array
     */
    public function setForwarding($domainName, $redirectAddress, $forwardType = 'Standard')
    {
        try {
            $type = ucfirst(self::lower(trim((string) $forwardType)));
            if (!in_array($type, self::FORWARD_TYPES, true)) {
                $why = sprintf('Forward type "%s" is not supported. Supported types: %s.',
                    $forwardType, implode(', ', self::FORWARD_TYPES));
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('SET_FORWARD', $why, $why)];
            }
            if (trim((string) $redirectAddress) === '') {
                $why = 'Redirect address is required.';
                return ['result' => self::$RESULT_ERROR, 'error' => $this->setError('SET_FORWARD', $why, $why)];
            }

            $this->request('POST', 'domains/forwards', [
                'domainName'      => $domainName,
                'redirectAddress' => $redirectAddress,
                'forwardType'     => $type,
            ]);

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['RedirectAddress' => $redirectAddress, 'ForwardType' => $type],
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'SET_FORWARD', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Remove the domain's URL forwarding. Note the PascalCase query key the
     * gateway requires here (`DomainName`), unlike the GET above.
     *
     * @param string $domainName
     * @return array
     */
    public function deleteForwarding($domainName)
    {
        try {
            $this->request('DELETE', 'domains/forwards', ['DomainName' => $domainName]);

            return ['result' => self::$RESULT_OK, 'data' => ['DomainName' => $domainName, 'Removed' => true]];
        } catch (Exception $e) {
            // Nothing configured: deleting is a no-op, same as getForwarding
            // reporting it as disabled.
            if ($this->isForwardNotSet($e)) {
                return ['result' => self::$RESULT_OK, 'data' => ['DomainName' => $domainName, 'Removed' => false]];
            }
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'DELETE_FORWARD', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * The gateway answers "Redirect information not found" when a domain has
     * no forwarding configured.
     */
    private function isForwardNotSet(Exception $e)
    {
        $needle = 'redirect information not found';
        return stripos($e->getMessage(), $needle) !== false
            || stripos((string) (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : ''), $needle) !== false
            || stripos(json_encode(isset($this->lastResponse) ? $this->lastResponse : []), $needle) !== false;
    }

    /**
     * Build a ZoneCreateDto payload from loose arguments.
     * @param string $name
     * @param string $type
     * @param string|array $content
     * @param int $ttl
     * @return array
     */
    private function buildZoneStruct($name, $type, $content, $ttl)
    {
        $ttl = (int) $ttl;
        if ($ttl < 1) {
            $ttl = 3600;
        }
        if ($ttl > 86400) {
            $ttl = 86400;
        }

        return [
            'name'     => (string) $name,
            'ttl'      => $ttl,
            'type'     => self::upper((string) $type),
            'contents' => array_values(array_map('strval', (array) $content)),
        ];
    }

    /**
     * Get contact information for a domain
     * @param string $domainName
     * @return array
     */
    public function getContacts($domainName)
    {
        try {
            // Domain info already includes the contacts
            $domainInfo = $this->request('GET', 'domains/info', ['DomainName' => $domainName]);

            // REST API contactType → module contact key mapping
            // Matched case-insensitively, with the long and short spellings.
            $typeMap = [
                'admin'          => 'Administrative',
                'administrative' => 'Administrative',
                'billing'        => 'Billing',
                'tech'           => 'Technical',
                'technical'      => 'Technical',
                'registrant'     => 'Registrant',
                'owner'          => 'Registrant',
            ];

            $contacts = [];
            if (isset($domainInfo['contacts']) && is_array($domainInfo['contacts'])) {
                foreach ($domainInfo['contacts'] as $contactItem) {
                    if (!is_array($contactItem)) {
                        continue;
                    }
                    $apiType    = trim((string) (isset($contactItem['contactType']) ? $contactItem['contactType'] : ''));
                    $contactKey = isset($typeMap[self::lower($apiType)]) ? $typeMap[self::lower($apiType)] : ucfirst(self::lower($apiType));
                    if ($contactKey === '') {
                        continue;
                    }
                    $contacts[$contactKey] = $this->parseContactInfo(array_merge($contactItem, ['type' => $contactKey]));
                }
            }

            // Contact key order: Administrative, Billing, Registrant, Technical,
            // then any other type the registry returned (kept, not dropped).
            $orderedContacts = [];
            foreach (['Administrative', 'Billing', 'Registrant', 'Technical'] as $key) {
                if (isset($contacts[$key])) {
                    $orderedContacts[$key] = $contacts[$key];
                    unset($contacts[$key]);
                }
            }
            foreach ($contacts as $key => $contact) {
                $orderedContacts[$key] = $contact;
            }

            return [
                'data'   => ['contacts' => $orderedContacts],
                'result' => self::$RESULT_OK
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'GET_CONTACTS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Saves or updates contact information for all contact types of a domain
     * @param string $domainName
     * @param array $contacts (['Registrant' => [...], 'Admin' => [...], ...])
     * @return array
     */
    public function saveContacts($domainName, $contacts)
    {
        try {
            $payloadContacts = [];
            foreach ($contacts as $type => $details) {
                $payloadContacts[] = $this->parseContact($details, ucfirst(self::lower($type)));
            }
            $response = $this->request('PUT', 'domains/contacts/update', ['domainName' => $domainName, 'contacts' => $payloadContacts]);

            $parsedContacts = [];
            if (isset($response['contacts']) && is_array($response['contacts'])) {
                foreach ($response['contacts'] as $contact) {
                    $parsedContacts[ucfirst(self::lower($contact['type']))] = $this->parseContactInfo($contact);
                }
            }

            return [
                'result' => self::$RESULT_OK,
                'data'   => ['contacts' => $parsedContacts]
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'SAVE_CONTACTS', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Start domain transfer to your account
     * @param string $domainName
     * @param string $eppCode
     * @param int $period
     * @param array $contacts
     * @param bool $useTrusteeContact Use the trustee service (charged on top of the domain price)
     * @return array
     */
    public function transfer($domainName, $eppCode, $period, $contacts = [], $useTrusteeContact = false)
    {
        try {
            $payloadContacts = [];
            if (!empty($contacts)) {
                foreach ($contacts as $type => $details) {
                    $payloadContacts[] = $this->parseContact($details, ucfirst(self::lower($type)));
                }
            }

            $payload = [
                'domainName' => $domainName,
                'authCode'   => $eppCode,
                'period'     => $period,
                'contacts'   => $payloadContacts
            ];
            if ($useTrusteeContact) {
                $payload['useTrusteeContact'] = true;
            }

            $response = $this->request('POST', 'domains/transfer', $payload);
            if ($failed = $this->operationFailure($response, 'TRANSFER_DOMAIN')) {
                return $failed;
            }

            return $this->parseDomainInfo($response);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'TRANSFER_DOMAIN', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Renew domain registration
     * @param string $domainName
     * @param int $period
     * @return array
     */
    public function renew($domainName, $period)
    {
        try {
            $payload  = ['domainName' => $domainName, 'period' => $period];
            $response = $this->request('POST', 'domains/renew', $payload);
            if ($failed = $this->operationFailure($response, 'RENEW_DOMAIN')) {
                return $failed;
            }

            if (isset($response["expirationDate"]) ? $response["expirationDate"] : false) {
                return [
                    'result' => self::$RESULT_OK,
                    'data'   => [
                        'ExpirationDate' => $this->formatApiDate(isset($response['expirationDate']) ? $response['expirationDate'] : null)
                    ]
                ];
            } else {
                return [
                    'result' => self::$RESULT_ERROR,
                    'error'  => $this->setError("DOMAIN_RENEW")
                ];
            }
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'RENEW_DOMAIN', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Register new domain with contact information
     * @param string $domainName
     * @param int $period
     * @param array $contacts
     * @param array $nameServers
     * @param bool $eppLock
     * @param bool $privacyLock
     * @param array $additionalAttributes
     * @param bool $useTrusteeContact Use the trustee service (charged on top of the
     *        domain price). The API then replaces the contacts and the additional
     *        attributes with the trustee's own.
     * @return array
     */
    public function registerWithContactInfo(
        $domainName,
        $period,
        $contacts,
        $nameServers = [],
        $eppLock = true,
        $privacyLock = false,
        $additionalAttributes = [],
        $useTrusteeContact = false
    ) {
        try {
            $payloadContacts = [];
            foreach ($contacts as $type => $details) {
                $payloadContacts[] = $this->parseContact($details, ucfirst(self::lower($type)));
            }

            // Normalize + strip empty entries first, THEN fall back to
            // defaults — a list like ["", ""] is non-empty but yields zero
            // valid NS, which the gateway rejects with API_560.
            $nameServers = $this->normalizeHostNameList($nameServers);
            if (empty($nameServers)) {
                $nameServers = self::$DEFAULT_NAMESERVERS;
            }

            // For .tr domains the REST gateway only accepts the canonical TRABIS
            // schema (TRABISDOMAINCATEGORY=Owner|Corporate + TRABISCITIZENID /
            // TRABISTAXOFFICE / TRABISTAXNUMBER). Downstream modules still build the
            // legacy shape (numeric or Company/Personal category, the
            // TRABISCITIZIENID typo, and TRABISCOUNTRY*/CITY*/NAMESURNAME/ORG
            // fields), which the gateway rejects with "Validation failed". Normalize
            // here.
            if (substr(self::lower((string) $domainName), -3) === '.tr') {
                $additionalAttributes = $this->normalizeTrAttributes((array) $additionalAttributes);
            }

            // The REST gateway types tldAttributes as a string dictionary; a
            // non-string value (e.g. an integer 215, or a bool) makes its JSON
            // deserializer fail with "The JSON value could not be converted".
            // Coerce every value to string before sending.
            $additionalAttributes = $this->stringifyAttributes((array) $additionalAttributes);

            // Gateway schema uses `tldAttributes` (object/dict), not the
            // legacy `additionalAttributes` (array). Always send as an object
            // — `{}` when empty, not `[]` — so it matches the OpenAPI schema
            // and the backend's own canonical example.
            $payload = [
                'domainName'    => $domainName,
                'period'        => $period,
                'nameServers'   => $nameServers,
                'isLocked'      => $eppLock,
                'privacyEnabled'=> $privacyLock,
                'contacts'      => $payloadContacts,
                'tldAttributes' => empty($additionalAttributes)
                    ? new \stdClass()
                    : (object) $additionalAttributes,
            ];
            if ($useTrusteeContact) {
                $payload['useTrusteeContact'] = true;
            }

            $response = $this->request('POST', 'domains/register-with-contacts', $payload);
            if ($failed = $this->operationFailure($response, 'REGISTER_DOMAIN')) {
                return $failed;
            }

            return $this->parseDomainInfo($response);
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'REGISTER_DOMAIN', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Coerce every tldAttributes value to a string. REST-only — the gateway
     * deserializes tldAttributes as a string dictionary, so integers/bools
     * otherwise throw "The JSON value could not be converted".
     *
     * @param array $attrs
     * @return array
     */
    private function stringifyAttributes($attrs)
    {
        $out = [];
        foreach ($attrs as $key => $value) {
            if (is_bool($value)) {
                $out[$key] = $value ? 'true' : 'false';
            } elseif (is_null($value)) {
                $out[$key] = '';
            } elseif (is_scalar($value)) {
                $out[$key] = (string) $value;
            } else {
                // Arrays/objects are not valid attribute values; encode defensively.
                $out[$key] = json_encode($value);
            }
        }
        return $out;
    }

    /**
     * Normalize a contact country to the 2-character ISO code the gateway
     * requires ("Country must be a 2-character ISO code"). Already-2-char codes
     * are upper-cased; a few common full names are mapped; otherwise the value
     * is returned untouched (the surfaced validation error then tells the
     * reseller to fix it).
     *
     * @param string $country
     * @return string
     */
    private function normalizeCountryCode($country)
    {
        $country = trim((string) $country);
        if ($country === '') {
            return '';
        }
        if (strlen($country) === 2) {
            return self::upper($country);
        }

        $map = [
            'turkey' => 'TR', 'türkiye' => 'TR', 'turkiye' => 'TR',
            'united states' => 'US', 'united states of america' => 'US', 'usa' => 'US',
            'united kingdom' => 'GB', 'great britain' => 'GB', 'england' => 'GB',
            'germany' => 'DE', 'deutschland' => 'DE', 'france' => 'FR', 'spain' => 'ES',
            'italy' => 'IT', 'netherlands' => 'NL', 'india' => 'IN', 'china' => 'CN',
            'russia' => 'RU', 'canada' => 'CA', 'australia' => 'AU', 'brazil' => 'BR',
        ];
        $key = self::lower($country);
        return isset($map[$key]) ? $map[$key] : $country;
    }

    /**
     * Flatten the REST gateway's validation errors into an end-user friendly
     * string so resellers see WHICH field failed, not just "Validation failed".
     *
     * REST-ONLY. Input shape: [ { "members": ["$.path.field", ...], "message": "..." }, ... ].
     * Produces e.g. "Admin PostalCode, Tech PostalCode - 'PostalCode' is required".
     *
     * @param array $validationErrors
     * @return string
     */
    private function flattenValidationErrors($validationErrors)
    {
        $parts = [];
        foreach ($validationErrors as $ve) {
            if (is_string($ve)) {
                if (trim($ve) !== '') {
                    $parts[] = trim($ve);
                }
                continue;
            }
            if (!is_array($ve)) {
                continue;
            }

            $message = isset($ve['message']) ? trim((string) $ve['message']) : '';
            $members = [];
            if (isset($ve['members']) && is_array($ve['members'])) {
                foreach ($ve['members'] as $member) {
                    $label = $this->humanizeValidationMember((string) $member);
                    if ($label !== '') {
                        $members[] = $label;
                    }
                }
            }

            if (!empty($members) && $message !== '') {
                $parts[] = implode(', ', $members) . ' - ' . $message;
            } elseif (!empty($members)) {
                $parts[] = implode(', ', $members);
            } elseif ($message !== '') {
                $parts[] = $message;
            }
        }

        return implode(' | ', array_values(array_unique($parts)));
    }

    /**
     * Turn a gateway validation member path into a readable field label.
     * e.g. "$.administrativeContact.postalCode" => "Admin PostalCode",
     *      "$.tldAttributes.TRABISCOUNTRYID"    => "TldAttributes TRABISCOUNTRYID".
     *
     * @param string $member
     * @return string
     */
    private function humanizeValidationMember($member)
    {
        $member = trim((string) $member);
        if ($member === '') {
            return '';
        }
        $member = ltrim($member, '$.');               // drop JSONPath root "$."
        $member = preg_replace('/\[\d+\]/', '', $member); // drop array indexes
        $segments = preg_split('/[.\/]+/', $member, -1, PREG_SPLIT_NO_EMPTY);
        if (empty($segments)) {
            return '';
        }

        $roles = [
            'administrativecontact' => 'Admin', 'administrative' => 'Admin',
            'technicalcontact'      => 'Tech',  'technical'      => 'Tech',
            'registrantcontact'     => 'Registrant', 'registrant' => 'Registrant',
            'billingcontact'        => 'Billing', 'billing'      => 'Billing',
        ];

        $out = [];
        foreach ($segments as $seg) {
            $key   = self::lower($seg);
            $out[] = isset($roles[$key]) ? $roles[$key] : ucfirst($seg);
        }

        return trim(implode(' ', $out));
    }

    /**
     * Normalize legacy .tr TRABIS attributes to the REST gateway schema.
     *
     * Supported REST keys are exactly:
     * TRABISDOMAINCATEGORY, TRABISCITIZENID, TRABISTAXOFFICE, TRABISTAXNUMBER.
     *
     * @param array $attrs
     * @return array
     */
    private function normalizeTrAttributes($attrs)
    {
        if (!is_array($attrs) || empty($attrs)) {
            return is_array($attrs) ? $attrs : [];
        }

        // Direct key→key map: legacy name => REST /tlds schema name.
        // Any key NOT listed here (TRABISNAMESURNAME, TRABISCOUNTRYID, TRABISCITYID,
        // TRABISCOUNTRYNAME, TRABISCITYNAME, TRABISORGANIZATION, ...) is dropped — it
        // is legacy data the gateway now derives from the contact record, and sending
        // it as an unsupported attribute triggers "Validation failed".
        $keyMap = [
            'TRABISDOMAINCATEGORY' => 'TRABISDOMAINCATEGORY',
            'TRABISCITIZENID'      => 'TRABISCITIZENID',
            'TRABISCITIZIENID'     => 'TRABISCITIZENID', // long-standing typo → canonical
            'TRABISTAXOFFICE'      => 'TRABISTAXOFFICE',
            'TRABISTAXNUMBER'      => 'TRABISTAXNUMBER',
        ];

        $normalized = [];
        foreach ($attrs as $key => $value) {
            if (!isset($keyMap[$key])) {
                continue;
            }
            // The canonical TRABISCITIZENID always wins over the typo'd variant.
            if ($key === 'TRABISCITIZIENID' && array_key_exists('TRABISCITIZENID', $normalized)) {
                continue;
            }
            $normalized[$keyMap[$key]] = $value;
        }

        // Value map for the TRABISDOMAINCATEGORY dropdown: 1 => Owner, 0 => Corporate.
        if (isset($normalized['TRABISDOMAINCATEGORY'])) {
            $cat = self::lower(trim((string) $normalized['TRABISDOMAINCATEGORY']));
            if (in_array($cat, ['1', 'owner', 'personal', 'individual'], true)) {
                $normalized['TRABISDOMAINCATEGORY'] = 'Owner';
            } elseif (in_array($cat, ['0', 'corporate', 'company'], true)) {
                $normalized['TRABISDOMAINCATEGORY'] = 'Corporate';
            }
        }

        return $normalized;
    }

    /**
     * Modify privacy protection status
     * @param string $domainName
     * @param bool $status
     * @param string $reason
     * @return array
     */
    public function modifyPrivacyProtectionStatus($domainName, $status, $reason = 'Owner request')
    {
        try {
            // $reason is kept for signature compatibility only: the gateway's
            // DomainPrivacyInput has no reason field and rejects unknown ones.

            // Panels pass 1/"1"/"on"/"true" as often as a real bool; anything
            // truthy in that sense enables privacy (it used to need === true).
            $enabled = is_bool($status)
                ? $status
                : filter_var(is_string($status) ? trim($status) : $status, FILTER_VALIDATE_BOOLEAN);

            $payload  = ['domainName' => $domainName, 'privacyStatus' => $enabled];
            $response = $this->request('POST', "domains/privacy", $payload);

            return [
                'data'   => [
                    'PrivacyProtectionStatus' => $enabled
                ],
                'result' => self::$RESULT_OK
            ];
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'MODIFY_PRIVACY', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Synchronize domain information with registry
     * @param string $domainName
     * @return array
     */
    public function syncFromRegistry($domainName)
    {
        return $this->getDetails($domainName);
    }

    /**
     * Extract contact IDs from contacts array
     * @param array $contacts
     * @return array
     */
    private function parseContactIds($contacts)
    {
        $result = [
            'Billing'        => ['ID' => 0],
            'Technical'      => ['ID' => 0],
            'Administrative' => ['ID' => 0],
            'Registrant'     => ['ID' => 0]
        ];
        if (!is_array($contacts)) return $result;

        $typeMap = ['Billing' => 'Billing', 'Tech' => 'Technical', 'Admin' => 'Administrative', 'Registrant' => 'Registrant'];
        foreach ($contacts as $c) {
            $apiType = isset($c['ContactType']) ? $c['ContactType'] : (isset($c['contactType']) ? $c['contactType'] : '');
            $contactKey = isset($typeMap[$apiType]) ? $typeMap[$apiType] : null;
            if ($contactKey) {
                $result[$contactKey]['ID'] = isset($c['handle']) ? $c['handle'] : (isset($c['id']) ? $c['id'] : 0);
            }
        }
        return $result;
    }

    /**
     * Normalize a gateway domain status to its textual label.
     *
     * Accepts either the numeric DomainStatus enum (e.g. 0) or a label string
     * (e.g. "Active"). Numeric values are resolved via DOMAIN_STATUS_MAP;
     * unknown numerics fall through as their string form, and label strings
     * are returned untouched. This keeps the legacy contract for callers that
     * compare against "Active".
     *
     * @param mixed $value
     * @return string
     */
    private function normalizeDomainStatus($value)
    {
        if (is_numeric($value)) {
            // PHP 5.6 does not accept a class constant inside isset().
            $map = self::DOMAIN_STATUS_MAP;
            return isset($map[(int)$value]) ? $map[(int)$value] : (string)$value;
        }
        return (string)$value;
    }

    /**
     * The register, transfer and renew endpoints can answer HTTP 200 with
     * {"success": false, "message": "..."}. That is a refusal, not a
     * success: return the error envelope so the order is not marked done.
     *
     * @param mixed  $response
     * @param string $code
     * @return array|null Error envelope, or null when the operation succeeded
     */
    private function operationFailure($response, $code)
    {
        if (!is_array($response) || !array_key_exists('success', $response) || $response['success'] !== false) {
            return null;
        }
        $message = trim((string) (isset($response['message']) ? $response['message'] : ''));
        if ($message === '') {
            $message = 'The registry did not accept the request.';
        }
        return [
            'result' => self::$RESULT_ERROR,
            'error'  => $this->setError($code, $message, $message),
        ];
    }

    /**
     * Parse domain information from response
     * @param array $data
     * @return array
     */
    private function parseDomainInfo($data)
    {
        // Always return a 'result'-keyed array. An empty/null gateway body
        // (common during 5xx/timeout storms) otherwise returned a bare []
        // and every consumer reading $result['result'] hit
        // "Undefined array key 'result'".
        if (empty($data)) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError('RESPONSE'),
            ];
        }
        return [
            'data'   => [
                'ID'                      => (int)(isset($data['id']) ? $data['id'] : 0),
                // domains/info delivers the label in `status` (statusCode here
                // carries the EPP code, not the lifecycle status). Normalize so
                // a future switch to the numeric enum keeps working.
                'Status'                  => $this->normalizeDomainStatus(isset($data['status']) ? $data['status'] : ''),
                'DomainName'              => (string)(isset($data['domainName']) ? $data['domainName'] : (isset($data['name']) ? $data['name'] : '')),
                'AuthCode'                => (string)(isset($data['authCode']) ? $data['authCode'] : (isset($data['eppCode']) ? $data['eppCode'] : '')),
                'LockStatus'              => !empty($data['lockStatus']) ? 'true' : 'false',
                'PrivacyProtectionStatus' => !empty($data['privacyProtectionStatus']) ? 'true' : 'false',
                'IsChildNameServer'       => !empty($data['hosts']) ? 'true' : 'false',
                'Contacts'                => $this->parseContactIds(isset($data['contacts']) ? $data['contacts'] : []),
                'Dates'                   => [
                    'Start'         => $this->formatApiDate(isset($data['startDate']) ? $data['startDate'] : null),
                    'Expiration'    => $this->formatApiDate(isset($data['expirationDate']) ? $data['expirationDate'] : null),
                    // The register endpoint returns expirationDate but no
                    // remainingDay; derive it from expirationDate so callers
                    // still get a sane day count. getDetails (which does send
                    // remainingDay) keeps using the server value.
                    'RemainingDays' => isset($data['remainingDay'])
                        ? (int)$data['remainingDay']
                        : $this->remainingDaysFromDate(isset($data['expirationDate']) ? $data['expirationDate'] : null)
                ],
                'NameServers'             => isset($data['nameservers']) ? array_map('strval',
                    $data['nameservers']) : [],
                'Additional'              => isset($data['additionalAttributes']) ? (array)$data['additionalAttributes'] : [],
                'ChildNameServers'        => isset($data['hosts']) ? array_map(function ($ns) {
                    // Legacy contract: ip returned as a string (the last IP)
                    $ips = array_map(function ($ip) {
                        return $ip['ipAddress'];
                    }, isset($ns['ipAddresses']) ? $ns['ipAddresses'] : []);
                    return [
                        'ns' => $ns['name'],
                        'ip' => !empty($ips) ? end($ips) : ''
                    ];
                }, $data['hosts']) : []
            ],
            'result' => self::$RESULT_OK
        ];
    }

    /**
     * Parse contact information from response
     * @param array $data
     * @return array
     */
    private function parseContactInfo($data)
    {
        if (empty($data)) {
            return [];
        }
        return [
            'ID'         => isset($data['handle']) ? $data['handle'] : (isset($data['id']) ? $data['id'] : ''),
            'Status'     => isset($data['status']) ? $data['status'] : 'Active',
            'AuthCode'   => isset($data['authCode']) ? $data['authCode'] : '',
            'FirstName'  => isset($data['firstName']) ? $data['firstName'] : '',
            'LastName'   => isset($data['lastName']) ? $data['lastName'] : '',
            'Company'    => isset($data['companyName']) ? $data['companyName'] : (isset($data['organizationName']) ? $data['organizationName'] : (isset($data['company']) ? $data['company'] : '')),
            'EMail'      => isset($data['eMail']) ? $data['eMail'] : (isset($data['emailAddress']) ? $data['emailAddress'] : (isset($data['email']) ? $data['email'] : '')),
            'Type'       => isset($data['type']) ? $data['type'] : '',
            'Address'    => [
                'Line1'   => isset($data['address']) ? $data['address'] : (isset($data['addressLine1']) ? $data['addressLine1'] : ''),
                'Line2'   => isset($data['addressLine2']) ? $data['addressLine2'] : '',
                'Line3'   => isset($data['addressLine3']) ? $data['addressLine3'] : '',
                'State'   => isset($data['state']) ? $data['state'] : (isset($data['stateOrProvince']) ? $data['stateOrProvince'] : ''),
                'City'    => isset($data['city']) ? $data['city'] : '',
                'Country' => isset($data['country']) ? $data['country'] : (isset($data['countryCode']) ? $data['countryCode'] : ''),
                'ZipCode' => isset($data['postalCode']) ? $data['postalCode'] : (isset($data['zipCode']) ? $data['zipCode'] : '')
            ],
            'Phone'      => [
                'Phone' => [
                    'Number'      => isset($data['phone']) ? $data['phone'] : (isset($data['phoneNumber']) ? $data['phoneNumber'] : ''),
                    'CountryCode' => isset($data['phoneCountryCode']) ? $data['phoneCountryCode'] : ''
                ],
                'Fax'   => [
                    'Number'      => isset($data['fax']) ? $data['fax'] : (isset($data['faxNumber']) ? $data['faxNumber'] : ''),
                    'CountryCode' => isset($data['faxCountryCode']) ? $data['faxCountryCode'] : ''
                ]
            ],
            'Additional' => isset($data['additionalAttributes']) ? $data['additionalAttributes'] : []
        ];
    }

    /**
     * Parse contact for request
     * @param array $contact
     * @param string $type
     * @return array
     */
    private function parseContact($contact, $type)
    {
        // Module contact type → REST API type mapping
        $typeMap = [
            'Administrative' => 'Admin',
            'Technical'      => 'Tech',
            'Billing'        => 'Billing',
            'Registrant'     => 'Registrant'
        ];
        $apiType = isset($typeMap[$type]) ? $typeMap[$type] : $type;

        // Input hem flat (AddressLine1) hem nested (Address.Line1) olabilir
        $address = isset($contact['AddressLine1']) ? $contact['AddressLine1'] : (isset($contact['Address']['Line1']) ? $contact['Address']['Line1'] : '');
        if (!empty(isset($contact['AddressLine2']) ? $contact['AddressLine2'] : (isset($contact['Address']['Line2']) ? $contact['Address']['Line2'] : ''))) {
            $address .= ' ' . (isset($contact['AddressLine2']) ? $contact['AddressLine2'] : (isset($contact['Address']['Line2']) ? $contact['Address']['Line2'] : ''));
        }

        $phone     = isset($contact['Phone']) ? $contact['Phone'] : (isset($contact['Phone']['Phone']['Number']) ? $contact['Phone']['Phone']['Number'] : '');
        $phoneCc   = isset($contact['PhoneCountryCode']) ? $contact['PhoneCountryCode'] : (isset($contact['Phone']['Phone']['CountryCode']) ? $contact['Phone']['Phone']['CountryCode'] : '');
        $fax       = isset($contact['Fax']) ? $contact['Fax'] : (isset($contact['Phone']['Fax']['Number']) ? $contact['Phone']['Fax']['Number'] : '');
        $faxCc     = isset($contact['FaxCountryCode']) ? $contact['FaxCountryCode'] : (isset($contact['Phone']['Fax']['CountryCode']) ? $contact['Phone']['Fax']['CountryCode'] : '');

        // If it's an array, take it as a string (nested format)
        if (is_array($phone)) { $phoneCc = isset($phone['Phone']['CountryCode']) ? $phone['Phone']['CountryCode'] : ''; $phone = isset($phone['Phone']['Number']) ? $phone['Phone']['Number'] : ''; }
        if (is_array($fax)) { $faxCc = isset($fax['Fax']['CountryCode']) ? $fax['Fax']['CountryCode'] : ''; $fax = isset($fax['Fax']['Number']) ? $fax['Fax']['Number'] : ''; }

        // Every required field the gateway checks is completed here, so both
        // the flat and the nested input shapes end up equally valid.
        $validated = $this->validateContact([
            'FirstName'        => isset($contact['FirstName']) ? $contact['FirstName'] : '',
            'LastName'         => isset($contact['LastName']) ? $contact['LastName'] : '',
            'AddressLine1'     => $address,
            'City'             => isset($contact['City']) ? $contact['City'] : (isset($contact['Address']['City']) ? $contact['Address']['City'] : ''),
            'State'            => isset($contact['State']) ? $contact['State'] : (isset($contact['Address']['State']) ? $contact['Address']['State'] : ''),
            'Country'          => isset($contact['Country']) ? $contact['Country'] : (isset($contact['Address']['Country']) ? $contact['Address']['Country'] : ''),
            'ZipCode'          => isset($contact['ZipCode']) ? $contact['ZipCode'] : (isset($contact['Address']['ZipCode']) ? $contact['Address']['ZipCode'] : ''),
            'Phone'            => $phone,
            'PhoneCountryCode' => $phoneCc,
            'Fax'              => $fax,
            'FaxCountryCode'   => $faxCc,
        ]);

        return [
            'contactType'      => $apiType,
            'firstName'        => $validated['FirstName'],
            'lastName'         => $validated['LastName'],
            'companyName'      => isset($contact['Company']) ? $contact['Company'] : '',
            'eMail'            => isset($contact['EMail']) ? $contact['EMail'] : '',
            'address'          => $validated['AddressLine1'],
            'city'             => $validated['City'],
            'state'            => $validated['State'],
            'country'          => $validated['Country'],
            'postalCode'       => $validated['ZipCode'],
            'phoneCountryCode' => $validated['PhoneCountryCode'],
            'phone'            => $validated['Phone'],
            'faxCountryCode'   => $validated['FaxCountryCode'],
            'fax'              => $validated['Fax'],
            // Required non-nullable bool in the gateway ContactLiteDto. The
            // backend's own example payload includes it; omitting causes
            // ModelState validation to reject the whole registration.
            'isHidden'         => (bool)(isset($contact['IsHidden']) ? $contact['IsHidden'] : false),
        ];
    }

    /**
     * Split a free-form phone/fax number into (subscriber number, country code).
     *
     * The gateway caps `phone` at 16 characters and expects the country code in
     * its own field, so anything the caller pasted in ("+90 5323743388",
     * "0532 374 33 88") has to be reduced to digits and stripped of the dial
     * prefix. An empty number is left alone: fabricating a country code for a
     * blank fax field would only create a new validation error.
     *
     * @param string $number
     * @param string $countryCode
     * @return array{0:string,1:string} [number, countryCode]
     */
    private function normalizePhone($number, $countryCode)
    {
        $hasIntlPrefix = (bool) preg_match('/^\s*(\+|00)/', (string) $number);
        $digits        = preg_replace('/\D/', '', (string) $number);
        $cc            = preg_replace('/\D/', '', (string) $countryCode);

        if ($digits === '') {
            return ['', $cc];
        }

        if ($hasIntlPrefix) {
            // "00" international prefix is equivalent to a leading "+".
            if (strpos($digits, '00') === 0) {
                $digits = substr($digits, 2);
            }
            if ($cc !== '' && strpos($digits, $cc) === 0 && strlen($digits) > strlen($cc)) {
                $digits = substr($digits, strlen($cc));
            } else {
                // The number carries its own country code ("+1 202...") and it
                // differs from the given one (often a default 90): the number wins.
                $own = $this->callingCodePrefix($digits);
                if ($own !== '' && strlen($digits) > strlen($own)) {
                    $cc     = $own;
                    $digits = substr($digits, strlen($own));
                }
            }
        } elseif ($cc !== '' && strpos($digits, $cc) === 0 && strlen($digits) > 10) {
            // No "+", but the code is repeated at the front: "905323743388"/"90".
            $digits = substr($digits, strlen($cc));
        }

        if ($cc === '') {
            // Recover a Turkish country code the caller left out; otherwise fall
            // back to the library default.
            if (strlen($digits) === 12 && strpos($digits, '90') === 0) {
                $cc     = '90';
                $digits = substr($digits, 2);
            } else {
                $cc = '90';
            }
        }

        // National trunk prefix ("0532...") is not part of the E.164 number.
        if (strlen($digits) > 1 && $digits[0] === '0') {
            $digits = ltrim($digits, '0');
        }

        return [$digits, $cc];
    }

    /**
     * Country calling code at the start of an international number (digits
     * only, without "+"). E.164 codes are prefix-free: zones 1 and 7 use one
     * digit, the listed two-digit codes use two, everything else uses three.
     *
     * @param string $digits
     * @return string
     */
    private function callingCodePrefix($digits)
    {
        $digits = (string) $digits;
        if ($digits === '' || $digits[0] === '0') {
            return '';
        }
        if ($digits[0] === '1' || $digits[0] === '7') {
            return $digits[0];
        }
        $twoDigit = ['20', '27', '30', '31', '32', '33', '34', '36', '39', '40', '41', '43', '44', '45', '46', '47',
                     '48', '49', '51', '52', '53', '54', '55', '56', '57', '58', '60', '61', '62', '63', '64', '65',
                     '66', '81', '82', '84', '86', '90', '91', '92', '93', '94', '95', '98'];
        $two = substr($digits, 0, 2);
        if (in_array($two, $twoDigit, true)) {
            return $two;
        }
        return strlen($digits) >= 3 ? substr($digits, 0, 3) : '';
    }

    /**
     * Domain is TR type
     * @param string $domain
     * @return bool
     */
    public function isTrTLD($domain)
    {
        return self::lower(substr($domain, -3)) === '.tr';
    }

    /**
     * Check whether a domain can be transferred with the given auth code.
     * Returns {result: OK|ERROR}; OK iff the
     * registry reports the domain is currently transferable. The richer
     * fields the REST gateway returns (authCodeIsValid, transferLock, etc.)
     * are surfaced under `data` for callers that want them.
     *
     * @param string $domainName Domain name to check transfer for
     * @param string $authcode   Authorization/EPP code for transfer
     * @return array
     */
    public function checkTransfer($domainName, $authcode)
    {
        try {
            $payload  = ['domainName' => $domainName, 'authCode' => $authcode];
            $response = $this->request('POST', 'domains/transfers/check', $payload);

            $available = !empty($response['transferAvailabilityStatus']);
            $envelope = [
                'result' => $available ? self::$RESULT_OK : self::$RESULT_ERROR,
                'data'   => [
                    'TransferAvailabilityStatus' => $available,
                    'AuthCodeIsRequired'         => !empty($response['authCodeIsRequired']),
                    'AuthCodeIsValid'            => !empty($response['authCodeIsValid']),
                    'UserTransferRequired'       => !empty($response['userTransferRequired']),
                    'TransferLock'               => !empty($response['transferLock']),
                    'Message'                    => (string)(isset($response['message']) ? $response['message'] : ''),
                    'MessageKey'                 => (string)(isset($response['messageKey']) ? $response['messageKey'] : ''),
                    'Additional'                 => isset($response['additionalAttributes'])
                        ? (array)$response['additionalAttributes']
                        : [],
                ],
            ];
            if (!$available) {
                $envelope['error'] = $this->setError(
                    'TRANSFER_NOT_AVAILABLE',
                    isset($response['message']) ? $response['message'] : 'Domain is not transferable',
                    isset($response['messageKey']) ? $response['messageKey'] : (isset($response['message']) ? $response['message'] : '')
                );
            }
            return $envelope;
        } catch (Exception $e) {
            return [
                'result' => self::$RESULT_ERROR,
                'error'  => $this->setError($this->formatErrorCode($e->getCode()) ?: 'CHECK_TRANSFER', $e->getMessage(),
                    isset($this->lastParsedResponse['Details']) ? $this->lastParsedResponse['Details'] : (isset($this->lastResponse['raw_response']) ? $this->lastResponse['raw_response'] : $e->getMessage()))
            ];
        }
    }

    /**
     * Validate and normalize contact information.
     *
     * A contact that the reseller's panel left half-empty is completed with
     * placeholders instead of failing the whole registration, and the
     * gateway's own rules are applied up front:
     *
     *  - `State` is required ("Registrant State is required."); it falls
     *    back to the city.
     *  - First/last name "cannot contain numeric or special characters", so
     *    digits and punctuation are stripped before sending.
     *  - `Phone` is capped at 16 chars with the country code in its own field
     *    (see normalizePhone()).
     *
     * @param array $contact Contact data to validate
     * @return array Validated contact information
     */
    public function validateContact($contact)
    {
        // Define default values
        $defaults = [
            "FirstName"        => "Isimyok",
            "LastName"         => "Isimyok",
            "AddressLine1"     => "Addres yok",
            "City"             => "ISTANBUL",
            "Country"          => "TR",
            "ZipCode"          => "34000",
            "Phone"            => "5555555555",
            "PhoneCountryCode" => "90"
        ];

        // Fill missing keys with default values
        foreach ($defaults as $key => $value) {
            if (!isset($contact[$key])) {
                $contact[$key] = $value;
            }
        }
        // No State default: a missing state falls back to the city below.
        $contact["State"] = isset($contact["State"]) ? $contact["State"] : '';

        // Names: strip what the gateway rejects, then fall back to the default
        // if nothing printable survived (e.g. a name that was only digits).
        $contact["FirstName"] = $this->sanitizePersonName($contact["FirstName"]);
        $contact["LastName"]  = $this->sanitizePersonName($contact["LastName"]);

        // Check empty values and fill with defaults
        if (strlen(trim($contact["FirstName"])) == 0) {
            $contact["FirstName"] = $defaults["FirstName"];
        }
        if (strlen(trim($contact["LastName"])) == 0) {
            $contact["LastName"] = $contact["FirstName"];
        }
        if (strlen(trim($contact["AddressLine1"])) == 0) {
            $contact["AddressLine1"] = $defaults["AddressLine1"];
        }
        if (strlen(trim($contact["City"])) == 0) {
            $contact["City"] = $defaults["City"];
        }
        // Most panels have no separate state field; the city is a truthful
        // stand-in, unlike a hardcoded province.
        if (strlen(trim($contact["State"])) == 0) {
            $contact["State"] = $contact["City"];
        }
        $contact["Country"] = $this->normalizeCountryCode($contact["Country"]);
        if (strlen(trim($contact["Country"])) == 0) {
            $contact["Country"] = $defaults["Country"];
        }
        if (strlen(trim($contact["ZipCode"])) == 0) {
            $contact["ZipCode"] = $defaults["ZipCode"];
        }

        // Phone number processing
        list($phone, $phoneCc)   = $this->normalizePhone($contact["Phone"], $contact["PhoneCountryCode"]);
        $contact["Phone"]            = $phone;
        $contact["PhoneCountryCode"] = $phoneCc;

        if (strlen(trim($contact["PhoneCountryCode"])) == 0) {
            $contact["PhoneCountryCode"] = $defaults["PhoneCountryCode"];
        }
        if (strlen(trim($contact["Phone"])) == 0) {
            $contact["Phone"] = $defaults["Phone"];
        }

        // Fax is optional for the gateway — normalize it when present, but
        // never invent one, and never leave a country code on an empty number.
        list($fax, $faxCc) = $this->normalizePhone(isset($contact["Fax"]) ? $contact["Fax"] : '', isset($contact["FaxCountryCode"]) ? $contact["FaxCountryCode"] : '');
        $contact["Fax"]            = $fax;
        $contact["FaxCountryCode"] = $fax === '' ? '' : $faxCc;

        return $contact;
    }

    /**
     * Strip everything the gateway rejects in a person name: "FirstName cannot
     * contain numeric or special characters." Letters (any alphabet, so Turkish
     * characters survive), spaces, hyphens and apostrophes are kept.
     *
     * @param string $name
     * @return string
     */
    private function sanitizePersonName($name)
    {
        $clean = preg_replace('/[^\p{L}\s\'\-]/u', '', (string) $name);
        if ($clean === null) {
            // Invalid UTF-8 — fall back to an ASCII-only pass.
            $clean = preg_replace('/[^a-zA-Z\s\'\-]/', '', (string) $name);
        }

        return trim(preg_replace('/\s+/u', ' ', $clean));
    }
} 