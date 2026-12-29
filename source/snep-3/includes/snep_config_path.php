<?php
/**
 *  This file is part of SNEP.
 *
 *  Resolves the SNEP setup.conf location for standalone scripts that do not
 *  bootstrap the Zend autoloader.
 *
 *  Order: SNEP_CONFIG_FILE env var, /etc/snep/setup.conf, legacy webroot file.
 */

function snep_config_file() {
    $env = getenv('SNEP_CONFIG_FILE');
    if ($env !== false && $env !== '' && file_exists($env)) {
        return $env;
    }
    if (file_exists('/etc/snep/setup.conf')) {
        return '/etc/snep/setup.conf';
    }
    $legacy = dirname(__DIR__) . '/includes/setup.conf';
    if (file_exists($legacy)) {
        return $legacy;
    }
    return '/etc/snep/setup.conf';
}
