<?php

use GuzzleHttp\Client;

class PluginLibresignHttpclient extends Client
{
    public function __construct(array $config = [])
    {
        global $CFG_GLPI;

        $config += ['connect_timeout' => 5];
        $proxyExclusions = $CFG_GLPI['proxy_exclusions'] ?? [];
        $useProxy = !in_array(PluginLibresignConfig::class, $proxyExclusions, true);
        if ($useProxy && !empty($CFG_GLPI['proxy_name']) && !array_key_exists('proxy', $config)) {
            $credentials = '';
            if (!empty($CFG_GLPI['proxy_user'])) {
                $credentials = sprintf(
                    '%s:%s@',
                    rawurlencode($CFG_GLPI['proxy_user']),
                    rawurlencode((new GLPIKey())->decrypt($CFG_GLPI['proxy_passwd']) ?: '')
                );
            }
            $config['proxy'] = sprintf(
                'http://%s%s:%d',
                $credentials,
                $CFG_GLPI['proxy_name'],
                $CFG_GLPI['proxy_port']
            );
        }

        parent::__construct($config);
    }
}
