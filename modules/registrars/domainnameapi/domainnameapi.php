<?php
/**
 * Module WHMCS-DNA
 * @package DomainNameApi
 * @version 4.0.13
 */

use \WHMCS\Domain\TopLevel\ImportItem;
use \WHMCS\Domains\DomainLookup\ResultsList;
use \WHMCS\Domains\DomainLookup\SearchResult;
use \WHMCS\Module\Registrar\Registrarmodule\ApiClient;
use \WHMCS\Database\Capsule;

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

require_once __DIR__ . '/lib/Services/Language.php';
new DomainNameApi\Services\Language();

function domainnameapi_version()
{
    return '4.0.13';
}

function domainnameapi_getConfigArray($params) {
    $configarray = [];

    $customfields = domainnameapi_parse_cache('config_settings', 512, function () {

        $customfields['no_field'] = 'There is no such as field in my system';

        $fields = Illuminate\Database\Capsule\Manager::table('tblcustomfields')
                                                     ->where('type', 'client')
                                                     ->pluck('fieldname', 'id');

        foreach ($fields as $k => $v) {
            $customfields[$k] = $v;
        }
        return $customfields;
    });

    $sysMsg =$addionalMessage='';

    if(strlen($params['API_UserName'])<1 ||  strlen($params['API_Password'])<1) {
        $sysMsg = 'Please enter your Reseller ID and API Key';
    }else{

        $dna = getDNAApi($params);
        $resellerId = $params["API_UserName"];
        $apiKey     = $params["API_Password"];
        $testmode   = $params["API_TestMode"];


        $addionalMessage = "Don't have a Domain Name API account yet? Get one here: <a href='https://www.domainnameapi.com/become-a-reseller' target='_blank'>https://www.domainnameapi.com/become-a-reseller</a>";
        $sysMsg = domainnameapi_parse_cache('user_'.$resellerId.md5($apiKey).$testmode, 100, function () use ($dna) {

            $details = $dna->GetResellerDetails();

            $sysMsg='';

            if ($details['result'] != 'OK') {
                 $sysMsg = "<b>Reseller ID and API Key combination not correct</b>";

                 if (!empty($details['error'])) {
                     $err        = $details['error'];
                     $errParts   = [];
                     if (!empty($err['Code']))    { $errParts[] = "Code: <b>{$err['Code']}</b>"; }
                     if (!empty($err['Message'])) { $errParts[] = "Message: <b>{$err['Message']}</b>"; }
                     if (!empty($err['Details']) && $err['Details'] !== (isset($err['Message']) ? $err['Message'] : '')) {
                         $errParts[] = "Details: {$err['Details']}";
                     }
                     if ($errParts) {
                         $sysMsg .= "<br><span style='color:#c0392b'>" . implode(' | ', $errParts) . "</span>";
                     }
                 }

                 $sysMsg .= " | V.".domainnameapi_version();

                 // Don't cache credential/API errors so the next save retries.
                 return ['__dna_nocache' => $sysMsg];
            } else {
                $balances = [];
                 $sysMsg = "User: <b>{$details['name']}({$details['id']})</b> , Balance: ";
                foreach ($details['balances'] as $k => $v) {
                    $balances[]= "<b>{$v['balance']}{$v['symbol']}</b>";
                 }
                $sysMsg .= implode(' | ', $balances);

                $sysMsg.= " | V.".domainnameapi_version();
                $addionalMessage='';

            }
            return $sysMsg;
        });

        if(strpos($sysMsg,'User' ) !== false){
            $addionalMessage='';
        }
        
        if($testmode ===true || $testmode == 'on' || $testmode == 'yes') {
            $addionalMessage = "-- You are using the test platform. --";
        }

    }

    $configarray = [
        "FriendlyName" => [
            "Type"  => "System",
            "Value" => "DomainNameAPI"
        ],
        "Description"  => [
            "Type"  => "System",
            "Value" =>  "{$sysMsg}<br>{$addionalMessage}",
        ],
        "API_UserName" => [
            "FriendlyName" => "Reseller ID",
            "Type"         => "text",
            "Size"         => "20",
            "Default"      => ""
        ],
        "API_Password" => [
            "FriendlyName" => "API Key",
            "Type"         => "password",
            "Size"         => "20",
            "Default"      => ""
        ],
        "API_TestMode" => [
            "FriendlyName" => "Test Mode",
            "Type"         => "yesno",
            "Default"      => "yes",
            "Description"  => "Check for using test platform!"
        ],
        'TrIdendity'   => [
            'FriendlyName' => 'Turkish Identity Number',
            'Type'         => 'dropdown',
            'Options'      => $customfields,
            'Description'  => 'Turkish Identity Number Custom Field, required only for .tr TLD',
        ],
        'TrTaxOffice'  => [
            'FriendlyName' => 'Turkish Tax Office',
            'Type'         => 'dropdown',
            'Options'      => $customfields,
            'Description'  => 'Turkish Tax Office Custom Field, required only for .tr TLD',
        ],
        'TrTaxNumber'  => [
            'FriendlyName' => 'Turkish Tax Identification Number',
            'Type'         => 'dropdown',
            'Options'      => $customfields,
            'Description'  => 'Turkish Tax Identification Number Custom Field, required only for .tr TLD',
        ],
        'basecurrency' => [
            'FriendlyName' => 'Exchange Conversion for TLD Sync',
            'Type'         => 'dropdown',
            'Options'      => [
                'no'  => 'Do Not Convert',
                'TRY' => 'to TRY',
                'EUR' => 'to EUR',
                'IRR' => 'to IRR',
                'INR' => 'to INR',
                'PKR' => 'to PKR',
                'CNY' => 'to CNY',
                'AED' => 'to AED',
            ],
            'Description'  => 'Base Currency Conversion. <br><b>Strongly advice to not use this feature</b>. Using this feature means that you have read and fully understood the  <a href="https://github.com/domainreseller/whmcs-dna/blob/main/DISCLAIMER.md" target="_blank">DISCLAIMER AND WAIVER OF LIABILITY</a>'
        ],
        'AI_Suggestion' => [
            'FriendlyName' => 'AI Domain Suggestions',
            'Type'         => 'dropdown',
            'Options'      => [
                'disabled' => 'Disabled',
                'country'  => 'Country Based',
                'language' => 'Language Based',
            ],
            'Description'  => 'Enable AI-powered domain suggestions using OpenAI. Country uses client country code, Language uses browser Accept-Language header.'
        ],
        'AI_OpenAI_Key' => [
            'FriendlyName' => 'OpenAI API Key',
            'Type'         => 'password',
            'Size'         => '60',
            'Description'  => 'Enter your OpenAI API key for AI-powered domain suggestions.'
        ],
    ];

    return $configarray;
}

function domainnameapi_GetNameservers($params) {
    $dna = getDNAApi($params);

    $result = $dna->GetDetails($params["sld"].".".$params["tld"]);
    $values=[];

    if($result["result"] == "OK") {
        if(is_array($result["data"]["NameServers"])) {
            foreach ([0,1,2,3,4] as $k => $v) {
                if (isset($result["data"]["NameServers"][$v])) {
                    $values["ns".($v+1)] = $result["data"]["NameServers"][$v];
                }
            }
        }
        else {
            // Only one nameserver
            if(isset($result["data"]["NameServers"])) { $values["ns1"] = $result["data"]["NameServers"]; }
        }
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_SaveNameservers($params) {

    $dna = getDNAApi($params);

    $values=$nsList=[];

    foreach ([1,2,3,4,5] as $k => $v) {
        if (isset($params["ns{$v}"]) && is_string($params["ns{$v}"]) && strlen(trim($params["ns{$v}"])) > 0) {
            $nsList[] = $params["ns{$v}"];
        }
    }

    // Process request
    $result = $dna->ModifyNameserver($params["sld"].".".$params["tld"], $nsList);

    if($result["result"] == "OK") {

        foreach ([0, 1, 2, 3, 4] as $k => $v) {
            if (isset($result["data"]["NameServers"][0][$v])) {
                $values["ns" . ($v + 1)] = $result["data"]["NameServers"][0][$v];
            }
        }
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_GetRegistrarLock($params) {

    $dna = getDNAApi($params);

    $values=[];


    // Process request
    $result = $dna->GetDetails($params["sld"].".".$params["tld"]);

    if ($result["result"] == "OK") {
        if (isset($result["data"]["LockStatus"])) {

            if ($result["data"]["LockStatus"] == "true") {
                $values = "locked";
            } else {
                $values = "unlocked";
            }

        }
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request

    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_SaveRegistrarLock($params) {

    $dna    = getDNAApi($params);
    $domain = $params["sld"] . "." . $params["tld"];

    $values = [];

    // WHMCS tells us the state the customer asked for; act on that. Reading the
    // registrar's current state and flipping it — as this did — turns the save
    // into a toggle: saving the form without changing the switch reverses the
    // lock, and a stale panel does the exact opposite of what was requested.
    $wanted = strtolower(trim((string) (isset($params["lockenabled"]) ? $params["lockenabled"] : '')));
    $lock   = ($wanted === 'locked' || $wanted === '1' || $wanted === 'true' || $wanted === 'on');

    $result = $lock
        ? $dna->EnableTheftProtectionLock($domain)
        : $dna->DisableTheftProtectionLock($domain);

    if ($result["result"] == "OK") {
        $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request

    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_RegisterDomain($params) {

    $dna = getDNAApi($params);

    $values=[];



    $nameServers = [];
    $period = 1;
    $privacyProtection = false;

    // Set nameservers
    foreach ([1,2,3,4,5] as $k => $v) {
        if (isset($params["ns{$v}"]) && trim($params["ns{$v}"]) != "") {
            $nameServers[] = $params["ns{$v}"];
        }
    }

    // Set period
    if (isset($params["regperiod"]) && is_numeric($params["regperiod"])) {
        $period = intval($params["regperiod"]);
    }
    if (isset($params["idprotection"]) && ($params["idprotection"] == true || trim($params["idprotection"]) == "1")) {
        $privacyProtection = true;
    }

    $addionalfields = [];

    if($dna->isTrTLD($params["sld"] . "." . $params["tld"])){
        $addionalfields=domainnameapi_parse_trcontact($params);
    }

    // Register Domain
    $result = $dna->RegisterWithContactInfo(
        // Domain name
        $params["sld"] . "." . $params["tld"],
        // Years
        $period,
        // Contact informations
        [
            // Administrative contact
            "Administrative" => domainnameapi_parse_clientinfo($params),
            // Billing contact
            "Billing" => domainnameapi_parse_clientinfo($params),
            // Technical contact
            "Technical" => domainnameapi_parse_clientinfo($params),
            // Registrant contact
            "Registrant" => domainnameapi_parse_clientinfo($params),
        ],
        // Nameservers
        $nameServers,
        // Theft protection lock enabled
        false,
        // Privacy Protection enabled
        $privacyProtection,
        //Adddionalattributes
        $addionalfields,
        // Trustee service, only for TLDs that require it
        domainnameapi_trustee_required($dna, $params)
    );

    if($result["result"] == "OK") {
        $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_TransferDomain($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->Transfer($params["sld"].".".$params["tld"], $params["transfersecret"],$params['regperiod'], [], domainnameapi_trustee_required($dna, $params));

    if($result["result"] == "OK") {
       $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_RenewDomain($params) {

    $dna = getDNAApi($params);

    $values=[];


    // Process request
    $result = $dna->Renew($params["sld"].".".$params["tld"], $params["regperiod"]);

    if($result["result"] == "OK") {
        $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_GetContactDetails($params) {

    $dna = getDNAApi($params);

    $values=[];


    // Process request
    $result = $dna->GetContacts($params["sld"].".".$params["tld"]);

    if($result["result"] == "OK")
    {
        $values = [
            'RegistrantContact'=>domainnameapi_parse_contact($result["data"]["contacts"]["Registrant"]),
            'AdministrativeContact'=>domainnameapi_parse_contact($result["data"]["contacts"]["Administrative"]),
            'BillingContact'=>domainnameapi_parse_contact($result["data"]["contacts"]["Billing"]),
            'TechnicalContact'=>domainnameapi_parse_contact($result["data"]["contacts"]["Technical"]),
        ];

    }
    else
    {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_SaveContactDetails($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->SaveContacts(

    // DOMAIN NAME
        $params["sld"].".".$params["tld"],
        [
            "Administrative" => domainnameapi_parse_clientinfo($params["contactdetails"]["AdministrativeContact"]),
            "Billing" =>domainnameapi_parse_clientinfo($params["contactdetails"]["BillingContact"]),
            "Technical" =>domainnameapi_parse_clientinfo($params["contactdetails"]["TechnicalContact"]),
            "Registrant" => domainnameapi_parse_clientinfo($params["contactdetails"]["RegistrantContact"])
        ]
    );

    if($result["result"] == "OK") {
        $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_GetEPPCode($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->GetDetails($params["sld"].".".$params["tld"]);

    if($result["result"] == "OK")
    {
        if(isset($result["data"]["AuthCode"]))
        {
            $values["eppcode"] = $result["data"]["AuthCode"];
        }
        else
        {
            $values["error"] = "EPP Code can not reveived from registrar!";
        }
    }
    else
    {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_RegisterNameserver($params) {
    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->AddChildNameServer($params["sld"].".".$params["tld"], $params["nameserver"], $params["ipaddress"]);

    if ($result["result"] == "OK") {
        $values["success"] = true;
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_ModifyNameserver($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->ModifyChildNameServer(
        $params["sld"].".".$params["tld"],
        $params["nameserver"],
        $params["newipaddress"]
    );

    if ($result["result"] == "OK") {
        $values["success"] = true;
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

function domainnameapi_DeleteNameserver($params) {
    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->DeleteChildNameServer($params["sld"].".".$params["tld"], $params["nameserver"]);

    if ($result["result"] == "OK") {
        $values["success"] = true;
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_IDProtectToggle($params) {
    $dna = getDNAApi($params);

    $values=[];

    if($params["protectenable"]) {
        // Process request
        $result = $dna->ModifyPrivacyProtectionStatus($params["sld"].".".$params["tld"], true, "Owner\'s request");
    } else {
        // Process request
        $result = $dna->ModifyPrivacyProtectionStatus($params["sld"].".".$params["tld"], false, "Owner\'s request");
    }

    if ($result["result"] == "OK") {
        $values = ["success" => true];
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );
    return $values;
}

/**
 * Convert a gateway FQDN record name (e.g. "www.example.com.") into the
 * relative host WHMCS expects ("www"; apex becomes an empty string).
 */
function domainnameapi_dns_relative_host($fqdn, $domain)
{
    $fqdn   = rtrim((string) $fqdn, '.');
    $domain = rtrim((string) $domain, '.');
    if (strcasecmp($fqdn, $domain) === 0) {
        return '';
    }
    $suffix = '.' . $domain;
    if (strlen($fqdn) > strlen($suffix) && strcasecmp(substr($fqdn, -strlen($suffix)), $suffix) === 0) {
        return substr($fqdn, 0, -strlen($suffix));
    }
    return $fqdn;
}

/**
 * Record types WHMCS can actually render in its DNS Management form.
 *
 * The gateway stores more (SRV, CAA, TLSA, DS, PTR, ALIAS, NAPTR) but WHMCS's
 * type dropdown is fixed, so those never come back in $params["dnsrecords"].
 * We therefore neither show nor touch them — showing them would let a save
 * silently delete records the customer was never able to see.
 */
function domainnameapi_dns_managed_types()
{
    return ['A', 'AAAA', 'CNAME', 'MX', 'TXT'];
}

/**
 * Is this a record the zone owns rather than the customer?
 *
 * SOA/NS are registry-managed (the zone API rejects NS writes outright), and
 * enabling URL forwarding makes the gateway plant a "forward-verification" TXT
 * at the apex which it also refuses to delete. Surfacing any of them would
 * invite a save that tries — and fails — to remove them.
 */
function domainnameapi_dns_is_system_record($type, $content)
{
    if (in_array(strtoupper($type), ['SOA', 'NS'], true)) {
        return true;
    }
    return strtoupper($type) === 'TXT' && stripos((string) $content, 'forward-verification') !== false;
}

/**
 * Normalize a record value so "what the gateway stored" and "what the customer
 * typed" compare equal: TXT comes back quoted, hostnames come back with the
 * trailing root dot.
 */
function domainnameapi_dns_normalize_content($type, $content)
{
    $content = trim((string) $content);
    if (strtoupper($type) === 'TXT') {
        if (strlen($content) > 1 && $content[0] === '"' && substr($content, -1) === '"') {
            $content = substr($content, 1, -1);
        }
        return $content;
    }
    return strtolower(rtrim($content, '.'));
}

/**
 * Group flat records into resource-record SETS keyed by "host|type".
 *
 * The gateway stores a zone as sets: one name+type holding one or more values.
 * The module compares and writes whole sets, so a changed or removed value does
 * not stay behind next to the new one.
 */
function domainnameapi_dns_group_sets($records, $domain)
{
    $sets = [];
    foreach ($records as $rec) {
        $type = strtoupper($rec["Type"]);
        if (domainnameapi_dns_is_system_record($type, $rec["Content"])) {
            continue;
        }
        if (!in_array($type, domainnameapi_dns_managed_types(), true)) {
            continue;
        }

        $host = domainnameapi_dns_relative_host($rec["Name"], $domain);
        $key  = strtolower($host) . '|' . $type;

        if (!isset($sets[$key])) {
            $sets[$key] = ['host' => $host, 'type' => $type, 'ttl' => (int) $rec["TTL"], 'contents' => []];
        }
        $sets[$key]['contents'][] = (string) $rec["Content"];
    }
    return $sets;
}

/**
 * Collect the values the module hides from the customer (see
 * domainnameapi_dns_is_system_record) from the sets it does write, keyed by
 * "host|type". Writing a set replaces all of its values, so these have to be
 * sent along or the write would remove them.
 */
function domainnameapi_dns_system_values($records, $domain)
{
    $values = [];
    foreach ($records as $rec) {
        $type = strtoupper($rec["Type"]);
        if (!in_array($type, domainnameapi_dns_managed_types(), true)
            || !domainnameapi_dns_is_system_record($type, $rec["Content"])) {
            continue;
        }
        $key            = strtolower(domainnameapi_dns_relative_host($rec["Name"], $domain)) . '|' . $type;
        $values[$key][] = (string) $rec["Content"];
    }
    return $values;
}

function domainnameapi_GetDNS($params)
{
    sleep(1);
    $dna    = getDNAApi($params);
    $domain = $params["sld"] . "." . $params["tld"];

    $result = $dna->GetResourceRecords($domain);
    $values = [];

    if ($result["result"] == "OK") {
        foreach ($result["data"]["records"] as $rec) {
            $type = strtoupper($rec["Type"]);
            if (domainnameapi_dns_is_system_record($type, $rec["Content"])) {
                continue;
            }
            if (!in_array($type, domainnameapi_dns_managed_types(), true)) {
                continue;
            }

            $address  = rtrim((string) $rec["Content"], '.');
            $priority = '';
            if ($type === 'MX') {
                // Gateway stores MX content as "<priority> <target>".
                $parts = preg_split('/\s+/', trim($rec["Content"]), 2);
                if (count($parts) === 2) {
                    $priority = $parts[0];
                    $address  = rtrim($parts[1], '.');
                }
            }
            if ($type === 'TXT') {
                $address = domainnameapi_dns_normalize_content('TXT', $rec["Content"]);
            }

            $values[] = [
                'hostname' => domainnameapi_dns_relative_host($rec["Name"], $domain),
                'type'     => $type,
                'address'  => $address,
                'priority' => $priority !== '' ? $priority : 'N/A',
            ];
        }

        // URL / FRAME are not zone records — they are the gateway's domain
        // forwarding service (/domains/forwards), surfaced here so the customer
        // manages them from the same screen.
        $fwd = $dna->GetForwarding($domain);
        if ($fwd["result"] == "OK" && !empty($fwd["data"]["Enabled"])) {
            $values[] = [
                'hostname' => '',
                'type'     => strcasecmp($fwd["data"]["ForwardType"], 'Frame') === 0 ? 'FRAME' : 'URL',
                'address'  => $fwd["data"]["RedirectAddress"],
                'priority' => 'N/A',
            ];
        }
    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    logModuleCall("domainnameapi", substr(__FUNCTION__, 14), $dna->getRequestData(), $dna->getResponseData(), $values);

    return $values;
}

function domainnameapi_SaveDNS($params)
{
    $dna    = getDNAApi($params);
    $domain = $params["sld"] . "." . $params["tld"];

    // Current state, so we only touch what actually changed and never drop a
    // record the customer could not see in the form.
    $current = $dna->GetResourceRecords($domain);
    sleep(1);
    if ($current["result"] != "OK") {
        $values = ["error" => $current["error"]["Message"] . " - " . $current["error"]["Details"]];
        logModuleCall("domainnameapi", substr(__FUNCTION__, 14), $dna->getRequestData(), $dna->getResponseData(), $values);
        return $values;
    }

    $existing = domainnameapi_dns_group_sets($current["data"]["records"], $domain);
    $system   = domainnameapi_dns_system_values($current["data"]["records"], $domain);

    // Desired state from the WHMCS DNS form, grouped into sets the same way.
    $desired     = [];
    $forward     = null;
    $unsupported = [];
    foreach ((array) $params["dnsrecords"] as $rec) {
        $type = strtoupper(trim(isset($rec["type"]) ? $rec["type"] : ''));
        $addr = trim(isset($rec["address"]) ? $rec["address"] : '');
        if ($type === '' || $addr === '') {
            continue;
        }

        if ($type === 'URL' || $type === 'FRAME') {
            $forward = ['address' => $addr, 'type' => $type === 'FRAME' ? 'Frame' : 'Standard'];
            continue;
        }
        // Anything else the form offers but the gateway has no home for (MXE)
        // is reported back instead of being dropped silently — the customer
        // would otherwise believe the record was saved.
        if (!in_array($type, domainnameapi_dns_managed_types(), true)) {
            $unsupported[$type] = true;
            continue;
        }

        $host    = trim(isset($rec["hostname"]) ? $rec["hostname"] : '');
        $host    = ($host === '@') ? '' : $host;
        $content = $addr;
        if ($type === 'MX' && isset($rec["priority"]) && $rec["priority"] !== '' && strtoupper($rec["priority"]) !== 'N/A') {
            $content = $rec["priority"] . ' ' . $addr;
        }
        if ($type === 'TXT' && !(strlen($content) > 1 && $content[0] === '"' && substr($content, -1) === '"')) {
            // The gateway quotes TXT values on read; quote on write so the two
            // sides compare equal on the next save.
            $content = '"' . $content . '"';
        }

        $key = strtolower($host) . '|' . $type;
        if (!isset($desired[$key])) {
            $desired[$key] = ['host' => $host, 'type' => $type, 'contents' => []];
        }
        $desired[$key]['contents'][] = $content;
    }

    $error   = null;
    $touched = false;

    // The module log records only the LAST call, and the calls that follow a
    // failed one would bury it. Keep the exchange that belongs to $error.
    $zoneRequest  = null;
    $zoneResponse = null;
    $fail         = function ($res) use ($dna, &$error, &$zoneRequest, &$zoneResponse) {
        $error        = $res["error"];
        $zoneRequest  = $dna->getRequestData();
        $zoneResponse = $dna->getResponseData();
    };

    // Write every set whose values changed, with ALL the values it should hold:
    // SetResourceRecordSet() replaces the set. System values go first, because
    // the gateway looks for its verification record at the head of the set.
    foreach ($desired as $key => $set) {
        $want = array_map(function ($c) use ($set) {
            return domainnameapi_dns_normalize_content($set['type'], $c);
        }, $set['contents']);
        sort($want);

        $have = [];
        if (isset($existing[$key])) {
            $have = array_map(function ($c) use ($set) {
                return domainnameapi_dns_normalize_content($set['type'], $c);
            }, $existing[$key]['contents']);
            sort($have);
        }

        if ($want === $have) {
            continue;
        }

        // Keep the TTL the record already had; the WHMCS form has no TTL field,
        // so a fixed default would silently reset it on every save.
        $ttl = isset($existing[$key]) && $existing[$key]['ttl'] > 0 ? $existing[$key]['ttl'] : 3600;

        $contents = array_merge(isset($system[$key]) ? $system[$key] : [], $set['contents']);
        $res      = $dna->SetResourceRecordSet($domain, $set['host'], $set['type'], $contents, $ttl, false);
        $touched  = true;
        if ($res["result"] != "OK") {
            $fail($res);
        }
    }

    // Remove sets the customer deleted entirely, except for system values.
    foreach ($existing as $key => $set) {
        if (isset($desired[$key])) {
            continue;
        }
        if (isset($system[$key])) {
            $ttl = $set['ttl'] > 0 ? $set['ttl'] : 3600;
            $res = $dna->SetResourceRecordSet($domain, $set['host'], $set['type'], $system[$key], $ttl, false);
        } else {
            $res = $dna->DeleteResourceRecordSet($domain, $set['host'], $set['type'], false);
        }
        $touched = true;
        if ($res["result"] != "OK") {
            $fail($res);
        }
    }

    // Commit staged zone changes once.
    if ($touched) {
        $apply = $dna->ApplyResourceRecords($domain);
        if ($apply["result"] != "OK") {
            $fail($apply);
        }
    }

    // Nothing failed: log the last zone call, before the forwarding work below
    // replaces it.
    if (!$error) {
        $zoneRequest  = $dna->getRequestData();
        $zoneResponse = $dna->getResponseData();
    }

    // Forwarding is a separate service, applied after the zone work.
    $currentFwd = $dna->GetForwarding($domain);
    if ($currentFwd["result"] == "OK") {
        $isOn = !empty($currentFwd["data"]["Enabled"]);
        if ($forward) {
            $same = $isOn
                && strcasecmp($currentFwd["data"]["RedirectAddress"], $forward['address']) === 0
                && strcasecmp($currentFwd["data"]["ForwardType"], $forward['type']) === 0;
            if (!$same) {
                $res = $dna->SetForwarding($domain, $forward['address'], $forward['type']);
                if ($res["result"] != "OK") {
                    $fail($res);
                }
            }
        } elseif ($isOn) {
            $res = $dna->DeleteForwarding($domain);
            if ($res["result"] != "OK") {
                $fail($res);
            }
        }
    }

    $values = [];
    if ($error) {
        $values["error"] = $error["Message"] . " - " . $error["Details"];
    } elseif ($unsupported) {
        $values["error"] = 'These record types are not supported by this registrar and were not saved: '
            . implode(', ', array_keys($unsupported)) . '.';
    }

    logModuleCall("domainnameapi", substr(__FUNCTION__, 14), $zoneRequest, $zoneResponse, $values);

    return $values;
}

/**
 * Normalise what CheckAvailability() handed back, or fail loudly.
 *
 * The call answers with either a list of rows or an error envelope
 * (['result' => 'ERROR', 'error' => [...]]). Both are arrays, so iterating the
 * response blindly walks the envelope and reads offsets off the string
 * 'ERROR' — on PHP 8 an uncaught TypeError that kills the domain-checker
 * response and leaves the customer on a spinner that never resolves. Errors
 * are routine here: the REST gateway caps a bulk search at 20 domains, and the
 * checker sends one entry per TLD (times each suggested label). Throwing lets
 * WHMCS report the reason instead. (BUG-10773)
 *
 * @param mixed $result
 * @return array rows, when the lookup succeeded
 * @throws Exception carrying the API's own message, when it did not
 */
function domainnameapi_availability_rows($result) {
    if (is_array($result) && !isset($result['result'])) {
        return $result;
    }

    $error   = (is_array($result) && isset($result['error']) && is_array($result['error'])) ? $result['error'] : [];
    $message = trim((string) (isset($error['Message']) ? $error['Message'] : ''));
    $details = trim((string) (isset($error['Details']) ? $error['Details'] : ''));
    if ($details !== '' && $details !== $message) {
        $message = trim($message . ' - ' . $details, ' -');
    }

    throw new Exception($message !== '' ? $message : 'Domain availability lookup failed.');
}

function domainnameapi_CheckAvailability($params) {
    $dna = getDNAApi($params);

    $values=[];

    if($params['isIdnDomain']){
        $label = empty($params['punyCodeSearchTerm']) ? strtolower($params['searchTerm']) : strtolower($params['punyCodeSearchTerm']);
    }else{
        $label = strtolower($params['searchTerm']);
    }

    $tldslist = $params['tldsToInclude'];
    $premiumEnabled = (bool) $params['premiumEnabled'];
    $domainslist = [];
    $results = new \WHMCS\Domains\DomainLookup\ResultsList();

    $all_tlds = [];
    foreach ($tldslist as $k => $v) {
        $all_tlds[]=ltrim($v,'.');
    }


    //$tld=str_replace(".","",$domain['tld']);
    $result = domainnameapi_availability_rows($dna->CheckAvailability([$label],$all_tlds,"1","create"));

    foreach ($result as $k => $v) {
        $searchResult = new SearchResult($label, '.'.$v['TLD']);

        $register_price = $v['Price'];
        $renew_price = $v['Price'];

        // .tr prices arrive in TRY; ask for the exchange rate only when the
        // price is going to be used.
        $priceKnown = true;
        if ($v['IsFee'] == '1' && strpos($v['TLD'], '.tr') !== false) {
            $exchange_rates = domainnameapi_exchangerates();
            $priceKnown     = !empty($exchange_rates['TRY']);
            if ($priceKnown) {
                $register_price = $register_price / $exchange_rates['TRY'];
                $renew_price    = $renew_price / $exchange_rates['TRY'];
            }
        }

        if ($v['Status'] == 'available') {

            $status = SearchResult::STATUS_NOT_REGISTERED;
            $searchResult->setStatus($status);

            if ($v['IsFee'] == '1') {
                if ($premiumEnabled && $priceKnown) {
                    $searchResult->setPremiumDomain(true);
                    $searchResult->setPremiumCostPricing([
                            'register'     => $register_price,
                            'renew'        => $renew_price,
                            'CurrencyCode' => 'USD',
                        ]);
                } else {
                    // Premium domains are switched off in WHMCS. WHMCS then
                    // ignores the premium flag and would sell the name at the
                    // standard TLD price, so offer it as unavailable instead.
                    // The same goes for a name whose price cannot be converted.
                    $searchResult->setStatus(SearchResult::STATUS_RESERVED);
                }
            }

        }else{
            $status = SearchResult::STATUS_REGISTERED;
            $searchResult->setStatus($status);
        }
      $results->append($searchResult);
    }

    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );


    return $results;
}

function domainnameapi_GetDomainSuggestions($params) {
    $dna = getDNAApi($params);

    $values=[];


    if($params['isIdnDomain']){
        $label = empty($params['punyCodeSearchTerm']) ? strtolower($params['searchTerm']) : strtolower($params['punyCodeSearchTerm']);
    }else{
        $label = strtolower($params['searchTerm']);
    }

    $tldslist = $params['tldsToInclude'];
    $premiumEnabled = (bool) $params['premiumEnabled'];
    $domainslist = [];
    $results = new \WHMCS\Domains\DomainLookup\ResultsList();

    $result=null;

    $all_tlds = [];
    foreach ($tldslist as $k => $v) {
        $all_tlds[]=ltrim($v,'.');
    }

    // Build labels list: original + AI suggestions (if enabled)
    $labels = [$label];

    $aiMode = isset($params['AI_Suggestion']) ? $params['AI_Suggestion'] : 'disabled';
    $apiKey = isset($params['AI_OpenAI_Key']) ? $params['AI_OpenAI_Key'] : '';

    if ($aiMode !== 'disabled' && !empty($apiKey)) {
        $locale = 'en';

        if ($aiMode === 'country') {
            if (isset($_SESSION['uid']) && $_SESSION['uid'] > 0) {
                try {
                    $client = Capsule::table('tblclients')
                        ->where('id', $_SESSION['uid'])
                        ->first(['country']);
                    if ($client && !empty($client->country)) {
                        $locale = $client->country;
                    }
                } catch (\Exception $e) {
                    // fallback to default locale
                }
            }
        } elseif ($aiMode === 'language') {
            if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
                $locale = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 5);
            }
        }

        $aiSuggestions = domainnameapi_openai_suggestions($params['searchTerm'], $locale, $apiKey);

        foreach ($aiSuggestions as $suggestion) {
            if (!in_array($suggestion, $labels)) {
                $labels[] = $suggestion;
            }
        }
    }

    $result = domainnameapi_availability_rows($dna->CheckAvailability($labels,$all_tlds,"1","create"));

    foreach ($result as $k => $v) {
        $sld = strtolower(str_replace('.' . $v['TLD'], '', $v['DomainName']));
        $searchResult = new SearchResult($sld, '.'.$v['TLD']);

        $register_price = $v['Price'];
        $renew_price = $v['Price'];

        // .tr prices arrive in TRY; ask for the exchange rate only when the
        // price is going to be used.
        $priceKnown = true;
        if ($v['IsFee'] == '1' && strpos($v['TLD'], '.tr') !== false) {
            $exchange_rates = domainnameapi_exchangerates();
            $priceKnown     = !empty($exchange_rates['TRY']);
            if ($priceKnown) {
                $register_price = $register_price / $exchange_rates['TRY'];
                $renew_price    = $renew_price / $exchange_rates['TRY'];
            }
        }



        if ($v['Status'] == 'available') {

            $status = SearchResult::STATUS_NOT_REGISTERED;
            $searchResult->setStatus($status);

            if ($v['IsFee'] == '1') {
                if ($premiumEnabled && $priceKnown) {
                    $searchResult->setPremiumDomain(true);
                    $searchResult->setPremiumCostPricing([
                            'register'     => $register_price,
                            'renew'        => $renew_price,
                            'CurrencyCode' => 'USD',
                        ]);
                } else {
                    // Premium domains are switched off in WHMCS. WHMCS then
                    // ignores the premium flag and would sell the name at the
                    // standard TLD price, so offer it as unavailable instead.
                    // The same goes for a name whose price cannot be converted.
                    $searchResult->setStatus(SearchResult::STATUS_RESERVED);
                }
            }

        }else{
            $status = SearchResult::STATUS_REGISTERED;
            $searchResult->setStatus($status);
        }
      $results->append($searchResult);
    }

    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );


    return $results;
}

/**
 * Whether the TLD of the order can only be sold with the trustee service
 * (currently .ru and .su). The API rejects a registration or transfer on these
 * TLDs without it. TLDs where the service is optional return false.
 *
 * When the TLD list cannot be read, false is returned and the API decides.
 */
function domainnameapi_trustee_required($dna, $params) {
    try {
        $required = domainnameapi_parse_cache('trustee_required_tlds'.$params["API_TestMode"], 3600, function () use ($dna) {
            $tldlist = $dna->GetTldList(1000);

            if ($tldlist['result'] != 'OK' || empty($tldlist['data'])) {
                return ['__dna_nocache' => []];
            }

            $tlds = [];
            foreach ($tldlist['data'] as $extension) {
                if (!empty($extension['trusteerequired'])) {
                    $tlds[] = strtolower(trim($extension['tld'], " ."));
                }
            }
            return $tlds;
        });
    } catch (\Exception $e) {
        $required = [];
    }

    return in_array(strtolower(trim($params["tld"], " .")), (array) $required, true);
}

/**
 * One year trustee fee of a TLD that requires the trustee service, in $currency.
 * The API charges it on top of the registration, renewal and transfer price.
 * Returns 0 for every other TLD, including those where the service is optional,
 * and null when the fee cannot be converted to $currency.
 */
function domainnameapi_trustee_fee($extension, $currency, $rates) {
    if (empty($extension['trusteerequired']) || empty($extension['pricing']['trustee'])) {
        return 0;
    }

    // The API multiplies the shortest term's price when a term is not listed.
    // The list is sorted by term, so the first price is the right one for a year.
    $fee          = (float) reset($extension['pricing']['trustee']);
    $fee_currency = $extension['currencies']['trustee'] == 'TL' ? 'TRY' : $extension['currencies']['trustee'];

    if ($fee_currency == $currency) {
        return $fee;
    }
    if (empty($rates[$fee_currency]) || empty($rates[$currency])) {
        return null;
    }

    return $fee * $rates[$currency] / $rates[$fee_currency];
}

function domainnameapi_GetTldPricing($params) {
    // Perform API call to retrieve extension information
    // A connection error should return a simple array with error key and message
    // return ['error' => 'This error occurred',];

    $dna = getDNAApi($params);

    $values = [];

    // REST gateway caps MaxResultCount at 1000 — anything higher returns
    // 400 ModelState (total catalogue is ~850).
    $tldlist = $dna->GetTldList(1000);

    $convertable_currencies = domainnameapi_exchangerates();
    if (!$convertable_currencies) {
        return ['error' => 'The exchange rate service is not available. Please try again in a few minutes.'];
    }

    $results = new ResultsList;

    if ($tldlist['result'] == 'OK') {
        foreach ($tldlist['data'] as $extension) {
            if(strlen($extension['tld'])>1){

                $price_registration = $extension['pricing']['registration'][1];
                $price_renew        = $extension['pricing']['renew'][1];
                $price_transfer     = $extension['pricing']['transfer'][1];
                $current_currency   = $extension['currencies']['registration'];

                if($current_currency=='TL'){
                    $current_currency='TRY';
                }

                // WHMCS has no separate price for the trustee service, so where it
                // is mandatory its fee is part of the price the reseller pays.
                $trustee_fee = domainnameapi_trustee_fee($extension, $current_currency, $convertable_currencies);
                if ($trustee_fee === null) {
                    // An import without the fee would sell the domain at a loss.
                    continue;
                }
                if ($trustee_fee > 0) {
                    // A price of 0 means the operation is not sold: leave it alone.
                    $price_registration = $price_registration > 0 ? round($price_registration + $trustee_fee, 4) : $price_registration;
                    $price_renew        = $price_renew > 0 ? round($price_renew + $trustee_fee, 4) : $price_renew;
                    $price_transfer     = $price_transfer > 0 ? round($price_transfer + $trustee_fee, 4) : $price_transfer;
                }

                if (in_array($params["basecurrency"],array_keys($convertable_currencies) )) {

                    $exchange_rate     = $convertable_currencies[$params["basecurrency"]];
                    $exchange_rate_rev = $convertable_currencies['TRY'];

                    if ($current_currency == 'USD') {
                        $exchange_rate_rev = 1;
                    }

                    $price_registration = $price_registration * $exchange_rate / $exchange_rate_rev;
                    $price_renew        = $price_renew * $exchange_rate / $exchange_rate_rev;
                    $price_transfer     = $price_transfer * $exchange_rate / $exchange_rate_rev;

                    $current_currency   = $params["basecurrency"];
                }


                $tlds[] = $extension['tld'];
                
                if($extension['pricing']['registration'][1]*1.1 <$extension['pricing']['registration'][2]/2){
                    $extension['maxperiod'] =1;
                }

                $item      = (new ImportItem)->setExtension(trim($extension['tld']))
                                             ->setMinYears($extension['minperiod'])
                                             ->setMaxYears($extension['maxperiod'])
                                             ->setRegisterPrice($price_registration)
                                             ->setRenewPrice($price_renew)
                                             ->setTransferPrice($price_transfer)
                                             ->setCurrency($current_currency);

                $results[] = $item;

            }
        }
    }

    return $results;
}

function domainnameapi_Sync($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->SyncFromRegistry($params["sld"].".".$params["tld"]);

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    if($result["result"] == "OK") {
        // Process request

        //Active
        //ConfirmationEmailSend
        //WaitingForDocument
        //WaitingForIncomingTransfer
        //WaitingForOutgoingTransfer
        //WaitingForRegistration
        //PendingDelete
        //PreRegistiration
        //PendingHold
        //MigrationPending
        //ModificationPending



        $result2 = $dna->GetDetails($params["sld"].".".$params["tld"]);

        if ($result2["result"] == "OK") {
            $active       ='';
            $expired      ='';
            $expiration   ='';
            $transferaway ='';

            // Check results
            if (preg_match("/\d{4}\-\d{2}\-\d{2}T\d{2}\:\d{2}\:\d{2}/", $result2["data"]["Dates"]["Expiration"])) {
                $expiration = substr($result2["data"]["Dates"]["Expiration"], 0, 10);
            }
            if ($result2["data"]["Status"] == "Active") {
                $active  = true;
                $expired = false;
                $transferaway=false;
            }
            if (in_array($result2["data"]["Status"],['PendingDelete','Deleted'])) {
                $expired = true;
                $active  = false;
                $transferaway=false;
            }
            if ($result2["data"]["Status"] == "TransferredOut") {
                $expired = true;
                $active  = false;
                $transferaway=true;
            }


            // If result is valid set it to WHMCS
            if (is_bool($active) && is_bool($expired)&& trim($expiration) != ""&&is_bool($transferaway) ) {
                $values["active"]     = $active;
                $values["expired"]    = $expired;
                $values["expirydate"] = $expiration;
                //$values["success"] = true;
            } else {
                $values["error"] = "Unexpected result returned from registrar" . "\nActive: " . $active . "\nExpired: " . $expired . "\nExpiryDate: " . $expiration;
            }

        } else {
            $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
        }

    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }

    // Log request
    logModuleCall("domainnameapi",
        "GetDetails_FROM_".substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_TransferSync($params) {

    $dna = getDNAApi($params);

    $values=[];

    // Process request
    $result = $dna->SyncFromRegistry($params["sld"].".".$params["tld"]);

    // Log request
    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    if($result["result"] == "OK") {

        $result2 = $dna->GetDetails($params["sld"].".".$params["tld"]);

        if ($result2["result"] == "OK") {

            // Check results
            if (preg_match("/\d{4}\-\d{2}\-\d{2}T\d{2}\:\d{2}\:\d{2}/", $result2["data"]["Dates"]["Expiration"])) {
                $values['expirydate'] = date('Y-m-d',strtotime($result2["data"]["Dates"]["Expiration"]));
            }
            if ($result2["data"]["Status"] == "Active") {
                $values['completed']=true;
                $values['failed']=false;
            }
            if (in_array($result2["data"]["Status"],['PendingDelete','Deleted'])) {
                $values['completed']=false;
                $values['failed']=true;
                $values['reason']='Domain is ' . $result2["data"]["Status"];
            }
            // A transfer the other registrar rejected ends as TransferRejected; one
            // the client cancelled ends as Deleted (handled above).
            // TransferCancelledFromClient is not a status of the REST API, but it
            // must never count as a completed transfer.
            if (in_array($result2["data"]["Status"],['TransferRejected','TransferCancelledFromClient'])) {
                $values['completed']=false;
                $values['failed']=true;
                $values['reason']=$result2["data"]["Status"] == 'TransferRejected'
                    ? 'Transfer Rejected'
                    : 'Transfer Cancelled From Client';
            }

        } else {
            $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
        }

    } else {
        $values["error"] = $result["error"]["Message"] . " - " . $result["error"]["Details"];
    }


    // Log request
    logModuleCall("domainnameapi",
        "GetDetails_FROM_".substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $values
    );

    return $values;
}

function domainnameapi_AdminDomainsTabFields($params){

    $regs = Illuminate\Database\Capsule\Manager::table('tblregistrars')->where('registrar', 'domainnameapi')->get();

    foreach ($regs as $k => $v) {
        $results = localAPI('DecryptPassword', ['password2'=>$v->value]);
        $params[$v->setting] = $results['password'];
    }

    $dna = getDNAApi($params);


    // Process request
    $result = $dna->GetDetails($params["sld"].".".$params["tld"]);

    $addionals = $nameservers='';

    foreach ($result['data']['Additional'] as $k => $v) {
        $addionals.= $k.' : '.$v.'<br>';
    }
    foreach ($result['data']['ChildNameServers'] as $k => $v) {
        $nameservers.= '['.$v['ip'].'] : '.$v['ns'].'<br>';
    }

    logModuleCall("domainnameapi",
        substr(__FUNCTION__, 14),
        $dna->getRequestData(),
        $dna->getResponseData(),
        $result
    );

    return [
        'Current State'      => $result['data']['Status'],
        'Start'              => $result['data']['Dates']['Start'],
        'Expiring'           => $result['data']['Dates']['Expiration'],
        'Remaining Days'     => $result['data']['Dates']['RemainingDays'],
        'Child Nameservers'  => $nameservers,
        'AddionalParameters' => $addionals,
    ];

}

function domainnameapi_ClientAreaCustomButtonArray($params)
{
    global $_LANG;
    return [
        $_LANG['dna']['childhostmanagement'] => "childhosts",
    ];
}

function domainnameapi_ClientArea($params)
{
}

function domainnameapi_ChildHosts($params)
{
    global $_LANG;
    $dna = getDNAApi($params);

    $process_success = $process_error = false;

    if(isset($_POST['subaction'])) {

        $dom = $params['domainname'];
        $cns = $_POST['nameserver'].'.'.$params['domainname'];

        if ($_POST['subaction'] == 'addchildhost') {
            $result = $dna->AddChildNameServer($dom, $cns, $_POST['ipaddress']);

            if ($result["result"] == "OK") {
                $process_success = true;
            } else {
                $process_error = $result["error"]["Message"] . " - " . $result["error"]["Details"];
            }
        }
        if ($_POST['subaction'] == 'deletechildhost') {
            $result = $dna->DeleteChildNameServer($dom, $cns);
            if ($result["result"] == "OK") {
                $process_success = true;
            } else {
                $process_error = $result["error"]["Message"] . " - " . $result["error"]["Details"];
            }
        }
        if ($_POST['subaction'] == 'modifychildhost') {
            $result = $dna->ModifyChildNameServer($dom,$cns, $_POST['newipaddress']);
            if ($result["result"] == "OK") {
                $process_success = true;
            } else {
                $process_error = $result["error"]["Message"] . " - " . $result["error"]["Details"];
            }
        }
    }

    $result = $dna->GetDetails($params['domainname']);

    $domain      = $result['data']['DomainName'];
    $nameservers = [];
    foreach ($result['data']['ChildNameServers'] as $k => $v) {
        $v['ns'] = str_replace('.'.$params['domainname'],'',$v['ns']);
        $nameservers[] = ['name' => $v['ns'], 'ip' => $v['ip']];
    }

    return [
        'templatefile' => 'childns',
        'breadcrumb'   => [
            'clientarea.php?action=domaindetails&id=' . $params['domainid'] . '&modop=custom&a=ChildHosts' => $_LANG['dna']['childhostmanagement']
        ],
        'vars'         => [
            'nameservers'     => $nameservers,
            'domain'          => $domain,
            'process_success' => $process_success,
            'process_error'   => $process_error,
        ],
    ];
}

/**
 * Gets DNA API instance
 * @param array $params
 * @return \DomainNameApi\DomainNameAPI_PHPLibrary
 */
function getDNAApi($params){
    require_once __DIR__.'/lib/dna.php';

    $resellerId = $params["API_UserName"];
    $apiKey     = $params["API_Password"];
    $testmode   = $params["API_TestMode"];

    $api = new \DomainNameApi\DomainNameAPI_PHPLibrary($resellerId,$apiKey,$testmode);
    if (method_exists($api, 'setClientInfo')) { $api->setClientInfo('whmcs', domainnameapi_version()); }

    return $api;
}

function domainnameapi_parse_contact($params) {

    return [
        "First Name"         => $params["FirstName"],
        "Last Name"          => $params["LastName"],
        "Company Name"       => $params["Company"],
        "Email"              => $params["EMail"],
        "Phone Country Code" => $params["Phone"]["Phone"]["CountryCode"],
        "Phone"              => $params["Phone"]["Phone"]["Number"],
        "Fax Country Code"   => $params["Phone"]["Fax"]["CountryCode"],
        "Fax"                => $params["Phone"]["Fax"]["Number"],
        "Address 1"          => $params["Address"]["Line1"],
        "Address 2"          => $params["Address"]["Line2"],
        "Address 3"          => $params["Address"]["Line3"],
        "State"              => $params["Address"]["State"],
        "City"               => $params["Address"]["City"],
        "Country"            => $params["Address"]["Country"],
        "ZIP Code"           => $params["Address"]["ZipCode"],
    ];

}

function domainnameapi_parse_clientinfo($params) {


    $firstname   = isset($params["First Name"]) ? $params["First Name"] : $params["firstname"];
    $lastname    = isset($params["Last Name"]) ? $params["Last Name"] : $params["lastname"];
    $compantname = isset($params["Company Name"]) ? $params["Company Name"] : $params["companyname"];
    $email       = isset($params["Email"]) ? $params["Email"] : $params["email"];
    $address1    = isset($params["Address 1"]) ? $params["Address 1"] : $params["address1"];
    $address2    = isset($params["Address 2"]) ? $params["Address 2"] : $params["address2"];
    $city        = isset($params["City"]) ? $params["City"] : $params["city"];
    $country     = isset($params["Country"]) ? $params["Country"] : $params["countrycode"];
    $fax         = isset($params["Fax"]) ? $params["Fax"] : $params["phonenumber"];
    $faxcc       = isset($params["Fax Country Code"]) ? $params["Fax Country Code"] : $params["phonecc"];
    $phonecc     = isset($params["Phone Country Code"]) ? $params["Phone Country Code"] : $params["phonecc"];
    $phone       = isset($params["Phone"]) ? $params["Phone"] : $params["phonenumber"];
    $postcode    = isset($params["ZIP Code"]) ? $params["ZIP Code"] : $params["postcode"];
    $state       = isset($params["State"]) ? $params["State"] : $params["state"];



    $arr_client= [
        "FirstName"        => mb_convert_encoding($firstname, "UTF-8", "auto"),
        "LastName"         => mb_convert_encoding($lastname, "UTF-8", "auto"),
        "Company"          => mb_convert_encoding($compantname, "UTF-8", "auto"),
        "EMail"            => mb_convert_encoding($email, "UTF-8", "auto"),
        "AddressLine1"     => mb_convert_encoding($address1, "UTF-8", "auto"),
        "AddressLine2"     => mb_convert_encoding($address2, "UTF-8", "auto"),
        "State"            => mb_convert_encoding($state, "UTF-8", "auto"),
        "City"             => mb_convert_encoding($city, "UTF-8", "auto"),
        "Country"          => mb_convert_encoding($country, "UTF-8", "auto"),
        "Fax"              => mb_convert_encoding($fax, "UTF-8", "auto"),
        "FaxCountryCode"   => mb_convert_encoding($faxcc, "UTF-8", "auto"),
        "Phone"            => mb_convert_encoding($phone, "UTF-8", "auto"),
        "PhoneCountryCode" => mb_convert_encoding($phonecc, "UTF-8", "auto"),
        "Type"             => mb_convert_encoding("Contact", "UTF-8", "auto"),
        "ZipCode"          => mb_convert_encoding($postcode, "UTF-8", "auto"),
        "Status"           => mb_convert_encoding("", "UTF-8", "auto")
    ];

    foreach (['Fax','Phone'] as $k => $v) {
        //if phone number contains . remove before .
        if (strpos($arr_client[$v], '.') !== false) {
            $arr_client[$v] = substr($arr_client[$v],strpos($arr_client[$v], '.') + 1);
        }
    }


    if(isset($params['FirstName'])){
        unset($arr_client['status']);
    }

    return $arr_client;
}

function domainnameapi_parse_trcontact($contactDetails) {
    $cf = [];
    foreach ($contactDetails['customfields'] as $k => $v) {
        $cf[$v['id']] = $v['value'];
    }

    $tr_domain_fields = [
        'TRABISDOMAINCATEGORY' => strlen($contactDetails['companyname']) > 0 ? '0' : '1',
        'TRABISNAMESURNAME'    => $contactDetails['firstname'] . ' ' . $contactDetails['lastname'],
        'TRABISCOUNTRYID'      => 215,
        'TRABISCITYID'        => 34,
        'TRABISCOUNTRYNAME'    => $contactDetails['countrycode'],
        'TRABISCITYNAME'       => $contactDetails['city'],
    ];

    $tr_domain_fields['TRABISORGANIZATION'] = $contactDetails['companyname'];
    $tr_domain_fields['TRABISTAXOFFICE']    = is_numeric($contactDetails['TrTaxOffice']) ? $cf[$contactDetails['TrTaxOffice']] : 'Kadikoy V.D.';
    $tr_domain_fields['TRABISTAXNUMBER']    = is_numeric($contactDetails['TrTaxNumber']) ? $cf[$contactDetails['TrTaxNumber']] : '1111111111';
    $tr_domain_fields['TRABISCITIZIENID']   = is_numeric($contactDetails['TrIdendity']) ? $cf[$contactDetails['TrIdendity']] : '11111111111';

    if (strlen($contactDetails['companyname'])<1 ) {
        unset($tr_domain_fields['TRABISORGANIZATION']);
        unset($tr_domain_fields['TRABISTAXOFFICE']);
        unset($tr_domain_fields['TRABISTAXNUMBER']);
    } else {
        unset($tr_domain_fields['TRABISNAMESURNAME']);
        unset($tr_domain_fields['TRABISCITIZIENID']);
    }

    return $tr_domain_fields;
}

function domainnameapi_parse_cache($key,$ttl,$callback){

    //Long cache keys can cause issues with the tblconfiguration table setting column
    $cache_key = "domainnameapi_".md5($key); //Exact 46 character

    $token_row = Capsule::table('tblconfiguration')
                        ->where('setting', $cache_key)
                        ->first();

    //if module newly installed, create token row
    //token row could be object pattern or empty, not false
    if (!isset($token_row->setting)) {
        try {
            Capsule::table('tblconfiguration')
                   ->insert([
                       'setting' => $cache_key,
                       'value'   => ''
                   ]);
        } catch (\Exception $e) {
            //throw new Exception('Error: Record enumaration failed.');
        }
    }

    if (strtotime($token_row->updated_at) < (time() - 600)) {

        $data = $callback();

        // Callbacks can opt out of caching for transient states (e.g. an API
        // error) by returning ['__dna_nocache' => $value]. We hand back the
        // value but leave the cache untouched so the next call retries.
        if (is_array($data) && array_key_exists('__dna_nocache', $data)) {
            return $data['__dna_nocache'];
        }

        Capsule::table('tblconfiguration')
               ->where('setting', $cache_key)
               ->update([
                   'value'      => serialize($data),
                   'updated_at' => date('Y-m-d H:i:s', strtotime("+{$ttl} seconds"))
               ]);

        return $data;

    }else{
        return unserialize($token_row->value);
    }

}

function domainnameapi_exchangerates() {
    try {
        $rates = domainnameapi_parse_cache('currency_data', 1800, function () {

            $url = 'https://open.er-api.com/v6/latest/USD';
            $ch  = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            curl_setopt($ch, CURLOPT_TIMEOUT, 5);
            $json = curl_exec($ch);
            curl_close($ch);
            $data = json_decode((string) $json);

            if (!isset($data->rates)) {
                throw new Exception('Exchange rate service is not available.');
            }

            return $data->rates;
        });
    } catch (\Exception $e) {
        // The rate service is a third party: when it is down, keep working with
        // the last rates we stored. Without any, callers get an empty list.
        $row   = Capsule::table('tblconfiguration')
                        ->where('setting', 'domainnameapi_' . md5('currency_data'))
                        ->first();
        $rates = !empty($row->value) ? @unserialize($row->value) : [];
    }

    return json_decode(json_encode($rates ?: []), true);
}

function domainnameapi_openai_suggestions($searchTerm, $locale, $apiKey) {
    try {
        $cacheKey = 'ai_suggest_' . md5($searchTerm . '_' . $locale);

        return domainnameapi_parse_cache($cacheKey, 3600, function () use ($searchTerm, $locale, $apiKey) {
            $prompt = "Given the search term \"{$searchTerm}\", suggest 10 alternative domain name labels (SLD only, without any TLD extension like .com). "
                    . "The suggestions should be relevant, creative and suitable for the locale/language: {$locale}. "
                    . "Return ONLY a JSON array of strings. Example: [\"suggestion1\",\"suggestion2\"]";

            $data = [
                'model'       => 'gpt-4o-mini',
                'messages'    => [
                    ['role' => 'system', 'content' => 'You are a domain name suggestion assistant. Always respond with only a valid JSON array of domain name labels (SLD only, no TLD). No explanations, no markdown.'],
                    ['role' => 'user', 'content' => $prompt],
                ],
                'temperature' => 0.8,
                'max_tokens'  => 200,
            ];

            $ch = curl_init('https://api.openai.com/v1/chat/completions');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200 || !$response) {
                return [];
            }

            $decoded = json_decode($response, true);
            $content = isset($decoded['choices'][0]['message']['content']) ? $decoded['choices'][0]['message']['content'] : '';

            $suggestions = json_decode(trim($content), true);

            if (!is_array($suggestions)) {
                return [];
            }

            $clean = [];
            foreach ($suggestions as $s) {
                $s = strtolower(trim($s));
                $s = preg_replace('/[^a-z0-9\-]/', '', $s);
                if (!empty($s) && strlen($s) <= 63) {
                    $clean[] = $s;
                }
            }

            return array_slice($clean, 0, 10);
        });
    } catch (\Exception $e) {
        return [];
    }
}

